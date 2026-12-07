<?php
/**
 * Tests for the description picker.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Generator;

use MB\RealEstate\Generator\Descriptions;
use MB\RealEstate\Generator\Dice;
use MB\RealEstate\Generator\PropertyDraft;
use MB\RealEstate\Generator\PropertySampler;
use MB\RealEstate\Generator\Reference;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Description tests, run against the reference data in the repository.
 */
final class DescriptionsTest extends TestCase {

	private const SAMPLE_SIZE = 3000;

	/**
	 * Reference data.
	 *
	 * @var Reference
	 */
	private static Reference $reference;

	/**
	 * Description picker, loaded once: the file takes a moment to parse.
	 *
	 * @var Descriptions
	 */
	private static Descriptions $descriptions;

	/**
	 * Loads the reference data.
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void {
		// Repository root: Generator -> Unit -> tests -> mb-real-estate -> plugins -> app -> web -> root.
		$directory          = dirname( __DIR__, 7 ) . '/data';
		self::$reference    = Reference::from_directory( $directory );
		self::$descriptions = Descriptions::from_directory( $directory );
	}

	/**
	 * Every property the sampler can produce gets a text with known features.
	 *
	 * @return void
	 */
	public function test_every_sampled_property_gets_a_description(): void {
		$sampler = new PropertySampler( self::$reference );
		$texts   = array();

		for ( $index = 0; $index < self::SAMPLE_SIZE; $index++ ) {
			$draft       = $sampler->sample( Dice::stream( 42, $index, 'parameters' ) );
			$description = self::$descriptions->pick( $draft, Dice::stream( 42, $index, 'description' ) );
			$texts[]     = $description['text'];

			$this->assertGreaterThan( 200, mb_strlen( $description['text'] ) );
			$this->assertSame( array(), array_diff( $description['features'], array_keys( self::$reference->features ) ) );

			if ( PropertySampler::APARTMENT === $draft->type && in_array( 'low_rise_building', $description['features'], true ) ) {
				$this->assertLessThanOrEqual( 5, $draft->floors_total );
			}
		}

		// 350 texts exist; a large sample must use most of them.
		$this->assertGreaterThan( 250, count( array_unique( $texts ) ) );
	}

	/**
	 * A text about a top floor is never given to a ground-floor apartment, and the reverse.
	 *
	 * @return void
	 */
	public function test_floor_claims_are_respected(): void {
		$ground = $this->texts( new PropertyDraft( 'apartment', 'podilskyi', 'svitlytsia', 2, 60.0, 90000, 1, 16 ) );
		$top    = $this->texts( new PropertyDraft( 'apartment', 'podilskyi', 'svitlytsia', 2, 60.0, 90000, 16, 16 ) );

		$this->assertNotSame( array(), array_diff( $ground, $top ) );
		$this->assertNotSame( array(), array_diff( $top, $ground ) );
	}

	/**
	 * The same stream gives the same text; impossible parameters are reported.
	 *
	 * @return void
	 */
	public function test_pick_is_reproducible(): void {
		$draft = new PropertyDraft( 'house', 'holosiivskyi', 'svitlytsia', 4, 150.0, 150000, 0, 2 );

		$this->assertSame(
			self::$descriptions->pick( $draft, Dice::stream( 1, 1, 'description' ) ),
			self::$descriptions->pick( $draft, Dice::stream( 1, 1, 'description' ) )
		);

		$this->expectException( RuntimeException::class );

		self::$descriptions->pick( new PropertyDraft( 'castle', 'podilskyi', 'svitlytsia', 2, 60.0, 90000, 1, 16 ), Dice::stream( 1, 1, 'description' ) );
	}

	/**
	 * Returns the distinct texts picked for one property over many streams.
	 *
	 * @param PropertyDraft $draft Property parameters.
	 * @return array<int, string>
	 */
	private function texts( PropertyDraft $draft ): array {
		$texts = array();

		for ( $index = 0; $index < 400; $index++ ) {
			$texts[] = self::$descriptions->pick( $draft, Dice::stream( 7, $index, 'description' ) )['text'];
		}

		return array_values( array_unique( $texts ) );
	}
}
