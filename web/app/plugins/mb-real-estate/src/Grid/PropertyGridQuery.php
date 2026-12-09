<?php
/**
 * Property grid query.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Grid;

use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use WP_Post;
use WP_Query;

/**
 * Selects the properties of a grid without the filter panel.
 */
final class PropertyGridQuery {

	/**
	 * Largest number of properties in one grid.
	 */
	public const MAX_COUNT = 24;

	/**
	 * Returns the IDs of published, unsold properties without a password.
	 *
	 * A property without a price or an area is left out when the grid is sorted by it.
	 *
	 * @param int      $count Number of properties, limited to MAX_COUNT.
	 * @param GridSort $sort  Sort order.
	 * @return list<int>
	 */
	public function ids( int $count, GridSort $sort ): array {
		$meta_key   = $this->meta_key( $sort );
		$order      = array(
			'date' => 'DESC',
			'ID'   => 'DESC',
		);
		$meta_query = array(
			array(
				'relation' => 'OR',
				array(
					'key'     => MetaKey::Sold->value,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => MetaKey::Sold->value,
					'value'   => '1',
					'compare' => '!=',
				),
			),
		);

		if ( null !== $meta_key ) {
			$order = array( 'sort_value' => $sort->direction() ) + $order;

			$meta_query['sort_value'] = array(
				'key'     => $meta_key->value,
				'value'   => 0,
				'compare' => '>',
				'type'    => 'DECIMAL(12,2)',
			);
		}

		$query = new WP_Query(
			array(
				'post_type'      => Property::POST_TYPE,
				'post_status'    => 'publish',
				'has_password'   => false,
				'posts_per_page' => self::clamp_count( $count ),
				'no_found_rows'  => true,
				'fields'         => 'ids',
				'orderby'        => $order,
				'meta_query'     => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- A grid without filters must not depend on the state of the search index.
			)
		);

		return array_values( array_map( static fn ( int|WP_Post $post ): int => $post instanceof WP_Post ? $post->ID : $post, $query->posts ) );
	}

	/**
	 * Returns the meta key to sort by, null to sort by date.
	 *
	 * @param GridSort $sort Sort order.
	 * @return MetaKey|null
	 */
	private function meta_key( GridSort $sort ): ?MetaKey {
		return match ( $sort ) {
			GridSort::Newest                                    => null,
			GridSort::PriceAscending, GridSort::PriceDescending => MetaKey::Price,
			GridSort::AreaDescending                            => MetaKey::Area,
		};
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
