<?php
/**
 * Puts the recording replacement in the place of WP-CLI, which is not a Composer dependency.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace WP_CLI\Utils; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- The namespace of WP-CLI.

use MB\RealEstate\Tests\Integration\Cli\FakeCli;

class_alias( FakeCli::class, 'WP_CLI' );

/**
 * Returns the recording progress bar.
 *
 * @param string $message Title of the progress bar.
 * @param int    $count   Total number of items.
 * @return FakeCli
 */
function make_progress_bar( string $message, int $count ): FakeCli {
	FakeCli::$output[] = $message . ': ' . $count;

	return new FakeCli();
}
