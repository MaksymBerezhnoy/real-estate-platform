<?php
/**
 * Photo counter.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Card;

defined( 'ABSPATH' ) || exit;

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
		// The counts live for one request: any post change would make them useless anyway.
		wp_cache_add_non_persistent_groups( self::CACHE_GROUP );

		$last_changed = wp_cache_get_last_changed( 'posts' );
		$counts       = array();
		$missing      = array();

		foreach ( wp_cache_get_multiple( $post_ids, self::CACHE_GROUP ) as $post_id => $entry ) {
			if ( is_array( $entry ) && $last_changed === $entry['last_changed'] ) {
				$counts[ $post_id ] = $entry['count'];
			} else {
				$missing[] = $post_id;
			}
		}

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
			$count              = $totals[ $post_id ] ?? 0;
			$counts[ $post_id ] = $count;
			wp_cache_set( $post_id, compact( 'count', 'last_changed' ), self::CACHE_GROUP );
		}

		return $counts;
	}
}
