<?php

/**
 * Measures the machine, so that the limits of the load test fit it. Used by tests/load/run-scaled.sh.
 *
 *   php tests/load/machine-speed.php measure                 Prints the time of a fixed piece of work in ms.
 *   php tests/load/machine-speed.php factor 250 0.8          Prints LIMIT_FACTOR=0.8 multiplied for a machine with 250 ms.
 *   php tests/load/machine-speed.php compare 250 260         Fails when the speed changed during the test.
 *
 * The work does not use WordPress or the code of the project: a change of them must not move the limits.
 */

declare( strict_types=1 );

// From 24 runs of the job on 12 runners of GitHub on 2026-12-23, see "The speed of the runner" in
// docs/benchmarks/object-cache.md. The runners took 68 to 133 ms.
const MBRE_SPEED_REFERENCE = 110;  // The time in ms with which the limits stay as they are.
const MBRE_SPEED_LOWEST    = 0.5;  // The smallest and the largest factor. A machine beyond them was never measured.
const MBRE_SPEED_HIGHEST   = 1.25;
const MBRE_SPEED_CHANGE    = 0.15; // Largest change during the test. It was 8% at most.
const MBRE_SPEED_PROCESSES = 4;    // As many as the web server of the job has: they share the cores.

/**
 * Does what a page of WordPress does most: arrays, short strings, regular expressions and calls. Returns the time in ms.
 *
 * @return float
 */
function mbre_speed_round(): float {
	$start = hrtime( true );
	$items = array();

	for ( $number = 0; $number < 60000; $number++ ) {
		$key           = 'property-' . ( $number * 7919 % 20011 );
		$items[ $key ] = array(
			'title' => ucwords( str_replace( '-', ' ', $key ) ),
			'hash'  => md5( $key ),
			'price' => ( $items[ $key ]['price'] ?? 0 ) + $number,
		);
	}

	uasort( $items, static fn ( array $first, array $second ): int => $first['price'] <=> $second['price'] );

	$html = '';
	foreach ( $items as $key => $item ) {
		$html .= sprintf( '<a class="card" href="/%s/">%s</a>', $key, htmlspecialchars( $item['title'], ENT_QUOTES ) );
	}

	$html = (string) preg_replace_callback( '/href="([^"]*)"/', static fn ( array $found ): string => 'href="' . strtoupper( $found[1] ) . '"', $html );
	strlen( serialize( unserialize( serialize( $items ), array( 'allowed_classes' => false ) ) ) . $html );

	return ( hrtime( true ) - $start ) / 1_000_000;
}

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

$action = $argv[1] ?? '';

// One of the processes of "measure".
if ( 'work' === $action ) {
	for ( $round = 0; $round < 21; $round++ ) {
		echo mbre_speed_round() . "\n";
	}
	exit;
}

if ( 'measure' === $action ) {
	$processes = array();
	$times     = array();

	for ( $number = 0; $number < MBRE_SPEED_PROCESSES; $number++ ) {
		$processes[] = popen( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' work', 'r' );
	}

	foreach ( $processes as $process ) {
		$lines = false === $process ? array() : array_filter( explode( "\n", (string) stream_get_contents( $process ) ) );

		if ( false === $process || 0 !== pclose( $process ) || 21 !== count( $lines ) ) {
			mbre_speed_fail( 'the fixed work did not finish.' );
		}
		$times = array( ...$times, ...array_map( 'floatval', $lines ) );
	}

	sort( $times );
	echo round( $times[ intdiv( count( $times ), 2 ) ], 1 ) . "\n";
	exit;
}

if ( 'factor' === $action ) {
	$speed   = (float) ( $argv[2] ?? 0 );
	$base    = (float) ( $argv[3] ?? 1 );
	$machine = round( $speed / MBRE_SPEED_REFERENCE, 3 );

	// The limits stay in one place, the k6 script.
	if ( ! preg_match( '/^const LIMITS = \{(.+)\};$/m', (string) file_get_contents( __DIR__ . '/catalog.js' ), $found ) ) {
		mbre_speed_fail( 'there is no line with LIMITS in catalog.js.' );
	}
	preg_match_all( '/(\w+): (\d+)/', $found[1], $limits, PREG_SET_ORDER );

	fwrite( STDERR, sprintf( "Machine: %s ms for the fixed work, %s ms on the reference machine, factor %s (allowed %s to %s).\n", $speed, MBRE_SPEED_REFERENCE, $machine, MBRE_SPEED_LOWEST, MBRE_SPEED_HIGHEST ) );
	foreach ( $limits as list( , $kind, $limit ) ) {
		fwrite( STDERR, sprintf( "  %-9s p95 limit %d ms, on this machine %d ms\n", $kind, round( $limit * $base ), round( $limit * $base * $machine ) ) );
	}

	if ( $machine < MBRE_SPEED_LOWEST || $machine > MBRE_SPEED_HIGHEST ) {
		mbre_speed_fail( 'runner speed out of range, rerun the job.' );
	}

	echo round( $base * $machine, 4 ) . "\n";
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
