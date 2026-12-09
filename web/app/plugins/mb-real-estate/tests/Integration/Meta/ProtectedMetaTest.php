<?php
/**
 * Tests for property meta of password-protected properties in the REST API.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Meta;

use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\Meta\PropertyMeta;
use MB\RealEstate\PostTypes\Property;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * The REST API shows property meta exactly when it shows the content.
 */
final class ProtectedMetaTest extends WP_UnitTestCase {

	private const PASSWORD = 'open-sesame';

	/**
	 * Registers the meta again: the test library unregisters all meta keys after every test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		( new PropertyMeta() )->register_meta();
	}

	/**
	 * A visitor without the password gets neither the content nor the meta, in every response shape.
	 *
	 * @return void
	 */
	public function test_visitor_without_password_gets_no_meta(): void {
		$property_id = $this->create_property( self::PASSWORD );

		$item = $this->get( '/wp/v2/properties/' . $property_id );
		$this->assertTrue( $item['content']['protected'] );
		$this->assertSame( '', $item['content']['rendered'] );
		$this->assertArrayNotHasKey( MetaKey::Price->value, (array) $item['meta'] );
		$this->assertStringStartsWith( '{', (string) wp_json_encode( $item['meta'] ) );

		$fields = $this->get( '/wp/v2/properties/' . $property_id, array( '_fields' => 'meta' ) );
		$this->assertArrayNotHasKey( MetaKey::Price->value, (array) $fields['meta'] );

		$collection = $this->get( '/wp/v2/properties' );
		$this->assertArrayNotHasKey( MetaKey::Price->value, (array) $collection[0]['meta'] );

		$search = $this->get(
			'/wp/v2/search',
			array(
				'subtype' => Property::POST_TYPE,
				'_embed'  => 'self',
			)
		);
		$this->assertSame( $property_id, $search[0]['_embedded']['self'][0]['id'] );
		$this->assertStringNotContainsString( '118000', (string) wp_json_encode( $search ) );
	}

	/**
	 * The right password, the edit context of an editor and a property without a password show the meta.
	 *
	 * @dataProvider data_meta_is_shown
	 *
	 * @param string               $password Password of the property.
	 * @param string|null          $role     Role of the current user, null for a visitor.
	 * @param array<string, mixed> $params   Query parameters.
	 * @return void
	 */
	public function test_meta_is_shown( string $password, ?string $role, array $params ): void {
		$property_id = $this->create_property( $password );

		if ( null !== $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		}

		$item = $this->get( '/wp/v2/properties/' . $property_id, $params );

		$this->assertSame( 118000, $item['meta'][ MetaKey::Price->value ] );
	}

	/**
	 * Data provider for the requests that show the meta.
	 *
	 * @return array<string, array{0: string, 1: string|null, 2: array<string, mixed>}>
	 */
	public static function data_meta_is_shown(): array {
		return array(
			'visitor with the password' => array( self::PASSWORD, null, array( 'password' => self::PASSWORD ) ),
			'editor in edit context'    => array( self::PASSWORD, 'editor', array( 'context' => 'edit' ) ),
			'property without password' => array( '', null, array() ),
		);
	}

	/**
	 * An editor reading the public view without the password sees what a visitor sees, as core does.
	 *
	 * @return void
	 */
	public function test_editor_in_view_context_gets_no_meta(): void {
		$property_id = $this->create_property( self::PASSWORD );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$item = $this->get( '/wp/v2/properties/' . $property_id );

		$this->assertArrayNotHasKey( MetaKey::Price->value, (array) $item['meta'] );
	}

	/**
	 * Creates a published property with a price.
	 *
	 * @param string $password Password, empty for none.
	 * @return int
	 */
	private function create_property( string $password ): int {
		$property_id = self::factory()->post->create(
			array(
				'post_type'     => Property::POST_TYPE,
				'post_status'   => 'publish',
				'post_password' => $password,
			)
		);
		update_post_meta( $property_id, MetaKey::Price->value, 118000 );

		return $property_id;
	}

	/**
	 * Sends a GET request and returns the response data with embedded resources.
	 *
	 * @param string               $route  Route.
	 * @param array<string, mixed> $params Query parameters.
	 * @return array<mixed>
	 */
	private function get( string $route, array $params = array() ): array {
		$request = new WP_REST_Request( 'GET', $route );
		$request->set_query_params( $params );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );

		return (array) rest_get_server()->response_to_data( $response, ! empty( $params['_embed'] ) );
	}
}
