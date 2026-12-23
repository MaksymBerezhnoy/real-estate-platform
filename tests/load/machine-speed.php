<?php

/**
 * Measures the machine, so that the limits of the load test fit it. Used by tests/load/run-scaled.sh.
 *
 *   php tests/load/machine-speed.php measure wp       Prints how long WordPress needs to start and to do a little, in ms.
 *   php tests/load/machine-speed.php factor 460 0.8   Prints LIMIT_FACTOR=0.8 multiplied for a machine with 460 ms.
 *   php tests/load/machine-speed.php compare 460 480  Fails when the speed changed during the test.
 *
 * WordPress starts without the plugins and the theme, so a change of them does not move the limits. A change of
 * WordPress, PHP, the must-use plugins, config/application.php or the Composer autoloader does. A loop of calculations
 * would not do, some processors are faster with it than with pages.
 */

declare( strict_types=1 );

// From 42 runs of the load test on 21 runners of GitHub on 2026-12-23, see "The speed of the runner" in
// docs/benchmarks/object-cache.md. The runners took 292 to 566 ms.
const MBRE_SPEED_REFERENCE = 460;  // The time in ms with which the limits stay as they are.
const MBRE_SPEED_FLOOR     = 0.8;  // The smallest factor that is used: the pages of a fast machine vary more.
const MBRE_SPEED_LOWEST    = 0.5;  // A machine beyond these two is too far from those that were measured: 0.63 to 1.23.
const MBRE_SPEED_HIGHEST   = 1.3;
const MBRE_SPEED_CHANGE    = 0.15; // Largest change during the test. It was 7% at most.
const MBRE_SPEED_PROCESSES = 4;    // As many as the web server of the job has: they share the cores.
const MBRE_SPEED_ROUNDS    = 8;
const MBRE_SPEED_WORK      = 'echo strlen( do_blocks( str_repeat( "<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->", 300 ) ) ), count( get_posts() );';

/**
 * Prints an error and ends the process.
 *
 * @param string $message Text of the error.
 * @return never
 */
function mbre_speed_fail( string $message ): never {
	fwrite( STDERR, "Inconclusive: $message\n" );
	exit( 1 );
}

$action  = $argv[1] ?? '';
$program = array_slice( $argv ?? array(), 2 );

// One of the processes of "measure".
if ( 'work' === $action ) {
	$command = implode( ' ', array_map( 'escapeshellarg', $program ) );

	for ( $round = 0; $round < MBRE_SPEED_ROUNDS; $round++ ) {
		$start = hrtime( true );
		exec( $command, $output, $status );
		$time = ( hrtime( true ) - $start ) / 1_000_000;

		if ( 0 !== $status ) {
			exit( 1 );
		}
		echo $time . "\n";
	}
	exit;
}

if ( 'measure' === $action ) {
	$command   = array( PHP_BINARY, __FILE__, 'work', ...$program, '--skip-plugins', '--skip-themes', 'eval', MBRE_SPEED_WORK );
	$processes = array();
	$times     = array();

	for ( $number = 0; $number < MBRE_SPEED_PROCESSES; $number++ ) {
		$processes[] = popen( implode( ' ', array_map( 'escapeshellarg', $command ) ), 'r' );
	}

	foreach ( $processes as $process ) {
		$lines = false === $process ? array() : array_filter( explode( "\n", (string) stream_get_contents( $process ) ) );

		if ( false === $process || 0 !== pclose( $process ) || MBRE_SPEED_ROUNDS !== count( $lines ) ) {
			mbre_speed_fail( 'WordPress did not start.' );
		}
		$times = array( ...$times, ...array_map( 'floatval', $lines ) );
	}

	sort( $times );
	echo round( $times[ intdiv( count( $times ), 2 ) ] ) . "\n";
	exit;
}

if ( 'factor' === $action ) {
	$speed   = (float) ( $argv[2] ?? 0 );
	$base    = (float) ( $argv[3] ?? 1 );
	$machine = round( $speed / MBRE_SPEED_REFERENCE, 3 );
	$factor  = max( MBRE_SPEED_FLOOR, $machine );

	// The limits stay in one place, the k6 script.
	if ( ! preg_match( '/^const LIMITS = \{(.+)\};$/m', (string) file_get_contents( __DIR__ . '/catalog.js' ), $found ) ) {
		mbre_speed_fail( 'there is no line with LIMITS in catalog.js.' );
	}
	preg_match_all( '/(\w+): (\d+)/', $found[1], $limits, PREG_SET_ORDER );

	fwrite( STDERR, sprintf( "Machine: %s ms to start WordPress, %s ms on the reference machine, ratio %s (allowed %s to %s), factor %s.\n", $speed, MBRE_SPEED_REFERENCE, $machine, MBRE_SPEED_LOWEST, MBRE_SPEED_HIGHEST, $factor ) );
	foreach ( $limits as list( , $kind, $limit ) ) {
		fwrite( STDERR, sprintf( "  %-9s p95 limit %d ms, on this machine %d ms\n", $kind, round( $limit * $base ), round( $limit * $base * $factor ) ) );
	}

	if ( $machine < MBRE_SPEED_LOWEST || $machine > MBRE_SPEED_HIGHEST ) {
		mbre_speed_fail( 'runner speed out of range, rerun the job.' );
	}

	echo round( $base * $factor, 4 ) . "\n";
	exit;
}

if ( 'compare' === $action ) {
	$before = (float) ( $argv[2] ?? 0 );
	$after  = (float) ( $argv[3] ?? 0 );
	$change = $before > 0 ? $after / $before - 1 : INF;

	fwrite( STDERR, sprintf( "Machine: %s ms before the test, %s ms after it, %+.0f%% (allowed %.0f%%).\n", $before, $after, 100 * $change, 100 * MBRE_SPEED_CHANGE ) );
	if ( abs( $change ) > MBRE_SPEED_CHANGE ) {
		mbre_speed_fail( 'runner speed changed during the test, rerun the job.' );
	}
	exit;
}

fwrite( STDERR, "Use measure, factor or compare.\n" );
exit( 1 );
