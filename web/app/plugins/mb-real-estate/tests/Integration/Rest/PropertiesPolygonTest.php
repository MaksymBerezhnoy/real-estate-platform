<?php
/**
 * Tests for the map area of the property search endpoint.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Rest;

use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Rest\PropertiesController;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * Map area tests: the "polygon" argument of GET /mbre/v1/properties.
 */
final class PropertiesPolygonTest extends WP_UnitTestCase {

	/**
	 * A square in Kyiv, latitude first, not closed.
	 */
	private const SQUARE = '50.4,30.5,50.4,30.6,50.5,30.6,50.5,30.5';

	/**
	 * Properties: latitude, longitude, rooms, price. The area is ten times the number, the date grows with it.
	 */
	private const PROPERTIES = array(
		1 => array( 50.46, 30.56, 2, 300 ),
		2 => array( 50.42, 30.52, 3, 100 ),
		3 => array( 50.43, 30.53, 2, 200 ),
		// Outside.
		4 => array( 50.45, 30.7, 2, 100 ),
		// On the left edge.
		5 => array( 50.45, 30.5, 1, 400 ),
		// No coordinates.
		6 => array( null, null, 2, 100 ),
	);

	/**
	 * Post IDs by the number of the property.
	 *
	 * @var array<int, int>
	 */
	private array $post_ids = array();

	/**
	 * Creates the properties with their index rows. Everything is rolled back after the test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		foreach ( self::PROPERTIES as $number => list( $latitude, $longitude, $rooms, $price ) ) {
			$this->post_ids[ $number ] = self::factory()->post->create(
				array(
					'post_type'  => Property::POST_TYPE,
					'post_date'  => "2026-01-0$number 00:00:00",
					'meta_input' => array_filter(
						array(
							MetaKey::Latitude->value  => $latitude,
							MetaKey::Longitude->value => $longitude,
							MetaKey::Rooms->value     => $rooms,
							MetaKey::Price->value     => $price,
							MetaKey::Area->value      => 10 * $number,
						),
						static fn ( mixed $value ): bool => null !== $value
					),
				)
			);
		}

		$table = new IndexTable();
		$table->write( $table->name(), ( new RowBuilder() )->build_many( array_values( $this->post_ids ) ) );
		( new IndexState() )->mark_complete( microtime( true ) );
	}

	/**
	 * The area keeps the properties inside it and on its border; the headers count only them.
	 *
	 * @return void
	 */
	public function test_area(): void {
		$response = $this->request( array( 'polygon' => self::SQUARE ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 5, 3, 2, 1 ), $this->numbers( $response ) );
		$this->assertSame( '4', $response->get_headers()['X-WP-Total'] );
		$this->assertSame( 'public, max-age=60', $response->get_headers()['Cache-Control'] );

		$page = $this->request(
			array(
				'polygon'  => self::SQUARE,
				'per_page' => '3',
				'page'     => '2',
			)
		);

		$this->assertSame( array( 1 ), $this->numbers( $page ) );
		$this->assertSame( array( '4', '2' ), array( $page->get_headers()['X-WP-Total'], $page->get_headers()['X-WP-TotalPages'] ) );
		$this->assertStringContainsString( 'polygon=' . rawurlencode( self::SQUARE ), $page->get_headers()['Link'] );
	}

	/**
	 * An area drawn on the map block, as its script writes it: 99 vertices and the first one again. The script has a test for the same file.
	 *
	 * @return void
	 */
	public function test_drawn_area(): void {
		$polygon = implode( '', (array) file( dirname( __DIR__, 2 ) . '/fixtures/drawn-area.txt', FILE_IGNORE_NEW_LINES ) );

		$this->assertSame( 2 * PropertiesController::MAX_POLYGON_VERTICES, substr_count( $polygon, ',' ) + 1 );

		$response = $this->request( array( 'polygon' => $polygon ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 3, 2, 1 ), $this->numbers( $response ), 'The three properties inside the outline, newest first.' );
	}

