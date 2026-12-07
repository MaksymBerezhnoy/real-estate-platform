<?php
/**
 * Tests for the property parameter distributions.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Generator;

use MB\RealEstate\Generator\Dice;
use MB\RealEstate\Generator\PropertyDraft;
use MB\RealEstate\Generator\PropertySampler;
use MB\RealEstate\Generator\Reference;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Property sampler tests, run against the reference data in the repository.
 */
final class PropertySamplerTest extends TestCase {

	private const SAMPLE_SIZE = 2000;

	/**
	 * Reference data.
	 *
	 * @var Reference
	 */
	private Reference $reference;

	/**
	 * Sampled properties.
	 *
	 * @var list<PropertyDraft>
	 */
	private array $drafts = array();

	/**
	 * Loads the reference data and draws the sample.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		// Repository root: Generator -> Unit -> tests -> mb-real-estate -> plugins -> app -> web -> root.
		$this->reference = Reference::from_directory( dirname( __DIR__, 7 ) . '/data' );
		$sampler         = new PropertySampler( $this->reference );

		for ( $index = 0; $index < self::SAMPLE_SIZE; $index++ ) {
			$this->drafts[] = $sampler->sample( Dice::stream( 42, $index, 'parameters' ) );
		}
	}

	/**
	 * The reference data covers the ten districts and has agencies of unequal size.
	 *
	 * @return void
	 */
	public function test_reference_is_loaded(): void {
		$weights = array_column( $this->reference->agencies, 'weight' );

		$this->assertCount( 10, $this->reference->districts );
		$this->assertGreaterThan( 10, count( $weights ) );
		$this->assertGreaterThan( 5 * min( $weights ), max( $weights ) );
	}

	/**
	 * A missing data directory is reported.
	 *
	 * @return void
	 */
	public function test_missing_reference_throws(): void {
		$this->expectException( RuntimeException::class );

		Reference::from_directory( __DIR__ . '/missing' );
	}

	/**
	 * Every property refers to known terms and keeps its parameters consistent.
	 *
	 * @return void
	 */
	public function test_parameters_are_consistent(): void {
		foreach ( $this->drafts as $draft ) {
			$this->assertArrayHasKey( $draft->type, $this->reference->property_types );
			$this->assertArrayHasKey( $draft->district, $this->reference->districts );
			$this->assertArrayHasKey( $draft->agency, $this->reference->agencies );
			$this->assertGreaterThan( 0, $draft->price );
			$this->assertSame( 0, $draft->price % PropertySampler::PRICE_STEP );
			$this->assertGreaterThanOrEqual( 1, $draft->floors_total );

			if ( PropertySampler::HOUSE === $draft->type ) {
				$this->assertSame( 0, $draft->floor );
				$this->assertLessThanOrEqual( $draft->area < 120 ? 2 : 3, $draft->floors_total );
			}

			list( $min, $max ) = PropertySampler::HOUSE === $draft->type
				? PropertySampler::HOUSE_AREA[ $draft->rooms ]
				: PropertySampler::APARTMENT_AREA[ $draft->rooms ];

			$this->assertGreaterThanOrEqual( $min, $draft->area );
			$this->assertLessThanOrEqual( $max, $draft->area );

			if ( PropertySampler::HOUSE === $draft->type ) {
				continue;
			}

			$this->assertGreaterThanOrEqual( 1, $draft->floor );
			$this->assertLessThanOrEqual( $draft->floors_total, $draft->floor );
		}
	}

	/**
	 * Districts get unequal shares and the price per square meter follows the district.
	 *
	 * @return void
	 */
	public function test_districts_are_skewed(): void {
		$counts = array();
		$prices = array();

		foreach ( $this->drafts as $draft ) {
			if ( PropertySampler::APARTMENT !== $draft->type ) {
				continue;
			}

			$counts[ $draft->district ]   = ( $counts[ $draft->district ] ?? 0 ) + 1;
			$prices[ $draft->district ][] = $draft->price / $draft->area;
		}

		$average = static fn ( string $district ): float => array_sum( $prices[ $district ] ) / count( $prices[ $district ] );

		$this->assertGreaterThan( 2 * $counts['pecherskyi'], $counts['darnytskyi'] );
		$this->assertGreaterThan( 2 * $average( 'desnianskyi' ), $average( 'pecherskyi' ) );
	}

	/**
	 * The same seed replays the same properties.
	 *
	 * @return void
	 */
	public function test_sample_is_reproducible(): void {
		$sampler = new PropertySampler( $this->reference );

		$this->assertEquals( $this->drafts[5], $sampler->sample( Dice::stream( 42, 5, 'parameters' ) ) );
		$this->assertNotEquals( $this->drafts[5], $sampler->sample( Dice::stream( 43, 5, 'parameters' ) ) );
	}
}
