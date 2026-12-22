<?php
/**
 * Tests for the terms of password-protected properties.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Rest;

use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Feature;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * Nobody learns the district, the agency, the type or the features of a property without its password.
 */
final class ProtectedTermsTest extends WP_UnitTestCase {

	private const PASSWORD = 'open-sesame';

	/**
	 * REST field and route of every taxonomy.
	 */
	private const FIELDS = array(
		PropertyType::TAXONOMY => 'property-types',
		Location::TAXONOMY     => 'locations',
		Agency::TAXONOMY       => 'agencies',
		Feature::TAXONOMY      => 'features',
	);

	/**
	 * One term of every taxonomy, by taxonomy.
	 *
	 * @var array<string, int>
	 */
	private array $terms = array();

	/**
	 * Property with a password and all the terms.
	 *
	 * @var int
	 */
	private int $property_id = 0;

	/**
	 * Creates the terms and the property.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		foreach ( array_keys( self::FIELDS ) as $taxonomy ) {
			$this->terms[ $taxonomy ] = self::factory()->term->create(
				array(
					'taxonomy' => $taxonomy,
					'slug'     => 'secret-' . $taxonomy,
				)
			);
		}

		$this->property_id = $this->create_property( self::PASSWORD );
	}

	/**
	 * A visitor gets empty term fields and no term classes from the single route and the collection.
	 *
	 * @return void
	 */
	public function test_visitor_gets_no_terms(): void {
		$item       = $this->get( '/wp/v2/properties/' . $this->property_id )->get_data();
		$collection = $this->get( '/wp/v2/properties', array( 'include' => array( $this->property_id ) ) )->get_data();

		$this->assertSame( $this->property_id, $collection[0]['id'] );

		foreach ( array( $item, $collection[0] ) as $data ) {
			foreach ( self::FIELDS as $field ) {
				$this->assertSame( array(), $data[ $field ], $field );
			}

			$this->assertSame( array(), $data['class_list'] );
			$this->assertSame( 0, $data['featured_media'] );
		}
	}

	/**
	 * A request for one field gets that field empty, and no other field.
	 *
	 * @return void
	 */
	public function test_single_field_is_empty(): void {
		foreach ( array( ...array_values( self::FIELDS ), 'class_list' ) as $field ) {
			$data = $this->get( '/wp/v2/properties/' . $this->property_id, array( '_fields' => $field ) )->get_data();

			// The controller always adds the ID.
			$this->assertSame( array( $field => array() ), array_diff_key( $data, array( 'id' => 0 ) ) );
		}
	}

	/**
	 * The password, the edit context of an editor and a property without a password show the terms.
	 *
	 * @dataProvider data_terms_are_shown
	 *
	 * @param string               $password Password of the property.
	 * @param bool                 $is_editor Whether an editor asks.
	 * @param array<string, mixed> $params   Query parameters.
	 * @return void
	 */
	public function test_terms_are_shown( string $password, bool $is_editor, array $params ): void {
		$property_id = $this->create_property( $password );

		wp_set_current_user( $is_editor ? self::factory()->user->create( array( 'role' => 'editor' ) ) : 0 );

		$data = $this->get( '/wp/v2/properties/' . $property_id, $params )->get_data();

		foreach ( self::FIELDS as $taxonomy => $field ) {
			$this->assertSame( array( $this->terms[ $taxonomy ] ), $data[ $field ] );
			$this->assertContains( $taxonomy . '-secret-' . $taxonomy, $data['class_list'] );
		}
	}

	/**
	 * Data provider for the requests that show the terms.
	 *
	 * @return array<string, array{0: string, 1: bool, 2: array<string, mixed>}>
	 */
	public static function data_terms_are_shown(): array {
		return array(
			'visitor with the password' => array( self::PASSWORD, false, array( 'password' => self::PASSWORD ) ),
			'editor in edit context'    => array( self::PASSWORD, true, array( 'context' => 'edit' ) ),
			'property without password' => array( '', false, array() ),
		);
	}

	/**
	 * The term routes do not name the terms of the property, and count none.
	 *
	 * @return void
	 */
	public function test_term_routes_are_empty_for_the_property(): void {
		foreach ( self::FIELDS as $taxonomy => $route ) {
			$hidden = $this->get( '/wp/v2/' . $route, array( 'post' => $this->property_id ) );
			$this->assertSame( array(), $hidden->get_data() );
			$this->assertSame( 0, $hidden->get_headers()['X-WP-Total'] );

			$head = new WP_REST_Request( 'HEAD', '/wp/v2/' . $route );
			$head->set_query_params( array( 'post' => $this->property_id ) );
			$this->assertSame( 0, rest_get_server()->dispatch( $head )->get_headers()['X-WP-Total'] );

			$opened = $this->get(
				'/wp/v2/' . $route,
				array(
					'post'     => $this->property_id,
					'password' => self::PASSWORD,
				)
			);
			$this->assertSame( array( $this->terms[ $taxonomy ] ), array_column( $opened->get_data(), 'id' ) );

			$public = $this->get( '/wp/v2/' . $route, array( 'post' => $this->create_property( '' ) ) );
			$this->assertSame( array( $this->terms[ $taxonomy ] ), array_column( $public->get_data(), 'id' ) );
		}
	}

