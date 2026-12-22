<?php
/**
 * Generated property parameters.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Parameters of one property before it is saved.
 */
final class PropertyDraft {

	/**
	 * Constructor.
	 *
	 * @param string $type         Property type slug.
	 * @param string $district     District slug.
	 * @param string $agency       Agency slug.
	 * @param int    $rooms        Number of rooms.
	 * @param float  $area         Total area in square meters.
	 * @param int    $price        Asking price in US dollars.
	 * @param int    $floor        Floor, 0 for a house.
	 * @param int    $floors_total Number of floors in the building.
	 */
	public function __construct(
		public readonly string $type,
		public readonly string $district,
		public readonly string $agency,
		public readonly int $rooms,
		public readonly float $area,
		public readonly int $price,
		public readonly int $floor,
		public readonly int $floors_total,
	) {}
}
