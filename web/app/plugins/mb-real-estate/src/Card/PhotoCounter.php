<?php
/**
 * Photo counter.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Card;

/**
 * Counts the photos of properties.
 */
final class PhotoCounter {

	/**
	 * Object cache group of the counts.
	 */
	private const CACHE_GROUP = 'mbre_photo_counts';

	/**
	 * Returns the number of photos by property ID, with one query for all counts that are not cached.
	 *
	 * @param int[] $post_ids Property IDs.
	 * @return array<int, int>
	 */
	public static function count( array $post_ids ): array {
		// Any change of a post gives new keys, as it does for the cached queries of WP_Query.
		$last_changed = wp_cache_get_last_changed( 'posts' );
		$cached       = wp_cache_get_multiple( array_map( static fn ( int $post_id ): string => "$post_id:$last_changed", $post_ids ), self::CACHE_GROUP );
		$counts       = array();

		foreach ( $post_ids as $post_id ) {
			$count = $cached[ "$post_id:$last_changed" ];

			// A persistent cache may return a number as a string.
			$counts[ $post_id ] = false === $count ? false : (int) $count;
		}

		$missing = array_keys( $counts, false, true );

		if ( array() === $missing ) {
			return $counts;
		}

		$parents = get_posts(
			array(
				'post_type'       => 'attachment',
				'post_mime_type'  => 'image',
				'post_parent__in' => $missing,
				'numberposts'     => -1,
				'orderby'         => 'none',
				'fields'          => 'id=>parent',
			)
		);
		$totals  = array_count_values( $parents );

		foreach ( $missing as $post_id ) {
			$counts[ $post_id ] = $totals[ $post_id ] ?? 0;
			wp_cache_set( "$post_id:$last_changed", $counts[ $post_id ], self::CACHE_GROUP, DAY_IN_SECONDS );
		}

		return $counts;
	}
}
