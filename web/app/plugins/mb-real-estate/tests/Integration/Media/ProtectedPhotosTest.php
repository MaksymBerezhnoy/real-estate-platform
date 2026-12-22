<?php
/**
 * Tests for the photos of password-protected properties.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Media;

use MB\RealEstate\PostTypes\Property;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * The media routes show the photos of a property to whoever may see its content.
 */
final class ProtectedPhotosTest extends WP_UnitTestCase {

	private const PASSWORD = 'open-sesame';

	/**
	 * Property with a password.
	 *
	 * @var int
	 */
	private int $property_id = 0;

	/**
	 * Photo of the property with a password.
	 *
	 * @var int
	 */
	private int $hidden_id = 0;

	/**
	 * Property without a password.
	 *
	 * @var int
	 */
	private int $public_property_id = 0;

	/**
	 * Photo of the property without a password.
	 *
	 * @var int
	 */
	private int $public_id = 0;

	/**
	 * Creates the properties and their photos.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->property_id        = $this->create_property( self::PASSWORD );
		$this->hidden_id          = $this->create_photo( $this->property_id );
		$this->public_property_id = $this->create_property( '' );
		$this->public_id          = $this->create_photo( $this->public_property_id );
	}

	/**
	 * A visitor does not find the photo in the collection, and the totals do not count it.
	 *
	 * @return void
	 */
	public function test_collection_hides_the_photo(): void {
		$unattached = $this->create_photo( 0 );

		$this->assert_found( array( $this->public_id, $unattached ), array() );
		$this->assert_found( array( $unattached ), array( 'parent_exclude' => array( $this->public_property_id ) ) );
		$this->assert_found( array(), array( 'parent' => array( $this->property_id ) ) );
		$this->assert_found( array(), array( 'include' => array( $this->hidden_id ) ) );
		$this->assert_found( array( $this->public_id ), array( 'parent' => array( $this->property_id, $this->public_property_id ) ) );
	}

	/**
	 * The number of protected properties does not change the number of queries.
	 *
	 * @return void
	 */
	public function test_collection_costs_one_query(): void {
		$count = function (): int {
			wp_cache_flush();
			$before = get_num_queries();
			$this->request( '/wp/v2/media' );

			return get_num_queries() - $before;
		};

		$few = $count();

		for ( $i = 0; $i < 5; $i++ ) {
			$this->create_photo( $this->create_property( 'password-' . $i ) );
		}

		$this->assertSame( $few, $count() );
	}

	/**
	 * A visitor cannot read the photo by its ID, but can read a photo of another property.
	 *
	 * @return void
	 */
	public function test_single_route_hides_the_photo(): void {
		$this->assertSame( 401, $this->request( '/wp/v2/media/' . $this->hidden_id )->get_status() );
		$this->assertSame( 401, $this->request( '/wp/v2/media/' . $this->hidden_id, array( 'password' => 'wrong' ) )->get_status() );
		$this->assertSame( 200, $this->request( '/wp/v2/media/' . $this->public_id )->get_status() );
	}

	/**
	 * Whoever has the password, or can edit the property, gets the photo everywhere.
	 *
	 * @dataProvider data_photo_is_shown
	 *
	 * @param string|null           $role   Role of the user, null for a visitor.
	 * @param array<string, string> $params Query parameters.
	 * @return void
	 */
	public function test_photo_is_shown( ?string $role, array $params ): void {
		if ( null !== $role ) {
			$user_id = self::factory()->user->create( array( 'role' => $role ) );
			wp_set_current_user( $user_id );
			wp_update_post(
				array(
					'ID'          => $this->property_id,
					'post_author' => 'author' === $role ? $user_id : 0,
				)
			);
		}

		$this->assertSame( 200, $this->request( '/wp/v2/media/' . $this->hidden_id, $params )->get_status() );
		$this->assert_found(
			array( $this->hidden_id ),
			array(
				...$params,
				'parent' => array( $this->property_id ),
			)
		);
		$this->assert_found( array( $this->hidden_id, $this->public_id ), $params );
	}

