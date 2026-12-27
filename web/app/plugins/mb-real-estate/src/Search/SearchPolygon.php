<?php
/**
 * Search polygon.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

defined( 'ABSPATH' ) || exit;

/**
 * An area of the map to search in: one simple ring without holes, always valid.
 */
final class SearchPolygon {

	/**
	 * Units in a degree: coordinates keep 6 decimal places, as the index does.
	 */
	private const SCALE = 1_000_000;

	private const MAX_LONGITUDE = 180;

	private const MAX_LATITUDE = 90;

	/**
	 * Constructor.
	 *
	 * @param array<int, array{0: int, 1: int}> $ring Closed ring, longitude and latitude in millionths of a degree.
	 */
	private function __construct( private readonly array $ring ) {
	}

	/**
	 * Builds the polygon from untrusted vertices and closes the ring.
	 *
	 * Compares every pair of edges, so the time grows with the square of the number of vertices:
	 * the caller must limit that number before the call.
	 *
	 * @param mixed $vertices List of [ longitude, latitude ] pairs, closed or not.
	 * @return self|null Null unless this is a ring of at least 3 different vertices that does not touch or cross itself.
	 */
	public static function from_vertices( mixed $vertices ): ?self {
		if ( ! is_array( $vertices ) ) {
			return null;
		}

		$ring = array();

		foreach ( $vertices as $vertex ) {
			if ( ! is_array( $vertex ) || 2 !== count( $vertex ) || ! array_is_list( $vertex ) ) {
				return null;
			}

			$point = array( self::units( $vertex[0], self::MAX_LONGITUDE ), self::units( $vertex[1], self::MAX_LATITUDE ) );

			if ( null === $point[0] || null === $point[1] ) {
				return null;
			}

			// A vertex repeated in a row is one vertex.
			if ( end( $ring ) !== $point ) {
				$ring[] = $point;
			}
		}

		if ( count( $ring ) > 1 && end( $ring ) === $ring[0] ) {
			array_pop( $ring );
		}

		if ( count( $ring ) < 3 || ! self::is_simple( $ring ) ) {
			return null;
		}

		return new self( array( ...$ring, $ring[0] ) );
	}

	/**
	 * Returns the polygon as well-known text, longitude first.
	 *
	 * @return string
	 */
	public function wkt(): string {
		$points = array_map(
			static fn ( array $point ): string => sprintf( '%.6F %.6F', $point[0] / self::SCALE, $point[1] / self::SCALE ),
			$this->ring
		);

		return 'POLYGON((' . implode( ',', $points ) . '))';
	}

	/**
	 * Reads a coordinate.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max   Largest absolute value in degrees.
	 * @return int|null Millionths of a degree. Null for anything but a finite number within the limit.
	 */
	private static function units( mixed $value, int $max ): ?int {
		$number = is_int( $value ) || is_float( $value ) || is_string( $value ) ? filter_var( $value, FILTER_VALIDATE_FLOAT ) : false;

		if ( false === $number || ! is_finite( $number ) || abs( $number ) > $max ) {
			return null;
		}

		return (int) round( $number * self::SCALE );
	}

	/**
	 * Checks that no two edges of an open ring touch, cross or overlap. Integer math, so the answer is exact.
	 *
	 * @param array<int, array{0: int, 1: int}> $ring Vertices without the closing one.
	 * @return bool
	 */
	private static function is_simple( array $ring ): bool {
		$count = count( $ring );

		for ( $i = 0; $i < $count; $i++ ) {
			for ( $j = $i + 1; $j < $count; $j++ ) {
				$a = $ring[ $i ];
				$b = $ring[ ( $i + 1 ) % $count ];
				$c = $ring[ $j ];
				$d = $ring[ ( $j + 1 ) % $count ];

				// Neighbors share a vertex and may share nothing else.
				if ( $b === $c ? self::is_folded( $b, $a, $d ) : ( $d === $a ? self::is_folded( $a, $b, $c ) : self::is_met( $a, $b, $c, $d ) ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Checks whether two edges from one vertex run along each other.
	 *
	 * @param array{0: int, 1: int} $vertex Shared vertex.
	 * @param array{0: int, 1: int} $first  End of the first edge.
	 * @param array{0: int, 1: int} $second End of the second edge.
	 * @return bool
	 */
	private static function is_folded( array $vertex, array $first, array $second ): bool {
		$dot = ( $first[0] - $vertex[0] ) * ( $second[0] - $vertex[0] ) + ( $first[1] - $vertex[1] ) * ( $second[1] - $vertex[1] );

		return 0 === self::side( $vertex, $first, $second ) && $dot > 0;
	}

	/**
	 * Checks whether the segments ab and cd have a common point.
	 *
	 * @param array{0: int, 1: int} $a Start of the first segment.
	 * @param array{0: int, 1: int} $b End of the first segment.
	 * @param array{0: int, 1: int} $c Start of the second segment.
	 * @param array{0: int, 1: int} $d End of the second segment.
	 * @return bool
	 */
	private static function is_met( array $a, array $b, array $c, array $d ): bool {
		$sides = array( self::side( $c, $d, $a ), self::side( $c, $d, $b ), self::side( $a, $b, $c ), self::side( $a, $b, $d ) );

		if ( $sides[0] * $sides[1] < 0 && $sides[2] * $sides[3] < 0 ) {
			return true;
		}

		return ( 0 === $sides[0] && self::is_between( $c, $d, $a ) )
			|| ( 0 === $sides[1] && self::is_between( $c, $d, $b ) )
			|| ( 0 === $sides[2] && self::is_between( $a, $b, $c ) )
			|| ( 0 === $sides[3] && self::is_between( $a, $b, $d ) );
	}

	/**
	 * Tells on which side of the line from the start to the end a point lies.
	 *
	 * @param array{0: int, 1: int} $start Start of the line.
	 * @param array{0: int, 1: int} $end   End of the line.
	 * @param array{0: int, 1: int} $point Point.
	 * @return int 1 on the left, -1 on the right, 0 on the line.
	 */
	private static function side( array $start, array $end, array $point ): int {
		return ( $end[0] - $start[0] ) * ( $point[1] - $start[1] ) <=> ( $end[1] - $start[1] ) * ( $point[0] - $start[0] );
	}

	/**
	 * Checks whether a point of a line lies within the segment of that line.
	 *
	 * @param array{0: int, 1: int} $start Start of the segment.
	 * @param array{0: int, 1: int} $end   End of the segment.
	 * @param array{0: int, 1: int} $point Point on the line.
	 * @return bool
	 */
	private static function is_between( array $start, array $end, array $point ): bool {
		return min( $start[0], $end[0] ) <= $point[0] && $point[0] <= max( $start[0], $end[0] )
			&& min( $start[1], $end[1] ) <= $point[1] && $point[1] <= max( $start[1], $end[1] );
	}
}
