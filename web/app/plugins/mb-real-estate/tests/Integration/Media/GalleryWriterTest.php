<?php
/**
 * Tests for the gallery writer.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Media;

use MB\RealEstate\Media\GalleryWriter;
use MB\RealEstate\Media\PropertyPhotos;
use MB\RealEstate\PostTypes\Property;
use WP_Error;
use WP_UnitTestCase;

/**
 * Gallery writer tests, without the REST API.
 */
final class GalleryWriterTest extends WP_UnitTestCase {

	/**
	 * Property.
	 *
	 * @var int
	 */
	private int $post_id;

	/**
	 * Creates a property and logs in as an administrator.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->post_id = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
	}

	/**
	 * Only the attachments whose parent or order change are saved again.
	 *
	 * @return void
	 */
	public function test_updates_only_changed_attachments(): void {
		$first  = $this->create_image( $this->post_id, 0 );
		$second = $this->create_image( $this->post_id, 1 );
		$third  = $this->create_image( $this->post_id, 2 );
		set_post_thumbnail( $this->post_id, $first );

		$updated = array();
		add_action(
			'attachment_updated',
			static function ( int $id ) use ( &$updated ): void {
				$updated[] = $id;
			}
		);

		$this->assertNull( ( new GalleryWriter() )->save( $this->post_id, array( $first, $third, $second ) ) );
		$this->assertSame( array( $third, $second ), $updated );
		$this->assertSame( array( $first, $third, $second ), PropertyPhotos::find( $this->post_id ) );

		$updated = array();
		$this->assertNull( ( new GalleryWriter() )->save( $this->post_id, array( $first, $third, $second, $third ) ) );
		$this->assertSame( array(), $updated, 'The same list again, with a repeated ID' );
	}

	/**
	 * A featured image of another post may stay the main photo, but is not taken from that post.
	 *
	 * @return void
	 */
	public function test_featured_image_of_another_post(): void {
		$other    = self::factory()->post->create();
		$borrowed = $this->create_image( $other, 4 );
		$own      = $this->create_image( $this->post_id, 0 );
		set_post_thumbnail( $this->post_id, $borrowed );

		$writer = new GalleryWriter();

		$this->assertNull( $writer->save( $this->post_id, array( $borrowed, $own ) ) );
		$this->assertSame( $other, wp_get_post_parent_id( $borrowed ) );
		$this->assertSame( 4, get_post( $borrowed )->menu_order );
		$this->assertSame( $this->post_id, get_post( $own )->post_parent );
		$this->assertSame( 1, get_post( $own )->menu_order );

		$error = $writer->save( $this->post_id, array( $own, $borrowed ) );
		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertSame( 400, $error->get_error_data()['status'] );
		$this->assertSame( $borrowed, (int) get_post_thumbnail_id( $this->post_id ) );

		// Once it is no longer featured, it is an image of another post like any other.
		$this->assertNull( $writer->save( $this->post_id, array( $own ) ) );
		$this->assertSame( $other, wp_get_post_parent_id( $borrowed ) );
		$this->assertInstanceOf( WP_Error::class, $writer->save( $this->post_id, array( $own, $borrowed ) ) );
	}

	/**
	 * A user who cannot edit the property changes none of its photos, also without the REST API.
	 *
	 * @return void
	 */
	public function test_needs_the_right_to_edit_the_property(): void {
		$first  = $this->create_image( $this->post_id, 0 );
		$second = $this->create_image( $this->post_id, 1 );
		set_post_thumbnail( $this->post_id, $first );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$writer = new GalleryWriter();

		foreach ( array( $writer->validate( $this->post_id, array( $second, $first ) ), $writer->save( $this->post_id, array() ) ) as $error ) {
			$this->assertInstanceOf( WP_Error::class, $error );
			$this->assertSame( 403, $error->get_error_data()['status'] );
		}

		$this->assertSame( array( $first, $second ), PropertyPhotos::find( $this->post_id ) );
		$this->assertSame( $first, (int) get_post_thumbnail_id( $this->post_id ) );
	}

	/**
	 * A new property accepts only images that belong to no post.
	 *
	 * @return void
	 */
	public function test_validates_for_a_new_property(): void {
		$writer = new GalleryWriter();

		$this->assertNull( $writer->validate( 0, array( $this->create_image( 0, 0 ) ) ) );
		$this->assertInstanceOf( WP_Error::class, $writer->validate( 0, array( $this->create_image( $this->post_id, 0 ) ) ) );
	}

	/**
	 * Creates an image attachment.
	 *
	 * @param int $parent_id Parent, 0 for none.
	 * @param int $order     Place in the gallery.
	 * @return int
	 */
	private function create_image( int $parent_id, int $order ): int {
		return self::factory()->attachment->create(
			array(
				'file'           => 'photo.jpg',
				'post_parent'    => $parent_id,
				'menu_order'     => $order,
				'post_mime_type' => 'image/jpeg',
			)
		);
	}
}
