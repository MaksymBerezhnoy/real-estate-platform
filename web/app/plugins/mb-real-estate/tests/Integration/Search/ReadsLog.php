<?php
/**
 * Access to the PHP error log for tests.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Search;

/**
 * Collects what the code under test writes to the PHP error log.
 */
trait ReadsLog {

	/**
	 * Runs code and returns what it has written to the PHP error log.
	 *
	 * @param callable $code Code to run.
	 * @return string
	 */
	private function log_of( callable $code ): string {
		$file    = wp_tempnam();
		$old_log = ini_set( 'error_log', $file ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restored below.

		try {
			$code();

			return implode( '', (array) file( $file ) );
		} finally {
			ini_set( 'error_log', (string) $old_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restores the setting.
			wp_delete_file( $file );
		}
	}
}
