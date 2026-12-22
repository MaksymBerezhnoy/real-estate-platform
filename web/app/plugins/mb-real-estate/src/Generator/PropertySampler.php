<?php
/**
 * Property parameter distributions.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Draws correlated property parameters: type, district, rooms, area, price and floors.
 */
final class PropertySampler {

	public const APARTMENT = 'apartment';
	public const HOUSE     = 'house';

	/**
	 * Room count weights by property type.
	 */
	private const ROOMS = array(
		self::APARTMENT => array(
			1 => 32,
			2 => 38,
			3 => 22,
			4 => 6,
			5 => 2,
		),
		self::HOUSE     => array(
			3 => 20,
			4 => 35,
			5 => 28,
			6 => 12,
			7 => 5,
		),
	);

	/**
	 * Apartment area range in square meters by room count.
	 */
	public const APARTMENT_AREA = array(
		1 => array( 24.0, 48.0 ),
		2 => array( 44.0, 75.0 ),
		3 => array( 62.0, 110.0 ),
		4 => array( 85.0, 150.0 ),
		5 => array( 120.0, 220.0 ),
	);

	/**
	 * House area range in square meters by room count.
	 */
	public const HOUSE_AREA = array(
		3 => array( 85.0, 190.0 ),
		4 => array( 105.0, 260.0 ),
		5 => array( 130.0, 330.0 ),
		6 => array( 205.0, 380.0 ),
		7 => array( 300.0, 450.0 ),
	);

	/**
	 * Storey weights of a house by the smallest area they apply to: a small house is not tall.
	 */
	private const HOUSE_STOREYS = array(
		300 => array(
			2 => 70,
			3 => 30,
		),
		200 => array(
			1 => 10,
			2 => 75,
			3 => 15,
		),
		120 => array(
			1 => 30,
			2 => 70,
		),
		0   => array(
			1 => 55,
			2 => 45,
		),
	);

	/**
	 * Height weights of an apartment building.
	 */
	private const APARTMENT_FLOORS = array(
		5  => 18,
		9  => 26,
		12 => 8,
		16 => 20,
		22 => 10,
		25 => 12,
		33 => 6,
	);

	/**
	 * A square meter of a house costs less than one of an apartment in the same district.
	 */
	private const HOUSE_PRICE_FACTOR = 0.6;

	/**
	 * Asking prices are rounded to this step in US dollars.
	 */
	public const PRICE_STEP = 500;

	/**
	 * Constructor.
	 *
	 * @param Reference $reference Reference data.
	 */
	public function __construct( private readonly Reference $reference ) {}

	/**
	 * Draws the parameters of one property.
	 *
	 * @param Dice $dice Random stream of the property.
	 * @return PropertyDraft
	 */
	public function sample( Dice $dice ): PropertyDraft {
		$type     = (string) $dice->pick( $this->weights( $this->reference->property_types, 'weight' ) );
		$is_house = self::HOUSE === $type;
		$district = (string) $dice->pick( $this->weights( $this->reference->districts, $is_house ? 'house_weight' : 'apartment_weight' ) );
		$rooms    = (int) $dice->pick( self::ROOMS[ $type ] );

		list( $min, $max ) = $is_house ? self::HOUSE_AREA[ $rooms ] : self::APARTMENT_AREA[ $rooms ];
		$area              = round( $dice->centered( $min, $max ), 1 );

		$price_per_m2 = $this->reference->districts[ $district ]['price_per_m2'] * ( $is_house ? self::HOUSE_PRICE_FACTOR : 1 );
		$price        = (int) round( $area * $price_per_m2 * $dice->centered( 0.75, 1.3 ) / self::PRICE_STEP ) * self::PRICE_STEP;

		$floors_total = (int) $dice->pick( $is_house ? $this->house_storeys( $area ) : self::APARTMENT_FLOORS );

		return new PropertyDraft(
			$type,
			$district,
			(string) $dice->pick( $this->weights( $this->reference->agencies, 'weight' ) ),
			$rooms,
			$area,
			$price,
			$is_house ? 0 : $dice->integer( 1, $floors_total ),
			$floors_total,
		);
	}

	/**
	 * Returns the storey weights of a house of the given area.
	 *
	 * @param float $area Total area in square meters.
	 * @return array<int, int>
	 */
	private function house_storeys( float $area ): array {
		foreach ( self::HOUSE_STOREYS as $min_area => $weights ) {
			if ( $area >= $min_area ) {
				return $weights;
			}
		}

		return self::HOUSE_STOREYS[0];
	}

	/**
	 * Extracts one weight column, keeping the slugs as keys.
	 *
	 * @param array<string, array<string, mixed>> $entries Entries by slug.
	 * @param string                              $column  Weight column.
	 * @return array<string, int>
	 */
	private function weights( array $entries, string $column ): array {
		return array_map( static fn ( array $entry ): int => (int) $entry[ $column ], $entries );
	}
}
