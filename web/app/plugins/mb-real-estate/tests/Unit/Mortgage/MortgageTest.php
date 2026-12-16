<?php
/**
 * Tests for the mortgage calculation.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Mortgage;

use MB\RealEstate\Card\Figures;
use MB\RealEstate\Mortgage\Mortgage;
use PHPUnit\Framework\TestCase;

/**
 * Mortgage tests. The script of the calculator block is tested with the same examples.
 */
final class MortgageTest extends TestCase {

	/**
	 * Every shared example gives the same figures as the script.
	 *
	 * @return void
	 */
	public function test_shared_examples(): void {
		foreach ( self::examples( 'mortgages' ) as $example ) {
			$mortgage = new Mortgage( $example['price'], $example['down'], $example['years'], (float) $example['rate'] );

			$this->assertSame(
				array( $example['downPayment'], $example['loan'], $example['monthlyPayment'] ),
				array( $mortgage->down_payment, $mortgage->loan, $mortgage->monthly_payment ),
				(string) json_encode( $example ) // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- WordPress is not loaded.
			);
		}
	}

	/**
	 * A price alone is enough: the other parameters have defaults.
	 *
	 * @return void
	 */
	public function test_default_parameters(): void {
		$this->assertEquals( new Mortgage( 118_000, 30, 15, 15.0 ), new Mortgage( 118_000 ) );
	}

	/**
	 * Money looks the same as in the script.
	 *
	 * @return void
	 */
	public function test_money_matches_the_script(): void {
		foreach ( self::examples( 'money' ) as $example ) {
			$this->assertSame( $example['text'], Figures::money( $example['amount'] ) );
		}
	}

	/**
	 * Returns a group of the examples shared with calculation.test.mjs.
	 *
	 * @param string $group Group name.
	 * @return non-empty-list<array<string, mixed>>
	 */
	private static function examples( string $group ): array {
		$json = (string) file_get_contents( __DIR__ . '/../../fixtures/mortgage-examples.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.

		return json_decode( $json, true, 512, JSON_THROW_ON_ERROR )[ $group ];
	}
}
