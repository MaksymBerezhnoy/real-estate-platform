<?php
/**
 * Tests for the seeded random source.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Generator;

use MB\RealEstate\Generator\Dice;
use PHPUnit\Framework\TestCase;

/**
 * Dice tests.
 */
final class DiceTest extends TestCase {

	/**
	 * The same seed, index and aspect replay the same values.
	 *
	 * @return void
	 */
	public function test_stream_is_reproducible(): void {
		$this->assertSame( $this->draw( Dice::stream( 7, 3, 'parameters' ) ), $this->draw( Dice::stream( 7, 3, 'parameters' ) ) );
	}

	/**
	 * Another seed, index or aspect gives an independent stream.
	 *
	 * @return void
	 */
	public function test_streams_are_independent(): void {
		$base = $this->draw( Dice::stream( 7, 3, 'parameters' ) );

		$this->assertNotSame( $base, $this->draw( Dice::stream( 8, 3, 'parameters' ) ) );
		$this->assertNotSame( $base, $this->draw( Dice::stream( 7, 4, 'parameters' ) ) );
		$this->assertNotSame( $base, $this->draw( Dice::stream( 7, 3, 'address' ) ) );
	}

	/**
	 * Keys are picked in proportion to their weights; a zero weight is never picked.
	 *
	 * @return void
	 */
	public function test_pick_follows_weights(): void {
		$dice   = Dice::stream( 1, 0, 'test' );
		$counts = array(
			'common' => 0,
			'rare'   => 0,
			'never'  => 0,
		);

		for ( $draw = 0; $draw < 2000; $draw++ ) {
			++$counts[ $dice->pick(
				array(
					'common' => 90,
					'never'  => 0,
					'rare'   => 10,
				)
			) ];
		}

		$this->assertSame( 0, $counts['never'] );
		$this->assertGreaterThan( 1700, $counts['common'] );
		$this->assertGreaterThan( 100, $counts['rare'] );
	}

	/**
	 * Draws a short sequence from a stream.
	 *
	 * @param Dice $dice Stream.
	 * @return array<int, int|float>
	 */
	private function draw( Dice $dice ): array {
		return array( $dice->integer( 1, 1_000_000 ), $dice->centered( 0.0, 1.0 ), $dice->integer( 1, 1_000_000 ) );
	}
}
