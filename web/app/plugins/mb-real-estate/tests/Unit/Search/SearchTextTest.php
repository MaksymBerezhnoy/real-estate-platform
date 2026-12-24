<?php
/**
 * Tests for the searchable text.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Search;

use MB\RealEstate\Search\SearchText;
use PHPUnit\Framework\TestCase;

/**
 * Searchable text tests.
 */
final class SearchTextTest extends TestCase {

	/**
	 * Case, apostrophes and whitespace do not distinguish two spellings.
	 *
	 * @dataProvider provide_spellings
	 *
	 * @param string $text     Source text.
	 * @param string $expected Normalized text.
	 * @return void
	 */
	public function test_spellings_are_normalized( string $text, string $expected ): void {
		$this->assertSame( $expected, SearchText::normalize( $text ) );
	}

	/**
	 * Provides source and normalized texts.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function provide_spellings(): array {
		return array(
			'Ukrainian capitals' => array( 'Вулиця ЇЖАКЕВИЧА, 12', 'вулиця їжакевича, 12' ),
			'U+2019'             => array( "Лук\u{2019}янівська", "лук\u{02BC}янівська" ),
			'U+02BC'             => array( "Лук\u{02BC}янівська", "лук\u{02BC}янівська" ),
			'ASCII apostrophe'   => array( "Лук'янівська", "лук\u{02BC}янівська" ),
			'other look-alikes'  => array( "\u{2018} ` \u{00B4} \u{02BB}", "\u{02BC} \u{02BC} \u{02BC} \u{02BC}" ),
			'underscores'        => array( '_Жуля_Верна_', 'жуля верна' ),
			'spaces'             => array( "  Жуля \n Верна ", 'жуля верна' ),
		);
	}

	/**
	 * The text is the title followed by the address, unless the title contains it.
	 *
	 * @return void
	 */
	public function test_title_and_address_are_joined(): void {
		$this->assertSame( 'будинок вулиця садова, 3', SearchText::for_property( 'Будинок', 'вулиця Садова, 3' ) );
		$this->assertSame( 'будинок', SearchText::for_property( 'Будинок', '' ) );
		$this->assertSame( "будинок, вулиця сім\u{02BC}ї хохлових, 8", SearchText::for_property( "Будинок, вулиця Сім'ї Хохлових, 8", "вулиця сім\u{2019}ї  хохлових, 8" ) );
		$this->assertSame( 'будинок, вулиця садова, 12 вулиця садова, 1', SearchText::for_property( 'Будинок, вулиця Садова, 12', 'вулиця Садова, 1' ) );
		$this->assertSame( 'будинок, садова, 8 вулиця садова, 8', SearchText::for_property( 'Будинок, Садова, 8', 'вулиця Садова, 8' ) );
	}

	/**
	 * The names of the district come last, behind a sign that no name has.
	 *
	 * @return void
	 */
	public function test_district_is_a_part_of_the_text(): void {
		$district = SearchText::for_district( 'Оболонський район', 'Оболонь' );

		$this->assertSame( ' | оболонський район, оболонь', $district );
		$this->assertSame( ' | печерський район', SearchText::for_district( 'Печерський район', '' ) );
		$this->assertSame( " | солом\u{02BC}янський район", SearchText::for_district( "Солом\u{2019}янський | район", ' ' ) );
		$this->assertSame( '', SearchText::for_district( '', 'Оболонь' ) );
		$this->assertSame( 'будинок вулиця садова, 3 | оболонський район, оболонь', SearchText::for_property( 'Будинок', 'вулиця Садова, 3', $district ) );
	}

	/**
	 * A long title does not push the district out of the column, and a long district does not push out the title.
	 *
	 * @return void
	 */
	public function test_district_fits_next_to_a_long_title(): void {
		$text = SearchText::for_property( str_repeat( 'Ж', 300 ), 'Садова', SearchText::for_district( 'Печерський район', '' ) );

		$this->assertSame( 255, mb_strlen( $text, 'UTF-8' ) );
		$this->assertStringEndsWith( 'ж | печерський район', $text );
		$this->assertSame( 120, mb_strlen( SearchText::for_district( str_repeat( 'Ж', 200 ), 'Садова' ), 'UTF-8' ) );
	}

	/**
	 * A long text is cut to the column length in characters, not bytes.
	 *
	 * @return void
	 */
	public function test_text_fits_the_column(): void {
		$this->assertSame( str_repeat( 'ж', 255 ), SearchText::for_property( str_repeat( 'Ж', 300 ), 'Садова' ) );
	}
}
