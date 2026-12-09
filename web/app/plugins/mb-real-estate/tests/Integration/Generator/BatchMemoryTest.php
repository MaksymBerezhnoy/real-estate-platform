<?php
/**
 * Tests for the memory release between batches.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Generator;

use MB\RealEstate\Generator\BatchMemory;
use WP_UnitTestCase;

/**
 * Batch memory tests.
 */
final class BatchMemoryTest extends WP_UnitTestCase {

	/**
	 * The runtime cache and the query log are emptied.
	 *
	 * @return void
	 */
	public function test_release_empties_runtime_cache_and_query_log(): void {
		global $wpdb;

		wp_cache_set( 'key', 'value', 'mbre_test' );
		$wpdb->queries = array( array( 'SELECT 1', 0.1, 'caller' ) );

		BatchMemory::release();

		$this->assertFalse( wp_cache_get( 'key', 'mbre_test' ) );
		$this->assertSame( array(), $wpdb->queries );
	}
}
