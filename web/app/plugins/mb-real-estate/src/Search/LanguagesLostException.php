<?php
/**
 * Failure to read the languages of Polylang.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Polylang cannot read its languages: that concerns every property, not the one being indexed.
 */
final class LanguagesLostException extends RuntimeException {
}
