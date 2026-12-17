<?php
/**
 * Tests for the photos of a property.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Media;

use MB\RealEstate\Media\PropertyPhotos;
use MB\RealEstate\PostTypes\Property;
use WP_UnitTestCase;

/**
 * Property photos tests.
 */
final class PropertyPhotosTest extends WP_UnitTestCase {

	/**
	 * The photos go in the gallery order, then by ID, and the featured one is the first.
	 *
	 * @return void
	 */
	public function test_order(): void {
		$post_id = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		$third   = $this->create_attachment( $post_id, 2 );
		$first   = $this->create_attachment( $post_id, 1 );
		$second  = $this->create_attachment( $post_id, 1 );

		$this->create_attachment( self::factory()->post->create(), 0 );

		$this->assertSame( array( $first, $second, $third ), PropertyPhotos::find( $post_id ) );

		update_post_meta( $post_id, '_thumbnail_id', $third );
		$this->assertSame( array( $third, $first, $second ), PropertyPhotos::find( $post_id ) );

		// The editor can choose any image of the media library.
		$library = $this->create_attachment( 0, 0 );
		update_post_meta( $post_id, '_thumbnail_id', $library );
		$this->assertSame( array( $library, $first, $second, $third ), PropertyPhotos::find( $post_id ) );
	}

	/**
	 * Only images that have a file are photos.
	 *
	 * @return void
	 */
	public function test_skips_what_is_not_a_photo(): void {
		$post_id = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		$photo   = $this->create_attachment( $post_id, 3 );
		$broken  = $this->create_attachment( $post_id, 1 );

		$this->create_attachment( $post_id, 2, 'plan.pdf', 'application/pdf' );
		delete_post_meta( $broken, '_wp_attached_file' );

		$this->assertSame( array( $photo ), PropertyPhotos::find( $post_id ) );

		// A deleted image may still be the featured one.
		update_post_meta( $post_id, '_thumbnail_id', 999_999 );
		$this->assertSame( array( $photo ), PropertyPhotos::find( $post_id ) );

		wp_delete_attachment( $photo, true );
		$this->assertSame( array(), PropertyPhotos::find( $post_id ) );
		$this->assertSame( array(), PropertyPhotos::find( 0 ) );
	}

	/**
	 * Creates an attachment.
	 *
	 * @param int    $post_id Parent, 0 for none.
	 * @param int    $order   Place in the gallery.
	 * @param string $file    File name.
	 * @param string $type    MIME type.
	 * @return int
	 */
	private function create_attachment( int $post_id, int $order, string $file = 'photo.jpg', string $type = 'image/jpeg' ): int {
		return self::factory()->attachment->create(
			array(
				'file'           => $file,
				'post_parent'    => $post_id,
				'menu_order'     => $order,
				'post_mime_type' => $type,
			)
		);
	}
}
