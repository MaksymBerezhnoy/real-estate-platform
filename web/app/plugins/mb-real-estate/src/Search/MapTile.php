<?php
/**
 * Map tile.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

defined( 'ABSPATH' ) || exit;

/**
 * A tile of the Web Mercator map (zoom, column, row), divided into a fixed grid of cells. Always valid.
 */
final class MapTile {

	/**
	 * Cells along a side of a tile. A map asks for tiles two zooms below its own, 1,024 px wide on its screen: a cell is 32 px there.
	 */
	public const GRID = 32;

	/**
	 * Lowest zoom, for a map at the zoom 8: the whole search box is about 270 px wide there, less than any map element.
	 */
	public const MIN_ZOOM = 6;

	/**
	 * Highest zoom, for a map at the zoom 19, the last one of the map block.
	 */
	public const MAX_ZOOM = 17;

	/**
	 * Margin of the bounding box in degrees: one unit of the coordinates in the index.
	 */
	private const MARGIN = 0.000001;

	/**
	 * Constructor.
	 *
	 * @param int $zoom   Zoom level.
	 * @param int $column Column, from the west.
	 * @param int $row    Row, from the north.
	 */
	private function __construct(
		public readonly int $zoom,
		public readonly int $column,
		public readonly int $row,
	) {
	}

	/**
	 * Builds the tile from untrusted numbers.
	 *
	 * @param mixed $zoom   Zoom level.
	 * @param mixed $column Column.
	 * @param mixed $row    Row.
	 * @return self|null Null unless these are integers of a tile that exists at an allowed zoom.
	 */
	public static function from_input( mixed $zoom, mixed $column, mixed $row ): ?self {
		$zoom   = self::integer( $zoom );
		$column = self::integer( $column );
		$row    = self::integer( $row );

		if ( null === $zoom || null === $column || null === $row ) {
			return null;
		}

		if ( $zoom < self::MIN_ZOOM || $zoom > self::MAX_ZOOM || min( $column, $row ) < 0 || max( $column, $row ) >= 1 << $zoom ) {
			return null;
		}

		return new self( $zoom, $column, $row );
	}

	/**
	 * Returns the number of cells along a side of the whole map at the zoom of the tile.
	 *
	 * @return int
	 */
	public function world_cells(): int {
		return self::GRID << $this->zoom;
	}

	/**
	 * Returns the first column and the first row of the cells of the tile, counted over the whole map.
	 *
	 * @return array{0: int, 1: int}
	 */
	public function first_cell(): array {
		return array( self::GRID * $this->column, self::GRID * $this->row );
	}

	/**
	 * Returns a box that holds every point of the tile, with a margin: the cells decide what belongs to the tile.
	 *
	 * @return array{0: float, 1: float, 2: float, 3: float} West, south, east and north in degrees.
	 */
	public function bounds(): array {
		$tiles = 1 << $this->zoom;

		return array(
			360 * $this->column / $tiles - 180 - self::MARGIN,
			self::latitude( ( $this->row + 1 ) / $tiles ) - self::MARGIN,
			360 * ( $this->column + 1 ) / $tiles - 180 + self::MARGIN,
			self::latitude( $this->row / $tiles ) + self::MARGIN,
		);
	}

	/**
	 * Checks whether the tile has a common point with a box.
	 *
	 * @param array{0: float, 1: float, 2: float, 3: float} $box West, south, east and north in degrees.
	 * @return bool
	 */
	public function touches( array $box ): bool {
		list( $west, $south, $east, $north ) = $this->bounds();

		return $west <= $box[2] && $east >= $box[0] && $south <= $box[3] && $north >= $box[1];
	}

	/**
	 * Reads a whole number.
	 *
	 * @param mixed $value Raw value.
	 * @return int|null Null for anything but an integer or a string with one that PHP can hold.
	 */
	private static function integer( mixed $value ): ?int {
		$number = is_int( $value ) || is_string( $value ) ? filter_var( $value, FILTER_VALIDATE_INT ) : false;

		return false === $number ? null : $number;
	}

	/**
	 * Returns the latitude of a line of the map.
	 *
	 * @param float $share Distance from the north edge of the map as a share of its height.
	 * @return float Degrees.
	 */
	private static function latitude( float $share ): float {
		return rad2deg( atan( sinh( M_PI * ( 1 - 2 * $share ) ) ) );
	}
}
