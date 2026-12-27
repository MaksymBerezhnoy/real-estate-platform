<?php
/**
 * Tests for the search polygon.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Search;

use MB\RealEstate\Search\SearchPolygon;
use PHPUnit\Framework\TestCase;

/**
 * Search polygon tests.
 */
final class SearchPolygonTest extends TestCase {

	private const CLOSED_SQUARE = 'POLYGON((30.500000 50.400000,30.600000 50.400000,30.600000 50.500000,30.500000 50.500000,30.500000 50.400000))';

	/**
	 * A ring is closed, repeated vertices are merged, and coordinates keep 6 decimal places.
	 *
	 * @dataProvider provide_squares
	 *
	 * @param array<int, mixed> $vertices Vertices.
	 * @return void
	 */
	public function test_valid_ring( array $vertices ): void {
		$this->assertSame( self::CLOSED_SQUARE, SearchPolygon::from_vertices( $vertices )?->wkt() );
	}

	/**
	 * Provides the same square in several forms.
	 *
	 * @return array<string, array{array<int, mixed>}>
	 */
	public static function provide_squares(): array {
		return array(
			'open'              => array( array( array( 30.5, 50.4 ), array( 30.6, 50.4 ), array( 30.6, 50.5 ), array( 30.5, 50.5 ) ) ),
			'closed'            => array( array( array( 30.5, 50.4 ), array( 30.6, 50.4 ), array( 30.6, 50.5 ), array( 30.5, 50.5 ), array( 30.5, 50.4 ) ) ),
			'strings'           => array( array( array( '30.5', '50.4' ), array( '30.6', '50.4' ), array( '30.6', '50.5' ), array( '30.5', '50.5' ) ) ),
			'repeated vertices' => array( array( array( 30.5, 50.4 ), array( 30.5, 50.4 ), array( 30.6, 50.4 ), array( 30.6, 50.5 ), array( 30.6, 50.5 ), array( 30.5, 50.5 ) ) ),
			'rounded'           => array( array( array( 30.5000001, 50.4 ), array( 30.6, 50.3999999 ), array( 30.6, 50.5 ), array( 30.5, 50.5 ) ) ),
		);
	}

	/**
	 * A concave ring and a ring on the other side of the equator and of the prime meridian are valid.
	 *
	 * @return void
	 */
	public function test_other_valid_rings(): void {
		$this->assertNotNull( SearchPolygon::from_vertices( array( array( 0, 0 ), array( 4, 0 ), array( 4, 4 ), array( 2, 1 ), array( 0, 4 ) ) ) );
		$this->assertSame(
			'POLYGON((-180.000000 -90.000000,180.000000 -90.000000,0.000000 90.000000,-180.000000 -90.000000))',
			SearchPolygon::from_vertices( array( array( -180, -90 ), array( 180, -90 ), array( 0, 90 ) ) )?->wkt()
		);
	}

	/**
	 * Anything that is not a simple ring of valid coordinates is rejected.
	 *
	 * @dataProvider provide_invalid_vertices
	 *
	 * @param mixed $vertices Vertices.
	 * @return void
	 */
	public function test_invalid_ring( mixed $vertices ): void {
		$this->assertNull( SearchPolygon::from_vertices( $vertices ) );
	}

	/**
	 * Provides invalid vertices.
	 *
	 * @return array<string, array{mixed}>
	 */
	public static function provide_invalid_vertices(): array {
		$square = array( array( 30.5, 50.4 ), array( 30.6, 50.4 ), array( 30.6, 50.5 ), array( 30.5, 50.5 ) );

		return array(
			'not a list'                  => array( 'POLYGON((0 0,1 0,1 1,0 0))' ),
			'empty'                       => array( array() ),
			'two vertices'                => array( array( array( 30.5, 50.4 ), array( 30.6, 50.4 ) ) ),
			'two vertices, closed'        => array( array( array( 30.5, 50.4 ), array( 30.6, 50.4 ), array( 30.5, 50.4 ) ) ),
			'one vertex three times'      => array( array( array( 30.5, 50.4 ), array( 30.5, 50.4 ), array( 30.5, 50.4 ) ) ),
			'the same after rounding'     => array( array( array( 30.5, 50.4 ), array( 30.6, 50.4 ), array( 30.6000001, 50.4 ) ) ),
			'on one line'                 => array( array( array( 30.5, 50.4 ), array( 30.6, 50.4 ), array( 30.7, 50.4 ) ) ),
			'crossing edges'              => array( array( array( 30.5, 50.4 ), array( 30.6, 50.5 ), array( 30.6, 50.4 ), array( 30.5, 50.5 ) ) ),
			'touching at a vertex'        => array( array( array( 0, 0 ), array( 2, 2 ), array( 4, 0 ), array( 4, 4 ), array( 2, 2 ), array( 0, 4 ) ) ),
			'a vertex on another edge'    => array( array( array( 0, 0 ), array( 4, 0 ), array( 4, 4 ), array( 2, 0 ), array( 0, 4 ) ) ),
			'a spike'                     => array( array( array( 0, 0 ), array( 4, 0 ), array( 6, 0 ), array( 4, 0 ), array( 4, 4 ) ) ),
			'a spike at the first vertex' => array( array( array( 0, 0 ), array( 4, 0 ), array( 4, 4 ), array( 0, 4 ), array( 0, -1 ) ) ),
			'a vertex without a latitude' => array( array( ...$square, array( 30.5 ) ) ),
			'a vertex with a height'      => array( array( ...$square, array( 30.5, 50.45, 100 ) ) ),
			'a vertex with keys'          => array(
				array(
					...$square,
					array(
						'lng' => 30.5,
						'lat' => 50.45,
					),
				),
			),
			'a vertex that is not a pair' => array( array( ...$square, '30.5,50.45' ) ),
			'a word'                      => array( array( ...$square, array( 'east', 50.45 ) ) ),
			'a boolean'                   => array( array( ...$square, array( true, 50.45 ) ) ),
			'null'                        => array( array( ...$square, array( null, 50.45 ) ) ),
			'not a number'                => array( array( ...$square, array( NAN, 50.45 ) ) ),
			'infinity'                    => array( array( ...$square, array( 30.5, INF ) ) ),
			'a huge exponent'             => array( array( ...$square, array( '1e999', 50.45 ) ) ),
			'a longitude over 180'        => array( array( ...$square, array( 180.000001, 50.45 ) ) ),
			'a longitude under -180'      => array( array( ...$square, array( -181, 50.45 ) ) ),
			'a latitude over 90'          => array( array( ...$square, array( 30.5, 90.5 ) ) ),
			'a latitude under -90'        => array( array( ...$square, array( 30.5, -90.5 ) ) ),
		);
	}
}
