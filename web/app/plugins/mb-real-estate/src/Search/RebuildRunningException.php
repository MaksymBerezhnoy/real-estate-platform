<?php
/**
 * Failure to start an index rebuild while another one runs.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Another rebuild is running, and it may only be replaced by force.
 */
final class RebuildRunningException extends RuntimeException {
}
