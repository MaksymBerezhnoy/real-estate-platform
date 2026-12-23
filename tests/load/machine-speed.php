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

// PLACEHOLDER VALUES
const MBRE_SPEED_REFERENCE = 300;
const MBRE_SPEED_LOWEST    = 0.6;
const MBRE_SPEED_HIGHEST   = 1.25;
const MBRE_SPEED_CHANGE    = 0.15;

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

if ( 'measure' === $action ) {
	$times = array();

	for ( $round = 0; $round < 21; $round++ ) {
		$times[] = mbre_speed_round();
	}

	sort( $times );
	echo round( $times[10], 1 ), "\n";
	exit;
}