	/**
	 * The map block sends the corners of what it shows, at most the whole box, and asks only for the fields of a marker.
	 *
	 * @return void
	 */
	public function test_whole_box_with_marker_fields(): void {
		list( $west, $south, $east, $north ) = PropertiesController::POLYGON_BOUNDS;

		$response = $this->request(
			array(
				'polygon'  => sprintf( '%1$.6F,%2$.6F,%1$.6F,%3$.6F,%4$.6F,%3$.6F,%4$.6F,%2$.6F', $south, $west, $east, $north ),
				'per_page' => '50',
				'_fields'  => 'id,link,title,price,latitude,longitude',
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 5, 4, 3, 2, 1 ), $this->numbers( $response ), 'Every property with coordinates, newest first.' );
		$this->assertSame( '5', $response->get_headers()['X-WP-Total'] );

		$marker = $response->get_data()[0];
		$this->assertSame( array( 'id', 'link', 'title', 'price', 'latitude', 'longitude' ), array_keys( $marker ) );
		$this->assertSame( array( 400, 50.45, 30.5 ), array( $marker['price'], $marker['latitude'], $marker['longitude'] ) );
	}

	/**
	 * The link to the next page carries the area in one form and finds the same properties.
	 *
	 * @dataProvider provide_other_forms
	 *
	 * @param mixed $polygon The square in another form.
	 * @return void
	 */
	public function test_next_page_link( mixed $polygon ): void {
		$first = $this->request(
			array(
				'polygon'  => $polygon,
				'per_page' => '3',
			)
		);

		$this->assertSame( array( 5, 3, 2 ), $this->numbers( $first ) );
		$this->assertSame( 1, preg_match( '/<([^>]+)>; rel="next"/', $first->get_headers()['Link'], $link ) );

		wp_parse_str( (string) wp_parse_url( $link[1], PHP_URL_QUERY ), $arguments );
		unset( $arguments['rest_route'] );

		$this->assertSame( self::SQUARE, $arguments['polygon'] );

		$second = $this->request( $arguments );

		$this->assertSame( array( 1 ), $this->numbers( $second ) );
		$this->assertSame( $first->get_headers()['X-WP-Total'], $second->get_headers()['X-WP-Total'] );
	}

	/**
	 * Provides other forms of the square.
	 *
	 * @return array<string, array{mixed}>
	 */
	public static function provide_other_forms(): array {
		return array(
			'spaces' => array( str_replace( ',', ' , ', self::SQUARE ) ),
			'list'   => array( explode( ',', self::SQUARE ) ),
		);
	}

	/**
	 * The area works with the filters and with every sort order.
	 *
	 * @dataProvider provide_arguments
	 *
	 * @param array<string, string> $arguments Arguments besides the area.
	 * @param array<int, int>       $expected  Numbers of the properties in order.
	 * @return void
	 */
	public function test_area_with_arguments( array $arguments, array $expected ): void {
		$response = $this->request( array( 'polygon' => self::SQUARE ) + $arguments );

		$this->assertSame( $expected, $this->numbers( $response ) );
		$this->assertSame( (string) count( $expected ), $response->get_headers()['X-WP-Total'] );
	}

	/**
	 * Provides filters and sort orders.
	 *
	 * @return array<string, array{array<string, string>, array<int, int>}>
	 */
	public static function provide_arguments(): array {
		return array(
			'rooms'           => array( array( 'rooms' => '2' ), array( 3, 1 ) ),
			'price and rooms' => array(
				array(
					'price_max' => '250',
					'rooms'     => '2',
				),
				array( 3 ),
			),
			'no match'        => array( array( 'rooms' => '4' ), array() ),
			'newest'          => array( array( 'sort' => 'newest' ), array( 5, 3, 2, 1 ) ),
			'price-asc'       => array( array( 'sort' => 'price-asc' ), array( 2, 3, 1, 5 ) ),
			'price-desc'      => array( array( 'sort' => 'price-desc' ), array( 5, 1, 3, 2 ) ),
			'area-desc'       => array( array( 'sort' => 'area-desc' ), array( 5, 3, 2, 1 ) ),
		);
	}

	/**
	 * A list, a closed ring and spaces after the commas mean the same area.
	 *
	 * @return void
	 */
	public function test_other_forms(): void {
		$expected = array( 5, 3, 2, 1 );

		$this->assertSame( $expected, $this->numbers( $this->request( array( 'polygon' => explode( ',', self::SQUARE ) ) ) ) );
		$this->assertSame( $expected, $this->numbers( $this->request( array( 'polygon' => self::SQUARE . ',50.4,30.5' ) ) ) );
		$this->assertSame( $expected, $this->numbers( $this->request( array( 'polygon' => str_replace( ',', ', ', self::SQUARE ) ) ) ) );
	}

