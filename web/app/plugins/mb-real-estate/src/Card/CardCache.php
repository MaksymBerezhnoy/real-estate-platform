<?php
/**
 * Property card cache.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Card;

use MB\RealEstate\Taxonomies\PropertyTerms;

defined( 'ABSPATH' ) || exit;

/**
 * Loads everything a list of property cards reads, so that the cards themselves need no queries.
 */
final class CardCache {

	/**
	 * Primes posts, meta, terms, parents of the locations, covers and photo counts.
	 *
	 * @param int[] $post_ids Property IDs.
	 * @return void
	 */
	public static function prime( array $post_ids ): void {
		if ( array() === $post_ids ) {
			return;
		}

		_prime_post_caches( $post_ids );
		PropertyTerms::prime_parents( $post_ids );

		$cover_ids = array_filter( array_map( static fn ( int $post_id ): int => (int) get_post_thumbnail_id( $post_id ), $post_ids ) );

		_prime_post_caches( array_values( $cover_ids ), false );

		PhotoCounter::count( $post_ids );
	}
}
