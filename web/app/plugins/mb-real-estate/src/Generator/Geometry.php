<?php
/**
 * Planar geometry on GeoJSON coordinates.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Geometry helpers. A point is a GeoJSON position: longitude, then latitude.
 */
final class Geometry {

	private const METERS_PER_DEGREE = 111_320.0;

	/**
	 * Checks whether a point lies inside a GeoJSON MultiPolygon, holes excluded.
	 *
	 * @param array<int, array<int, array<int, array<int, float>>>> $multipolygon MultiPolygon coordinates.
	 * @param array<int, float>                                     $point        Point.
	 * @return bool
	 */
	public static function contains( array $multipolygon, array $point ): bool {
		foreach ( $multipolygon as $polygon ) {
			$inside = false;

			// Even-odd rule: a point inside the outer ring and inside a hole is outside.
			foreach ( $polygon as $ring ) {
				if ( self::ring_contains( $ring, $point ) ) {
					$inside = ! $inside;
				}
			}

			if ( $inside ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns the bounding box of a MultiPolygon: west, south, east, north.
	 *
	 * @param array<int, array<int, array<int, array<int, float>>>> $multipolygon MultiPolygon coordinates.
	 * @return array{0: float, 1: float, 2: float, 3: float}
	 */
	public static function bounds( array $multipolygon ): array {
		$points     = array_merge( ...array_map( static fn ( array $polygon ): array => $polygon[0], $multipolygon ) );
		$longitudes = array_column( $points, 0 );
		$latitudes  = array_column( $points, 1 );

		return array( min( $longitudes ), min( $latitudes ), max( $longitudes ), max( $latitudes ) );
	}

	/**
	 * Returns the distance between two points in meters.
	 *
	 * @param array<int, float> $from First point.
	 * @param array<int, float> $to   Second point.
	 * @return float
	 */
	public static function distance( array $from, array $to ): float {
		$east  = ( $to[0] - $from[0] ) * self::METERS_PER_DEGREE * cos( deg2rad( $from[1] ) );
		$north = ( $to[1] - $from[1] ) * self::METERS_PER_DEGREE;

		return hypot( $east, $north );
	}

	/**
	 * Returns the length of a line in meters.
	 *
	 * @param array<int, array<int, float>> $line Line points.
	 * @return float
	 */
	public static function length( array $line ): float {
		$length = 0.0;
		$count  = count( $line );

		for ( $index = 1; $index < $count; $index++ ) {
			$length += self::distance( $line[ $index - 1 ], $line[ $index ] );
		}

		return $length;
	}

	/**
	 * Returns the point at a distance along a line, shifted sideways from it.
	 *
	 * @param array<int, array<int, float>> $line     Line points.
	 * @param float                         $distance Distance from the start in meters.
	 * @param float                         $offset   Sideways shift in meters, positive to the right.
	 * @return array{0: float, 1: float}
	 */
	public static function point_along( array $line, float $distance, float $offset ): array {
		$count = count( $line );

		for ( $index = 1; $index < $count; $index++ ) {
			$from    = $line[ $index - 1 ];
			$to      = $line[ $index ];
			$segment = self::distance( $from, $to );

			if ( $distance > $segment && $index < $count - 1 ) {
				$distance -= $segment;
				continue;
			}

			$share  = $segment > 0.0 ? min( 1.0, $distance / $segment ) : 0.0;
			$scale  = self::METERS_PER_DEGREE * cos( deg2rad( $from[1] ) );
			$east   = ( $to[0] - $from[0] ) * $scale;
			$north  = ( $to[1] - $from[1] ) * self::METERS_PER_DEGREE;
			$length = max( hypot( $east, $north ), 0.001 );

			// The right-hand normal of the direction (east, north) is (north, -east).
			return array(
				$from[0] + ( $to[0] - $from[0] ) * $share + $offset * $north / $length / $scale,
				$from[1] + ( $to[1] - $from[1] ) * $share - $offset * $east / $length / self::METERS_PER_DEGREE,
			);
		}

		return array( $line[0][0], $line[0][1] );
	}

	/**
	 * Checks whether a point lies inside a ring by casting a ray to the east.
	 *
	 * @param array<int, array<int, float>> $ring  Ring points.
	 * @param array<int, float>             $point Point.
	 * @return bool
	 */
	private static function ring_contains( array $ring, array $point ): bool {
		$inside = false;
		$count  = count( $ring );

		for ( $index = 0, $previous = $count - 1; $index < $count; $previous = $index++ ) {
			$a = $ring[ $index ];
			$b = $ring[ $previous ];

			if ( ( $a[1] > $point[1] ) !== ( $b[1] > $point[1] )
				&& $point[0] < ( $b[0] - $a[0] ) * ( $point[1] - $a[1] ) / ( $b[1] - $a[1] ) + $a[0]
			) {
				$inside = ! $inside;
			}
		}

		return $inside;
	}
}