	/**
	 * Without the argument, or with an empty one, the search is not limited to an area.
	 *
	 * @return void
	 */
	public function test_no_area(): void {
		$expected = array( 6, 5, 4, 3, 2, 1 );

		$this->assertSame( $expected, $this->numbers( $this->request( array() ) ) );
		$this->assertSame( $expected, $this->numbers( $this->request( array( 'polygon' => '' ) ) ) );
		$this->assertSame( $expected, $this->numbers( $this->request( array( 'polygon' => array() ) ) ) );
	}

	/**
	 * A wrong area is answered with 400 that names the argument, and is never ignored.
	 *
	 * @dataProvider provide_wrong_areas
	 *
	 * @param mixed  $value Value.
	 * @param string $code  Code of the error.
	 * @return void
	 */
	public function test_wrong_area( mixed $value, string $code ): void {
		$response = $this->request( array( 'polygon' => $value ) );
		$data     = $response->get_data();

		$this->assertSame( array( 400, 'rest_invalid_param' ), array( $response->get_status(), $data['code'] ) );
		$this->assertSame( array( 'polygon' ), array_keys( $data['data']['params'] ) );
		$this->assertSame( $code, $data['data']['details']['polygon']['code'] );
	}

	/**
	 * Provides wrong areas.
	 *
	 * @return array<string, array{mixed, string}>
	 */
	public static function provide_wrong_areas(): array {
		return array(
			'words'                      => array( 'a,b,c,d,e,f', 'rest_invalid_type' ),
			'pairs as lists'             => array( array( array( '50.4', '30.5' ), array( '50.4', '30.6' ), array( '50.5', '30.6' ) ), 'rest_invalid_type' ),
			'named values'               => array( array( 'lat' => '50.4' ), 'rest_invalid_type' ),
			'separators only'            => array( ',', 'mbre_polygon_empty_item' ),
			'many separators'            => array( ',,,,,,,', 'mbre_polygon_empty_item' ),
			'space only'                 => array( ' ', 'mbre_polygon_empty_item' ),
			'line break only'            => array( "\n", 'mbre_polygon_empty_item' ),
			'empty items'                => array( '50.4,,30.5,,50.4,,30.6,,50.5,,30.6', 'mbre_polygon_empty_item' ),
			'missing coordinates'        => array( '50.4,,,30.6,50.5,30.6,50.5,30.5', 'mbre_polygon_empty_item' ),
			'leading comma'              => array( ',' . self::SQUARE, 'mbre_polygon_empty_item' ),
			'trailing comma'             => array( self::SQUARE . ',', 'mbre_polygon_empty_item' ),
			'empty item in a list'       => array( array( '50.4', '', '30.5', '50.4', '30.6', '50.5', '30.6' ), 'rest_invalid_type' ),
			'spaces for commas'          => array( '50.4 30.5 50.4 30.6 50.5 30.6', 'rest_invalid_type' ),
			'closed ring over the limit' => array( self::circle( PropertiesController::MAX_POLYGON_VERTICES, true ), 'rest_too_many_items' ),
			'odd count'                  => array( self::SQUARE . ',50.45', 'mbre_polygon_not_pairs' ),
			'two vertices'               => array( '50.4,30.5,50.4,30.6', 'mbre_polygon_not_pairs' ),
			'longitude first'            => array( '30.5,50.4,30.6,50.4,30.6,50.5', 'mbre_polygon_out_of_bounds' ),
			'vertex without a place'     => array( '0,0,50.4,30.6,50.5,30.6', 'mbre_polygon_out_of_bounds' ),
			'latitude out of range'      => array( '91,30.5,50.4,30.6,50.5,30.6', 'mbre_polygon_out_of_bounds' ),
			'infinite number'            => array( '1e999,30.5,50.4,30.6,50.5,30.6', 'mbre_polygon_out_of_bounds' ),
			'outside the city'           => array( '51.4,30.5,51.4,30.6,51.5,30.6', 'mbre_polygon_out_of_bounds' ),
			'crossing edges'             => array( '50.4,30.5,50.5,30.6,50.4,30.6,50.5,30.5', 'mbre_polygon_not_simple' ),
			'vertices on one line'       => array( '50.4,30.5,50.4,30.55,50.4,30.6', 'mbre_polygon_not_simple' ),
			'one vertex three times'     => array( '50.4,30.5,50.4,30.5,50.4,30.5', 'mbre_polygon_not_simple' ),
			'one byte too long'          => array( str_pad( self::SQUARE, PropertiesController::MAX_POLYGON_LENGTH + 1 ), 'mbre_polygon_too_long' ),
			'letters after a number'     => array( '50.4abc,30.5,50.4,30.6,50.5,30.6', 'rest_invalid_type' ),
			'no-break space only'        => array( "\u{00A0}", 'rest_invalid_type' ),
			'no-break space in a number' => array( "50.4\u{00A0},30.5,50.4,30.6,50.5,30.6", 'rest_invalid_type' ),
			'null byte only'             => array( "\0", 'mbre_polygon_empty_item' ),
			'null byte in a number'      => array( "50\0.4,30.5,50.4,30.6,50.5,30.6", 'rest_invalid_type' ),
			'null in a list'             => array( array( null, '30.5', '50.4', '30.6', '50.5', '30.6' ), 'rest_invalid_type' ),
			'true in a list'             => array( array( true, '30.5', '50.4', '30.6', '50.5', '30.6' ), 'rest_invalid_type' ),
			'false in a list'            => array( array( false, '30.5', '50.4', '30.6', '50.5', '30.6' ), 'rest_invalid_type' ),
			'one vertex over the limit'  => array( self::circle( PropertiesController::MAX_POLYGON_VERTICES + 1 ), 'rest_too_many_items' ),
		);
	}

