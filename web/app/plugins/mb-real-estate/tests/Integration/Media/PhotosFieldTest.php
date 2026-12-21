<?php
/**
 * Tests for the photos REST field.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Media;

use MB\RealEstate\Media\PhotosField;
use MB\RealEstate\Media\PropertyPhotos;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Tests\Integration\Generator\TemporaryUploads;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * Photos field tests through the property endpoint.
 */
final class PhotosFieldTest extends WP_UnitTestCase {

	use TemporaryUploads;

	/**
	 * Author of the property.
	 *
	 * @var int
	 */
	private int $author;

	/**
	 * Property.
	 *
	 * @var int
	 */
	private int $post_id;

	/**
	 * Photos of the property in gallery order.
	 *
	 * @var list<int>
	 */
	private array $photos;

	/**
	 * Creates a property of an author with three photos, the first one featured.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->author  = self::factory()->user->create( array( 'role' => 'author' ) );
		$this->post_id = self::factory()->post->create(
			array(
				'post_type'   => Property::POST_TYPE,
				'post_author' => $this->author,
			)
		);
		$this->photos  = array(
			$this->create_image( $this->post_id, 0 ),
			$this->create_image( $this->post_id, 1 ),
			$this->create_image( $this->post_id, 2 ),
		);
		set_post_thumbnail( $this->post_id, $this->photos[0] );
		wp_set_current_user( $this->author );
	}

	/**
	 * The edit context has the photos in gallery order.
	 *
	 * @return void
	 */
	public function test_edit_context_has_the_gallery(): void {
		update_post_meta( $this->post_id, '_thumbnail_id', $this->photos[2] );

		$data = $this->request( 'GET', array( 'context' => 'edit' ) )->get_data();

		$this->assertSame( array( $this->photos[2], $this->photos[0], $this->photos[1] ), $data[ PhotosField::NAME ] );
		$this->assertSame( PropertyPhotos::find( $this->post_id ), $data[ PhotosField::NAME ] );
	}

	/**
	 * The field is read when _fields asks only for it, for one property and for a list.
	 *
	 * @return void
	 */
	public function test_fields_parameter(): void {
		$request = new WP_REST_Request( 'GET', "/wp/v2/properties/{$this->post_id}" );
		$request->set_query_params(
			array(
				'context' => 'edit',
				'_fields' => PhotosField::NAME,
			)
		);

		$this->assertSame( array( PhotosField::NAME => $this->photos ), $this->served_data( $request ) );

		$other   = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		$photo   = $this->create_image( $other, 0 );
		$request = new WP_REST_Request( 'GET', '/wp/v2/properties' );
		$request->set_query_params(
			array(
				'context' => 'edit',
				'_fields' => PhotosField::NAME,
				'include' => array( $this->post_id, $other ),
				'orderby' => 'include',
			)
		);

		$this->assertSame(
			array( array( PhotosField::NAME => $this->photos ), array( PhotosField::NAME => array( $photo ) ) ),
			$this->served_data( $request )
		);
	}

