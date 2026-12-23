<?php
/**
 * Generated address.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Street address of a property with its coordinates.
 */
final class Address {

	/**
	 * Constructor.
	 *
	 * @param string $street    Street name in Ukrainian.
	 * @param string $street_en Street name in English.
	 * @param int    $number    House number.
	 * @param float  $latitude  Latitude in decimal degrees.
	 * @param float  $longitude Longitude in decimal degrees.
	 */
	public function __construct(
		public readonly string $street,
		public readonly string $street_en,
		public readonly int $number,
		public readonly float $latitude,
		public readonly float $longitude,
	) {}

	/**
	 * Returns the street with the house number.
	 *
	 * @return string
	 */
	public function label(): string {
		return sprintf( '%s, %d', $this->street, $this->number );
	}

	/**
	 * Returns the street with the house number in English.
	 *
	 * @return string
	 */
	public function label_en(): string {
		return sprintf( '%s, %d', $this->street_en, $this->number );
	}
}
