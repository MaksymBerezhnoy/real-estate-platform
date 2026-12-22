<?php
/**
 * Unit of a listing age.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Card;

defined( 'ABSPATH' ) || exit;

/**
 * Unit in which the age of a listing is shown.
 */
enum AgeUnit {

	case Day;
	case Week;
	case Month;
	case Year;
}
