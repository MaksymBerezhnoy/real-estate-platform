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

defined( 'ABSPATH' ) || exit;

/**
 * Deletes the photos of a property when the property is deleted permanently.
 *
 * A photo that another post uses as its featured image is kept and detached.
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
	 * Deletes the attachments of a property, except those featured by posts outside the gallery.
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

		$kept = $this->find_featured_elsewhere( $post_id, $attachments );

		foreach ( $attachments as $attachment_id ) {
			if ( in_array( $attachment_id, $kept, true ) ) {
				// WordPress would point it to the parent of the property in the database without clearing its cache.
				wp_update_post(
					array(
						'ID'          => $attachment_id,
						'post_parent' => 0,
					)
				);
			} else {
				wp_delete_attachment( $attachment_id, true );
			}
		}
	}

	/**
	 * Returns the attachments that posts outside the gallery use as their featured image.
	 *
	 * @param int        $post_id        Property ID.
	 * @param array<int> $attachment_ids Attachment IDs of the property.
	 * @return array<int, int>
	 */
	private function find_featured_elsewhere( int $post_id, array $attachment_ids ): array {
		global $wpdb;

		if ( array() === $attachment_ids ) {
			return array();
		}

		// The property and its own attachments (a video with a poster image) protect nothing: all of them are deleted.
		$post_ids          = array( $post_id, ...$attachment_ids );
		$post_placeholders = implode( ', ', array_fill( 0, count( $post_ids ), '%d' ) );

		// meta_value has no index, so one query reads the thumbnail links once for the whole gallery.
		// Strings, as WordPress compares meta values: a number would convert every value of the column.
		$value_placeholders = implode( ', ', array_fill( 0, count( $attachment_ids ), '%s' ) );
		$values             = array_map( 'strval', $attachment_ids );
		$sql                = "SELECT DISTINCT meta_value FROM %i WHERE meta_key = '_thumbnail_id' AND post_id NOT IN ($post_placeholders) AND meta_value IN ($value_placeholders)";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Lists of placeholders; a deletion is not cached.
		$featured = $wpdb->get_col( $wpdb->prepare( $sql, $wpdb->postmeta, ...$post_ids, ...$values ) );

		return array_map( 'intval', $featured );
	}
}
