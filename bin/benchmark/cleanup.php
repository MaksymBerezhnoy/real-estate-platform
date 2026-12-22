<?php

/**
 * Times the last step of an index rebuild, IndexTable::delete_all_unpublished(), which looks for rows without a
 * public property in the whole index. Prints JSON.
 *
 *   wp eval-file bin/benchmark/cleanup.php
 *
 * Run it after "wp mbre index rebuild", and not after bin/benchmark-index.php: the rows of the second language that
 * it adds have no properties, so they would all be deleted. The first run is reported apart from the others: after a
 * restart of the database it reads the tables from the disk.
 */

// No strict_types: "wp eval-file" evaluates the file after code of its own.

use MB\RealEstate\Search\IndexTable;

if ( ! str_contains( DB_NAME, 'bench' ) ) {
	WP_CLI::error( 'The database name must contain "bench".' );
}

require_once __DIR__ . '/functions.php';

global $wpdb;

$index   = new IndexTable();
$table   = $index->name();
$count   = static fn (): int => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" );
$run     = static function () use ( $index, $table ): void {
	if ( ! $index->delete_all_unpublished( $table ) ) {
		WP_CLI::error( 'The query failed.' );
	}
};
// The counter of the server. Counting the rows before the first run would read the index into memory.
$deleted = static fn (): int => (int) $wpdb->get_var( "SHOW SESSION STATUS LIKE 'Handler_delete'", 1 );
$before  = $deleted();
$started = hrtime( true );
$run();
$first = round( ( hrtime( true ) - $started ) / 1e6, 3 );

$queries = mbre_bench_queries( $run, $table );
$result  = array(
	'rows'  => $count(),
	'first' => $first,
	'next'  => mbre_bench_measure( $run, (int) ( getenv( 'MBRE_BENCH_RUNS' ) ?: 21 ) ),
	'plan'  => $wpdb->get_results( "EXPLAIN $queries[0]", ARRAY_A ),
);

if ( $deleted() !== $before ) {
	WP_CLI::error( 'Rows were deleted while the time was taken.' );
}

WP_CLI::line( (string) wp_json_encode( $result ) );
