<?php
/**
 * Terms of a property.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Taxonomies;

use WP_Error;
use WP_Term;

/**
 * Reads the terms of a property for the card, the summary and the breadcrumbs.
 */
final class PropertyTerms {

	/**
	 * Returns the terms sorted by name.
	 *
	 * @param int    $post_id  Property ID.
	 * @param string $taxonomy Taxonomy name.
	 * @return list<WP_Term>
	 */
	public static function find( int $post_id, string $taxonomy ): array {
		/**
		 * The list has null for a term that is still in the cache of the property but not in the database.
		 *
		 * @var array<WP_Term|null>|WP_Error|false $terms
		 */
		$terms = get_the_terms( $post_id, $taxonomy );

		return is_array( $terms ) ? array_values( array_filter( $terms ) ) : array();
	}

	/**
	 * Returns the main term. Of several terms the oldest one, with the lowest ID, wins, as in the search index.
	 *
	 * @param int    $post_id  Property ID.
	 * @param string $taxonomy Taxonomy name.
	 * @return WP_Term|null
	 */
	public static function main( int $post_id, string $taxonomy ): ?WP_Term {
		$terms = self::find( $post_id, $taxonomy );

		usort( $terms, static fn ( WP_Term $a, WP_Term $b ): int => $a->term_id <=> $b->term_id );

		return $terms[0] ?? null;
	}
}
