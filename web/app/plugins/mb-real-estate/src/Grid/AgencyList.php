<?php
/**
 * List of agencies.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Grid;

use MB\RealEstate\Search\IndexLanguage;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\PropertySearch;
use MB\RealEstate\Taxonomies\Agency;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the agencies for the agencies block.
 */
final class AgencyList {

	/**
	 * Largest number of agencies in the block. The demo catalog has 20, and its page of agencies shows them all.
	 */
	public const MAX_COUNT = 24;

	/**
	 * Returns the agencies with the most properties for sale; equal ones go by name.
	 *
	 * @param int $count Number of agencies, brought into the range from 1 to MAX_COUNT.
	 * @return list<array{term: WP_Term, total: int|null}> The number of properties is null when the index cannot answer.
	 */
	public static function find( int $count ): array {
		$agencies = get_terms(
			array(
				'taxonomy'     => Agency::TAXONOMY,
				'hide_empty'   => true,
				'hierarchical' => false,
				'orderby'      => 'name',
			)
		);

		if ( ! is_array( $agencies ) ) {
			return array();
		}

		// WordPress counts the sold properties and those of every language too, so its number is only good for the order.
		$totals = ( new PropertySearch( new IndexTable(), new IndexState() ) )->count_by_agency( ( new IndexLanguage() )->current() );

		if ( null !== $totals ) {
			// The link of an agency without properties for sale would open an empty catalog.
			$agencies = array_filter( $agencies, static fn ( WP_Term $agency ): bool => isset( $totals[ $agency->term_id ] ) );
		}

		$total = static fn ( WP_Term $agency ): int => $totals[ $agency->term_id ] ?? $agency->count;

		// get_terms() sorts by one field. The sort is stable, so equal agencies keep the order of their names.
		usort( $agencies, static fn ( WP_Term $a, WP_Term $b ): int => $total( $b ) <=> $total( $a ) );

		return array_map(
			static fn ( WP_Term $agency ): array => array(
				'term'  => $agency,
				'total' => $totals[ $agency->term_id ] ?? null,
			),
			array_slice( $agencies, 0, max( 1, min( self::MAX_COUNT, $count ) ) )
		);
	}
}
