<?php

/**
 * Timing shared by the benchmark scripts.
 */

declare( strict_types=1 );

/**
 * Returns the median and the 95th percentile.
 *
 * @param non-empty-list<float> $times Times.
 * @return array{median: float, p95: float}
 */
function mbre_bench_percentiles( array $times ): array {
	sort( $times );

	return array(
		'median' => round( $times[ intdiv( count( $times ), 2 ) ], 3 ),
		'p95'    => round( $times[ (int) ceil( count( $times ) * 0.95 ) - 1 ], 3 ),
	);
}

/**
 * Returns the SELECT queries that a callback sends to a table.
 *
 * @param callable(): mixed $callback Code.
 * @param string            $table    Table name.
 * @return list<string>
 */
function mbre_bench_queries( callable $callback, string $table ): array {
	$queries = array();
	$record  = static function ( string $sql ) use ( &$queries ): string {
		$queries[] = $sql;

		return $sql;
	};

	add_filter( 'query', $record );
	$callback();
	remove_filter( 'query', $record );

	return array_values( array_filter( $queries, static fn ( string $sql ): bool => str_starts_with( $sql, 'SELECT' ) && str_contains( $sql, $table ) ) );
}

/**
 * Times a callback in milliseconds after one run that does not count.
 *
 * @param callable(): mixed      $callback Measured code.
 * @param int                    $runs     Measured runs.
 * @param (callable(): mixed)|null $before Called before every run, not measured.
 * @return array{median: float, p95: float}
 */
function mbre_bench_measure( callable $callback, int $runs, ?callable $before = null ): array {
	$times = array();

	for ( $run = 0; $run <= $runs; $run++ ) {
		if ( null !== $before ) {
			$before();
		}

		$started = hrtime( true );
		$callback();
		$times[] = ( hrtime( true ) - $started ) / 1e6;
	}

	return mbre_bench_percentiles( array_slice( $times, 1 ) );
}

/**
 * Returns the statement that copies every row of the index table to another language with a neutral text.
 *
 * The columns are named: a column added to the table later must not shift the values.
 *
 * @param string $table    Index table.
 * @param string $language Language of the copies.
 * @return string
 */
function mbre_bench_copy_language_sql( string $table, string $language ): string {
	$columns = 'type_id, district_id, agency_id, price, area, rooms, floor, floors_total, is_sold, published_at, lat, lng, location';

	return "INSERT INTO $table (post_id, lang, $columns, search_text)
		SELECT post_id + 100000000, '$language', $columns, CONCAT('property ', post_id) FROM $table";
}
