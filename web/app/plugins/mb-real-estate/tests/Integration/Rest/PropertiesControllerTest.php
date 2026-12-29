<?php
/**
 * Tests for the property search endpoint.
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
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * Property search endpoint tests. Text search has its own tests: FULLTEXT does not see the rows of an open transaction.
 */
final class PropertiesControllerTest extends WP_UnitTestCase {

	/**
	 * Properties: the first is the cheapest and the smallest one.
	 *
	 * @var array<int, int>
	 */
	private array $post_ids = array();

	/**
	 * Terms of the first property by argument.
	 *
	 * @var array<string, int>
	 */
	private array $terms = array();

	/**
	 * Creates three properties with their index rows. Everything is rolled back after the test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		foreach ( array( 1, 2, 3 ) as $number ) {
			$this->post_ids[] = self::factory()->post->create(
				array(
					'post_type'  => Property::POST_TYPE,
					'post_title' => "<em>Home</em> & \"garden\" $number",
					'post_date'  => "2026-01-0$number 00:00:00",
					'meta_input' => array(
						MetaKey::Price->value    => 1000 * $number,
						MetaKey::Area->value     => 10.5 * $number,
						MetaKey::Rooms->value    => $number,
						MetaKey::Floor->value    => $number,
						MetaKey::Latitude->value => 50.45,
						MetaKey::Address->value  => "Садова, $number",
					),
				)
			);
		}

		$city        = self::factory()->term->create( array( 'taxonomy' => Location::TAXONOMY ) );
		$this->terms = array(
			'type'     => self::factory()->term->create( array( 'taxonomy' => PropertyType::TAXONOMY ) ),
			'agency'   => self::factory()->term->create( array( 'taxonomy' => Agency::TAXONOMY ) ),
			'district' => self::factory()->term->create(
				array(
					'taxonomy' => Location::TAXONOMY,
					'parent'   => $city,
				)
			),
		);

		foreach ( $this->terms as $term_id ) {
			wp_set_object_terms( $this->post_ids[0], $term_id, get_term( $term_id )->taxonomy );
		}

		$table = new IndexTable();
		$table->write( $table->name(), ( new RowBuilder() )->build_many( $this->post_ids ) );
		( new IndexState() )->mark_complete( microtime( true ) );
	}

	/**
	 * A visitor gets the documented fields with their types.
	 *
	 * @return void
	 */
	public function test_item_fields(): void {
		$response = $this->request( array( 'rooms' => 1 ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				array(
					'id'             => $this->post_ids[0],
					'link'           => get_permalink( $this->post_ids[0] ),
					'title'          => 'Home & “garden” 1',
					'date_gmt'       => '2026-01-01T00:00:00',
					'price'          => 1000,
					'previous_price' => 0,
					'area'           => 10.5,
					'rooms'          => 1,
					'floor'          => 1,
					'floors_total'   => 0,
					'latitude'       => 50.45,
					'longitude'      => 0.0,
					'address'        => 'Садова, 1',
				),
			),
			$response->get_data()
		);
	}

	/**
	 * An OPTIONS request describes the arguments and the fields.
	 *
	 * @return void
	 */
	public function test_schema(): void {
		$items = $this->request( array() )->get_data();
		$help  = rest_handle_options_request( null, rest_get_server(), new WP_REST_Request( 'OPTIONS', '/mbre/v1/properties' ) )->get_data();

		$this->assertSame( array( 'type', 'district', 'agency', 'rooms', 'price_min', 'price_max', 'area_min', 'area_max', 'floor_min', 'floor_max', 'text', 'polygon', 'sort', 'page', 'per_page' ), array_keys( $help['endpoints'][0]['args'] ) );

		// Without Polylang the site has one language, and a language in the address changes nothing.
		$this->assertCount( 3, $this->found( array( 'lang' => 'xx' ) ) );

		$schema = $help['schema'];
		// The card is in the schema and only in an answer that names it, see PropertiesCardFieldTest.
		$this->assertSame( array_merge( array_keys( $items[0] ), array( PropertiesController::CARD_FIELD ) ), array_keys( $schema['properties'] ) );
		$this->assertTrue( rest_validate_value_from_schema( $items[0], $schema ) );
	}

