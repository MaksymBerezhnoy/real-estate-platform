<?php
/**
 * Property search.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- A custom table has no WordPress API, and it is itself a cache.

/**
 * Finds published, unsold properties of one language in the index.
 */
final class PropertySearch {

	/**
	 * First MariaDB with the rowid filter and its optimizer switch.
	 */
	private const ROWID_FILTER_VERSION = '10.4.3';

	/**
	 * Constructor.
	 *
	 * @param IndexTable $table Index table.
	 * @param IndexState $state Index completeness.
	 */
	public function __construct(
		private readonly IndexTable $table,
		private readonly IndexState $state,
	) {
	}

	/**
	 * Runs a search.
	 *
	 * @param SearchCriteria $criteria Criteria.
	 * @param string         $language Language of the properties, as in the index.
	 * @return SearchResult|null Null when the index cannot answer: show an error, not an empty catalog.
	 */
	public function search( SearchCriteria $criteria, string $language ): ?SearchResult {
		global $wpdb;

		// The rows that are already there would look like the whole catalog.
		if ( ! $this->state->is_filled() ) {
			return null;
		}

		list( $where, $values ) = $this->conditions( $criteria, $language );
		$select                 = $this->select( $criteria );

		// Errors go to the log, not into the page or the JSON.
		$is_shown = $wpdb->hide_errors();

		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Conditions with placeholders only.
			$total = $wpdb->get_var( $wpdb->prepare( "$select COUNT(*) FROM %i WHERE $where", $this->table->name(), ...$values ) );
			$ids   = array();

			if ( null === $total ) {
				return null;
			}

			if ( $criteria->offset() < (int) $total ) {
				$ids = $this->is_unknown_price_sorted( $criteria )
					? $this->unknown_price_last( $criteria, $where, $values, (int) $total )
					: $this->ids( $select, $where, $values, $criteria->sort->order_by(), $criteria->per_page, $criteria->offset() );

				if ( null === $ids ) {
					return null;
				}
			}
		} finally {
			$wpdb->show_errors( $is_shown );
		}

