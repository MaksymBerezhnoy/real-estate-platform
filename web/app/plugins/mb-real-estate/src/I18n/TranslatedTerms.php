<?php
/**
 * Terms in the language of the request.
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
	 * Returns the translation of a term into the current language, or the same term when there is none.
	 *
	 * @param int $term_id Term ID.
	 * @return int
	 */
	public static function find( int $term_id ): int {
		$translation = function_exists( 'pll_get_term' ) ? (int) pll_get_term( $term_id ) : 0;

		return 0 === $translation ? $term_id : $translation;
	}
}
