<?php
/**
 * Tests for the map tile.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Search;

use MB\RealEstate\Search\MapTile;
use PHPUnit\Framework\TestCase;

/**
 * Map tile tests.
 */
final class MapTileTest extends TestCase {

	/**
	 * A tile of central Kyiv: its grid and its box, one unit of the coordinates wider than the tile.
	 *
	 * @return void
	 */
	public function test_tile(): void {
		$tile = MapTile::from_input( '12', '2396', 1381 );

		$this->assertNotNull( $tile );
		$this->assertSame( array( 12, 2396, 1381 ), array( $tile->zoom, $tile->column, $tile->row ) );
		$this->assertSame( 32 * 4096, $tile->world_cells() );
		$this->assertSame( array( 32 * 2396, 32 * 1381 ), $tile->first_cell() );
		$this->assertEqualsWithDelta( array( 30.5859365, 50.4015143, 30.6738291, 50.457505 ), $tile->bounds(), 0.00000006 );
	}

	/**
	 * Only whole numbers of a tile that exists at a zoom of the map make a tile.
	 *
	 * @dataProvider provide_invalid_numbers
	 *
	 * @param mixed $zoom   Zoom level.
	 * @param mixed $column Column.
	 * @param mixed $row    Row.
	 * @return void
	 */
	public function test_invalid_numbers( mixed $zoom, mixed $column, mixed $row ): void {
		$this->assertNull( MapTile::from_input( $zoom, $column, $row ) );
	}

	/**
	 * Provides numbers that are not a tile.
	 *
	 * @return array<string, array{mixed, mixed, mixed}>
	 */
	public static function provide_invalid_numbers(): array {
		return array(
			'zoom below the map'    => array( MapTile::MIN_ZOOM - 1, 0, 0 ),
			'zoom above the map'    => array( MapTile::MAX_ZOOM + 1, 0, 0 ),
			'negative column'       => array( 12, -1, 0 ),
			'negative row'          => array( 12, 0, -1 ),
			'column after the last' => array( 12, 4096, 0 ),
			'row after the last'    => array( 12, 0, 4096 ),
			'fraction'              => array( 12, '1.5', 0 ),
			'word'                  => array( 'twelve', 0, 0 ),
			'missing number'        => array( 12, null, 0 ),
			'list'                  => array( 12, array( 1 ), 0 ),
			'boolean'               => array( 12, true, 0 ),
			'float'                 => array( 12.0, 0, 0 ),
			'too large for PHP'     => array( 12, '9223372036854775808', 0 ),
		);
	}

	/**
	 * The last tile of a zoom exists, at the lowest and at the highest zoom.
	 *
	 * @return void
	 */
	public function test_last_tiles(): void {
		$this->assertNotNull( MapTile::from_input( MapTile::MIN_ZOOM, 63, 63 ) );
		$this->assertNotNull( MapTile::from_input( MapTile::MAX_ZOOM, 131071, 131071 ) );
	}

	/**
	 * A tile touches a box when they share at least a point.
	 *
	 * @return void
	 */
	public function test_touches(): void {
		$box = array( 29.8, 49.9, 31.3, 50.9 );

		$this->assertTrue( MapTile::from_input( 12, 2396, 1381 )?->touches( $box ), 'Inside the box.' );
		$this->assertTrue( MapTile::from_input( 8, 149, 86 )?->touches( $box ), 'Over the west side of the box.' );
		$this->assertTrue( MapTile::from_input( 6, 37, 21 )?->touches( $box ), 'Larger than the box.' );
		$this->assertFalse( MapTile::from_input( 6, 38, 21 )?->touches( $box ), 'East of the box at the lowest zoom.' );
		$this->assertTrue( MapTile::from_input( 8, 150, 86 )?->touches( $box ), 'Over the east side of the box.' );
		$this->assertFalse( MapTile::from_input( 8, 151, 86 )?->touches( $box ), 'East of the box.' );
		$this->assertFalse( MapTile::from_input( 8, 149, 84 )?->touches( $box ), 'North of the box.' );
		$this->assertFalse( MapTile::from_input( 17, 0, 0 )?->touches( $box ), 'The corner of the world.' );
	}
}
