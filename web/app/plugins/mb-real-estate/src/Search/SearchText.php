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
	 * Longest part of the names of a district.
	 */
	private const MAX_DISTRICT_LENGTH = 120;

	/**
	 * Separates the names of the district from the rest: a sign that they cannot have.
	 */
	private const DISTRICT_SEPARATOR = '|';

	/**
	 * U+02BC. MariaDB takes it for a letter; the other apostrophes would split a word in two.
	 */
	private const APOSTROPHE = "\u{02BC}";

	/**
	 * Signs typed instead of an apostrophe.
	 */
	private const LOOK_ALIKES = array( "'", '`', "\u{2019}", "\u{2018}", "\u{00B4}", "\u{02BB}" );

	/**
	 * Returns the searchable text of a property: the title, the address unless the title contains it, and the district.
	 *
	 * @param string $title    Title.
	 * @param string $address  Address.
	 * @param string $district Result of for_district().
	 * @return string
	 */
	public static function for_property( string $title, string $address, string $district = '' ): string {
		$title   = self::normalize( $title );
		$address = self::normalize( $address );
		$text    = '' === $address || self::contains_words( $title, $address ) ? $title : $title . ' ' . $address;

		return rtrim( mb_substr( $text, 0, self::MAX_LENGTH - mb_strlen( $district, 'UTF-8' ), 'UTF-8' ) ) . $district;
	}

	/**
	 * Returns the end of the searchable text of every property of a district.
	 *
	 * @param string $name        Name of the district, empty for a property without one.
	 * @param string $other_names Other names, separated by commas.
	 * @return string
	 */
	public static function for_district( string $name, string $other_names ): string {
		$names = array_map(
			static fn ( string $text ): string => self::normalize( str_replace( self::DISTRICT_SEPARATOR, ' ', html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ),
			array( $name, $other_names )
		);

		if ( '' === $names[0] ) {
			return '';
		}

		return rtrim( mb_substr( ' ' . self::DISTRICT_SEPARATOR . ' ' . implode( ', ', array_filter( $names ) ), 0, self::MAX_DISTRICT_LENGTH, 'UTF-8' ) );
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
