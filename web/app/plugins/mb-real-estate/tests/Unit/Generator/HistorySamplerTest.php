<?php
/**
 * Tests for the listing history distributions.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Generator;

use DateTimeImmutable;
use MB\RealEstate\Generator\Dice;
use MB\RealEstate\Generator\History;
use MB\RealEstate\Generator\HistorySampler;
use MB\RealEstate\Generator\PropertyDraft;
use MB\RealEstate\Generator\PropertySampler;
use PHPUnit\Framework\TestCase;

/**
 * History sampler tests.
 */
final class HistorySamplerTest extends TestCase {

	private const SAMPLE_SIZE = 5000;
	private const PRICE       = 100_000;

	/**
	 * Reference date.
	 *
	 * @var DateTimeImmutable
	 */
	private DateTimeImmutable $today;

	/**
	 * Sampled histories with the listing age in days.
	 *
	 * @var array<int, array{0: History, 1: int}>
	 */
	private array $sample = array();

	/**
	 * Draws the sample.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->today = new DateTimeImmutable( '2026-12-01' );
		$sampler     = new HistorySampler( $this->today );

		for ( $index = 0; $index < self::SAMPLE_SIZE; $index++ ) {
			$history        = $sampler->sample( $this->draft(), Dice::stream( 42, $index, 'history' ) );
			$this->sample[] = array( $history, (int) $history->published->setTime( 0, 0 )->diff( $this->today )->days );
		}
	}

	/**
	 * Listings are dated from yesterday back to two years ago, in daytime, more often recently.
	 *
	 * @return void
	 */
	public function test_dates_cover_two_years_and_favor_recent(): void {
		$ages = array_column( $this->sample, 1 );

		foreach ( $this->sample as list( $history, $age ) ) {
			$this->assertGreaterThanOrEqual( 1, $age );
			$this->assertLessThanOrEqual( HistorySampler::MAX_AGE_DAYS, $age );
			$this->assertGreaterThanOrEqual( 8, (int) $history->published->format( 'G' ) );
			$this->assertLessThanOrEqual( 21, (int) $history->published->format( 'G' ) );
		}

		sort( $ages );

		$this->assertGreaterThan( 650, max( $ages ) );
		$this->assertLessThan( 250, $ages[ (int) ( self::SAMPLE_SIZE / 2 ) ] );
		// Otherwise the newest day alone would fill many pages of the catalog.
		$this->assertLessThan( 0.01 * self::SAMPLE_SIZE, max( array_count_values( $ages ) ) );
	}

	/**
	 * A few listings are drafts; sold properties are published and more common among old listings.
	 *
	 * @return void
	 */
	public function test_statuses_follow_the_age(): void {
		$drafts = 0;
		$sold   = array(
			'new' => array(),
			'old' => array(),
		);

		foreach ( $this->sample as list( $history, $age ) ) {
			$drafts += (int) $history->is_draft;

			$this->assertFalse( $history->is_draft && $history->is_sold );

			$sold[ $age < 365 ? 'new' : 'old' ][] = (int) $history->is_sold;
		}

		$share = static fn ( array $flags ): float => array_sum( $flags ) / count( $flags );

		$this->assertGreaterThan( 0.01 * self::SAMPLE_SIZE, $drafts );
		$this->assertLessThan( 0.06 * self::SAMPLE_SIZE, $drafts );
		$this->assertGreaterThan( 0.04, $share( $sold['new'] ) );
		$this->assertGreaterThan( 2 * $share( $sold['new'] ), $share( $sold['old'] ) );
	}

	/**
	 * A reduced price has a higher previous price on the price step, and only an older listing has one.
	 *
	 * @return void
	 */
	public function test_previous_price_is_a_plausible_reduction(): void {
		$reduced = 0;

		foreach ( $this->sample as list( $history, $age ) ) {
			if ( 0 === $history->previous_price ) {
				continue;
			}

			++$reduced;

			$this->assertGreaterThanOrEqual( HistorySampler::REDUCTION_MIN_AGE_DAYS, $age );
			$this->assertGreaterThan( self::PRICE, $history->previous_price );
			$this->assertLessThan( self::PRICE * 1.2, $history->previous_price );
			$this->assertSame( 0, $history->previous_price % PropertySampler::PRICE_STEP );
		}

		$this->assertGreaterThan( 0.12 * self::SAMPLE_SIZE, $reduced );
		$this->assertLessThan( 0.25 * self::SAMPLE_SIZE, $reduced );
	}

	/**
	 * The same stream and reference date give the same history; another date shifts it.
	 *
	 * @return void
	 */
	public function test_sample_is_reproducible(): void {
		$sampler = new HistorySampler( $this->today );
		$later   = new HistorySampler( $this->today->modify( '+10 days' ) );

		$this->assertEquals( $this->sample[5][0], $sampler->sample( $this->draft(), Dice::stream( 42, 5, 'history' ) ) );
		$this->assertEquals(
			$this->sample[5][0]->published->modify( '+10 days' ),
			$later->sample( $this->draft(), Dice::stream( 42, 5, 'history' ) )->published
		);
	}

	/**
	 * Builds a property with a round price.
	 *
	 * @return PropertyDraft
	 */
	private function draft(): PropertyDraft {
		return new PropertyDraft( 'apartment', 'podilskyi', 'svitlytsia', 2, 60.0, self::PRICE, 3, 9 );
	}
}
