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
		$translation = function_exists( 'pll_get_term' ) ? (int) pll_get_term( $term_id, $language ) : 0;

		return 0 === $translation ? $term_id : $translation;
	}
}
