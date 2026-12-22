<?php
/**
 * Photos of a property.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Media;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the photos of a property: the images attached to it.
 */
final class PropertyPhotos {

	/**
	 * Returns the attachment IDs in the gallery order, the featured image first.
	 *
	 * The posts and their meta get into the cache with two queries, so the caller can print any number of photos.
	 *
	 * @param int $post_id Property ID.
	 * @return list<int>
	 *
	 * @phpstan-impure
	 */
	public static function find( int $post_id ): array {
		// A parent of 0 would match every unattached image.
		if ( $post_id <= 0 ) {
			return array();
		}

		$photos   = get_posts(
			array(
				'post_type'              => 'attachment',
				'post_mime_type'         => 'image',
				'post_parent'            => $post_id,
				'numberposts'            => -1,
				'orderby'                => array(
					'menu_order' => 'ASC',
					'ID'         => 'ASC',
				),
				'update_post_term_cache' => false,
			)
		);
		$featured = (int) get_post_thumbnail_id( $post_id );
		$ids      = array_unique( array( $featured, ...array_column( $photos, 'ID' ) ) );

		// False for an attachment without a file, and for a featured image that was deleted.
		return array_values( array_filter( $ids, static fn ( int $id ): bool => $id > 0 && wp_attachment_is_image( $id ) ) );
	}
}
