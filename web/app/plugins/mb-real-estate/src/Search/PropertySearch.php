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
	 * Up to this many matches an unknown price is put last by one sorting query; a heuristic.
	 */
	public const SORT_LIMIT = 30_000;

	/**
	 * Constructor.
	 *
	 * @param IndexTable    $table      Index table.
	 * @param IndexState    $state      Index completeness.
	 * @param IndexLanguage $language   Language of the rows.
	 * @param int           $sort_limit Most matches that one query sorts with an unknown price last.
	 */
	public function __construct(
		private readonly IndexTable $table,
		private readonly IndexState $state,
		private readonly IndexLanguage $language,
		private readonly int $sort_limit = self::SORT_LIMIT,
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
				$ids = $this->is_unknown_price_sorted( $criteria )
					? $this->unknown_price_last( $criteria, $where, $values, (int) $total )
					: $this->ids( $where, $values, $criteria->sort->order_by(), $criteria->per_page, $criteria->offset() );

				if ( null === $ids ) {
					return null;
				}
			}
		} finally {
			$wpdb->show_errors( $is_shown );
		}

		return new SearchResult( array_map( 'intval', $ids ), (int) $total, (int) ceil( (int) $total / $criteria->per_page ), null === $problem );
	}

	/**
	 * Checks whether the order would put an unknown price (0) first: the cheapest without a price limit.
	 *
	 * @param SearchCriteria $criteria Criteria.
	 * @return bool
	 */
	private function is_unknown_price_sorted( SearchCriteria $criteria ): bool {
		return SearchSort::PriceAscending === $criteria->sort && 0 === $criteria->price_min && 0 === $criteria->price_max;
	}

	/**
	 * Returns a page of the cheapest properties with the unknown prices after the known ones.
	 *
	 * A sort of few matches is fast. Many matches are read in the order of a key: the known prices from
	 * the nearer end of their range, then the unknown ones by ID.
	 *
	 * @param SearchCriteria               $criteria Criteria.
	 * @param string                       $where    WHERE clause with placeholders.
	 * @param array<int, int|float|string> $values   Placeholder values.
	 * @param int                          $total    Number of matches.
	 * @return array<int, string>|null Null on a database error.
	 */
	private function unknown_price_last( SearchCriteria $criteria, string $where, array $values, int $total ): ?array {
		global $wpdb;

		$per_page = $criteria->per_page;
		$offset   = $criteria->offset();

		if ( $total <= $this->sort_limit ) {
			return $this->ids( $where, $values, 'price = 0, price, post_id', $per_page, $offset );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Conditions with placeholders only.
		$unknown = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE $where AND price = 0", $this->table->name(), ...$values ) );

		if ( null === $unknown ) {
			return null;
		}

		$known = $total - (int) $unknown;
		$ids   = array();

		if ( $offset < $known ) {
			$count = min( $per_page, $known - $offset );
			$ids   = $offset > $known / 2
				? $this->ids( "$where AND price > 0", $values, 'price DESC, post_id DESC', $count, $known - $offset - $count )
				: $this->ids( "$where AND price > 0", $values, 'price, post_id', $count, $offset );

			if ( null === $ids ) {
				return null;
			}

			if ( $offset > $known / 2 ) {
				$ids = array_reverse( $ids );
			}
		}

		if ( count( $ids ) < $per_page && (int) $unknown > 0 ) {
			$rest = $this->ids( "$where AND price = 0", $values, 'post_id', $per_page - count( $ids ), max( 0, $offset - $known ) );

			return null === $rest ? null : array( ...$ids, ...$rest );
		}

		return $ids;
	}

	/**
	 * Returns a page of IDs.
	 *
	 * @param string                       $where    WHERE clause with placeholders.
	 * @param array<int, int|float|string> $values   Placeholder values.
	 * @param string                       $order_by Fixed ORDER BY clause.
	 * @param int                          $limit    Number of IDs.
	 * @param int                          $offset   IDs to skip.
	 * @return array<int, string>|null Null on a database error.
	 */
	private function ids( string $where, array $values, string $order_by, int $limit, int $offset ): ?array {
		global $wpdb;

		$sql = "SELECT post_id FROM %i WHERE $where ORDER BY $order_by LIMIT %d OFFSET %d";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Conditions with placeholders and a fixed order.
		$ids = $wpdb->get_col( $wpdb->prepare( $sql, $this->table->name(), ...array( ...$values, $limit, $offset ) ) );

		return '' === $wpdb->last_error ? $ids : null;
	}

	/**
	 * Builds the WHERE clause.
	 *
	 * @param SearchCriteria $criteria Criteria.
	 * @return array{0: string, 1: array<int, int|float|string>} Clause with placeholders and their values.
	 */
	private function conditions( SearchCriteria $criteria ): array {
		$phrase   = SearchPhrase::parse( $criteria->text );
		$filters  = array(
			'type_id = %d'     => $criteria->type,
			'district_id = %d' => $criteria->district,
			'agency_id = %d'   => $criteria->agency,
			'price <= %d'      => $criteria->price_max,
			'area <= %F'       => $criteria->area_max,
			'floor <= %d'      => $criteria->floor_max,
			// 0 is an unknown price or area, or a house: it is not below a limit.
			'price >= %d'      => max( $criteria->price_min, $criteria->price_max > 0 ? 1 : 0 ),
			'area >= %F'       => max( $criteria->area_min, $criteria->area_max > 0 ? 0.01 : 0.0 ),
			'floor >= %d'      => max( $criteria->floor_min, $criteria->floor_max > 0 ? 1 : 0 ),
			'MATCH (search_text) AGAINST (%s IN BOOLEAN MODE)' => $phrase->boolean_query(),
			( SearchCriteria::MAX_ROOMS === $criteria->rooms ? 'rooms >= %d' : 'rooms = %d' ) => $criteria->rooms,
		);
		$filters  = array_filter( $filters );
		$patterns = $phrase->patterns();
		$clauses  = array( 'lang = %s', 'is_sold = 0', ...array_keys( $filters ), ...array_fill( 0, count( $patterns ), 'search_text REGEXP %s' ) );

		return array( implode( ' AND ', $clauses ), array( $this->language->current(), ...array_values( $filters ), ...$patterns ) );
	}
}
