<?php
/**
 * Real tables in integration tests.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Search;

/**
 * Lets a test create and drop real tables.
 *
 * The test library turns every table into a temporary one, and InnoDB has no temporary tables
 * with a FULLTEXT index. Creating a real table commits the transaction that the library rolls
 * back, so a test that uses this trait deletes its own posts.
 */
trait RealTables {

	/**
	 * Turns off the replacement of tables with temporary ones.
	 *
	 * @return void
	 */
	private function use_real_tables(): void {
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
	}
}
