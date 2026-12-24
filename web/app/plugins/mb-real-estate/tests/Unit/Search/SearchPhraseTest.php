<?php
/**
 * Tests for the search phrase.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Search;

use MB\RealEstate\Search\SearchPhrase;
use PHPUnit\Framework\TestCase;

/**
 * Search phrase tests.
 */
final class SearchPhraseTest extends TestCase {

	private const START = '(?<![\p{L}\p{M}\p{N}])';

	/**
	 * Words go to the index or to the check of the rows found.
	 *
	 * @dataProvider provide_phrases
	 *
	 * @param string             $text     Normalized phrase.
	 * @param string             $query    Boolean query.
	 * @param array<int, string> $patterns Patterns without the word start.
	 * @return void
	 */
	public function test_phrase_is_split( string $text, string $query, array $patterns ): void {
		$phrase = SearchPhrase::parse( $text );

		$this->assertSame( $query, $phrase->boolean_query() );
		$this->assertSame( array_map( static fn ( string $pattern ): string => self::START . $pattern, $patterns ), $phrase->patterns() );
	}

	/**
	 * Provides phrases.
	 *
	 * @return array<string, array{string, string, array<int, string>}>
	 */
	public static function provide_phrases(): array {
		return array(
			'empty'                => array( '', '', array() ),
			'only signs'           => array( '+-*"()~<>@%_\\', '', array() ),
			'two words'            => array( 'жуля верна', '+жуля* +верна*', array() ),
			'apostrophe'           => array( "лук\u{02BC}ян", "+лук\u{02BC}ян*", array() ),
			'house number'         => array( 'садова, 12', '+садова*', array( '12(?!\p{N})' ) ),
			'three-digit number'   => array( 'садова 120', '+садова*', array( '120(?!\p{N})' ) ),
			'number and letter'    => array( '12а', '+12а*', array() ),
			'short word'           => array( 'протасів яр', '+протасів*', array( 'яр' ) ),
			'stopword'             => array( 'the park', '+park*', array( 'the' ) ),
			'operators'            => array( '-садова* "верна" +(x) @5', '+садова* +верна*', array( 'x', '5(?!\p{N})' ) ),
			'common next to rare'  => array( 'вул. садова', '+садова*', array( 'вул' ) ),
			'district'             => array( 'оболонський район', '+оболонський*', array( 'район' ) ),
			'only common'          => array( 'вулиця', '+вулиця*', array() ),
			'common next to short' => array( '2-кімнатна', '+кімнатна*', array( '2(?!\p{N})' ) ),
			'repeated'             => array( 'верна верна', '+верна*', array() ),
			'too many words'       => array( 'a b c d e f g h i j k l', '', array( 'a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j' ) ),
		);
	}
}