	/**
	 * Readers never see the field, also on a property behind a password.
	 *
	 * @return void
	 */
	public function test_field_is_only_for_editors(): void {
		$this->assertArrayNotHasKey( PhotosField::NAME, $this->request( 'GET' )->get_data() );

		wp_update_post(
			array(
				'ID'            => $this->post_id,
				'post_password' => 'secret',
			)
		);
		wp_set_current_user( 0 );

		$response = $this->request( 'GET' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertArrayNotHasKey( PhotosField::NAME, $response->get_data() );
		$this->assertSame( 401, $this->request( 'GET', array( 'context' => 'edit' ) )->get_status() );
	}

	/**
	 * A new order is saved as menu_order, and the new first photo becomes the featured image.
	 *
	 * @return void
	 */
	public function test_reorder(): void {
		list( $first, $second, $third ) = $this->photos;

		$data = $this->request( 'PUT', array( PhotosField::NAME => array( $third, $first, $second ) ) )->get_data();

		$this->assertSame( array( $third, $first, $second ), $data[ PhotosField::NAME ] );
		$this->assertSame( $third, $data['featured_media'] );
		$this->assertSame( array( $third, $first, $second ), PropertyPhotos::find( $this->post_id ) );
		$this->assertSame( array( 0, 1, 2 ), array_map( static fn ( int $id ): int => get_post( $id )->menu_order, array( $third, $first, $second ) ) );
	}

	/**
	 * A removed photo is detached, and the attachment keeps its file.
	 *
	 * @return void
	 */
	public function test_remove_detaches(): void {
		$this->use_temporary_uploads();
		$photo = self::factory()->attachment->create_upload_object( dirname( __DIR__, 2 ) . '/fixtures/photos/kitchen.jpg', $this->post_id );

		$this->request( 'PUT', array( PhotosField::NAME => array( $this->photos[1] ) ) );

		$this->assertSame( array( $this->photos[1] ), PropertyPhotos::find( $this->post_id ) );
		$this->assertSame( 0, get_post( $photo )->post_parent );
		$this->assertSame( 0, get_post( $this->photos[0] )->post_parent );
		$this->assertFileExists( get_attached_file( $photo ) );

		wp_delete_attachment( $photo, true );
		$this->delete_temporary_uploads();
	}

	/**
	 * The author of the property orders and removes its photos, also those that other users uploaded.
	 *
	 * Another user's unattached image may stay the main photo, but it is not attached, so deleting the property keeps it.
	 *
	 * @return void
	 */
	public function test_author_manages_photos_of_other_uploaders(): void {
		$admin     = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$uploaded  = $this->create_image( $this->post_id, 3, 'photo.jpg', 'image/jpeg', $admin );
		$generated = $this->create_image( $this->post_id, 4, 'photo.jpg', 'image/jpeg', 0 );
		$library   = $this->create_image( 0, 0, 'photo.jpg', 'image/jpeg', $admin );

		$this->assertFalse( current_user_can( 'edit_post', $uploaded ) );
		$this->assertFalse( current_user_can( 'edit_post', $generated ) );
		$this->assertFalse( current_user_can( 'edit_post', $library ) );

		// WordPress does not check the right to use the image sent as featured_media.
		$this->assertSame( 200, $this->request( 'PUT', array( 'featured_media' => $library ) )->get_status() );

		$response = $this->request( 'PUT', array( PhotosField::NAME => array( $library, $generated, $uploaded ) ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( $library, $generated, $uploaded ), PropertyPhotos::find( $this->post_id ) );
		$this->assertSame( 0, wp_get_post_parent_id( $library ) );
		$this->assertSame( array( 0, 0, 0 ), array_map( 'wp_get_post_parent_id', $this->photos ) );

		$response = $this->request( 'PUT', array( PhotosField::NAME => array( $library, $generated ) ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( $library, $generated ), PropertyPhotos::find( $this->post_id ) );
		$this->assertSame( 0, wp_get_post_parent_id( $uploaded ) );

		// Once out of the gallery, an image of another user cannot be added back, and the unattached one stays first.
		$before = $this->snapshot( array( $library, $generated, $uploaded ) );

		foreach ( array( array( $library, $generated, $uploaded ), array( $generated, $library ) ) as $ids ) {
			$this->assertSame( 400, $this->request( 'PUT', array( PhotosField::NAME => $ids ) )->get_status() );
			$this->assertSame( $before, $this->snapshot( array( $library, $generated, $uploaded ) ) );
		}

		$request = new WP_REST_Request( 'DELETE', "/wp/v2/properties/{$this->post_id}" );
		$request->set_query_params( array( 'force' => true ) );

		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$this->assertNull( get_post( $generated ) );
		$this->assertInstanceOf( \WP_Post::class, get_post( $library ) );
		$this->assertInstanceOf( \WP_Post::class, get_post( $uploaded ) );
	}

	/**
	 * The schema limits the list.
	 *
	 * @return void
	 */
	public function test_schema_limits(): void {
		$before = $this->snapshot( array() );

		foreach ( array(
			'too many'  => range( 1, PhotosField::MAX_PHOTOS + 1 ),
			'duplicate' => array( $this->photos[1], $this->photos[1] ),
			'zero'      => array( 0 ),
		) as $case => $ids ) {
			$response = $this->request( 'PUT', array( PhotosField::NAME => $ids ) );

			$this->assertSame( 400, $response->get_status(), $case );
			$this->assertSame( 'rest_invalid_param', $response->get_data()['code'], $case );
		}

		$this->assertSame( $before, $this->snapshot( array() ) );
	}

	/**
	 * An image of the media library that belongs to no post is attached.
	 *
	 * @return void
	 */
	public function test_add_unattached_image(): void {
		$library = $this->create_image( 0, 0 );

		$this->request( 'PUT', array( PhotosField::NAME => array( ...$this->photos, $library ) ) );

		$this->assertSame( $this->post_id, get_post( $library )->post_parent );
		$this->assertSame( 3, get_post( $library )->menu_order );
		$this->assertSame( array( ...$this->photos, $library ), PropertyPhotos::find( $this->post_id ) );
	}

	/**
	 * An invalid photo is rejected before anything is saved, without telling what the user cannot edit.
	 *
	 * @return void
	 */
	public function test_invalid_photos_change_nothing(): void {
		$other_post = self::factory()->post->create( array( 'post_author' => $this->author ) );
		$admin      = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$invalid    = array(
			'attached elsewhere'   => $this->create_image( $other_post, 0 ),
			'not an image'         => $this->create_image( 0, 0, 'plan.pdf', 'application/pdf' ),
			'missing'              => 999_999,
			'not editable'         => $this->create_image( 0, 0, 'photo.jpg', 'image/jpeg', $admin ),
			'not editable, broken' => $this->create_image( 0, 0, 'plan.pdf', 'application/pdf', $admin ),
		);
		$before     = $this->snapshot( $invalid );
		$messages   = array();

		foreach ( $invalid as $case => $id ) {
			$response = $this->request(
				'PUT',
				array(
					'title'           => 'Changed',
					PhotosField::NAME => array( $this->photos[2], $id, $this->photos[0] ),
				)
			);

			$this->assertSame( 400, $response->get_status(), $case );
			$this->assertSame( 'mbre_invalid_photos', $response->get_data()['code'], $case );
			$this->assertSame( $before, $this->snapshot( $invalid ), $case );
			$this->assertNotSame( 'Changed', get_the_title( $this->post_id ), $case );

			$messages[ $case ] = str_replace( (string) $id, '%d', $response->get_data()['message'] );
		}

		$this->assertSame( $messages['missing'], $messages['not editable'] );
		$this->assertSame( $messages['missing'], $messages['not editable, broken'] );
		$this->assertNotSame( $messages['missing'], $messages['not an image'] );
	}

	/**
	 * An empty list detaches every photo and removes the featured image.
	 *
	 * @return void
	 */
	public function test_empty_list(): void {
		$data = $this->request( 'PUT', array( PhotosField::NAME => array() ) )->get_data();

		$this->assertSame( array(), $data[ PhotosField::NAME ] );
		$this->assertSame( 0, $data['featured_media'] );
		$this->assertSame( 0, (int) get_post_thumbnail_id( $this->post_id ) );
		$this->assertSame( array( 0, 0, 0 ), array_map( 'wp_get_post_parent_id', $this->photos ) );
	}

	/**
	 * A user who cannot edit the property cannot write its photos.
	 *
	 * @return void
	 */
	public function test_other_users_cannot_write(): void {
		$before = $this->snapshot( array() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertSame( 403, $this->request( 'PUT', array( PhotosField::NAME => array() ) )->get_status() );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->request( 'PUT', array( PhotosField::NAME => array() ) )->get_status() );

		$this->assertSame( $before, $this->snapshot( array() ) );
	}

	/**
	 * The field wins over featured_media sent in the same request.
	 *
	 * @return void
	 */
	public function test_field_wins_over_featured_media(): void {
		$data = $this->request(
			'PUT',
			array(
				'featured_media'  => $this->photos[1],
				PhotosField::NAME => array( $this->photos[2], $this->photos[0] ),
			)
		)->get_data();

		$this->assertSame( $this->photos[2], $data['featured_media'] );
		$this->assertSame( array( $this->photos[2], $this->photos[0] ), PropertyPhotos::find( $this->post_id ) );
		$this->assertSame( 0, wp_get_post_parent_id( $this->photos[1] ) );
	}

	/**
	 * The list is checked against the featured image the request ends with, before the post is saved.
	 *
	 * A stored featured image that cannot be attached gives no rights once the request replaces it.
	 *
	 * @return void
	 */
	public function test_featured_media_is_checked_before_saving(): void {
		$admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$stored = array(
			'of another post' => $this->create_image( self::factory()->post->create( array( 'post_author' => $this->author ) ), 0 ),
			'of another user' => $this->create_image( 0, 0, 'photo.jpg', 'image/jpeg', $admin ),
		);

		foreach ( $stored as $case => $image ) {
			update_post_meta( $this->post_id, '_thumbnail_id', $image );

			$this->assertSame( 200, $this->request( 'PUT', array( PhotosField::NAME => array( $image, $this->photos[0] ) ) )->get_status(), $case );

			$before = $this->snapshot( $stored );

			foreach ( array(
				'another featured image' => array(
					'featured_media'  => $this->photos[0],
					PhotosField::NAME => array( $image, $this->photos[0] ),
				),
				'no featured image'      => array(
					'featured_media'  => 0,
					PhotosField::NAME => array( $image ),
				),
			) as $variant => $params ) {
				$response = $this->request( 'PUT', array( 'title' => 'Changed' ) + $params );

				$this->assertSame( 400, $response->get_status(), "$case, $variant" );
				$this->assertNotSame( 'Changed', get_the_title( $this->post_id ), "$case, $variant" );
				$this->assertSame( $before, $this->snapshot( $stored ), "$case, $variant" );
			}
		}
	}

	/**
	 * An image of another user sent as featured_media may be the main photo in the same request, and stays unattached.
	 *
	 * @return void
	 */
	public function test_featured_media_of_another_user(): void {
		$library = $this->create_image( 0, 0, 'photo.jpg', 'image/jpeg', self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$response = $this->request(
			'PUT',
			array(
				'title'           => 'Changed',
				'featured_media'  => $library,
				PhotosField::NAME => array( $library, $this->photos[1] ),
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Changed', get_the_title( $this->post_id ) );
		$this->assertSame( array( $library, $this->photos[1] ), PropertyPhotos::find( $this->post_id ) );
		$this->assertSame( 0, wp_get_post_parent_id( $library ) );
	}

	/**
	 * An autosave does not save the photos: they change only with the post itself.
	 *
	 * @return void
	 */
	public function test_autosave_does_not_write(): void {
		$before  = $this->snapshot( array() );
		$request = new WP_REST_Request( 'POST', "/wp/v2/properties/{$this->post_id}/autosaves" );
		$request->set_body_params(
			array(
				'content'         => 'Autosaved',
				PhotosField::NAME => array_reverse( $this->photos ),
			)
		);

		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$this->assertSame( $before, $this->snapshot( array() ) );
	}

	/**
	 * A property created through the endpoint gets the photos too, with the same rules.
	 *
	 * @return void
	 */
	public function test_new_property(): void {
		$own     = $this->create_image( 0, 0 );
		$library = $this->create_image( 0, 0, 'photo.jpg', 'image/jpeg', self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$count   = static fn (): int => count(
			get_posts(
				array(
					'post_type'   => Property::POST_TYPE,
					'post_status' => 'any',
					'fields'      => 'ids',
					'numberposts' => -1,
				)
			)
		);
		$create  = static function ( array $params ): WP_REST_Response {
			$request = new WP_REST_Request( 'POST', '/wp/v2/properties' );
			$request->set_body_params( array( 'title' => 'New' ) + $params );

			return rest_do_request( $request );
		};

		$properties = $count();
		$response   = $create( array( PhotosField::NAME => array( $library, $own ) ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( $properties, $count() );

		$response = $create(
			array(
				'featured_media'  => $library,
				PhotosField::NAME => array( $library, $own ),
			)
		);

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( array( $library, $own ), $response->get_data()[ PhotosField::NAME ] );
		$this->assertSame( $library, $response->get_data()['featured_media'] );
		$this->assertSame( 0, wp_get_post_parent_id( $library ) );
		$this->assertSame( $response->get_data()['id'], wp_get_post_parent_id( $own ) );
	}

	/**
	 * Sends a request to the property.
	 *
	 * @param string               $method HTTP method.
	 * @param array<string, mixed> $params Parameters.
	 * @return WP_REST_Response
	 */
	private function request( string $method, array $params = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, "/wp/v2/properties/{$this->post_id}" );

		if ( 'GET' === $method ) {
			$request->set_query_params( $params );
		} else {
			$request->set_body_params( $params );
		}

		return rest_do_request( $request );
	}

	/**
	 * Returns the data of a response as the server sends it, with _fields applied.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	private function served_data( WP_REST_Request $request ): mixed {
		return rest_filter_response_fields( rest_do_request( $request ), rest_get_server(), $request )->get_data();
	}

	/**
	 * Returns the parent and order of the photos and the other attachments, and the featured image.
	 *
	 * @param array<int|string, int> $others Other attachment IDs.
	 * @return array<string, mixed>
	 */
	private function snapshot( array $others ): array {
		$attachments = array();

		foreach ( array( ...$this->photos, ...array_values( $others ) ) as $id ) {
			$post               = get_post( $id );
			$attachments[ $id ] = null === $post ? null : array( $post->post_parent, $post->menu_order );
		}

		return array(
			'attachments' => $attachments,
			'featured'    => (int) get_post_thumbnail_id( $this->post_id ),
		);
	}

	/**
	 * Creates an attachment of the property's author, or of another user.
	 *
	 * @param int      $parent_id Parent, 0 for none.
	 * @param int      $order     Place in the gallery.
	 * @param string   $file      File name.
	 * @param string   $type      MIME type.
	 * @param int|null $author    Author, 0 for none, null for the property's author.
	 * @return int
	 */
	private function create_image( int $parent_id, int $order, string $file = 'photo.jpg', string $type = 'image/jpeg', ?int $author = null ): int {
		return self::factory()->attachment->create(
			array(
				'file'           => $file,
				'post_parent'    => $parent_id,
				'menu_order'     => $order,
				'post_mime_type' => $type,
				'post_author'    => $author ?? $this->author,
			)
		);
	}
}
