<?php
/**
 * Memory release between batches.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Generator;

/**
 * Frees what WordPress keeps in memory for every post of a long run.
 */
final class BatchMemory {

	/**
	 * Empties the in-memory object cache and, with SAVEQUERIES, the query log.
	 *
	 * @return void
	 */
	public static function release(): void {
		global $wpdb;

		// A persistent cache drop-in may lack this feature: a full flush would empty the cache of the
		// whole site, so the runtime cache is then left to the drop-in.
		if ( wp_cache_supports( 'flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}

		$wpdb->queries = array();
	}
}
