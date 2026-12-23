<?php
/**
 * English versions of generated content.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Generator;

use MB\RealEstate\I18n\LanguageSetup;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Links Ukrainian terms and properties to their English versions through Polylang.
 */
final class EnglishVersions {

	public const LANGUAGE = 'en';

	/**
	 * Checks whether the site has both languages, Ukrainian by default: a new term gets the default one.
	 *
	 * @return bool
	 */
	public static function are_possible(): bool {
		return function_exists( 'pll_languages_list' )
			&& LanguageSetup::DEFAULT_LANGUAGE === pll_default_language()
			&& in_array( self::LANGUAGE, pll_languages_list(), true );
	}

	/**
	 * Returns the English version of a term.
	 *
	 * @param int $term_id Ukrainian term ID.
	 * @return int 0 when there is none.
	 */
	public static function of_term( int $term_id ): int {
		return (int) pll_get_term( $term_id, self::LANGUAGE );
	}

	/**
	 * Links two terms.
	 *
	 * @param int $ukrainian Ukrainian term ID.
	 * @param int $english   English term ID.
	 * @return void
	 *
	 * @throws RuntimeException When the link is not saved.
	 */
	public static function link_terms( int $ukrainian, int $english ): void {
		pll_set_term_language( $ukrainian, LanguageSetup::DEFAULT_LANGUAGE );
		pll_set_term_language( $english, self::LANGUAGE );
		pll_save_term_translations( self::pair( $ukrainian, $english ) );

		// Polylang does not report a failure.
		if ( self::of_term( $ukrainian ) !== $english ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( sprintf( 'The terms %d and %d cannot be linked.', $ukrainian, $english ) );
		}
	}

	/**
	 * Links two properties that have their languages. Both must be complete and equal: Polylang then has nothing to copy.
	 *
	 * @param int $ukrainian Ukrainian property ID.
	 * @param int $english   English property ID.
	 * @return void
	 *
	 * @throws RuntimeException When the link is not saved.
	 */
	public static function link_properties( int $ukrainian, int $english ): void {
		pll_save_post_translations( self::pair( $ukrainian, $english ) );

		if ( (int) pll_get_post( $ukrainian, self::LANGUAGE ) !== $english ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( sprintf( 'The properties %d and %d cannot be linked.', $ukrainian, $english ) );
		}
	}

	/**
	 * Returns the IDs by language.
	 *
	 * @param int $ukrainian Ukrainian ID.
	 * @param int $english   English ID.
	 * @return array<string, int>
	 */
	private static function pair( int $ukrainian, int $english ): array {
		return array(
			LanguageSetup::DEFAULT_LANGUAGE => $ukrainian,
			self::LANGUAGE                  => $english,
		);
	}
}
