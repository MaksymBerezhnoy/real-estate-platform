<?php
/**
 * End of a command in tests.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Cli;

use Exception;

/**
 * Thrown where WP-CLI exits. Not a RuntimeException: a command must neither catch it nor pass its own errors off as it.
 */
final class CommandStopped extends Exception {
}