	/**
	 * WordPress itself refuses a negative ID in the term routes.
	 *
	 * @return void
	 */
	public function test_term_route_refuses_a_negative_id(): void {
		$request = new WP_REST_Request( 'GET', '/wp/v2/locations' );
		$request->set_query_params( array( 'post' => -$this->property_id ) );

		$this->assertSame( 400, rest_get_server()->dispatch( $request )->get_status() );
	}

	/**
	 * Embedded terms follow the same rule: only the password of the outer request opens them.
	 *
	 * @return void
	 */
	public function test_embedded_terms(): void {
		$route = '/wp/v2/properties/' . $this->property_id;

		$hidden = rest_get_server()->response_to_data( $this->get( $route ), true );
		$this->assertStringNotContainsString( 'secret-', (string) wp_json_encode( $hidden ) );

		$opened = rest_get_server()->response_to_data( $this->get( $route, array( 'password' => self::PASSWORD ) ), true );
		$this->assertCount( 4, array_merge( ...$opened['_embedded']['wp:term'] ) );
	}

	/**
	 * A filter by a term does not find the property, so the filter cannot be used to guess its terms.
	 *
	 * @return void
	 */
	public function test_filter_by_term_skips_the_property(): void {
		$public_id = $this->create_property( '' );
		$filter    = array( 'locations' => array( $this->terms[ Location::TAXONOMY ] ) );

		$found = $this->get( '/wp/v2/properties', $filter );
		$this->assertSame( array( $public_id ), array_column( $found->get_data(), 'id' ) );
		$this->assertSame( 1, $found->get_headers()['X-WP-Total'] );

		$guess = $this->get(
			'/wp/v2/properties',
			array(
				...$filter,
				'include' => array( $this->property_id ),
			)
		);
		$this->assertSame( array(), $guess->get_data() );
		$this->assertSame( 0, $guess->get_headers()['X-WP-Total'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertCount( 2, $this->get( '/wp/v2/properties', $filter )->get_data() );
	}

	/**
	 * A negative ID in "include" is the same property for WordPress, so it must not find it either.
	 *
	 * @return void
	 */
	public function test_negative_id_does_not_reveal_a_term(): void {
		$other = self::factory()->term->create( array( 'taxonomy' => Location::TAXONOMY ) );

		foreach ( self::FIELDS as $taxonomy => $field ) {
			$this->assert_not_found( array( $field => array( $this->terms[ $taxonomy ] ) ) );
		}

		$this->assert_not_found( array( 'locations_exclude' => array( $other ) ) );
	}

	/**
	 * The post classes in the markup have no terms: search results and the embed page print them.
	 *
	 * @return void
	 */
	public function test_post_classes(): void {
		$this->assertStringNotContainsString( 'secret-', implode( ' ', get_post_class( 'wp-block-post', $this->property_id ) ) );
		$this->assertStringContainsString( 'secret-', implode( ' ', get_post_class( 'wp-block-post', $this->create_property( '' ) ) ) );
	}

	/**
	 * Checks that a filter does not find the property by its ID, however the ID is written.
	 *
	 * @param array<string, mixed> $filter Filter by terms.
	 * @return void
	 */
	private function assert_not_found( array $filter ): void {
		foreach ( array( -$this->property_id, "{$this->property_id},-{$this->property_id}", "-{$this->property_id}.0" ) as $include ) {
			$response = $this->get(
				'/wp/v2/properties',
				array(
					...$filter,
					'include' => $include,
				)
			);

			$this->assertSame( array(), $response->get_data() );
			$this->assertSame( 0, $response->get_headers()['X-WP-Total'] );
		}
	}

	/**
	 * Creates a published property with all the terms.
	 *
	 * @param string $password Password, empty for none.
	 * @return int
	 */
	private function create_property( string $password ): int {
		$property_id = self::factory()->post->create(
			array(
				'post_type'     => Property::POST_TYPE,
				'post_password' => $password,
			)
		);

		foreach ( $this->terms as $taxonomy => $term_id ) {
			wp_set_object_terms( $property_id, $term_id, $taxonomy );
		}

		return $property_id;
	}

	/**
	 * Sends a GET request.
	 *
	 * @param string               $route  Route.
	 * @param array<string, mixed> $params Query parameters.
	 * @return WP_REST_Response
	 */
	private function get( string $route, array $params = array() ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', $route );
		$request->set_query_params( $params );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );

		return $response;
	}
}
