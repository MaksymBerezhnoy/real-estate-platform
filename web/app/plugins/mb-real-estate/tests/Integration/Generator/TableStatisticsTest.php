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
 * ANALYZE TABLE commits the open transaction, so these tests write no rows before it.
 * The transaction the test case opened goes on after the commit and is rolled back as usual.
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
}
