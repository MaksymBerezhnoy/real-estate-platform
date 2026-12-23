<?php
/**
 * List of agencies.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Grid;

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
	 * Returns the agencies with the most published properties; equal ones go by name.
	 *
	 * @param int $count Number of agencies, brought into the range from 1 to MAX_COUNT.
	 * @return list<WP_Term>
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

		// get_terms() sorts by one field. The sort is stable, so equal agencies keep the order of their names.
		usort( $agencies, static fn ( WP_Term $a, WP_Term $b ): int => $b->count <=> $a->count );

		return array_slice( $agencies, 0, max( 1, min( self::MAX_COUNT, $count ) ) );
	}
}