	/**
	 * The largest area and the longest string are accepted, and the schema states the limit of the vertices.
	 *
	 * @return void
	 */
	public function test_vertex_limit(): void {
		$response = $this->request( array( 'polygon' => self::circle( PropertiesController::MAX_POLYGON_VERTICES ) ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 5, 3, 2, 1 ), $this->numbers( $response ) );

		// The repeated vertex of a closed ring counts.
		$this->assertSame( 200, $this->request( array( 'polygon' => self::circle( PropertiesController::MAX_POLYGON_VERTICES - 1, true ) ) )->get_status() );

		// The longest string that is read: spaces around a number do not count as its part.
		$this->assertSame( 200, $this->request( array( 'polygon' => str_pad( self::SQUARE, PropertiesController::MAX_POLYGON_LENGTH ) ) )->get_status() );

		$options = rest_handle_options_request( null, rest_get_server(), new WP_REST_Request( 'OPTIONS', '/mbre/v1/properties' ) )->get_data();
		$schema  = $options['endpoints'][0]['args']['polygon'];

		$this->assertSame( array( 'array', 200, array( 'type' => 'number' ) ), array( $schema['type'], $schema['maxItems'], $schema['items'] ) );
		$this->assertStringContainsString( 'lat1,lng1', $schema['description'] );
	}

	/**
	 * An index that cannot answer is reported as before.
	 *
	 * @return void
	 */
	public function test_index_not_filled(): void {
		( new IndexState() )->mark_not_filled();

		$this->assertSame( 503, $this->request( array( 'polygon' => self::SQUARE ) )->get_status() );
	}

	/**
	 * Returns a ring around the square of the tests.
	 *
	 * @param int  $vertices Number of different vertices.
	 * @param bool $closed   Whether the first vertex is repeated at the end.
	 * @return string
	 */
	private static function circle( int $vertices, bool $closed = false ): string {
		$numbers = array();

		for ( $i = 0; $i < $vertices; $i++ ) {
			$angle     = 2 * M_PI * $i / $vertices;
			$numbers[] = sprintf( '%.6F', 50.45 + 0.08 * sin( $angle ) );
			$numbers[] = sprintf( '%.6F', 30.55 + 0.08 * cos( $angle ) );
		}

		return implode( ',', $closed ? array( ...$numbers, $numbers[0], $numbers[1] ) : $numbers );
	}

	/**
	 * Sends a request.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @return WP_REST_Response
	 */
	private function request( array $arguments ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', '/mbre/v1/properties' );
		$request->set_query_params( $arguments );

		return rest_do_request( $request );
	}

	/**
	 * Returns the numbers of the properties found, in order.
	 *
	 * @param WP_REST_Response $response Response.
	 * @return array<int, int>
	 */
	private function numbers( WP_REST_Response $response ): array {
		$numbers = array_flip( $this->post_ids );

		return array_map( static fn ( int $post_id ): int => $numbers[ $post_id ], array_column( $response->get_data(), 'id' ) );
	}
}
