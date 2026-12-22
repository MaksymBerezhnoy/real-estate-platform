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
	 * Text of a footnote. WordPress keeps footnotes in a meta key of its own.
	 */
	private const FOOTNOTE = 'Keys at the concierge';

	/**
	 * Registers the meta again: the test library unregisters all meta keys after every test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		( new PropertyMeta() )->register_meta();
		register_block_core_footnotes_post_meta();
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

		$collection = $this->get( '/wp/v2/properties', array( 'include' => array( $property_id ) ) );
		$this->assertSame( $property_id, $collection[0]['id'] );
		$this->assertArrayNotHasKey( MetaKey::Price->value, (array) $collection[0]['meta'] );

		$search = $this->get(
			'/wp/v2/search',
			array(
				'subtype' => Property::POST_TYPE,
				'include' => array( $property_id ),
				'_embed'  => 'self',
			)
		);
		$this->assertSame( $property_id, $search[0]['_embedded']['self'][0]['id'] );
		$this->assertStringNotContainsString( '118000', (string) wp_json_encode( $search ) );
	}

	/**
	 * No meta key is left, because WordPress and other plugins can keep parts of the content there.
	 *
	 * @return void
	 */
	public function test_visitor_without_password_gets_no_footnotes(): void {
		$property_id = $this->create_property( self::PASSWORD );
		$route       = '/wp/v2/properties/' . $property_id;

		$responses = array(
			$this->get( $route ),
			$this->get( $route, array( '_fields' => 'meta' ) ),
			$this->get( $route, array( '_fields' => 'meta.footnotes' ) ),
			$this->get( '/wp/v2/properties', array( 'include' => array( $property_id ) ) )[0],
		);

		foreach ( $responses as $data ) {
			$this->assertSame( '{}', wp_json_encode( $data['meta'] ) );
		}
	}

	/**
	 * An embedded property hides the meta too, when a plugin adds the meta to what WordPress embeds.
	 *
	 * @return void
	 */
	public function test_embedded_property_hides_the_meta(): void {
		$this->reset_rest_api();
		add_filter(
			'rest_' . Property::POST_TYPE . '_item_schema',
			static function ( array $schema ): array {
				$schema['properties']['meta']['context'][] = 'embed';

				return $schema;
			}
		);

		try {
			$protected = $this->embedded( $this->create_property( self::PASSWORD ) );
			$public    = $this->embedded( $this->create_property( '' ) );
		} finally {
			$this->reset_rest_api();
		}

		$this->assertSame( '{}', wp_json_encode( $protected['meta'] ) );
		$this->assertStringContainsString( self::FOOTNOTE, $public['meta']['footnotes'] );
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
		$user_id = null === $role ? 0 : self::factory()->user->create( array( 'role' => $role ) );

		// An author can edit only their own property; the editor reads one written by someone else.
		$property_id = $this->create_property( $password, 'author' === $role ? $user_id : 0 );
		wp_set_current_user( $user_id );

		$item = $this->get( '/wp/v2/properties/' . $property_id, $params );

		$this->assertSame( 118000, $item['meta'][ MetaKey::Price->value ] );
		$this->assertStringContainsString( self::FOOTNOTE, $item['meta']['footnotes'] );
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
			'author of the property'    => array( self::PASSWORD, 'author', array( 'context' => 'edit' ) ),
			'property without password' => array( '', null, array() ),
		);
	}

	/**
	 * The answer to a save has all the meta: the block editor goes on with it.
	 *
	 * @return void
	 */
	public function test_editor_gets_the_meta_after_a_save(): void {
		$property_id = $this->create_property( self::PASSWORD );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$request = new WP_REST_Request( 'POST', '/wp/v2/properties/' . $property_id );
		$request->set_body_params( array( 'title' => 'New title' ) );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 118000, $response->get_data()['meta'][ MetaKey::Price->value ] );
		$this->assertStringContainsString( self::FOOTNOTE, $response->get_data()['meta']['footnotes'] );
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
	 * A visitor who entered the password on the site sees the content and the meta, as core shows the content.
	 *
	 * @return void
	 */
	public function test_visitor_with_password_cookie_gets_meta(): void {
		require_once ABSPATH . 'wp-includes/class-phpass.php';

		$property_id = $this->create_property( self::PASSWORD );

		// Defined at run time by wp_cookie_constants(), so static analysis cannot see the constant.
		$cookie = 'wp-postpass_' . constant( 'COOKIEHASH' );

		$_COOKIE[ $cookie ] = ( new \PasswordHash( 8, true ) )->HashPassword( self::PASSWORD );

		try {
			$item = $this->get( '/wp/v2/properties/' . $property_id );
		} finally {
			unset( $_COOKIE[ $cookie ] );
		}

		$this->assertNotSame( '', $item['content']['rendered'] );
		$this->assertSame( 118000, $item['meta'][ MetaKey::Price->value ] );
	}

	/**
	 * Makes WordPress build the REST server and the schema of properties again.
	 *
	 * @return void
	 */
	private function reset_rest_api(): void {
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- A global of WordPress, which has no function for it.

		// The controller keeps the schema that it built first.
		get_post_type_object( Property::POST_TYPE )->rest_controller = null;
	}

	/**
	 * Returns a property as the search results embed it.
	 *
	 * @param int $property_id Property ID.
	 * @return array<string, mixed>
	 */
	private function embedded( int $property_id ): array {
		$search = $this->get(
			'/wp/v2/search',
			array(
				'subtype' => Property::POST_TYPE,
				'include' => array( $property_id ),
				'_embed'  => 'self',
			)
		);

		return $search[0]['_embedded']['self'][0];
	}

	/**
	 * Creates a published property with a price.
	 *
	 * @param string $password  Password, empty for none.
	 * @param int    $author_id Author of the property.
	 * @return int
	 */
	private function create_property( string $password, int $author_id = 0 ): int {
		$property_id = self::factory()->post->create(
			array(
				'post_type'     => Property::POST_TYPE,
				'post_status'   => 'publish',
				'post_password' => $password,
				'post_author'   => $author_id,
			)
		);
		update_post_meta( $property_id, MetaKey::Price->value, 118000 );

		$footnote = array(
			'content' => self::FOOTNOTE,
			'id'      => 'note',
		);
		update_post_meta( $property_id, 'footnotes', wp_json_encode( array( $footnote ) ) );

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
