<?php
/**
 * Search phrase.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

/**
 * Splits a phrase into the words that the FULLTEXT index finds and the words checked row by row.
 *
 * Every word of the phrase must start some word of the property's text, whichever way it is checked.
 */
final class SearchPhrase {

	/**
	 * Shortest word in the FULLTEXT index: innodb_ft_min_token_size, 3 by default.
	 */
	private const MIN_LENGTH = 3;

	private const MAX_WORDS = 10;

	/**
	 * Words that InnoDB leaves out of the index: INFORMATION_SCHEMA.INNODB_FT_DEFAULT_STOPWORD, from three letters.
	 */
	private const STOPWORDS = array( 'about', 'are', 'com', 'for', 'from', 'how', 'that', 'the', 'this', 'was', 'what', 'when', 'where', 'who', 'will', 'with', 'und', 'www' );

	/**
	 * Words of many titles and addresses. The index would return most of the table for them, so
	 * next to a rarer word they are checked only in the rows that it finds.
	 */
	private const COMMON = array( 'вулиця', 'проспект', 'провулок', 'бульвар', 'площа', 'набережна', 'шосе', 'кімнатна', 'квартира', 'будинок', 'street', 'avenue', 'lane', 'boulevard', 'room', 'apartment', 'house' );

	/**
	 * Constructor.
	 *
	 * @param array<int, string> $indexed Words for the FULLTEXT index.
	 * @param array<int, string> $checked Words to check in the rows found.
	 */
	private function __construct(
		private readonly array $indexed,
		private readonly array $checked,
	) {
	}

	/**
	 * Splits a phrase. Everything except letters and digits separates words, so no operator of the
	 * boolean mode or of a regular expression gets through.
	 *
	 * @param string $text Text after SearchText::normalize().
	 * @return self
	 */
	public static function parse( string $text ): self {
		$words   = preg_split( '/[^\p{L}\p{M}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		$words   = array_slice( array_values( array_unique( false === $words ? array() : $words ) ), 0, self::MAX_WORDS );
		$indexed = array_values( array_filter( $words, array( self::class, 'is_indexed' ) ) );
		$rare    = array_values( array_filter( $indexed, static fn ( string $word ): bool => ! self::is_common( $word ) ) );
		$indexed = array() === $rare ? $indexed : $rare;

		return new self( $indexed, array_values( array_diff( $words, $indexed ) ) );
	}

	/**
	 * Returns the expression for MATCH ... AGAINST in the boolean mode.
	 *
	 * @return string Empty when no word is in the index.
	 */
	public function boolean_query(): string {
		return implode( ' ', array_map( static fn ( string $word ): string => "+$word*", $this->indexed ) );
	}

	/**
	 * Returns regular expressions that a row must match. LIKE cannot tell where a word starts.
	 *
	 * A number is compared as a whole: house 12 is not house 120.
	 *
	 * @return array<int, string>
	 */
	public function patterns(): array {
		return array_map(
			static fn ( string $word ): string => '(?<![\p{L}\p{M}\p{N}])' . $word . ( ctype_digit( $word ) ? '(?!\p{N})' : '' ),
			$this->checked
		);
	}

	/**
	 * Checks whether the FULLTEXT index holds a word.
	 *
	 * @param string $word Word.
	 * @return bool
	 */
	private static function is_indexed( string $word ): bool {
		return mb_strlen( $word, 'UTF-8' ) >= self::MIN_LENGTH && ! in_array( $word, self::STOPWORDS, true );
	}

	/**
	 * Checks whether a word is a common one or its beginning ("вул").
	 *
	 * @param string $word Word.
	 * @return bool
	 */
	private static function is_common( string $word ): bool {
		foreach ( self::COMMON as $common ) {
			if ( str_starts_with( $common, $word ) ) {
				return true;
			}
		}

		return false;
	}
}
