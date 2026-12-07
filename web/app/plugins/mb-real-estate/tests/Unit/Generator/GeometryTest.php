<?php
/**
 * Tests for the geometry helpers.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Generator;

use MB\RealEstate\Generator\Geometry;
use PHPUnit\Framework\TestCase;

/**
 * Geometry tests.
 */
final class GeometryTest extends TestCase {

	/**
	 * A square from 30 to 31 east and 50 to 51 north with a hole in the middle.
	 */
	private const SQUARE_WITH_HOLE = array(
		array(
			array( array( 30.0, 50.0 ), array( 31.0, 50.0 ), array( 31.0, 51.0 ), array( 30.0, 51.0 ), array( 30.0, 50.0 ) ),
			array( array( 30.4, 50.4 ), array( 30.6, 50.4 ), array( 30.6, 50.6 ), array( 30.4, 50.6 ), array( 30.4, 50.4 ) ),
		),
	);

	/**
	 * A point is inside the outer ring unless it is in a hole.
	 *
	 * @return void
	 */
	public function test_contains_respects_holes(): void {
		$this->assertTrue( Geometry::contains( self::SQUARE_WITH_HOLE, array( 30.1, 50.1 ) ) );
		$this->assertFalse( Geometry::contains( self::SQUARE_WITH_HOLE, array( 30.5, 50.5 ) ) );
		$this->assertFalse( Geometry::contains( self::SQUARE_WITH_HOLE, array( 31.5, 50.5 ) ) );
		$this->assertSame( array( 30.0, 50.0, 31.0, 51.0 ), Geometry::bounds( self::SQUARE_WITH_HOLE ) );
	}

	/**
	 * A hundredth of a degree of latitude is about 1113 meters.
	 *
	 * @return void
	 */
	public function test_length_is_in_meters(): void {
		$line = array( array( 30.5, 50.40 ), array( 30.5, 50.41 ), array( 30.5, 50.42 ) );

		$this->assertEqualsWithDelta( 2226.4, Geometry::length( $line ), 0.1 );
	}

	/**
	 * The point is found on the right segment and shifted to the right of the direction.
	 *
	 * @return void
	 */
	public function test_point_along_walks_and_shifts(): void {
		// North for about 1113 m, then east.
		$line = array( array( 30.5, 50.40 ), array( 30.5, 50.41 ), array( 30.6, 50.41 ) );

		$on_first = Geometry::point_along( $line, 556.6, 0.0 );
		$shifted  = Geometry::point_along( $line, 556.6, 20.0 );
		$on_last  = Geometry::point_along( $line, 1500.0, -20.0 );

		$this->assertEqualsWithDelta( 50.405, $on_first[1], 0.00001 );
		$this->assertSame( 30.5, $on_first[0] );

		// Heading north, the right-hand side is east.
		$this->assertEqualsWithDelta( 20.0, Geometry::distance( $on_first, $shifted ), 0.01 );
		$this->assertGreaterThan( $on_first[0], $shifted[0] );

		// Heading east, the left-hand side is north.
		$this->assertGreaterThan( 30.5, $on_last[0] );
		$this->assertGreaterThan( 50.41, $on_last[1] );
	}
}
