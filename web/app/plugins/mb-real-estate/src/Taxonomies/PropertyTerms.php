<?php
/**
 * Terms of a property.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Taxonomies;

use MB\RealEstate\Contracts\Service;
use WP_Error;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the terms of a property and keeps missing ones out of every list of them.
 */
final class PropertyTerms implements Service {

	private const TAXONOMIES = array( PropertyType::TAXONOMY, Location::TAXONOMY, Agency::TAXONOMY, Feature::TAXONOMY );

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'get_the_terms', array( $this, 'remove_missing' ), 10, 3 );
	}

	/**
	 * Removes the terms that are still in the cache of a property but not in the database: WordPress has null for them.
	 *
	 * @param mixed  $terms    Terms or an error.
	 * @param int    $post_id  Post ID.
	 * @param string $taxonomy Taxonomy name.
	 * @return mixed
	 */
	public function remove_missing( mixed $terms, int $post_id, string $taxonomy ): mixed {
		return is_array( $terms ) && in_array( $taxonomy, self::TAXONOMIES, true ) ? array_values( array_filter( $terms ) ) : $terms;
	}

	/**
	 * Returns the terms sorted by name.
	 *
	 * @param int    $post_id  Property ID.
	 * @param string $taxonomy Taxonomy name.
	 * @return list<WP_Term>
	 */
	public static function find( int $post_id, string $taxonomy ): array {
		/**
		 * Without the filter of this class the list may have null in place of a term.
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
