<?php

/**
 * Fills the benchmark database or rebuilds its index, and prints how long it took to a file as JSON.
 *
 *   wp eval-file bin/benchmark/fill.php generate <result file> <count> [skip-photos]
 *   wp eval-file bin/benchmark/fill.php rebuild <result file>
 *
 * Run by bin/benchmark-scaling.sh. The database is checked here, in the process that deletes its properties.
 */

// No strict_types: "wp eval-file" evaluates the file after code of its own.

if ( ! str_contains( DB_NAME, 'bench' ) || getenv( 'DB_NAME' ) !== DB_NAME ) {
	WP_CLI::error( sprintf( 'Nothing was changed: this is the database "%s", the benchmark expects "%s".', DB_NAME, getenv( 'DB_NAME' ) ) );
}

global $wpdb;

$action = $args[0] ?? '';
$file   = $args[1] ?? '';
$run    = static function ( array $command, array $options = array() ): float {
	$started = hrtime( true );
	WP_CLI::run_command( $command, $options );

	return round( ( hrtime( true ) - $started ) / 1e9, 1 );
};
$expect = static function ( int $count ) use ( $wpdb ): void {
	// In every status: about 3% are drafts.
	$found = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_type = 'mbre_property'" );

	if ( $found !== $count ) {
		WP_CLI::error( "The database has $found properties instead of $count." );
	}
};

if ( 'generate' === $action ) {
	$count = (int) ( $args[2] ?? 0 );
	$cache = $wpdb->get_row( "SHOW VARIABLES LIKE 'query_cache_type'" );

	// It would answer a repeated query without running it. MySQL 8 does not have it any more.
	if ( null !== $cache && 'OFF' !== $cache->Value ) {
		WP_CLI::error( "The query cache of the database is $cache->Value, it must be OFF." );
	}

	$result = array(
		'query_cache'   => $cache->Value ?? 'none',
		// On its own: the time of the generator must not depend on what was there before.
		'purge_seconds' => $run(
			array( 'mbre', 'generate' ),
			array(
				'count' => 0,
				'reset' => true,
				'yes'   => true,
			)
		),
	);
	$expect( 0 );

	$result['generate_seconds'] = $run(
		array( 'mbre', 'generate' ),
		array(
			'count' => $count,
			'seed'  => 42,
			'today' => '2026-12-01',
		) + ( 'skip-photos' === ( $args[3] ?? '' ) ? array( 'skip-photos' => true ) : array() )
	);
	$expect( $count );
} else {
	$result = array( 'rebuild_seconds' => $run( array( 'mbre', 'index', 'rebuild' ) ) );
}

if ( false === file_put_contents( $file, (string) wp_json_encode( $result ) ) ) {
	WP_CLI::error( "The result was not written to $file." );
}
