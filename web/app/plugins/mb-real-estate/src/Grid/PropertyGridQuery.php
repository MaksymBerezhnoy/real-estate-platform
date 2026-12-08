<?php
/**
 * Property grid query.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Grid;

use MB\RealEstate\PostTypes\Property;
use WP_Post;
use WP_Query;

/**
 * Selects the properties of the grid.
 */
final class PropertyGridQuery {

	/**
	 * Largest number of properties in one grid.
	 */
	public const MAX_COUNT = 24;

	/**
	 * Returns the IDs of published properties without a password.
	 *
	 * A property without a price or an area is left out when the grid is sorted by it.
	 *
	 * @param int      $count Number of properties, limited to MAX_COUNT.
	 * @param GridSort $sort  Sort order.
	 * @return list<int>
	 */
	public function ids( int $count, GridSort $sort ): array {
		$meta_key = $sort->meta_key();
		$order    = array(
			'date' => 'DESC',
			'ID'   => 'DESC',
		);
		$args     = array(
			'post_type'      => Property::POST_TYPE,
			'post_status'    => 'publish',
			'has_password'   => false,
			'posts_per_page' => self::clamp_count( $count ),
			'no_found_rows'  => true,
		);

		if ( null !== $meta_key ) {
			$order = array( 'sort_value' => GridSort::PriceAscending === $sort ? 'ASC' : 'DESC' ) + $order;

			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Until the search index table exists, meta is the only place to sort by.
			$args['meta_query'] = array(
				'sort_value' => array(
					'key'     => $meta_key->value,
					'value'   => 0,
					'compare' => '>',
					'type'    => 'DECIMAL(12,2)',
				),
			);
		}

		// Whole posts, not only IDs: WP_Query then loads their meta and terms for the cards in one go.
		$posts = ( new WP_Query( $args + array( 'orderby' => $order ) ) )->posts;

		return array_values( array_map( static fn ( int|WP_Post $post ): int => $post instanceof WP_Post ? $post->ID : $post, $posts ) );
	}

	/**
	 * Limits the number of properties to the allowed range.
	 *
	 * @param int $count Requested number.
	 * @return int
	 */
	public static function clamp_count( int $count ): int {
		return max( 1, min( self::MAX_COUNT, $count ) );
	}
}
