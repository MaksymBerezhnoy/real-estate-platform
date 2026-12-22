<?php
/**
 * Failure to continue an index rebuild that has ended.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * This rebuild was finished, removed or replaced by another process: the database has not failed.
 */
final class RebuildReplacedException extends RuntimeException {
}
