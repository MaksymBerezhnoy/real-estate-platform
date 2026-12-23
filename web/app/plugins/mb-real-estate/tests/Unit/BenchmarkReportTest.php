<?php
/**
 * Tests for the numbers and the report of the scaling benchmark.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Checks the percentiles and builds a report from small made-up data.
 *
 * phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- The unit tests run without WordPress and start the script.
 */
final class BenchmarkReportTest extends TestCase {

	/**
	 * The median and the 95th percentile are times that were measured, whatever their order.
	 *
	 * @return void
	 */
	public function test_percentiles(): void {
		require_once dirname( __DIR__, 6 ) . '/bin/benchmark/functions.php';

		$times = array_map( 'floatval', range( 21, 1 ) );

		self::assertSame(
			array(
				'median' => 11.0,
				'p95'    => 20.0,
			),
			mbre_bench_percentiles( $times )
		);
	}

	/**
	 * A row that one volume does not have is a dash, not an error after hours of measuring.
	 *
	 * @return void
	 */
	public function test_report(): void {
		$directory = sys_get_temp_dir() . '/' . uniqid( 'mbre-report-' );
		mkdir( "$directory/data", 0777, true );
		file_put_contents( "$directory/scaling.md", "Before\n<!-- results -->old<!-- /results -->\nAfter\n" );
		$small             = $this->volume( 1000, array( 'Apartments, 2 rooms, cheapest' => 40 ) );
		$small['grid']     = array( 'Old query' => $small['grid']['Page only'] );
		$small['listings'] = array();
		file_put_contents( "$directory/data/scaling-1000.json", json_encode( $small ) );
		file_put_contents(
			"$directory/data/scaling-20000.json",
			json_encode(
				$this->volume(
					20000,
					array(
						'Apartments, 2 rooms, cheapest' => 800,
						'New'                           => 5,
					)
				)
			)
		);

		exec( 'php ' . escapeshellarg( dirname( __DIR__, 6 ) . '/bin/benchmark/report.php' ) . ' ' . escapeshellarg( $directory ) . ' 2>&1', $lines, $status );
		$report = (string) file_get_contents( "$directory/scaling.md" );
		$chart  = (string) file_get_contents( "$directory/scaling.svg" );

		array_map( 'unlink', (array) glob( "$directory/{data/*,*.*}", GLOB_BRACE ) );
		rmdir( "$directory/data" );
		rmdir( $directory );

		self::assertSame( 0, $status, implode( "\n", $lines ) );
		self::assertStringStartsWith( "Before\n<!-- results -->\n", $report );
		self::assertStringEndsWith( "<!-- /results -->\nAfter\n", $report );
		self::assertStringContainsString( '| Apartments, 2 rooms, cheapest | 3 | 40 (80) | 4.0 (8.0) | 3 | 800 (1600) | 80 (160) |', $report );
		self::assertStringContainsString( '| New | - | - | - | 3 | 5.0 (10.0) | 0.5 (1.0) |', $report );

		self::assertStringContainsString( "| Old query | 1.0 (2.0) | - |\n| Page only | - | 1.0 (2.0) |", $report );
		self::assertStringContainsString( '| Feed | - | - | 1.0 (2.0) | 2.0 (4.0) |', $report );

		// 20,000 properties are at the right edge, 800 ms is the highest line of the grid.
		self::assertStringContainsString( '<polyline class="meta" points="97.0,326.5 610.0,70.0"/>', $chart );
		self::assertStringContainsString( 'line.meta, polyline.meta { stroke-dasharray', $chart );
		self::assertStringContainsString( '>A &lt;laptop&gt; &amp; a container; warm database</text>', $chart );
		self::assertNotFalse( simplexml_load_string( $chart ) );
	}

	/**
	 * Returns the data of one volume.
	 *
	 * @param int                $count     Number of properties.
	 * @param array<string, int> $scenarios Times of WP_Query by scenario.
	 * @return array<string, mixed>
	 */
	private function volume( int $count, array $scenarios ): array {
		$time = static fn ( float $median ): array => array(
			'median' => $median,
			'p95'    => $median * 2,
		);

		return array_fill_keys( array( 'published', 'attachments', 'meta_rows', 'purge_seconds', 'generate_seconds', 'rebuild_seconds', 'buffer_pool_mb' ), 1 )
			+ array_fill_keys( array( 'date', 'commit', 'database', 'php', 'object_cache' ), 'x' )
			+ array(
				'count'          => $count,
				'machine'        => 'A <laptop> & a container',
				'without_photos' => false,
				'tables'         => array(),
				'grid'           => array( 'Page only' => $time( 1 ) ),
				'listings'       => array(
					'Feed' => array(
						'with'    => $time( 2 ),
						'without' => $time( 1 ),
					),
				),
				'listing_plans'  => array(),
				'pages'          => array(
					'server' => 'x',
					'pages'  => array(
						'Home' => array(
							'none' => $time( 1 ) + array(
								'queries'    => 2,
								'queries_ms' => 1,
							),
						),
					),
				),
				'search'         => array(
					'scenarios' => array_map(
						static fn ( int $median ): array => array(
							'found'    => 3,
							'wp_query' => $time( $median ),
							'index'    => $time( $median / 10 ),
							'plans'    => array(),
						),
						$scenarios
					),
				),
			);
	}
}
