<?php
/**
 * Tests for the map cells endpoint.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Rest;

use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\Meta\PropertyMeta;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Rest\PropertiesController;
use MB\RealEstate\Search\IndexLanguage;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexSync;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\MapTile;
use MB\RealEstate\Search\PropertySearch;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Search\SearchCriteria;
use MB\RealEstate\Tests\Integration\Search\DetachSync;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * Map cells tests: GET /mbre/v1/map/cells.
 */
final class MapCellsControllerTest extends WP_UnitTestCase {

	use DetachSync;

	/**
	 * A tile of central Kyiv. Its west edge is the meridian 30.5859375, its cells are about 0.0055 degrees wide.
	 */
	private const TILE = array(
		'z' => '11',
		'x' => '1198',
		'y' => '690',
	);

	/**
	 * Properties: latitude, longitude, rooms, price.
	 */
	private const PROPERTIES = array(
		// One cell on the west edge of the tile.
		1 => array( 50.4570, 30.5870, 2, 300 ),
		2 => array( 50.4572, 30.5900, 3, 100 ),
		3 => array( 50.4571, 30.5880, 2, null ),
		// Alone in a cell in the middle.
		4 => array( 50.4300, 30.6200, 2, 200 ),
		// One unit of the coordinates east of the tile.
		5 => array( 50.4300, 30.761719, 2, 500 ),
		// On the meridian between the tiles 597 and 598 of the zoom 10.
		6 => array( 50.4560, 30.234375, 1, 400 ),
		// No coordinates.
		7 => array( null, null, 2, 100 ),
		// The last unit of latitude of the row 345 of the zoom 10: the parallel between the rows 344 and 345 is 50.5134265.
		9 => array( 50.513426, 30.3, 1, 900 ),
		// Alone in a cell.
		8 => array( 50.4050, 30.6730, 1, 700 ),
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

		// The test library unregisters all meta after every test.
		( new PropertyMeta() )->register_meta();
		$this->detach_sync();

		foreach ( self::PROPERTIES as $number => list( $latitude, $longitude, $rooms, $price ) ) {
			$this->post_ids[ $number ] = self::factory()->post->create(
				array(
					'post_type'  => Property::POST_TYPE,
					'meta_input' => array_filter(
						array(
							MetaKey::Latitude->value  => $latitude,
							MetaKey::Longitude->value => $longitude,
							MetaKey::Rooms->value     => $rooms,
							MetaKey::Price->value     => $price,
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
	 * A cell is one item: the mean position, the number of properties and the lowest known price; the ID only for a single property.
	 *
	 * @return void
	 */
	public function test_cells(): void {
		$response = $this->request( self::TILE );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				$this->cell( 50.4571, 30.588333, 3, 100 ),
				$this->cell( 50.43, 30.62, 1, 200, 4 ),
				$this->cell( 50.405, 30.673, 1, 700, 8 ),
			),
			$response->get_data(),
			'From the north-west, without the property east of the tile.'
		);
		$this->assertSame( 'public, max-age=60', $response->get_headers()['Cache-Control'] );
		$this->assertArrayNotHasKey( 'X-MBRE-Index-Incomplete', $response->get_headers() );
	}

	/**
	 * The filters of the property search choose what a cell counts.
	 *
	 * @return void
	 */
	public function test_filters(): void {
		$rooms = $this->request( self::TILE + array( 'rooms' => '2' ) );

		$this->assertSame( array( $this->cell( 50.45705, 30.5875, 2, 300 ), $this->cell( 50.43, 30.62, 1, 200, 4 ) ), $rooms->get_data() );

		$cheap = $this->request( self::TILE + array( 'price_max' => '250' ) );

		$this->assertSame( array( $this->cell( 50.4572, 30.59, 1, 100, 2 ), $this->cell( 50.43, 30.62, 1, 200, 4 ) ), $cheap->get_data() );

		$unknown = $this->request( self::TILE + array( 'area_min' => '10' ) );

		$this->assertSame( array(), $unknown->get_data(), 'No property has an area.' );
	}

	/**
	 * A cell without a known price has the price 0.
	 *
	 * @return void
	 */
	public function test_unknown_price(): void {
		delete_post_meta( $this->post_ids[4], MetaKey::Price->value );
		$this->write_rows();

		$this->assertContains( $this->cell( 50.43, 30.62, 1, 0, 4 ), $this->request( self::TILE )->get_data() );
	}

	/**
	 * A map area keeps only the properties inside it.
	 *
	 * @return void
	 */
	public function test_polygon(): void {
		$response = $this->request( self::TILE + array( 'polygon' => '50.42,30.61,50.42,30.63,50.44,30.63,50.44,30.61' ) );

		$this->assertSame( array( $this->cell( 50.43, 30.62, 1, 200, 4 ) ), $response->get_data() );

		$part = $this->request( self::TILE + array( 'polygon' => '50.45,30.5875,50.45,30.6,50.46,30.6,50.46,30.5875' ) );

		$this->assertSame( array( $this->cell( 50.45715, 30.589, 2, 100 ) ), $part->get_data(), 'Two of the three properties of a cell.' );
	}

	/**
	 * A property on the edge of a tile is in the tile east of the edge only, one unit west of it in the other tile only.
	 *
	 * @return void
	 */
	public function test_tile_edge(): void {
		$tile = array(
			'z' => '10',
			'y' => '345',
		);

		$this->assertSame( array(), $this->request( $tile + array( 'x' => '597' ) )->get_data() );
		$this->assertContains( $this->cell( 50.456, 30.234375, 1, 400, 6 ), $this->request( $tile + array( 'x' => '598' ) )->get_data() );

		update_post_meta( $this->post_ids[6], MetaKey::Longitude->value, 30.234374 );
		$this->write_rows();

		$this->assertSame( array( $this->cell( 50.456, 30.234374, 1, 400, 6 ) ), $this->request( $tile + array( 'x' => '597' ) )->get_data() );
		$this->assertNotContains( 400, array_column( $this->request( $tile + array( 'x' => '598' ) )->get_data(), 'price' ) );
	}

	/**
	 * A property one unit south of the parallel between two tiles is in the south tile only, one unit further north in the north tile only.
	 *
	 * @return void
	 */
	public function test_tile_edge_of_latitude(): void {
		$tile = array(
			'z' => '10',
			'x' => '598',
		);

		$this->assertSame( array(), $this->request( $tile + array( 'y' => '344' ) )->get_data() );
		$this->assertContains( $this->cell( 50.513426, 30.3, 1, 900, 9 ), $this->request( $tile + array( 'y' => '345' ) )->get_data() );

		update_post_meta( $this->post_ids[9], MetaKey::Latitude->value, 50.513427 );
		$this->write_rows();

		$this->assertSame( array( $this->cell( 50.513427, 30.3, 1, 900, 9 ) ), $this->request( $tile + array( 'y' => '344' ) )->get_data() );
		$this->assertNotContains( 900, array_column( $this->request( $tile + array( 'y' => '345' ) )->get_data(), 'price' ) );
	}

	/**
	 * A sold property, one with a password and one outside the box of the map are not in a cell.
	 *
	 * @return void
	 */
	public function test_properties_that_the_map_does_not_show(): void {
		$expected = $this->request( self::TILE )->get_data();

		update_post_meta( $this->post_ids[5], MetaKey::Latitude->value, 50.43 );
		update_post_meta( $this->post_ids[5], MetaKey::Longitude->value, 30.7 );
		$this->write_rows();

		$this->assertContains( $this->cell( 50.43, 30.7, 1, 500, 5 ), $this->request( self::TILE )->get_data(), 'The place is in the tile.' );

		update_post_meta( $this->post_ids[5], MetaKey::Sold->value, true );
		$this->write_rows();

		$this->assertSame( $expected, $this->request( self::TILE )->get_data(), 'Sold.' );

		delete_post_meta( $this->post_ids[5], MetaKey::Sold->value );
		wp_update_post(
			array(
				'ID'            => $this->post_ids[5],
				'post_password' => 'secret',
			)
		);
		$table = new IndexTable();
		$table->delete( $table->name(), array( $this->post_ids[5] ) );
		$this->write_rows();

		$this->assertSame( $expected, $this->request( self::TILE )->get_data(), 'With a password.' );

		// The only tile of the lowest zoom that touches the box is larger than the box.
		$world = array(
			'z' => (string) MapTile::MIN_ZOOM,
			'x' => '37',
			'y' => '21',
		);

		list( $west, $south, $east, $north ) = PropertiesController::POLYGON_BOUNDS;

		// Each side of the box: a property on it is on the map, one unit of the coordinates further is not.
		$sides = array(
			'north' => array( MetaKey::Latitude, $north, $north + 0.000001 ),
			'south' => array( MetaKey::Latitude, $south, $south - 0.000001 ),
			'east'  => array( MetaKey::Longitude, $east, $east + 0.000001 ),
			'west'  => array( MetaKey::Longitude, $west, $west - 0.000001 ),
		);

		foreach ( $sides as $side => list( $key, $on_the_side, $outside ) ) {
			update_post_meta( $this->post_ids[4], $key->value, $on_the_side );
			$this->write_rows();

			$this->assertSame( 7, array_sum( array_column( $this->request( $world )->get_data(), 'count' ) ), "On the $side side of the box." );

			update_post_meta( $this->post_ids[4], $key->value, $outside );
			$this->write_rows();

			$this->assertSame( 6, array_sum( array_column( $this->request( $world )->get_data(), 'count' ) ), "Outside the $side side of the box." );

			update_post_meta( $this->post_ids[4], $key->value, self::PROPERTIES[4][ MetaKey::Latitude === $key ? 0 : 1 ] );
		}
	}

	/**
	 * The four tiles of the next zoom hold the properties of a tile, each of them once, and no other property.
	 *
	 * @return void
	 */
	public function test_tile_and_its_four_parts(): void {
		// Every property of the tile, then each property with a price of its own.
		$expected_by_price = array(
			0   => 5,
			300 => 1,
			100 => 1,
			200 => 1,
			700 => 1,
		);

		foreach ( $expected_by_price as $price => $expected ) {
			$filter = 0 === $price ? array() : array(
				'price_min' => (string) $price,
				'price_max' => (string) $price,
			);
			$counts = array();

			foreach ( array( array( 2396, 1380 ), array( 2397, 1380 ), array( 2396, 1381 ), array( 2397, 1381 ) ) as list( $column, $row ) ) {
				$part = array(
					'z' => '12',
					'x' => (string) $column,
					'y' => (string) $row,
				);

				$counts[] = array_sum( array_column( $this->request( $part + $filter )->get_data(), 'count' ) );
			}

			$this->assertSame( $expected, array_sum( array_column( $this->request( self::TILE + $filter )->get_data(), 'count' ) ), "Price $price in the tile." );
			$this->assertSame( $expected, array_sum( $counts ), "Price $price in the four parts." );
			$this->assertSame( array( 2 => $expected ), array_filter( $counts ), "Price $price: the south-west part holds the properties." );
		}
	}

	/**
	 * At every zoom a property is in one tile: the one with its cell, and none of the eight around it.
	 *
	 * @return void
	 */
	public function test_property_is_in_one_tile_at_every_zoom(): void {
		// The edge property: its meridian is an edge of a tile from the zoom 10 and of a cell from the zoom 6.
		list( $latitude, $longitude ) = self::PROPERTIES[6];
		$row_share                    = ( 1 - log( tan( deg2rad( $latitude ) ) + 1 / cos( deg2rad( $latitude ) ) ) / M_PI ) / 2;

		for ( $zoom = MapTile::MIN_ZOOM; $zoom <= MapTile::MAX_ZOOM; $zoom++ ) {
			$column = (int) floor( ( $longitude + 180 ) / 360 * 2 ** $zoom );
			$row    = (int) floor( $row_share * 2 ** $zoom );
			$found  = array();

			foreach ( array( -1, 0, 1 ) as $right ) {
				foreach ( array( -1, 0, 1 ) as $down ) {
					$cells = $this->request(
						array(
							'z'         => (string) $zoom,
							'x'         => (string) ( $column + $right ),
							'y'         => (string) ( $row + $down ),
							'price_min' => '400',
							'price_max' => '400',
						)
					)->get_data();

					$found[ "$right, $down" ] = array_sum( array_column( $cells, 'count' ) );
				}
			}

			$this->assertSame( array( '0, 0' => 1 ), array_filter( $found ), "Zoom $zoom." );
		}
	}

	/**
	 * The whole city in one tile: every property with coordinates is counted.
	 *
	 * @return void
	 */
	public function test_lowest_zoom(): void {
		$cells = $this->request(
			array(
				'z' => (string) MapTile::MIN_ZOOM,
				'x' => '37',
				'y' => '21',
			)
		)->get_data();

		$this->assertSame( 8, array_sum( array_column( $cells, 'count' ) ) );
		$this->assertLessThanOrEqual( MapTile::GRID ** 2, count( $cells ) );
	}

	/**
	 * A tile outside the box of the map is empty and costs no query to the index.
	 *
	 * @dataProvider provide_tiles_outside
	 *
	 * @param array<string, string> $tile Tile.
	 * @return void
	 */
	public function test_tile_outside_the_box( array $tile ): void {
		$queries = array();
		$record  = static function ( string $query ) use ( &$queries ): string {
			$queries[] = $query;

			return $query;
		};

		add_filter( 'query', $record );
		$response = $this->request( $tile );
		remove_filter( 'query', $record );

		$this->assertSame( array( 200, array() ), array( $response->get_status(), $response->get_data() ) );
		$this->assertSame( 'public, max-age=60', $response->get_headers()['Cache-Control'] );
		$this->assertStringNotContainsString( ( new IndexTable() )->name(), implode( ' ', $queries ) );
	}

	/**
	 * Provides tiles that have no common point with the box.
	 *
	 * @return array<string, array{array<string, string>}>
	 */
	public static function provide_tiles_outside(): array {
		return array(
			'corner of the world' => array(
				array(
					'z' => '17',
					'x' => '0',
					'y' => '0',
				),
			),
			'east of the box'     => array(
				array(
					'z' => '8',
					'x' => '151',
					'y' => '86',
				),
			),
			'last tile'           => array(
				array(
					'z' => '12',
					'x' => '4095',
					'y' => '4095',
				),
			),
		);
	}

	/**
	 * Numbers that are not a tile, and arguments that the search refuses, are answered with the status 400.
	 *
	 * @dataProvider provide_invalid_arguments
	 *
	 * @param array<string, mixed> $arguments Arguments that replace those of the tile; null removes one.
	 * @param string               $code      Error code.
	 * @return void
	 */
	public function test_invalid_arguments( array $arguments, string $code ): void {
		$response = $this->request( array_filter( $arguments + self::TILE, static fn ( mixed $value ): bool => null !== $value ) );

		$this->assertSame( array( 400, $code ), array( $response->get_status(), $response->get_data()['code'] ) );
	}

	/**
	 * Provides arguments that are refused.
	 *
	 * @return array<string, array{array<string, mixed>, string}>
	 */
	public static function provide_invalid_arguments(): array {
		return array(
			'no zoom'               => array( array( 'z' => null ), 'rest_missing_callback_param' ),
			'no column'             => array( array( 'x' => null ), 'rest_missing_callback_param' ),
			'no row'                => array( array( 'y' => null ), 'rest_missing_callback_param' ),
			'zoom below the map'    => array( array( 'z' => '5' ), 'rest_invalid_param' ),
			'zoom above the map'    => array( array( 'z' => '18' ), 'rest_invalid_param' ),
			'zoom as a word'        => array( array( 'z' => 'city' ), 'rest_invalid_param' ),
			'negative column'       => array( array( 'x' => '-1' ), 'rest_invalid_param' ),
			'fraction'              => array( array( 'y' => '690.5' ), 'rest_invalid_param' ),
			'list'                  => array( array( 'x' => array( '1198' ) ), 'rest_invalid_param' ),
			'column after the last' => array( array( 'x' => '2048' ), 'mbre_invalid_tile' ),
			'row after the last'    => array( array( 'y' => '2048' ), 'mbre_invalid_tile' ),
			'too large for PHP'     => array( array( 'x' => '9223372036854775808' ), 'mbre_invalid_tile' ),
			'open map area'         => array( array( 'polygon' => '50.4,30.5,50.5,30.6' ), 'rest_invalid_param' ),
			'too many rooms'        => array( array( 'rooms' => '5' ), 'rest_invalid_param' ),
		);
	}

	/**
	 * The arguments of a list of properties mean nothing here: the route does not know them.
	 *
	 * @return void
	 */
	public function test_arguments_of_a_list_are_unknown(): void {
		$arguments = rest_get_server()->get_routes()['/mbre/v1/map/cells'][0]['args'];

		$this->assertSame( array(), array_intersect( array( 'sort', 'page', 'per_page' ), array_keys( $arguments ) ) );
		$this->assertSame( array(), array_diff( array( 'z', 'x', 'y', 'type', 'district', 'agency', 'rooms', 'price_min', 'price_max', 'area_min', 'area_max', 'floor_min', 'floor_max', 'text', 'polygon' ), array_keys( $arguments ) ) );
	}

	/**
	 * A cell holds the properties of one language.
	 *
	 * @return void
	 */
	public function test_languages_are_apart(): void {
		global $wpdb;

		$table = new IndexTable();
		// Without Polylang every request is in the language of the site.
		$other = 'uk' === ( new IndexLanguage() )->requested( null ) ? 'en' : 'uk';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A custom table has no WordPress API.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET lang = %s WHERE post_id = %d', $table->name(), $other, $this->post_ids[2] ) );

		$this->assertContains( $this->cell( 50.45705, 30.5875, 2, 300 ), $this->request( self::TILE )->get_data() );

		$tile  = MapTile::from_input( 11, 1198, 690 );
		$cells = null === $tile ? null : ( new PropertySearch( $table, new IndexState() ) )->cells( SearchCriteria::from_input( array() ), $other, $tile, PropertiesController::POLYGON_BOUNDS );

		$this->assertSame( array( $this->cell( 50.4572, 30.59, 1, 100, 2 ) ), $cells );
	}

	/**
	 * A saved property is in the next answer: nothing is kept on the server between two requests.
	 *
	 * @return void
	 */
	public function test_saved_property(): void {
		$sync = new IndexSync( new IndexTable(), new IndexState(), new RowBuilder() );
		$sync->register();

		update_post_meta( $this->post_ids[4], MetaKey::Price->value, 150 );
		update_post_meta( $this->post_ids[2], MetaKey::Latitude->value, 50.4301 );
		update_post_meta( $this->post_ids[2], MetaKey::Longitude->value, 30.6202 );
		$sync->flush();

		$this->assertSame(
			array(
				$this->cell( 50.45705, 30.5875, 2, 300 ),
				$this->cell( 50.43005, 30.6201, 2, 100 ),
				$this->cell( 50.405, 30.673, 1, 700, 8 ),
			),
			$this->request( self::TILE )->get_data()
		);

		wp_trash_post( $this->post_ids[8] );
		$sync->flush();

		$this->assertCount( 2, $this->request( self::TILE )->get_data() );
	}

	/**
	 * An index that is not filled answers with an error, an incomplete one marks its answer.
	 *
	 * @return void
	 */
	public function test_index_state(): void {
		( new IndexState() )->mark_incomplete( 'A failed write.' );

		$incomplete = $this->request( self::TILE );

		$this->assertCount( 3, $incomplete->get_data() );
		$this->assertSame( '1', $incomplete->get_headers()['X-MBRE-Index-Incomplete'] );

		( new IndexState() )->mark_not_filled();

		$response = $this->request( self::TILE );

		$this->assertSame( array( 503, 'mbre_search_unavailable' ), array( $response->get_status(), $response->get_data()['code'] ) );
		$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] );
	}

	/**
	 * Writes the index rows of the properties again.
	 *
	 * @return void
	 */
	private function write_rows(): void {
		$table = new IndexTable();
		$table->write( $table->name(), ( new RowBuilder() )->build_many( array_values( $this->post_ids ) ) );
	}

	/**
	 * Returns a cell as the route answers it.
	 *
	 * @param float    $latitude  Latitude of the dot.
	 * @param float    $longitude Longitude of the dot.
	 * @param int      $count     Number of properties.
	 * @param int      $price     Lowest price.
	 * @param int|null $number    Number of the only property.
	 * @return array<string, int|float>
	 */
	private function cell( float $latitude, float $longitude, int $count, int $price, ?int $number = null ): array {
		$cell = array(
			'lat'   => $latitude,
			'lng'   => $longitude,
			'count' => $count,
			'price' => $price,
		);

		return null === $number ? $cell : $cell + array( 'id' => $this->post_ids[ $number ] );
	}

	/**
	 * Sends a GET request to the route.
	 *
	 * @param array<string, mixed> $arguments Query arguments.
	 * @return WP_REST_Response
	 */
	private function request( array $arguments ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', '/mbre/v1/map/cells' );
		$request->set_query_params( $arguments );

		return rest_do_request( $request );
	}
}
