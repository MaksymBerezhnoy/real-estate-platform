<?php
/**
 * Canonical addresses of the catalog.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Seo;

use MB\RealEstate\Grid\GridFilters;
use MB\RealEstate\Grid\GridPanel;
use MB\RealEstate\Grid\RouteParameters;
use MB\RealEstate\PostTypes\Property;

defined( 'ABSPATH' ) || exit;

/**
 * Tells which pages of the catalog are for search engines: the whole catalog and the pages of one district.
 */
final class CatalogAddress {

	/**
	 * Returns the canonical address of a catalog page.
	 *
	 * @param GridPanel               $panel Filters of the page and what the index answered.
	 * @param array<array-key, mixed> $query Untrusted, unslashed query string parameters.
	 * @return string|null Null when the page is not for the index.
	 */
	public static function canonical( GridPanel $panel, array $query ): ?string {
		$district = GridFilters::name( 'district' );
		$page     = GridFilters::name( 'page' );
		$query    = array_diff_key( $query, RouteParameters::all() );
		$values   = array(
			$district => $panel->filters->values['district'],
			$page     => (string) $panel->criteria->page,
		);

		// Any other parameter shows a part of the same properties, or the same ones in another order.
		if ( array() !== array_diff_key( $query, $values ) ) {
			return null;
		}

		// A district that the filter has refused, and a page number written in another way.
		if ( ( isset( $query[ $district ] ) && '' === $values[ $district ] ) || ( $query[ $page ] ?? $values[ $page ] ) !== $values[ $page ] ) {
			return null;
		}

		// Without an answer nothing is known about the page, and its status says to come again.
		if ( null !== $panel->result && ( $panel->is_out_of_range() || ( '' !== $values[ $district ] && 0 === $panel->result->total ) ) ) {
			return null;
		}

		$catalog = get_post_type_archive_link( Property::POST_TYPE );

		return false === $catalog ? null : self::build( $catalog, $values[ $district ], $panel->criteria->page );
	}

	/**
	 * Builds the address of an indexed page. The first page has no number.
	 *
	 * @param string $catalog  Address of the catalog.
	 * @param string $district District ID, empty for the whole catalog.
	 * @param int    $page     Page number.
	 * @return string
	 */
	public static function build( string $catalog, string $district, int $page ): string {
		$values = array(
			GridFilters::name( 'district' ) => $district,
			GridFilters::name( 'page' )     => $page > 1 ? (string) $page : '',
		);

		return add_query_arg( array_filter( $values ), $catalog );
	}
}
