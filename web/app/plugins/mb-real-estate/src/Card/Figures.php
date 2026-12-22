<?php
/**
 * Card figures.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Card;

defined( 'ABSPATH' ) || exit;

/**
 * Calculates and formats the figures of a property card.
 */
final class Figures {

	/**
	 * Formats an amount in US dollars with non-breaking spaces between thousands.
	 *
	 * @param int $amount Amount.
	 * @return string
	 */
	public static function money( int $amount ): string {
		return '$' . number_format( $amount, 0, '', "\u{00A0}" );
	}

	/**
	 * Returns the rounded price of a square meter, 0 if the price or the area is unknown.
	 *
	 * @param int   $price Price.
	 * @param float $area  Area in square meters.
	 * @return int
	 */
	public static function price_per_meter( int $price, float $area ): int {
		return $area > 0 ? (int) round( $price / $area ) : 0;
	}

	/**
	 * Returns the floor of an apartment, such as "5/9", or "5" if the total is unknown.
	 *
	 * @param int $floor        Floor.
	 * @param int $floors_total Number of floors in the building, 0 if unknown.
	 * @return string
	 */
	public static function floor_of_total( int $floor, int $floors_total ): string {
		return $floors_total > 0 ? "$floor/$floors_total" : (string) $floor;
	}
}