	/**
	 * Every argument reaches the search.
	 *
	 * @return void
	 */
	public function test_arguments(): void {
		list( $first, $second, $third ) = $this->post_ids;

		foreach ( $this->terms as $argument => $term_id ) {
			$this->assertSame( array( $first ), $this->found( array( $argument => (string) $term_id ) ), $argument );
		}

		$this->assertSame( array( $third, $second, $first ), $this->found( array() ) );
		$this->assertSame( array( $first, $second, $third ), $this->found( array( 'sort' => 'price-asc' ) ) );
		$this->assertSame( array( $second ), $this->found( array( 'rooms' => '2' ) ) );
		$this->assertSame( array( $third ), $this->found( array( 'price_min' => '3000' ) ) );
		$this->assertSame( array( $first ), $this->found( array( 'price_max' => '1000' ) ) );
		$this->assertSame( array( $third ), $this->found( array( 'area_min' => '31.5' ) ) );
		$this->assertSame( array( $first ), $this->found( array( 'area_max' => '10.5' ) ) );
		$this->assertSame( array( $third ), $this->found( array( 'floor_min' => '3' ) ) );
		$this->assertSame( array( $first ), $this->found( array( 'floor_max' => '1' ) ) );
		$this->assertSame( array( $second ), $this->found( array( 'text' => '2' ) ) );
	}

	/**
	 * A house has no floor: a floor limit leaves it out.
	 *
	 * @return void
	 */
	public function test_floor_limit_leaves_out_a_house(): void {
		$house = self::factory()->post->create(
			array(
				'post_type'  => Property::POST_TYPE,
				'meta_input' => array( MetaKey::Floor->value => 0 ),
			)
		);
		$table = new IndexTable();
		$table->write( $table->name(), ( new RowBuilder() )->build_many( array( $house ) ) );

		$this->assertContains( $house, $this->found( array() ) );
		$this->assertSame( array( $this->post_ids[2], $this->post_ids[1], $this->post_ids[0] ), $this->found( array( 'floor_max' => '3' ) ) );
	}

