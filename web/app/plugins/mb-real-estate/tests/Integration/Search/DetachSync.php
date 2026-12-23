<?php
/**
 * Control over the index synchronization in integration tests.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Search;

use MB\RealEstate\Search\IndexSync;
use MB\RealEstate\Search\LocationSync;

/**
 * Removes the synchronization of the properties and of the locations from the hooks. The test library restores them after the test.
 */
trait DetachSync {

	/**
	 * Removes every registered synchronization, the one of the plugin included.
	 *
	 * @param string $keep Hook to leave.
	 * @return void
	 */
	private function detach_sync( string $keep = '' ): void {
		foreach ( $GLOBALS['wp_filter'] as $name => $hook ) {
			foreach ( $hook->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $callback ) {
					if ( $name !== $keep && is_array( $callback['function'] ) && ( $callback['function'][0] instanceof IndexSync || $callback['function'][0] instanceof LocationSync ) ) {
						remove_filter( $name, $callback['function'], $priority );
					}
				}
			}
		}
	}
}
