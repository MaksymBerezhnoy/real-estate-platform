<?php
/**
 * Searchable text.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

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
	 * Returns the searchable text of a property.
	 *
	 * @param string $title   Title.
	 * @param string $address Address.
	 * @return string
	 */
	public static function for_property( string $title, string $address ): string {
		return rtrim( mb_substr( self::normalize( $title . ' ' . $address ), 0, self::MAX_LENGTH, 'UTF-8' ) );
	}

	/**
	 * Lowercases a text and unifies its apostrophes and spaces.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function normalize( string $text ): string {
		$text = str_replace( array( "'", "\u{2019}" ), self::APOSTROPHE, mb_strtolower( $text, 'UTF-8' ) );

		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}
}
