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
		add_filter( 'pre_term_link', array( $this, 'skip_missing_parents' ), 10, 2 );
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
	 * Gives a location without one of its parents a link such as ?mbre_location=podil: a pretty one needs their slugs.
	 *
	 * @param mixed $structure Permalink structure, false with plain permalinks.
	 * @param mixed $term      Term, for WordPress any object.
	 * @return mixed
	 */
	public function skip_missing_parents( mixed $structure, mixed $term ): mixed {
		if ( empty( $structure ) || ! $term instanceof WP_Term || Location::TAXONOMY !== $term->taxonomy ) {
			return $structure;
		}

		foreach ( get_ancestors( $term->term_id, Location::TAXONOMY, 'taxonomy' ) as $parent_id ) {
			if ( ! get_term( $parent_id, Location::TAXONOMY ) instanceof WP_Term ) {
				return '';
			}
		}

		return $structure;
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
	 * Returns the main term. Of several terms the oldest one, with the lowest ID, wins, also in the search index.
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

	/**
	 * Returns the district, the same one as in the search index.
	 *
	 * @param int $post_id Property ID.
	 * @return WP_Term|null Null when the property has no location or only a city.
	 */
	public static function district( int $post_id ): ?WP_Term {
		$district_id = self::main_district_id( $post_id );
		$district    = 0 === $district_id ? null : get_term( $district_id, Location::TAXONOMY );

		return $district instanceof WP_Term ? $district : null;
	}

	/**
	 * Returns the ID of the district. Of several districts the lowest ID wins.
	 *
	 * @param int $post_id Property ID.
	 * @return int 0 when the property has no location or only a city.
	 */
	public static function main_district_id( int $post_id ): int {
		$district_ids = array_filter( array_map( array( self::class, 'district_id' ), self::find( $post_id, Location::TAXONOMY ) ) );

		return array() === $district_ids ? 0 : min( $district_ids );
	}

	/**
	 * Returns the ID of the district a location is or belongs to: the second level of the taxonomy.
	 *
	 * @param WP_Term $location Location.
	 * @return int 0 for a city.
	 */
	public static function district_id( WP_Term $location ): int {
		$path = array( $location->term_id, ...get_ancestors( $location->term_id, Location::TAXONOMY, 'taxonomy' ) );

		return (int) ( $path[ count( $path ) - 2 ] ?? 0 );
	}

	/**
	 * Primes the parents of the locations, all of one level with one query.
	 *
	 * @param int[] $post_ids Property IDs, with their terms in the cache.
	 * @return bool False when the parents of a level could not be read.
	 */
	public static function prime_parents( array $post_ids ): bool {
		global $wpdb;

		$terms  = array_merge( ...array_map( static fn ( int $post_id ): array => self::find( $post_id, Location::TAXONOMY ), array_values( $post_ids ) ) );
		$primed = array();

		while ( true ) {
			$parent_ids = array_map( static fn ( mixed $term ): int => $term instanceof WP_Term ? $term->parent : 0, $terms );
			$parent_ids = array_diff( array_unique( array_filter( $parent_ids ) ), $primed );

			if ( array() === $parent_ids ) {
				return true;
			}

			// Cached parents need no query, and the error of an earlier one would still be here.
			$wpdb->flush();
			_prime_term_caches( $parent_ids, false );

			// Before any other read: the next query removes the error.
			if ( '' !== $wpdb->last_error ) {
				return false;
			}

			$primed = array( ...$primed, ...$parent_ids );
			$terms  = array_map( 'get_term', $parent_ids );
		}
	}

	/**
	 * Returns the slug of a term in the default language: a translated term has a slug of its own.
	 *
	 * @param WP_Term $term Term.
	 * @return string
	 */
	public static function original_slug( WP_Term $term ): string {
		$original = null;

		if ( function_exists( 'pll_get_term' ) && function_exists( 'pll_default_language' ) ) {
			$original = get_term( (int) pll_get_term( $term->term_id, (string) pll_default_language() ), $term->taxonomy );
		}

		return $original instanceof WP_Term ? $original->slug : $term->slug;
	}
}
