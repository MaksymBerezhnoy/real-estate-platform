<?php
/**
 * Search index language.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

use PLL_Language;
use WP_Syntex\Polylang\Options\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Names the language of an index row and of a search by one rule: Polylang, otherwise the site language.
 */
final class IndexLanguage {

	/**
	 * Taxonomy in which Polylang stores the language of a post.
	 */
	public const TAXONOMY = 'language';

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
	 *
	 * @throws LanguagesLostException When Polylang cannot read its languages.
	 */
	public function of_property( int $post_id ): string {
		$language = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $post_id ) : '';

		if ( false === $language && $this->is_list_lost() ) {
			throw new LanguagesLostException( 'The languages of Polylang cannot be read.' );
		}

		return $this->code( $language );
	}

	/**
	 * Returns the language of the page.
	 *
	 * @return string
	 */
	public function current(): string {
		return $this->code( function_exists( 'pll_current_language' ) ? pll_current_language() : '' );
	}

	/**
	 * Returns the language asked for in a request, the default one when Polylang does not have it.
	 *
	 * @param mixed $language Untrusted language code.
	 * @return string
	 */
	public function requested( mixed $language ): string {
		$languages = function_exists( 'pll_languages_list' ) ? pll_languages_list() : array();

		return $this->code( in_array( $language, $languages, true ) ? $language : '' );
	}

	/**
	 * Returns the locale of a language, empty without Polylang or for a language it does not have.
	 *
	 * @param string $language Language code.
	 * @return string
	 */
	public function locale( string $language ): string {
		$found = function_exists( 'PLL' ) ? PLL()->model->get_language( $language ) : false;

		return $found instanceof PLL_Language ? $found->locale : '';
	}

	/**
	 * Checks whether Polylang has languages but could not read them: every property would then get the default one.
	 *
	 * Polylang keeps the empty list until the end of the process, so the error of the query may be gone.
	 *
	 * @return bool
	 */
	public function is_list_lost(): bool {
		if ( ! function_exists( 'PLL' ) || array() !== pll_languages_list() ) {
			return false;
		}

		/**
		 * The stubs of Polylang lose the namespace of the class.
		 *
		 * @var Options $options
		 */
		$options = PLL()->model->options;

		return ! empty( $options['default_lang'] );
	}

	/**
	 * Returns the two letters stored in the index.
	 *
	 * @param mixed $language Polylang language, empty or false when there is none.
	 * @return string
	 */
	private function code( mixed $language ): string {
		$language = is_string( $language ) ? $language : '';

		if ( '' === $language && function_exists( 'pll_default_language' ) ) {
			$language = (string) pll_default_language();
		}

		// The longer slugs pt-br and pt-pt would become one language.
		if ( strlen( $language ) > 2 && ! $this->is_long_code_reported ) {
			$this->is_long_code_reported = true;
			_doing_it_wrong( __METHOD__, 'The property index needs two-letter Polylang language codes.', '0.1.0' );
		}

		return substr( '' === $language ? $this->site_locale() : $language, 0, 2 );
	}

	/**
	 * Returns the locale from the settings. get_locale() changes inside switch_to_locale().
	 *
	 * @return string
	 */
	private function site_locale(): string {
		$locale = (string) get_option( 'WPLANG', get_site_option( 'WPLANG', '' ) );

		return '' === $locale ? 'en_US' : $locale;
	}
}
