<?php
/**
 * Memory release between batches.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Frees what WordPress keeps in memory for every post of a long batch run.
 */
final class BatchMemory {

	/**
	 * Empties the in-memory object cache and, with SAVEQUERIES, the query log.
	 *
	 * @return void
	 */
	public static function release(): void {
		global $wpdb;

		// A persistent cache drop-in may not support this. Then the runtime cache is not freed and memory
		// can grow during the run, as before, but without the doing-it-wrong notice of core.
		if ( wp_cache_supports( 'flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}

		$wpdb->queries = array();
	}
}
