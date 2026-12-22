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
 * Counts the photos that the galleries of properties show, by the rule of PropertyPhotos::find().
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
	 *
	 * @phpstan-impure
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
				// The gallery skips an attachment without a file.
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- The parents narrow the query to the photos of one page.
				'meta_query'      => array(
					array(
						'key'     => '_wp_attached_file',
						'value'   => '',
						'compare' => '!=',
					),
				),
				'orderby'         => 'none',
				'fields'          => 'id=>parent',
			)
		);

		// From its query cache WordPress returns keys such as "post_parent:123" in place of the IDs, and Redis returns the parents as strings.
		$photo_ids = array_map( static fn ( int|string $key ): int => (int) str_replace( 'post_parent:', '', (string) $key ), array_keys( $parents ) );
		$parents   = array_combine( $photo_ids, array_map( 'intval', $parents ) );
		$totals    = array_count_values( $parents );

		foreach ( $missing as $post_id ) {
			$count    = $totals[ $post_id ] ?? 0;
			$cover_id = (int) get_post_thumbnail_id( $post_id );

			// The featured image may belong to another post or to none.
			if ( $cover_id > 0 && ( $parents[ $cover_id ] ?? 0 ) !== $post_id && wp_attachment_is_image( $cover_id ) ) {
				++$count;
			}

			$counts[ $post_id ] = $count;
			wp_cache_set( $post_id, compact( 'count', 'last_changed' ), self::CACHE_GROUP );
		}

		return $counts;
	}
}
