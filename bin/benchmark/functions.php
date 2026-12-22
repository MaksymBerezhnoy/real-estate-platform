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
