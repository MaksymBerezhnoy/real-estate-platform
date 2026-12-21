<?php
/**
 * Tests for the gallery cleanup.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Media;

use MB\RealEstate\PostTypes\Property;
use WP_UnitTestCase;

/**
 * Gallery cleanup tests.
 */
final class GalleryCleanupTest extends WP_UnitTestCase {

	/**
	 * Deleting a property permanently deletes its photos and nobody else's.
	 *
	 * @return void
	 */
	public function test_deleting_a_property_deletes_its_gallery(): void {
		$property = $this->create_post_with_photos( Property::POST_TYPE );
		$other    = $this->create_post_with_photos( Property::POST_TYPE );

		wp_delete_post( $property['id'], true );

		foreach ( $property['photos'] as $photo_id ) {
			$this->assertNull( get_post( $photo_id ) );
		}

		foreach ( $other['photos'] as $photo_id ) {
			$this->assertSame( $other['id'], get_post( $photo_id )->post_parent );
		}
	}

	/**
	 * A photo that another post shows as its featured image stays, detached, and the post keeps it.
	 *
	 * @return void
	 */
	public function test_featured_image_of_another_post_survives(): void {
		$property = $this->create_post_with_photos( Property::POST_TYPE );
		$shared   = $property['photos'][0];
		$own      = self::factory()->attachment->create( array( 'post_parent' => $property['id'] ) );
		$page     = self::factory()->post->create( array( 'post_type' => 'page' ) );

		// set_post_thumbnail() needs an image file, which these attachments do not have.
		update_post_meta( $property['id'], '_thumbnail_id', $own );
		update_post_meta( $page, '_thumbnail_id', $shared );

		wp_delete_post( $property['id'], true );

		// No cache cleaning here: the plugin detaches the photo through the API.
		$this->assertInstanceOf( \WP_Post::class, get_post( $shared ) );
		$this->assertSame( 0, get_post( $shared )->post_parent );
		$this->assertSame( $shared, (int) get_post_thumbnail_id( $page ) );

		// A link from the deleted property itself protects nothing.
		$this->assertNull( get_post( $own ) );
		$this->assertNull( get_post( $property['photos'][1] ) );
	}

	/**
	 * A featured image inside the gallery itself, such as the poster of a video, protects nothing.
	 *
	 * @return void
	 */
	public function test_featured_image_inside_the_gallery_is_deleted(): void {
		$property               = $this->create_post_with_photos( Property::POST_TYPE );
		list( $video, $poster ) = $property['photos'];

		update_post_meta( $video, '_thumbnail_id', $poster );

		wp_delete_post( $property['id'], true );

		$this->assertNull( get_post( $video ) );
		$this->assertNull( get_post( $poster ) );
	}

	/**
	 * A property in the trash keeps its photos: it can still be restored.
	 *
	 * @return void
	 */
	public function test_trashing_a_property_keeps_its_gallery(): void {
		$property = $this->create_post_with_photos( Property::POST_TYPE );

		wp_trash_post( $property['id'] );

		foreach ( $property['photos'] as $photo_id ) {
			$this->assertSame( $property['id'], get_post( $photo_id )->post_parent );
		}
	}

	/**
	 * Other post types keep the WordPress behaviour: their attachments become unattached.
	 *
	 * @return void
	 */
	public function test_other_post_types_are_not_affected(): void {
		$page = $this->create_post_with_photos( 'page' );

		wp_delete_post( $page['id'], true );

		foreach ( $page['photos'] as $photo_id ) {
			// WordPress detaches the attachments in the database without refreshing their cache.
			clean_post_cache( $photo_id );

			$this->assertInstanceOf( \WP_Post::class, get_post( $photo_id ) );
			$this->assertSame( 0, get_post( $photo_id )->post_parent );
		}
	}

	/**
	 * Creates a post with two attachments.
	 *
	 * @param string $post_type Post type.
	 * @return array{id: int, photos: array<int, int>}
	 */
	private function create_post_with_photos( string $post_type ): array {
		$post_id = self::factory()->post->create( array( 'post_type' => $post_type ) );

		return array(
			'id'     => $post_id,
			'photos' => self::factory()->attachment->create_many( 2, array( 'post_parent' => $post_id ) ),
		);
	}
}
