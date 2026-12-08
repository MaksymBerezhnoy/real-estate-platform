<?php
/**
 * Search index language.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

/**
 * Names the language of an index row and of a search by one rule: Polylang, otherwise the site language.
 */
final class IndexLanguage {

	/**
	 * Whether a long language code was reported: once is enough for a whole rebuild.
	 *
	 * @var bool
	 */
	private bool $is_long_code_reported = false;

	/**
	 * Returns the language of a property.
	 *
	 * @param int $post_id Property ID.
	 * @return string
	 */
	public function of_property( int $post_id ): string {
		return $this->code( function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $post_id ) : '' );
	}

	/**
	 * Returns the language of the request.
	 *
	 * @return string
	 */
	public function current(): string {
		return $this->code( function_exists( 'pll_current_language' ) ? pll_current_language() : '' );
	}

	/**
	 * Returns the code stored in the index.
	 *
	 * The column holds two letters and a longer code is cut. For a Polylang slug that is reported,
	 * because two languages (pt-br and pt-pt) would become one.
	 *
	 * @param mixed $language Polylang language, empty or false when there is none.
	 * @return string
	 */
	private function code( mixed $language ): string {
		$language = is_string( $language ) ? $language : '';

		// Polylang changes get_locale() with the language of the request, so it is not used there.
		if ( '' === $language && function_exists( 'pll_default_language' ) ) {
			$language = (string) pll_default_language();
		}

		if ( strlen( $language ) > 2 && ! $this->is_long_code_reported ) {
			$this->is_long_code_reported = true;
			_doing_it_wrong( __METHOD__, 'The property index needs two-letter Polylang language codes.', '0.1.0' );
		}

		return substr( '' === $language ? get_locale() : $language, 0, 2 );
	}
}