	/**
	 * A wrong argument is an error, not an ignored filter.
	 *
	 * @dataProvider provide_wrong_arguments
	 *
	 * @param string $name  Argument.
	 * @param mixed  $value Value.
	 * @return void
	 */
	public function test_wrong_argument( string $name, mixed $value ): void {
		$response = $this->request( array( $name => $value ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( array( $name ), array_keys( $response->get_data()['data']['params'] ) );
	}

	/**
	 * Provides wrong arguments.
	 *
	 * @return array<int, array{string, mixed}>
	 */
	public static function provide_wrong_arguments(): array {
		return array(
			array( 'type', 'apartment' ),
			array( 'district', '-1' ),
			array( 'agency', array( '1' ) ),
			array( 'rooms', '5' ),
			array( 'price_min', '1.5' ),
			array( 'price_max', '99999999999' ),
			array( 'area_min', 'x' ),
			array( 'area_max', '-1' ),
			array( 'floor_min', '-1' ),
			array( 'floor_max', '201' ),
			array( 'text', str_repeat( 'ж', 201 ) ),
			array( 'sort', 'random' ),
			array( 'page', '0' ),
			array( 'per_page', '101' ),
		);
	}

	/**
	 * The headers describe the pages; the links keep the other arguments.
	 *
	 * @return void
	 */
	public function test_pagination(): void {
		$arguments = array(
			'per_page'  => '1',
			'price_min' => '1000',
			'page'      => '2',
		);
		$response  = $this->request( $arguments );
		$headers   = $response->get_headers();

		$this->assertSame( array( $this->post_ids[1] ), array_column( $response->get_data(), 'id' ) );
		$this->assertSame( array( '3', '3' ), array( $headers['X-WP-Total'], $headers['X-WP-TotalPages'] ) );
		$this->assertArrayNotHasKey( PropertiesController::INCOMPLETE_HEADER, $headers );

		$url = rest_url( 'mbre/v1/properties' );
		$this->assertStringContainsString( '<' . add_query_arg( array_merge( $arguments, array( 'page' => 1 ) ), $url ) . '>; rel="prev"', $headers['Link'] );
		$this->assertStringContainsString( '<' . add_query_arg( array_merge( $arguments, array( 'page' => 3 ) ), $url ) . '>; rel="next"', $headers['Link'] );

		$last = $this->request( array_merge( $arguments, array( 'page' => '3' ) ) )->get_headers()['Link'];
		$this->assertStringContainsString( 'rel="prev"', $last );
		$this->assertStringNotContainsString( 'rel="next"', $last );
	}

	/**
	 * The page links encode the arguments: a raw "&" would cut the text.
	 *
	 * @return void
	 */
	public function test_links_are_encoded(): void {
		$headers = $this->request(
			array(
				'per_page' => '1',
				'text'     => '& #',
			)
		)->get_headers();

		$this->assertStringContainsString( 'text=%26+%23&', $headers['Link'] );
	}

	/**
	 * A page after the last one is an error, as in the core endpoints; an empty result is not.
	 *
	 * @return void
	 */
	public function test_page_out_of_range(): void {
		$response = $this->request( array( 'page' => '2' ) );
		$this->assertSame( array( 400, 'mbre_invalid_page_number' ), array( $response->get_status(), $response->get_data()['code'] ) );

		$empty = $this->request( array( 'price_min' => '9000' ) );
		$this->assertSame( array( 200, array(), '0' ), array( $empty->get_status(), $empty->get_data(), $empty->get_headers()['X-WP-Total'] ) );
		$this->assertArrayNotHasKey( 'Link', $empty->get_headers() );
	}

	/**
	 * Only the requested fields are returned.
	 *
	 * @return void
	 */
	public function test_fields_argument(): void {
		$computed = 0;
		$count    = static function ( mixed $value ) use ( &$computed ): mixed {
			++$computed;
			return $value;
		};

		// The link and the title are not built when they are not asked for.
		add_filter( 'post_type_link', $count );
		add_filter( 'the_title', $count );

		$response = $this->request(
			array(
				'_fields' => 'id,price',
				'rooms'   => '1',
			)
		);

		$this->assertSame(
			array(
				array(
					'id'    => $this->post_ids[0],
					'price' => 1000,
				),
			),
			$response->get_data()
		);
		$this->assertSame( 0, $computed );
	}

	/**
	 * A property behind a password is neither returned nor counted.
	 *
	 * @return void
	 */
	public function test_protected_property(): void {
		$protected = self::factory()->post->create(
			array(
				'post_type'     => Property::POST_TYPE,
				'post_password' => 'secret',
			)
		);
		$table     = new IndexTable();
		$table->write( $table->name(), ( new RowBuilder() )->build_many( array( ...$this->post_ids, $protected ) ) );

		$response = $this->request( array() );
		$this->assertNotContains( $protected, array_column( $response->get_data(), 'id' ) );
		$this->assertSame( '3', $response->get_headers()['X-WP-Total'] );
	}

	/**
	 * Rows that the hooks did not update are left out of the items, but still counted.
	 *
	 * @return void
	 */
	public function test_outdated_rows(): void {
		global $wpdb;

		$wpdb->update( $wpdb->posts, array( 'post_password' => 'secret' ), array( 'ID' => $this->post_ids[0] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Bypasses the synchronization.
		$wpdb->update( $wpdb->posts, array( 'post_status' => 'draft' ), array( 'ID' => $this->post_ids[1] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Bypasses the synchronization.
		array_map( 'clean_post_cache', $this->post_ids );

		$response = $this->request( array() );
		$this->assertSame( array( $this->post_ids[2] ), array_column( $response->get_data(), 'id' ) );
		$this->assertSame( '3', $response->get_headers()['X-WP-Total'] );
	}

	/**
	 * Rows of a deleted property and of a post that is no longer a property are left out too. The rest is still a list.
	 *
	 * @return void
	 */
	public function test_rows_without_a_property(): void {
		global $wpdb;

		// The two newest ones come first.
		$wpdb->delete( $wpdb->posts, array( 'ID' => $this->post_ids[2] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Bypasses the synchronization.
		$wpdb->update( $wpdb->posts, array( 'post_type' => 'post' ), array( 'ID' => $this->post_ids[1] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Bypasses the synchronization.
		array_map( 'clean_post_cache', $this->post_ids );

		$response = $this->request( array() );
		$items    = $response->get_data();

		$this->assertSame( array( 0 ), array_keys( $items ) );
		$this->assertSame( $this->post_ids[0], $items[0]['id'] );
		$this->assertSame( '3', $response->get_headers()['X-WP-Total'] );
	}

	/**
	 * The number of queries does not depend on the number of properties.
	 *
	 * @return void
	 */
	public function test_no_query_per_property(): void {
		$count = function ( string $per_page ): int {
			wp_cache_flush();
			get_option( 'permalink_structure' );
			( new IndexState() )->problem();
			$before = get_num_queries();
			// The cheapest property, the only one with terms, is on the page in both cases.
			$this->request(
				array(
					'per_page' => $per_page,
					'sort'     => 'price-asc',
				)
			);

			return get_num_queries() - $before;
		};

		$this->assertSame( $count( '1' ), $count( '3' ) );
	}

	/**
	 * An index that is being filled gives an error; one with a failed write gives results and a header.
	 *
	 * @return void
	 */
	public function test_index_problems(): void {
		( new IndexState() )->mark_incomplete( 'A failed write.' );
		$this->assertSame( '1', $this->request( array() )->get_headers()[ PropertiesController::INCOMPLETE_HEADER ] );

		( new IndexState() )->mark_not_filled();
		$this->assert_unavailable( $this->request( array() ) );
	}

	/**
	 * A failed query gives an error, not an empty list.
	 *
	 * @return void
	 */
	public function test_failed_query(): void {
		$log = ini_set( 'error_log', '/dev/null' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- The expected error is not for the console.

		add_filter( 'query', static fn ( string $query ): string => str_replace( 'mbre_property_index', 'mbre_missing', $query ) );
		$response = $this->request( array() );
		ini_set( 'error_log', (string) $log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restored.

		$this->assert_unavailable( $response );
	}

	/**
	 * Only a found page for a visitor may be kept by a browser or a shared cache.
	 *
	 * @return void
	 */
	public function test_cache_control(): void {
		$cache_control = static fn ( WP_REST_Response $response ): ?string => $response->get_headers()['Cache-Control'] ?? null;

		$this->assertSame( 'public, max-age=60', $cache_control( $this->request( array() ) ) );

		$empty = $this->request( array( 'price_min' => '9000000' ) );
		$this->assertSame( array( 200, array(), 'public, max-age=60' ), array( $empty->get_status(), $empty->get_data(), $cache_control( $empty ) ) );

		foreach ( array( array( 'rooms' => '5' ), array( 'page' => '9' ) ) as $arguments ) {
			$error = $this->request( $arguments );
			$this->assertSame( array( 400, null ), array( $error->get_status(), $cache_control( $error ) ) );
		}

		wp_set_current_user( self::factory()->user->create() );
		$this->assertNull( $cache_control( $this->request( array() ) ) );

		wp_set_current_user( 0 );
		add_filter( 'mbre_search_cache_max_age', static fn (): int => 300 );
		$this->assertSame( 'public, max-age=300', $cache_control( $this->request( array() ) ) );

		add_filter( 'mbre_search_cache_max_age', '__return_zero', 20 );
		$this->assertNull( $cache_control( $this->request( array() ) ) );
	}

	/**
	 * A GET with a JSON body is refused: a cache keyed by the URL would keep the answer to the body.
	 *
	 * @return void
	 */
	public function test_json_body(): void {
		$request = new WP_REST_Request( 'GET', '/mbre/v1/properties' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( '{"price_min":9000000}' );
		$response = rest_do_request( $request );

		$this->assertSame( array( 400, 'mbre_body_not_allowed' ), array( $response->get_status(), $response->get_data()['code'] ) );
		$this->assertArrayNotHasKey( 'Cache-Control', $response->get_headers() );
	}

	/**
	 * A changed method may drop the body, so its answer is not stored; a real HEAD is cached like GET.
	 *
	 * @return void
	 */
	public function test_method_override(): void {
		$cache_control = static function ( string $method, array $headers, array $arguments ): ?string {
			$request = new WP_REST_Request( $method, '/mbre/v1/properties' );
			$request->set_headers( $headers );
			$request->set_query_params( $arguments );
			$response = rest_do_request( $request );

			return 200 === $response->get_status() ? ( $response->get_headers()['Cache-Control'] ?? null ) : 'status ' . $response->get_status();
		};

		$this->assertSame( 'no-store', $cache_control( 'HEAD', array( 'X-HTTP-Method-Override' => 'HEAD' ), array() ) );
		$this->assertSame( 'no-store', $cache_control( 'GET', array( 'X-HTTP-Method-Override' => 'GET' ), array() ) );
		$this->assertSame( 'no-store', $cache_control( 'GET', array(), array( '_method' => 'GET' ) ) );
		$this->assertSame( 'public, max-age=60', $cache_control( 'HEAD', array(), array() ) );
	}

	/**
	 * Asserts that the response asks to come back later.
	 *
	 * @param WP_REST_Response $response Response.
	 * @return void
	 */
	private function assert_unavailable( WP_REST_Response $response ): void {
		$this->assertSame( array( 503, 'mbre_search_unavailable' ), array( $response->get_status(), $response->get_data()['code'] ) );
		$this->assertSame( '60', $response->get_headers()['Retry-After'] );
		$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] );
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
	 * Returns the IDs found.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @return array<int, int>
	 */
	private function found( array $arguments ): array {
		return array_column( $this->request( $arguments )->get_data(), 'id' );
	}
}
