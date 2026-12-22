<?php
/**
 * Table statistics refresh after bulk writes.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Runs ANALYZE TABLE on the core tables the generator fills or empties in bulk.
 */
final class TableStatistics {

	/**
	 * Returns the tables with many rows written or deleted per property.
	 *
	 * @return array<int, string>
	 */
	public static function tables(): array {
		global $wpdb;

		// Terms and term meta are left out: the generator adds only a few dozen reference terms.
		return array( $wpdb->posts, $wpdb->postmeta, $wpdb->term_relationships, $wpdb->term_taxonomy );
	}

	/**
	 * Refreshes the statistics of each table.
	 *
	 * @param array<int, string> $tables Table names.
	 * @return array<string, string> Error messages by table, empty when every table was analyzed.
	 */
	public static function refresh( array $tables ): array {
		global $wpdb;

		$errors = array();

		// The errors are returned to the caller; wpdb would print them a second time.
		$suppress = $wpdb->suppress_errors();

		foreach ( $tables as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table maintenance, no API exists and nothing to cache.
			$rows = $wpdb->get_results( $wpdb->prepare( 'ANALYZE TABLE %i', $table ), ARRAY_A );

			if ( '' !== $wpdb->last_error ) {
				$errors[ $table ] = $wpdb->last_error;
				continue;
			}

			// Without a connection wpdb returns early with no error set.
			if ( empty( $rows ) ) {
				$errors[ $table ] = 'No result from the database.';
				continue;
			}

			// The server reports a failure as a result row, not as a query error.
			foreach ( $rows as $row ) {
				if ( 'error' === strtolower( (string) ( $row['Msg_type'] ?? '' ) ) ) {
					$errors[ $table ] = (string) ( $row['Msg_text'] ?? '' );
				}
			}
		}

		$wpdb->suppress_errors( $suppress );

		return $errors;
	}
}
