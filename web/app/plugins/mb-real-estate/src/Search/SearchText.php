<?php
/**
 * Searchable text.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

defined( 'ABSPATH' ) || exit;

/**
 * Brings titles, addresses and search phrases to one spelling.
 */
final class SearchText {

	/**
	 * Length of the search_text column in characters.
	 */
	private const MAX_LENGTH = 255;

	/**
	 * U+02BC. MariaDB takes it for a letter; the other apostrophes would split a word in two.
	 */
	private const APOSTROPHE = "\u{02BC}";

	/**
	 * Signs typed instead of an apostrophe.
	 */
	private const LOOK_ALIKES = array( "'", '`', "\u{2019}", "\u{2018}", "\u{00B4}", "\u{02BB}" );

	/**
	 * Returns the searchable text of a property: the title, then the address unless the title contains it.
	 *
	 * @param string $title   Title.
	 * @param string $address Address.
	 * @return string
	 */
	public static function for_property( string $title, string $address ): string {
		$title   = self::normalize( $title );
		$address = self::normalize( $address );
		$text    = '' === $address || self::contains_words( $title, $address ) ? $title : $title . ' ' . $address;

		return rtrim( mb_substr( $text, 0, self::MAX_LENGTH, 'UTF-8' ) );
	}

	/**
	 * Checks whether a text contains a phrase as whole words: "садова, 12" does not contain "садова, 1".
	 *
	 * @param string $text   Text.
	 * @param string $phrase Phrase.
	 * @return bool
	 */
	private static function contains_words( string $text, string $phrase ): bool {
		return 1 === preg_match( '/(?<![\p{L}\p{M}\p{N}])' . preg_quote( $phrase, '/' ) . '(?![\p{L}\p{M}\p{N}])/u', $text );
	}

	/**
	 * Lowercases a text and unifies its apostrophes and spaces. InnoDB takes "_" for a letter, so it becomes a space. A search phrase must go through it too.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function normalize( string $text ): string {
		$text = str_replace( self::LOOK_ALIKES, self::APOSTROPHE, mb_strtolower( $text, 'UTF-8' ) );

		return trim( (string) preg_replace( '/[\s_]+/u', ' ', $text ) );
	}
}