		return new SearchResult( array_map( 'intval', $ids ), (int) $total, (int) ceil( (int) $total / $criteria->per_page ), $this->state->is_complete() );
	}

	/**
	 * Counts the properties of every agency, as many as a search by the agency finds.
	 *
	 * @param string $language Language of the properties, as in the index.
	 * @return array<int, int>|null Numbers by agency ID, without the agencies that have none. Null when the index cannot answer.
	 */
	public function count_by_agency( string $language ): ?array {
		global $wpdb;

		if ( ! $this->state->is_filled() ) {
			return null;
		}

		$is_shown = $wpdb->hide_errors();
		$rows     = $wpdb->get_results(
			$wpdb->prepare( 'SELECT agency_id, COUNT(*) AS total FROM %i WHERE lang = %s AND is_sold = 0 AND agency_id > 0 GROUP BY agency_id', $this->table->name(), $language ),
			ARRAY_A
		);
		$wpdb->show_errors( $is_shown );

		return '' === $wpdb->last_error && is_array( $rows ) ? array_map( 'intval', array_column( $rows, 'total', 'agency_id' ) ) : null;
	}

	/**
	 * Checks whether the index has every property that a search may find.
	 *
	 * @return bool
	 */
	public function is_complete(): bool {
		return $this->state->is_complete();
	}

	/**
	 * Merges the properties of a map tile by the cells of its grid.
	 *
	 * @param SearchCriteria                                $criteria Criteria; the order and the page are not used.
	 * @param string                                        $language Language of the properties, as in the index.
	 * @param MapTile                                       $tile     Tile.
	 * @param array{0: float, 1: float, 2: float, 3: float} $box      West, south, east and north of the map in degrees; a property outside is left out.
	 * @return array<int, array{lat: float, lng: float, count: int, price: int, id?: int}>|null Cells that are not empty, from the north-west. Null when the index cannot answer.
	 */
	public function cells( SearchCriteria $criteria, string $language, MapTile $tile, array $box ): ?array {
		global $wpdb;

		if ( ! $this->state->is_filled() ) {
			return null;
		}

		list( $where, $values )              = $this->conditions( $criteria, $language );
		list( $west, $south, $east, $north ) = $tile->bounds();
		list( $column, $row )                = $tile->first_cell();
		$select                              = $this->select( $criteria );
		$cells                               = $tile->world_cells();

		// A cell is a square of the Web Mercator map; it depends on the zoom only, so a property has one cell and one tile.
		$sql = "$select FLOOR( ( lng + 180E0 ) / 360 * %d ) AS cell_x,
				FLOOR( ( 1 - LN( TAN( RADIANS( lat + 0E0 ) ) + 1 / COS( RADIANS( lat + 0E0 ) ) ) / PI() ) / 2 * %d ) AS cell_y,
				COUNT(*) AS total, COALESCE( MIN( NULLIF( price, 0 ) ), 0 ) AS price, MIN( post_id ) AS post_id, AVG( lat ) AS lat, AVG( lng ) AS lng
			FROM %i
			WHERE $where AND lat BETWEEN %F AND %F AND lng BETWEEN %F AND %F
			GROUP BY cell_x, cell_y
			HAVING cell_x BETWEEN %d AND %d AND cell_y BETWEEN %d AND %d
			ORDER BY cell_y, cell_x";

		$values   = array( $cells, $cells, $this->table->name(), ...$values, max( $south, $box[1] ), min( $north, $box[3] ), max( $west, $box[0] ), min( $east, $box[2] ), $column, $column + MapTile::GRID - 1, $row, $row + MapTile::GRID - 1 );
		$is_shown = $wpdb->hide_errors();
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Conditions with placeholders only.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$values ), ARRAY_A );
		$wpdb->show_errors( $is_shown );

		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			return null;
		}

		return array_map(
			static fn ( array $row ): array => array(
				'lat'   => round( (float) $row['lat'], 6 ),
				'lng'   => round( (float) $row['lng'], 6 ),
				'count' => (int) $row['total'],
				'price' => (int) $row['price'],
			) + ( 1 === (int) $row['total'] ? array( 'id' => (int) $row['post_id'] ) : array() ),
			$rows
		);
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

		$phrase = SearchPhrase::parse( $criteria->text );

		// A district, an agency, an area or a text narrows the rows without the price key: one query sorts them.
		if ( null !== $criteria->polygon || $criteria->district > 0 || $criteria->agency > 0 || '' !== $phrase->boolean_query() || array() !== $phrase->patterns() ) {
			return $this->ids( $this->select( $criteria ), $where, $values, 'price = 0, price, post_id', $per_page, $offset );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Conditions with placeholders only.
		$unknown = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE $where AND price = 0", $this->table->name(), ...$values ) );

		if ( null === $unknown ) {
			return null;
		}

		$known      = $total - (int) $unknown;
		$is_reverse = $offset > $known / 2;
		$ids        = array();

		if ( $offset < $known ) {
			$count = min( $per_page, $known - $offset );
			$ids   = $is_reverse
				? $this->ids( 'SELECT', "$where AND price > 0", $values, 'price DESC, post_id DESC', $count, $known - $offset - $count )
				: $this->ids( 'SELECT', "$where AND price > 0", $values, 'price, post_id', $count, $offset );

			if ( null === $ids ) {
				return null;
			}

			if ( $is_reverse ) {
				$ids = array_reverse( $ids );
			}
		}

		if ( $offset + $per_page > $known && (int) $unknown > 0 ) {
			$rest = $this->ids( 'SELECT', "$where AND price = 0", $values, 'post_id', $per_page - count( $ids ), max( 0, $offset - $known ) );

			return null === $rest ? null : array( ...$ids, ...$rest );
		}

		return $ids;
	}

	/**
	 * Returns a page of IDs.
	 *
	 * @param string                       $select   SELECT keyword, as select() gives it.
	 * @param string                       $where    WHERE clause with placeholders.
	 * @param array<int, int|float|string> $values   Placeholder values.
	 * @param string                       $order_by Fixed ORDER BY clause.
	 * @param int                          $limit    Number of IDs.
	 * @param int                          $offset   IDs to skip.
	 * @return array<int, string>|null Null on a database error.
	 */
	private function ids( string $select, string $where, array $values, string $order_by, int $limit, int $offset ): ?array {
		global $wpdb;

		$sql = "$select post_id FROM %i WHERE $where ORDER BY $order_by LIMIT %d OFFSET %d";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Conditions with placeholders and a fixed order.
		$ids = $wpdb->get_col( $wpdb->prepare( $sql, $this->table->name(), ...array( ...$values, $limit, $offset ) ) );

		return '' === $wpdb->last_error ? $ids : null;
	}

	/**
	 * Returns the SELECT keyword of a query with the conditions of the criteria.
	 *
	 * MariaDB fails with the error 1207 when it reads the spatial key through a rowid filter (MDEV-26123),
	 * so a query with a polygon runs without that filter. MySQL has neither the filter nor the statement.
	 *
	 * @param SearchCriteria $criteria Criteria.
	 * @return string
	 */
	private function select( SearchCriteria $criteria ): string {
		global $wpdb;

		$has_filter = null !== $criteria->polygon && str_contains( $wpdb->db_server_info(), 'MariaDB' ) && version_compare( $wpdb->db_version(), self::ROWID_FILTER_VERSION, '>=' );

		return $has_filter ? "SET STATEMENT optimizer_switch = 'rowid_filter=off' FOR SELECT" : 'SELECT';
	}

	/**
	 * Builds the WHERE clause.
	 *
	 * @param SearchCriteria $criteria Criteria.
	 * @param string         $language Language of the properties.
	 * @return array{0: string, 1: array<int, int|float|string>} Clause with placeholders and their values.
	 */
	private function conditions( SearchCriteria $criteria, string $language ): array {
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
			// Planar coordinates, as in the column. A point on the border is found: ST_Contains leaves it out on MySQL.
			'ST_Intersects( ST_GeomFromText( %s, 0 ), location )' => $criteria->polygon?->wkt(),
		);
		$filters  = array_filter( $filters );
		$patterns = $phrase->patterns();
		$clauses  = array( 'lang = %s', 'is_sold = 0', ...array_keys( $filters ), ...array_fill( 0, count( $patterns ), 'search_text REGEXP %s' ) );

		return array( implode( ' AND ', $clauses ), array( $language, ...array_values( $filters ), ...$patterns ) );
	}
}
