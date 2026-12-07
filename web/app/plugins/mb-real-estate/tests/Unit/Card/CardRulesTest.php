<?php
/**
 * Tests for the card rules that do not need WordPress.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Card;

use DateTimeImmutable;
use DateTimeZone;
use MB\RealEstate\Card\AgeUnit;
use MB\RealEstate\Card\Badge;
use MB\RealEstate\Card\Figures;
use MB\RealEstate\Card\ListingAge;
use PHPUnit\Framework\TestCase;

/**
 * Card rules tests.
 */
final class CardRulesTest extends TestCase {

	/**
	 * Thousands are separated by a non-breaking space.
	 *
	 * @return void
	 */
	public function test_money_groups_thousands(): void {
		$this->assertSame( '$950', Figures::money( 950 ) );
		$this->assertSame( "\$1\u{00A0}118\u{00A0}000", Figures::money( 1_118_000 ) );
	}

	/**
	 * The price per square meter is rounded, and 0 when it cannot be calculated.
	 *
	 * @return void
	 */
	public function test_price_per_meter(): void {
		$this->assertSame( 1903, Figures::price_per_meter( 118_000, 62.0 ) );
		$this->assertSame( 0, Figures::price_per_meter( 118_000, 0.0 ) );
		$this->assertSame( 0, Figures::price_per_meter( 0, 62.0 ) );
	}

	/**
	 * An apartment shows its floor, with the total only when the total is known.
	 *
	 * @return void
	 */
	public function test_floor_of_total(): void {
		$this->assertSame( '5/9', Figures::floor_of_total( 5, 9 ) );
		$this->assertSame( '5', Figures::floor_of_total( 5, 0 ) );
	}

	/**
	 * A reduced price wins over a fresh listing, which is new today and yesterday only.
	 *
	 * @return void
	 */
	public function test_badge(): void {
		$this->assertSame( Badge::PriceReduced, Badge::choose( 100, 120, 0 ) );
		$this->assertSame( Badge::PriceReduced, Badge::choose( 100, 120, 90 ) );
		$this->assertSame( Badge::Fresh, Badge::choose( 100, 0, 1 ) );
		$this->assertSame( Badge::Fresh, Badge::choose( 100, 100, 0 ) );
		$this->assertNull( Badge::choose( 0, 120, 90 ) );
		$this->assertNull( Badge::choose( 100, 0, 2 ) );
		$this->assertNull( Badge::choose( 100, 0, null ) );
	}

	/**
	 * The unit grows with the age.
	 *
	 * @dataProvider ages
	 *
	 * @param int     $days  Days since the publication.
	 * @param AgeUnit $unit  Expected unit.
	 * @param int     $count Expected number of units.
	 * @return void
	 */
	public function test_age_units( int $days, AgeUnit $unit, int $count ): void {
		$now = new DateTimeImmutable( '2026-12-07 12:00:00' );
		$age = ListingAge::between( $now->modify( "-$days days" ), $now );

		$this->assertSame( array( $days, $unit, $count ), array( $age->days, $age->unit, $age->count ) );
	}

	/**
	 * Returns ages around every change of unit.
	 *
	 * @return array<int, array{0: int, 1: AgeUnit, 2: int}>
	 */
	public static function ages(): array {
		return array(
			array( 0, AgeUnit::Day, 0 ),
			array( 1, AgeUnit::Day, 1 ),
			array( 6, AgeUnit::Day, 6 ),
			array( 7, AgeUnit::Week, 1 ),
			array( 13, AgeUnit::Week, 1 ),
			array( 14, AgeUnit::Week, 2 ),
			array( 29, AgeUnit::Week, 4 ),
			array( 30, AgeUnit::Month, 1 ),
			array( 60, AgeUnit::Month, 2 ),
			array( 364, AgeUnit::Month, 12 ),
			array( 365, AgeUnit::Year, 1 ),
			array( 729, AgeUnit::Year, 1 ),
			array( 730, AgeUnit::Year, 2 ),
		);
	}

	/**
	 * Days are calendar days in the time zone of "now", and the future counts as today.
	 *
	 * @return void
	 */
	public function test_age_counts_calendar_days(): void {
		$kyiv = new DateTimeZone( 'Europe/Kyiv' );
		$now  = new DateTimeImmutable( '2026-12-07 00:30:00', $kyiv );

		$this->assertSame( 1, ListingAge::between( new DateTimeImmutable( '2026-12-06 23:50:00', $kyiv ), $now )->days );
		$this->assertSame( 0, ListingAge::between( new DateTimeImmutable( '2026-12-06 22:10:00 UTC' ), $now )->days );
		$this->assertSame( 0, ListingAge::between( $now->modify( '+3 days' ), $now )->days );

		// The night of 29 March 2026 is an hour shorter in Kyiv.
		$after_change = new DateTimeImmutable( '2026-03-30 00:10:00', $kyiv );
		$this->assertSame( 1, ListingAge::between( new DateTimeImmutable( '2026-03-29 00:10:00', $kyiv ), $after_change )->days );
	}
}
