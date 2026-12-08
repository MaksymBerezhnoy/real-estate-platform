<?php
/**
 * Property search.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- A custom table has no WordPress API, and it is itself a cache.

/**
 * Finds published, unsold properties of the current language in the index.
 */
final class PropertySearch {

	/**
	 * Constructor.
	 *
	 * @param IndexTable    $table    Index table.
	 * @param IndexState    $state    Index completeness.
	 * @param IndexLanguage $language Language of the rows.
	 */
	public function __construct(
		private readonly IndexTable $table,
		private readonly IndexState $state,
		private readonly IndexLanguage $language,
	) {
	}

	/**
	 * Runs a search.
	 *
	 * @param SearchCriteria $criteria Criteria.
	 * @return SearchResult|null Null when the index cannot answer: show an error, not an empty catalog.
	 */
	public function search( SearchCriteria $criteria ): ?SearchResult {
		global $wpdb;

		$problem = $this->state->problem();

		// The rows that are already there would look like the whole catalog.
		if ( IndexState::NOT_FILLED === $problem ) {
			return null;
		}

		list( $where, $values ) = $this->conditions( $criteria );

		// Errors go to the log, not into the page or the JSON.
		$is_shown = $wpdb->hide_errors();

		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Conditions with placeholders only.
			$total = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE $where", $this->table->name(), ...$values ) );
			$ids   = array();

			if ( null === $total ) {
				return null;
			}

			if ( $criteria->offset() < (int) $total ) {
				$sql = "SELECT post_id FROM %i WHERE $where ORDER BY {$criteria->sort->order_by()} LIMIT %d OFFSET %d";
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Conditions with placeholders and a fixed order.
				$ids = $wpdb->get_col( $wpdb->prepare( $sql, $this->table->name(), ...array( ...$values, $criteria->per_page, $criteria->offset() ) ) );

				if ( '' !== $wpdb->last_error ) {
					return null;
				}
			}
		} finally {
			$wpdb->show_errors( $is_shown );
		}

		return new SearchResult( array_map( 'intval', $ids ), (int) $total, (int) ceil( (int) $total / $criteria->per_page ), null === $problem );
	}

	/**
	 * Builds the WHERE clause.
	 *
	 * @param SearchCriteria $criteria Criteria.
	 * @return array{0: string, 1: array<int, int|float|string>} Clause with placeholders and their values.
	 */
	private function conditions( SearchCriteria $criteria ): array {
		$by_price = in_array( $criteria->sort, array( SearchSort::PriceAscending, SearchSort::PriceDescending ), true );
		$by_area  = SearchSort::AreaDescending === $criteria->sort;
		$phrase   = SearchPhrase::parse( $criteria->text );
		$filters  = array(
			'type_id = %d'     => $criteria->type,
			'district_id = %d' => $criteria->district,
			'agency_id = %d'   => $criteria->agency,
			'price <= %d'      => $criteria->price_max,
			'area <= %F'       => $criteria->area_max,
			// 0 is an unknown price or area: it is neither the cheapest nor below a limit.
			'price >= %d'      => max( $criteria->price_min, $by_price || $criteria->price_max > 0 ? 1 : 0 ),
			'area >= %F'       => max( $criteria->area_min, $by_area || $criteria->area_max > 0 ? 0.01 : 0.0 ),
			'MATCH (search_text) AGAINST (%s IN BOOLEAN MODE)' => $phrase->boolean_query(),
			( SearchCriteria::MAX_ROOMS === $criteria->rooms ? 'rooms >= %d' : 'rooms = %d' ) => $criteria->rooms,
		);
		$filters  = array_filter( $filters );
		$patterns = $phrase->patterns();
		$clauses  = array( 'lang = %s', 'is_sold = 0', ...array_keys( $filters ), ...array_fill( 0, count( $patterns ), 'search_text REGEXP %s' ) );

		return array( implode( ' AND ', $clauses ), array( $this->language->current(), ...array_values( $filters ), ...$patterns ) );
	}
}
