<?php
/**
 * Listing age.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Card;

use DateTimeImmutable;

defined( 'ABSPATH' ) || exit;

/**
 * Time since the publication of a listing.
 */
final class ListingAge {

	/**
	 * Constructor.
	 *
	 * @param int     $days  Calendar days since the publication.
	 * @param AgeUnit $unit  Unit to show.
	 * @param int     $count Number of full units, 0 days for today.
	 */
	private function __construct(
		public readonly int $days,
		public readonly AgeUnit $unit,
		public readonly int $count,
	) {}

	/**
	 * Counts calendar days in the time zone of the current moment.
	 *
	 * @param DateTimeImmutable $published Publication date and time.
	 * @param DateTimeImmutable $now       Current date and time.
	 * @return self
	 */
	public static function between( DateTimeImmutable $published, DateTimeImmutable $now ): self {
		$published_day = $published->setTimezone( $now->getTimezone() )->setTime( 0, 0 );
		$days          = max( 0, (int) $published_day->diff( $now->setTime( 0, 0 ) )->format( '%r%a' ) );

		return match ( true ) {
			$days < 7   => new self( $days, AgeUnit::Day, $days ),
			$days < 30  => new self( $days, AgeUnit::Week, intdiv( $days, 7 ) ),
			$days < 365 => new self( $days, AgeUnit::Month, intdiv( $days, 30 ) ),
			default     => new self( $days, AgeUnit::Year, intdiv( $days, 365 ) ),
		};
	}
}
