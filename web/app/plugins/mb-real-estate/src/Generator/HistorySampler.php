<?php
/**
 * Listing history distributions.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Generator;

use DateTimeImmutable;

defined( 'ABSPATH' ) || exit;

/**
 * Draws when a property was listed, whether it is sold and whether its price was reduced.
 */
final class HistorySampler {

	/**
	 * Listings are spread over this many days before the reference date.
	 */
	public const MAX_AGE_DAYS = 730;

	/**
	 * Listings are published between these seconds of the day: 08:00 and 21:00.
	 */
	private const PUBLISHING_HOURS = array( 28_800, 75_600 );

	/**
	 * Share of drafts in percent.
	 */
	private const DRAFT_PERCENT = 3;

	/**
	 * Share of sold properties in percent: among the newest and among the oldest listings.
	 */
	private const SOLD_PERCENT = array( 4, 34 );

	/**
	 * A price is reduced only after the listing has been up for this many days.
	 */
	public const REDUCTION_MIN_AGE_DAYS = 14;

	/**
	 * Share of reduced prices in percent among the listings that are old enough.
	 */
	private const REDUCTION_PERCENT = 22;

	/**
	 * Size of a reduction as a share of the previous price.
	 */
	private const REDUCTION_RANGE = array( 0.03, 0.15 );

	/**
	 * Constructor.
	 *
	 * @param DateTimeImmutable $today Reference date: the newest listing is from the day before.
	 */
	public function __construct( private readonly DateTimeImmutable $today ) {}

	/**
	 * Draws the history of one property.
	 *
	 * @param PropertyDraft $draft Sampled parameters.
	 * @param Dice          $dice  Random stream of the property.
	 * @return History
	 */
	public function sample( PropertyDraft $draft, Dice $dice ): History {
		// The number of listings falls evenly with their age: recent ones are more common, and no day stands out.
		$age_days  = 1 + (int) floor( ( self::MAX_AGE_DAYS - 1 ) * ( 1 - sqrt( 1 - $dice->uniform( 0.0, 1.0 ) ) ) );
		$published = $this->today
			->setTime( 0, 0 )
			->modify( sprintf( '-%d days', $age_days ) )
			->modify( sprintf( '+%d seconds', $dice->integer( self::PUBLISHING_HOURS[0], self::PUBLISHING_HOURS[1] ) ) );

		$is_draft     = $dice->integer( 1, 100 ) <= self::DRAFT_PERCENT;
		$sold_percent = self::SOLD_PERCENT[0] + ( self::SOLD_PERCENT[1] - self::SOLD_PERCENT[0] ) * $age_days / self::MAX_AGE_DAYS;
		$sold_roll    = $dice->uniform( 0.0, 100.0 );
		$is_reduced   = $dice->integer( 1, 100 ) <= self::REDUCTION_PERCENT;
		$reduction    = $dice->uniform( self::REDUCTION_RANGE[0], self::REDUCTION_RANGE[1] );
		$step         = PropertySampler::PRICE_STEP;

		return new History(
			$published,
			$is_draft,
			! $is_draft && $sold_roll < $sold_percent,
			$is_reduced && $age_days >= self::REDUCTION_MIN_AGE_DAYS
				? max( $draft->price + $step, (int) round( $draft->price / ( 1 - $reduction ) / $step ) * $step )
				: 0,
		);
	}
}