	/**
	 * Data provider for the requests that show the photo.
	 *
	 * @return array<string, array{0: string|null, 1: array<string, string>}>
	 */
	public static function data_photo_is_shown(): array {
		return array(
			'visitor with the password' => array( null, array( 'password' => self::PASSWORD ) ),
			'editor'                    => array( 'editor', array() ),
			'author of the property'    => array( 'author', array() ),
		);
	}

	/**
	 * A visitor who entered the password on the site gets the photo without repeating it.
	 *
	 * @return void
	 */
	public function test_password_cookie_shows_the_photo(): void {
		require_once ABSPATH . 'wp-includes/class-phpass.php';

		// Defined at run time by wp_cookie_constants(), so static analysis cannot see the constant.
		$cookie = 'wp-postpass_' . constant( 'COOKIEHASH' );

		$_COOKIE[ $cookie ] = ( new \PasswordHash( 8, true ) )->HashPassword( self::PASSWORD );

		try {
			$this->assertSame( 200, $this->request( '/wp/v2/media/' . $this->hidden_id )->get_status() );
			$this->assert_found( array( $this->hidden_id, $this->public_id ), array() );
		} finally {
			unset( $_COOKIE[ $cookie ] );
		}
	}

	/**
	 * An author does not see the photo of a protected property that somebody else wrote.
	 *
	 * @return void
	 */
	public function test_author_of_another_property_gets_no_photo(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );

		$this->assertSame( 403, $this->request( '/wp/v2/media/' . $this->hidden_id )->get_status() );
		$this->assert_found( array( $this->public_id ), array() );
	}

	/**
	 * The oEmbed response and the embed page have no featured photo until the password is entered.
	 *
	 * @return void
	 */
	public function test_embed_hides_the_featured_photo(): void {
		set_post_thumbnail( $this->property_id, $this->hidden_id );
		set_post_thumbnail( $this->public_property_id, $this->public_id );

		$this->assertArrayNotHasKey( 'thumbnail_url', (array) get_oembed_response_data( $this->property_id, 600 ) );
		$this->assertArrayHasKey( 'thumbnail_url', (array) get_oembed_response_data( $this->public_property_id, 600 ) );
	}

	/**
	 * Checks the photos and the total of a collection request.
	 *
	 * @param int[]                $expected Photo IDs in any order.
	 * @param array<string, mixed> $params   Query parameters.
	 * @return void
	 */
	private function assert_found( array $expected, array $params ): void {
		$response = $this->request( '/wp/v2/media', $params );

		$this->assertSame( 200, $response->get_status() );
		$this->assertEqualSets( $expected, array_column( $response->get_data(), 'id' ) );
		$this->assertSame( count( $expected ), $response->get_headers()['X-WP-Total'] );
	}

	/**
	 * Creates a published property.
	 *
	 * @param string $password Password, empty for none.
	 * @return int
	 */
	private function create_property( string $password ): int {
		return self::factory()->post->create(
			array(
				'post_type'     => Property::POST_TYPE,
				'post_password' => $password,
			)
		);
	}

	/**
	 * Creates an image.
	 *
	 * @param int $property_id Property, 0 for none.
	 * @return int
	 */
	private function create_photo( int $property_id ): int {
		return self::factory()->attachment->create(
			array(
				'file'           => 'photo.jpg',
				'post_parent'    => $property_id,
				'post_mime_type' => 'image/jpeg',
			)
		);
	}

	/**
	 * Sends a GET request.
	 *
	 * @param string               $route  Route.
	 * @param array<string, mixed> $params Query parameters.
	 * @return WP_REST_Response
	 */
	private function request( string $route, array $params = array() ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', $route );
		$request->set_query_params( $params );

		return rest_get_server()->dispatch( $request );
	}
}
