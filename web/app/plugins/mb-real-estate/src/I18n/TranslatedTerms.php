<?php
/**
 * Terms in another language.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the translation of a term.
 */
final class TranslatedTerms {

	/**
	 * Returns the translation of a term, or the same term when there is none.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $language Language of the translation.
	 * @return int
	 */
	public static function find( int $term_id, string $language ): int {
		return self::read( $term_id, $language ) ?? $term_id;
	}

	/**
	 * Returns the same as find(), or null when the translation could not be read.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $language Language of the translation.
	 * @return int|null
	 */
	public static function read( int $term_id, string $language ): ?int {
		global $wpdb;

		if ( 0 === $term_id || ! function_exists( 'pll_get_term' ) ) {
			return $term_id;
		}

		// A cached translation needs no query, and the error of somebody else's earlier query would still be here.
		$wpdb->flush();
		$translation = (int) pll_get_term( $term_id, $language );

		if ( 0 !== $translation ) {
			return $translation;
		}

		if ( '' === $wpdb->last_error ) {
			return $term_id;
		}

		// WordPress has cached the empty result, and a persistent cache would keep it. Polylang stores both as terms of a term.
		clean_object_term_cache( $term_id, 'term' );

		return null;
	}
}
