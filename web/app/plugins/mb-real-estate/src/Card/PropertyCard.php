<?php
/**
 * Property card data.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Card;

defined( 'ABSPATH' ) || exit;

/**
 * Everything a property card shows, as plain text: escape on output. An empty string means "do not show".
 */
final class PropertyCard {

	/**
	 * Constructor.
	 *
	 * @param int        $id              Property ID.
	 * @param string     $title           Property title.
	 * @param string     $url             Property page URL.
	 * @param int        $image_id        Cover attachment ID, 0 if there is none.
	 * @param string     $image_alt       Cover alternative text.
	 * @param int        $photo_count     Number of photos in the gallery.
	 * @param Badge|null $badge           Badge, null if there is none.
	 * @param string     $badge_label     Badge text.
	 * @param string     $price           Price.
	 * @param string     $price_per_meter Price of a square meter.
	 * @param string     $rooms           Number of rooms.
	 * @param string     $area            Area.
	 * @param string     $floor           Floor of an apartment or number of floors of a house.
	 * @param string     $address         Street, house number and district.
	 * @param string     $agency          Agency name.
	 * @param string     $age             Time since the publication.
	 * @param bool       $is_sold         Whether the property is sold.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $title,
		public readonly string $url,
		public readonly int $image_id,
		public readonly string $image_alt,
		public readonly int $photo_count,
		public readonly ?Badge $badge,
		public readonly string $badge_label,
		public readonly string $price,
		public readonly string $price_per_meter,
		public readonly string $rooms,
		public readonly string $area,
		public readonly string $floor,
		public readonly string $address,
		public readonly string $agency,
		public readonly string $age,
		public readonly bool $is_sold,
	) {}
}
