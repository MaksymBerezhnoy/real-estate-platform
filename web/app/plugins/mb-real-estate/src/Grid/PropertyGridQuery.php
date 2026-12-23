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
use MB\RealEstate\Search\IndexLanguage;
use MB\RealEstate\Search\PropertySearch;
use MB\RealEstate\Search\SearchCriteria;
use MB\RealEstate\Search\SearchSort;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Selects the properties of a grid without the filter panel.
 */
final class PropertyGridQuery {

	/**
	 * Largest number of properties in one grid.
	 */
	public const MAX_COUNT = 24;

	/**
	 * Constructor.
	 *
	 * @param PropertySearch $search   Search in the index.
	 * @param IndexLanguage  $language Language of the page.
	 */
	public function __construct(
		private readonly PropertySearch $search,
		private readonly IndexLanguage $language = new IndexLanguage(),
	) {
	}

	/**
	 * Returns the IDs of published, unsold properties without a password.
	 *
	 * @param int        $count Number of properties, limited to MAX_COUNT.
	 * @param SearchSort $sort  Sort order.
	 * @return list<int>
	 */
	public function ids( int $count, SearchSort $sort ): array {
		$count    = self::clamp_count( $count );
		$meta_key = $this->meta_key( $sort );
		$result   = $this->search->search(
			SearchCriteria::from_input(
				array(
					'sort'      => $sort->value,
					'per_page'  => $count,
					'price_min' => MetaKey::Price === $meta_key ? 1 : 0,
					'area_min'  => MetaKey::Area === $meta_key ? 0.01 : 0,
				)
			),
			$this->language->current()
		);

		return null !== $result && $result->is_complete ? array_values( $result->ids ) : $this->ids_without_the_index( $count, $sort );
	}

	/**
	 * Returns the same IDs from the posts and their meta, the source of truth.
	 *
	 * @param int        $count Number of properties.
	 * @param SearchSort $sort  Sort order.
	 * @return list<int>
	 */
	private function ids_without_the_index( int $count, SearchSort $sort ): array {
		$meta_key = $this->meta_key( $sort );
		$args     = array(
			'post_type'      => Property::POST_TYPE,
			'post_status'    => 'publish',
			'has_password'   => false,
			'posts_per_page' => $count,
			'no_found_rows'  => true,
			'fields'         => 'ids',
			// Equal properties in the order of SearchSort::order_by().
			'orderby'        => array_fill_keys( array( null === $meta_key ? 'date' : 'sort_value', 'ID' ), $this->direction( $sort ) ),
		);

		if ( null !== $meta_key ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Only while the index cannot answer.
			$args['meta_query'] = array(
				'sort_value' => array(
					'key'     => $meta_key->value,
					'value'   => 0,
					'compare' => '>',
					'type'    => 'DECIMAL(12,2)',
				),
			);
		}

		// Polylang filters the queries of a page, not those of the editor. A language that it does not have finds nothing.
		$language = $this->language->current();

		if ( function_exists( 'pll_languages_list' ) && in_array( $language, pll_languages_list(), true ) ) {
			$args['lang'] = $language;
		}

		$query  = new WP_Query();
		$unsold = fn ( string $where, WP_Query $current ): string => $current === $query ? $where . $this->unsold_clause() : $where;

		add_filter( 'posts_where', $unsold, 10, 2 );

		try {
			return array_values( $query->query( $args ) );
		} finally {
			remove_filter( 'posts_where', $unsold );
		}
	}

	/**
	 * Returns the SQL condition for an unsold property.
	 *
	 * @return string
	 */
	private function unsold_clause(): string {
		global $wpdb;

		// WP_Meta_Query would join the meta table without a key to find the properties without the meta.
		return (string) $wpdb->prepare(
			" AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} AS mbre_sold WHERE mbre_sold.post_id = {$wpdb->posts}.ID AND mbre_sold.meta_key = %s AND mbre_sold.meta_value = '1' )",
			MetaKey::Sold->value
		);
	}

	/**
	 * Returns the meta key to sort by, null to sort by date.
	 *
	 * @param SearchSort $sort Sort order.
	 * @return MetaKey|null
	 */
	private function meta_key( SearchSort $sort ): ?MetaKey {
		return match ( $sort ) {
			SearchSort::Newest                                      => null,
			SearchSort::PriceAscending, SearchSort::PriceDescending => MetaKey::Price,
			SearchSort::AreaDescending                              => MetaKey::Area,
		};
	}

	/**
	 * Returns the SQL direction of a sort order, the same as in SearchSort::order_by().
	 *
	 * @param SearchSort $sort Sort order.
	 * @return 'ASC'|'DESC'
	 */
	private function direction( SearchSort $sort ): string {
		return match ( $sort ) {
			SearchSort::PriceAscending                                                  => 'ASC',
			SearchSort::Newest, SearchSort::PriceDescending, SearchSort::AreaDescending => 'DESC',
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
