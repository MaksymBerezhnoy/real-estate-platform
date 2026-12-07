<?php
/**
 * Catalog cleanup.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Generator;

use MB\RealEstate\PostTypes\Property;

/**
 * Deletes every property with its gallery. Reference terms stay.
 */
final class Purger {

	private const BATCH = 200;

	/**
	 * Returns the number of properties in any status.
	 *
	 * @return int
	 */
	public function count(): int {
		return (int) array_sum( (array) wp_count_posts( Property::POST_TYPE ) );
	}

	/**
	 * Deletes all properties in batches.
	 *
	 * @param callable|null $tick Called after each deleted property.
	 * @return void
	 */
	public function purge( ?callable $tick = null ): void {
		global $wpdb;

		$properties = get_posts(
			array(
				'post_type'        => Property::POST_TYPE,
				'post_status'      => array_keys( get_post_stati() ),
				'numberposts'      => -1,
				'fields'           => 'ids',
				'suppress_filters' => true,
			)
		);

		// Deleting an attachment searches all thumbnail links by value, which is not indexed.
		// With the links removed first that search is instant instead of growing with the catalog.
		array_map( 'delete_post_thumbnail', $properties );

		wp_defer_term_counting( true );

		try {
			foreach ( array_chunk( $properties, self::BATCH ) as $batch ) {
				foreach ( $batch as $post_id ) {
					// The gallery goes with the property: see Media\GalleryCleanup.
					wp_delete_post( $post_id, true );

					if ( null !== $tick ) {
						$tick();
					}
				}

				// The object cache and, with SAVEQUERIES, the query log would otherwise grow with every post.
				wp_cache_flush_runtime();
				$wpdb->queries = array();
			}
		} finally {
			wp_defer_term_counting( false );
		}
	}
}
