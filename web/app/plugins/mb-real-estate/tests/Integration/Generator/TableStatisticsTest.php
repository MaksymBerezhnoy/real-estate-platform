<?php
/**
 * Tests for the table statistics refresh.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Generator;

use MB\RealEstate\Generator\TableStatistics;
use WP_UnitTestCase;

/**
 * ANALYZE TABLE implicitly commits and ends the transaction the test case opened. With autocommit
 * off the next statement starts a new one, which tear_down rolls back. A test in this class must
 * not write rows before refresh(): the commit would keep them.
 */
final class TableStatisticsTest extends WP_UnitTestCase {

	/**
	 * Analyzes each bulk-filled table once.
	 *
	 * @return void
	 */
	public function test_refresh_analyzes_each_table(): void {
		global $wpdb;

		$queries = array();
		$collect = static function ( string $query ) use ( &$queries ): string {
			$queries[] = $query;
			return $query;
		};

		add_filter( 'query', $collect );
		$errors = TableStatistics::refresh( TableStatistics::tables() );
		remove_filter( 'query', $collect );

		$this->assertSame( array(), $errors );
		$this->assertSame(
			array(
				"ANALYZE TABLE `{$wpdb->posts}`",
				"ANALYZE TABLE `{$wpdb->postmeta}`",
				"ANALYZE TABLE `{$wpdb->term_relationships}`",
				"ANALYZE TABLE `{$wpdb->term_taxonomy}`",
			),
			$queries
		);
	}

	/**
	 * Returns the error of a table that cannot be analyzed instead of failing.
	 *
	 * @return void
	 */
	public function test_refresh_reports_a_missing_table(): void {
		global $wpdb;

		$missing = $wpdb->prefix . 'mbre_missing';
		$errors  = TableStatistics::refresh( array( $missing, $wpdb->posts ) );

		$this->assertSame( array( $missing ), array_keys( $errors ) );
		$this->assertNotSame( '', $errors[ $missing ] );
	}

	/**
	 * Returns a query error without wpdb printing it.
	 *
	 * @return void
	 */
	public function test_refresh_returns_a_query_error_unprinted(): void {
		global $wpdb;

		$break = static fn( string $query ): string => str_replace( 'ANALYZE TABLE', 'ANALYZE TABEL', $query );

		$this->expectOutputString( '' );
		add_filter( 'query', $break );
		$errors = TableStatistics::refresh( array( $wpdb->posts ) );
		remove_filter( 'query', $break );

		$this->assertSame( array( $wpdb->posts ), array_keys( $errors ) );
		$this->assertStringContainsString( 'SQL syntax', $errors[ $wpdb->posts ] );
		$this->assertFalse( $wpdb->suppress_errors, 'The previous setting is restored.' );
	}

	/**
	 * Counts a query that returns nothing, as without a connection, as a failure.
	 *
	 * @return void
	 */
	public function test_refresh_reports_an_empty_result(): void {
		global $wpdb;

		$wpdb->ready = false;

		try {
			$errors = TableStatistics::refresh( array( $wpdb->posts ) );
		} finally {
			$wpdb->ready = true;
		}

		$this->assertSame( array( $wpdb->posts ), array_keys( $errors ) );
	}
}
