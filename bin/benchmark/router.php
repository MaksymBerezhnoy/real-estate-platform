<?php

/**
 * Router of PHP's own server for the benchmark: every address goes to WordPress.
 *
 * A request with the header X-Benchmark-Queries gets the number of queries and their time after the page.
 */

// Query Monitor collects data on every request, and its db.php works even when the plugin is not active.
define( 'QM_DISABLED', true );

if ( isset( $_SERVER['HTTP_X_BENCHMARK_QUERIES'] ) ) {
	define( 'SAVEQUERIES', true );

	register_shutdown_function(
		static function (): void {
			global $wpdb;

			// Null when the object cache answered everything.
			$queries = $wpdb->queries ?? array();

			printf( "\nmbre-bench:%d:%.3f", count( $queries ), array_sum( array_column( $queries, 1 ) ) * 1000 );
		}
	);
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF']    = '/index.php';

require dirname( __DIR__, 2 ) . '/web/index.php';
