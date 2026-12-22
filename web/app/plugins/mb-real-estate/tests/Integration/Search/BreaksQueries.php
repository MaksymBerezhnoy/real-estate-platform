<?php
/**
 * Failing database queries for the tests.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Search;

/**
 * Makes chosen queries fail during a call and restores everything, also after an exception.
 */
trait BreaksQueries {

	/**
	 * Runs a callback while queries with a given part fail.
	 *
	 * @param string   $part     Part of the queries.
	 * @param callable $callback Code to run.
	 * @param int      $first    Number of the first such query that fails, from 1.
	 * @param int      $last     Number of the last one that fails.
	 * @return int Number of such queries.
	 */
	private function with_broken_queries( string $part, callable $callback, int $first = 1, int $last = PHP_INT_MAX ): int {
		global $wpdb;

		$count      = 0;
		$breaker    = static function ( string $query ) use ( &$count, $part, $first, $last ): string {
			if ( ! str_contains( $query, $part ) ) {
				return $query;
			}

			++$count;

			return $count >= $first && $count <= $last ? 'SELECT ID FROM mbre_missing' : $query;
		};
		$suppressed = $wpdb->suppress_errors( true );
		add_filter( 'query', $breaker );

		try {
			$callback();
		} finally {
			remove_filter( 'query', $breaker );
			$wpdb->suppress_errors( $suppressed );
		}

		return $count;
	}
}
