<?php
/**
 * Card badge.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Card;

defined( 'ABSPATH' ) || exit;

/**
 * Badge over the photo of a property card.
 */
enum Badge: string {

	case Fresh        = 'new';
	case PriceReduced = 'price-reduced';

	/**
	 * Age in days at which a listing is no longer new: it is new today and yesterday.
	 */
	public const FRESH_DAYS = 2;

	/**
	 * Returns the badge of a listing; a reduced price wins over a new listing.
	 *
	 * @param int      $price          Asking price, 0 if unknown.
	 * @param int      $previous_price Price before the reduction, 0 if there was none.
	 * @param int|null $age_days       Days since the publication, null if unknown.
	 * @return self|null
	 */
	public static function choose( int $price, int $previous_price, ?int $age_days ): ?self {
		return match ( true ) {
			$price > 0 && $previous_price > $price             => self::PriceReduced,
			null !== $age_days && $age_days < self::FRESH_DAYS => self::Fresh,
			default                                            => null,
		};
	}
}
