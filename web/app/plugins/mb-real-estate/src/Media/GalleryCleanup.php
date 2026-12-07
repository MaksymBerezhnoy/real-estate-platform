<?php
/**
 * Gallery cleanup.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Media;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\PostTypes\Property;
use WP_Post;

/**
 * Deletes the photos of a property when the property is deleted permanently.
 */
final class GalleryCleanup implements Service {

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'before_delete_post', array( $this, 'delete_gallery' ), 10, 2 );
	}

	/**
	 * Deletes the attachments of a property.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post that is about to be deleted.
	 * @return void
	 */
	public function delete_gallery( int $post_id, WP_Post $post ): void {
		if ( Property::POST_TYPE !== $post->post_type ) {
			return;
		}

		$attachments = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'any',
				'post_parent' => $post_id,
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);

		foreach ( $attachments as $attachment_id ) {
			wp_delete_attachment( $attachment_id, true );
		}
	}
}
