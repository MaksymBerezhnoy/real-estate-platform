<?php
/**
 * Tests for the address picker.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Generator;

use MB\RealEstate\Generator\Address;
use MB\RealEstate\Generator\Dice;
use MB\RealEstate\Generator\Geometry;
use MB\RealEstate\Generator\JsonFile;
use MB\RealEstate\Generator\StreetMap;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Street map tests, run against the OpenStreetMap data in the repository.
 */
final class StreetMapTest extends TestCase {

	private const SAMPLE_SIZE = 300;

	/**
	 * Path to the data directory.
	 *
	 * @var string
	 */
	private static string $directory;

	/**
	 * Street map, loaded once: the files take a moment to parse.
	 *
	 * @var StreetMap
	 */
	private static StreetMap $streets;

	/**
	 * Loads the street map.
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void {
		// Repository root: Generator -> Unit -> tests -> mb-real-estate -> plugins -> app -> web -> root.
		self::$directory = dirname( __DIR__, 7 ) . '/data';
		self::$streets   = StreetMap::from_directory( self::$directory );
	}

	/**
	 * Every address is inside its district and outside every water body.
	 *
	 * @return void
	 */
	public function test_points_are_inside_the_district_and_off_the_water(): void {
		$water = array_column( JsonFile::read( self::$directory . '/osm/water.geojson' )['features'], 'geometry' );

		foreach ( JsonFile::read( self::$directory . '/osm/districts.geojson' )['features'] as $feature ) {
			$district = $feature['properties']['slug'];

			for ( $index = 0; $index < self::SAMPLE_SIZE; $index++ ) {
				$address = $this->locate( $district, $index );
				$point   = array( $address->longitude, $address->latitude );

				$this->assertTrue( Geometry::contains( $feature['geometry']['coordinates'], $point ), $district );

				foreach ( $water as $geometry ) {
					$this->assertFalse( Geometry::contains( $geometry['coordinates'], $point ), $address->label() );
				}
			}
		}
	}

	/**
	 * Addresses have a street, a positive number and one kind of apostrophe.
	 *
	 * @return void
	 */
	public function test_addresses_are_well_formed(): void {
		$numbers = array();

		for ( $index = 0; $index < self::SAMPLE_SIZE; $index++ ) {
			$address   = $this->locate( 'desnianskyi', $index );
			$numbers[] = $address->number;

			$this->assertNotSame( '', $address->street );
			$this->assertGreaterThanOrEqual( 1, $address->number );
			$this->assertStringNotContainsString( "'", $address->street );
			$this->assertStringNotContainsString( '161', $address->street );
			$this->assertSame( $address->street . ', ' . $address->number, $address->label() );
		}

		$this->assertGreaterThan( 20, count( array_unique( $numbers ) ) );
	}

	/**
	 * The same stream gives the same address; an unknown district is reported.
	 *
	 * @return void
	 */
	public function test_locate_is_reproducible(): void {
		$this->assertEquals( $this->locate( 'podilskyi', 5 ), $this->locate( 'podilskyi', 5 ) );
		$this->assertNotEquals( $this->locate( 'podilskyi', 5 ), $this->locate( 'podilskyi', 6 ) );

		$this->expectException( RuntimeException::class );

		$this->locate( 'atlantis', 0 );
	}

	/**
	 * Picks the address of one property; every third property is a house.
	 *
	 * @param string $district District slug.
	 * @param int    $index    Property index.
	 * @return Address
	 */
	private function locate( string $district, int $index ): Address {
		return self::$streets->locate( $district, 0 === $index % 3, Dice::stream( 42, $index, 'address' ) );
	}
}
