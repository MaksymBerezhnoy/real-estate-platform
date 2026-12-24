<?php
/**
 * Cover planner tests.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Generator;

use DateTimeImmutable;
use MB\RealEstate\Generator\CoverPlanner;
use MB\RealEstate\Generator\Dice;
use MB\RealEstate\Generator\HistorySampler;
use MB\RealEstate\Generator\PropertySampler;
use MB\RealEstate\Generator\Reference;
use PHPUnit\Framework\TestCase;

/**
 * Cover planner tests.
 */
final class CoverPlannerTest extends TestCase {

	private const SEED  = 42;
	private const COUNT = 300;

	/**
	 * Neighbours in the list of the newest properties of a type have different covers, as long as there are photos.
	 *
	 * @return void
	 */
	public function test_neighbours_have_different_covers(): void {
		// Repository root: Generator -> Unit -> tests -> mb-real-estate -> plugins -> app -> web -> root.
		$sampler  = new PropertySampler( Reference::from_directory( dirname( __DIR__, 7 ) . '/data' ) );
		$history  = new HistorySampler( new DateTimeImmutable( '2026-12-01' ) );
		$photos   = array(
			'living-room'  => 30,
			'house-facade' => 7,
		);
		$covers   = ( new CoverPlanner( $sampler, $history ) )->plan( self::COUNT, self::SEED, $photos );
		$listings = array();

		for ( $index = 0; $index < self::COUNT; $index++ ) {
			$draft   = $sampler->sample( Dice::stream( self::SEED, $index, 'parameters' ) );
			$listing = $history->sample( $draft, Dice::stream( self::SEED, $index, 'history' ) );

			$this->assertSame( ! $listing->is_draft && ! $listing->is_sold, isset( $covers[ $index ] ), 'Only what the catalog shows.' );

			if ( isset( $covers[ $index ] ) ) {
				$listings[ $draft->type ][ $listing->published->format( 'c' ) ] = $covers[ $index ];
			}
		}

		foreach ( array(
			PropertySampler::APARTMENT => 30,
			PropertySampler::HOUSE     => 7,
		) as $type => $size ) {
			krsort( $listings[ $type ] );
			$newest = array_slice( array_values( $listings[ $type ] ), 0, $size );

			$this->assertCount( $size, array_unique( $newest ), $type );
			$this->assertLessThan( $size, max( $newest ) );
		}

		$this->assertSame( array(), ( new CoverPlanner( $sampler, $history ) )->plan( self::COUNT, self::SEED, array() ), 'A set without these photos.' );
	}
}
