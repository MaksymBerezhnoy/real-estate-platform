<?php
/**
 * Streets, district boundaries and water of the city.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Generator;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Places a property on a real street inside its district and off the water.
 */
final class StreetMap {

	/**
	 * English names of features that are tagged as streets but are not addresses.
	 */
	private const EXCLUDED = array( 'Viiskove mistechko 161' );

	/**
	 * Road classes private houses stand on.
	 */
	private const HOUSE_ROADS = array( 'residential', 'living_street' );

	/**
	 * Distance from the road axis to a building in meters.
	 */
	private const SETBACK = array( 15, 40 );

	private const METERS_PER_NUMBER = 25.0;
	private const MAX_ATTEMPTS      = 50;

	/**
	 * Constructor.
	 *
	 * @param array<string, array<int, mixed>>                                                         $districts District MultiPolygons by slug.
	 * @param array<int, array{bounds: array<int, float>, polygon: array<int, mixed>}>                 $water     Water MultiPolygons with bounding boxes.
	 * @param array<string, array<int, array{name: string, name_en: string, line: array<int, mixed>}>> $streets   Street lines by district slug.
	 * @param array<string, array{apartment: array<int, int>, house: array<int, int>}>                 $weights   Line lengths in meters by district slug.
	 */
	private function __construct(
		private readonly array $districts,
		private readonly array $water,
		private readonly array $streets,
		private readonly array $weights,
	) {}

	/**
	 * Loads the OpenStreetMap reference data from the data directory.
	 *
	 * @param string $directory Path to the data directory.
	 * @return self
	 */
	public static function from_directory( string $directory ): self {
		$districts = array();
		$water     = array();
		$streets   = array();
		$weights   = array();

		foreach ( JsonFile::read( $directory . '/osm/districts.geojson' )['features'] as $feature ) {
			$districts[ $feature['properties']['slug'] ] = $feature['geometry']['coordinates'];
		}

		foreach ( JsonFile::read( $directory . '/osm/water.geojson' )['features'] as $feature ) {
			$water[] = array(
				'bounds'  => Geometry::bounds( $feature['geometry']['coordinates'] ),
				'polygon' => $feature['geometry']['coordinates'],
			);
		}

		foreach ( JsonFile::read( $directory . '/osm/streets.geojson' )['features'] as $feature ) {
			$properties = $feature['properties'];

			if ( in_array( $properties['name_en'], self::EXCLUDED, true ) ) {
				continue;
			}

			$is_house_road = in_array( $properties['highway'], self::HOUSE_ROADS, true );
			// Numbered streets ("24th Sadova Street") belong to garden plots and private housing.
			$is_numbered = ctype_digit( $properties['name_en'][0] ?? '' );

			// A street is a MultiLineString; every part is weighted by its own length.
			foreach ( $feature['geometry']['coordinates'] as $line ) {
				$length = max( 1, (int) round( Geometry::length( $line ) ) );

				$streets[ $properties['district'] ][] = array(
					// The source mixes both apostrophes; the typographic one is used everywhere.
					'name'    => str_replace( "'", "\u{2019}", $properties['name_uk'] ),
					'name_en' => str_replace( "'", "\u{2019}", $properties['name_en'] ),
					'line'    => $line,
				);

				$weights[ $properties['district'] ]['apartment'][] = $is_numbered ? 0 : $length;
				$weights[ $properties['district'] ]['house'][]     = $is_house_road ? $length : 0;
			}
		}

		return new self( $districts, $water, $streets, $weights );
	}

	/**
	 * Picks an address in a district.
	 *
	 * @param string $district District slug.
	 * @param bool   $is_house Whether the property is a private house.
	 * @param Dice   $dice     Random stream of the property.
	 * @return Address
	 *
	 * @throws RuntimeException When no valid point is found.
	 */
	public function locate( string $district, bool $is_house, Dice $dice ): Address {
		$weights = $this->weights[ $district ][ $is_house ? 'house' : 'apartment' ] ?? array();

		$attempts = array_sum( $weights ) > 0 ? self::MAX_ATTEMPTS : 0;

		for ( $attempt = 0; $attempt < $attempts; $attempt++ ) {
			$index    = (int) $dice->pick( $weights );
			$distance = $dice->uniform( 0.0, (float) $weights[ $index ] );
			$side     = $dice->integer( 0, 1 );
			$setback  = $dice->integer( self::SETBACK[0], self::SETBACK[1] );
			$point    = Geometry::point_along( $this->streets[ $district ][ $index ]['line'], $distance, $side ? $setback : -$setback );

			if ( ! Geometry::contains( $this->districts[ $district ], $point ) || $this->is_water( $point ) ) {
				continue;
			}

			return new Address(
				$this->streets[ $district ][ $index ]['name'],
				$this->streets[ $district ][ $index ]['name_en'],
				// Odd numbers on one side of the street, even numbers on the other.
				2 * (int) floor( $distance / ( 2 * self::METERS_PER_NUMBER ) ) + 1 + $side,
				round( $point[1], 5 ),
				round( $point[0], 5 ),
			);
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
		throw new RuntimeException( sprintf( 'No address found in district "%s".', $district ) );
	}

	/**
	 * Checks whether a point lies in a river, a lake or a pond.
	 *
	 * @param array<int, float> $point Point.
	 * @return bool
	 */
	private function is_water( array $point ): bool {
		foreach ( $this->water as $water ) {
			list( $west, $south, $east, $north ) = $water['bounds'];

			if ( $point[0] >= $west && $point[0] <= $east && $point[1] >= $south && $point[1] <= $north
				&& Geometry::contains( $water['polygon'], $point )
			) {
				return true;
			}
		}

		return false;
	}
}
