<?php
/**
 * Generated listing history.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Generator;

use DateTimeImmutable;

defined( 'ABSPATH' ) || exit;

/**
 * Publication date, status and price history of one property.
 */
final class History {

	/**
	 * Constructor.
	 *
	 * @param DateTimeImmutable $published      Publication date and time.
	 * @param bool              $is_draft       Whether the listing is not published yet.
	 * @param bool              $is_sold        Whether the property is sold.
	 * @param int               $previous_price Price before the reduction in US dollars, 0 if there was none.
	 */
	public function __construct(
		public readonly DateTimeImmutable $published,
		public readonly bool $is_draft,
		public readonly bool $is_sold,
		public readonly int $previous_price,
	) {}
}
