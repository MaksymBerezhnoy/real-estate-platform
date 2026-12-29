<?php
/**
 * Filter panel of the property grid.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Grid;

use MB\RealEstate\Search\SearchCriteria;
use MB\RealEstate\Search\SearchResult;
use MB\RealEstate\Support\LocalNumber;

defined( 'ABSPATH' ) || exit;

/**
 * Data of a grid with the filter panel: what was asked for and what the index answered.
 */
final class GridPanel {

	/**
	 * Constructor.
	 *
	 * @param string            $id       Unique ID of the grid on the page.
	 * @param GridFilters       $filters  Filters.
	 * @param SearchCriteria    $criteria Search criteria.
	 * @param SearchResult|null $result   Search result, null when the index cannot answer.
	 */
	public function __construct(
		public readonly string $id,
		public readonly GridFilters $filters,
		public readonly SearchCriteria $criteria,
		public readonly ?SearchResult $result,
	) {
	}

	/**
	 * Checks whether the requested page is after the last one.
	 *
	 * @return bool
	 */
	public function is_out_of_range(): bool {
		return $this->criteria->page > max( 1, $this->result->total_pages ?? 1 );
	}

	/**
	 * Returns the number of found properties as text.
	 *
	 * @return string
	 */
	public function found(): string {
		if ( null === $this->result ) {
			return __( 'The search is not available right now', 'mb-real-estate' );
		}

		/* translators: %s: number of properties. */
		return sprintf( __( 'Properties found: %s', 'mb-real-estate' ), LocalNumber::format( $this->result->total ) );
	}

	/**
	 * Returns the address of the map search page, an empty string when the site has none.
	 *
	 * @return string
	 */
	public function map_url(): string {
		/**
		 * Filters the address of the map search page in the language of the visitor.
		 *
		 * @param mixed $url Address of the page, an empty string while nobody knows one.
		 */
		$url = apply_filters( 'mbre_map_url', '' );

		if ( ! is_string( $url ) ) {
			return '';
		}

		// Only a whole address: a path would depend on the page it is printed on.
		$parts = wp_parse_url( $url );
		$parts = is_array( $parts ) ? $parts : array();

		if ( ! in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) || '' === ( $parts['host'] ?? '' ) ) {
			return '';
		}

		return sanitize_url( $url, array( 'http', 'https' ) );
	}
}
