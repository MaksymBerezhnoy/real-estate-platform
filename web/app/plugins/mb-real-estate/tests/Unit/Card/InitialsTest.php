<?php
/**
 * Tests for the initials of a name.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Card;

use MB\RealEstate\Card\Initials;
use PHPUnit\Framework\TestCase;

/**
 * Initials tests.
 */
final class InitialsTest extends TestCase {

	/**
	 * Two words give two first letters, one word gives its two letters.
	 *
	 * @dataProvider names
	 *
	 * @param string $name     Name.
	 * @param string $expected Initials.
	 * @return void
	 */
	public function test_initials( string $name, string $expected ): void {
		$this->assertSame( $expected, Initials::of( $name ) );
	}

	/**
	 * Returns names with their initials.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function names(): array {
		return array(
			'two words'      => array( 'Каштан Нерухомість', 'КН' ),
			'more words'     => array( 'Ключі та Двері', 'КТ' ),
			'one word'       => array( 'Світлиця', 'СВ' ),
			'number'         => array( 'Квартал 44', 'К4' ),
			'lower case'     => array( 'їжак євро', 'ЇЄ' ),
			'quotes, hyphen' => array( '  «Дім-Сад» & Co', 'ДС' ),
			'apostrophe'     => array( "Об'єкт", 'ОБ' ),
			'apostrophe in'  => array( 'П’ять Зірок', 'ПЗ' ),
			'one letter'     => array( 'Я', 'Я' ),
			'no letters'     => array( '«»', '' ),
			'empty'          => array( '', '' ),
			'broken UTF-8'   => array( "\xC3\x28", '' ),
		);
	}
}
