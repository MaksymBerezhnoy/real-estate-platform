<?php
/**
 * Tests for the script that measures the site with many properties.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The script deletes every property of its database, so it must refuse the database of the site. A stand-in for WP-CLI
 * shows whether it went on.
 *
 * phpcs:disable WordPress.WP.AlternativeFunctions -- The unit tests run without WordPress.
 */
final class BenchmarkScalingTest extends TestCase {

	/**
	 * Directory with the stand-in.
	 *
	 * @var string
	 */
	private string $directory;

	/**
	 * Creates a "wp" that writes down that it was called and fails.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->directory = sys_get_temp_dir() . '/' . uniqid( 'mbre-benchmark-' );
		mkdir( $this->directory );
		file_put_contents( $this->directory . '/wp', "#!/bin/sh\ntouch \"\$0.called\"\nexit 1\n" );
		chmod( $this->directory . '/wp', 0755 );
	}

	/**
	 * Deletes the directory.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		array_map( 'unlink', (array) glob( $this->directory . '/{wp*,out/*.md}', GLOB_BRACE ) );
		array_map( 'rmdir', array_filter( array( $this->directory . '/out/data', $this->directory . '/out', $this->directory ), 'is_dir' ) );
	}

	/**
	 * Nothing runs with a wrong database or a wrong argument, even when another volume is right.
	 *
	 * @dataProvider refusals
	 *
	 * @param string                $message     Expected message.
	 * @param array<string, string> $environment Environment variables.
	 * @param string                $arguments   Arguments.
	 * @return void
	 */
	public function test_refusal( string $message, array $environment, string $arguments ): void {
		list( $status, $output ) = $this->start( $environment, $arguments );

		self::assertSame( 1, $status, $output );
		self::assertStringContainsString( $message, $output );
		self::assertFileDoesNotExist( $this->directory . '/wp.called' );
	}

	/**
	 * Returns the runs that must stop.
	 *
	 * @return array<string, array{0: string, 1: array<string, string>, 2: string}>
	 */
	public function refusals(): array {
		return array(
			'the database of the site' => array( 'must contain "bench": db', array( 'BENCH_DB' => 'db' ), '200' ),
			'a name with SQL'          => array( 'must contain "bench"', array( 'BENCH_DB' => 'bench; x' ), '200' ),
			'DATABASE_URL wins'        => array( 'the database "db" instead of "mbre_bench_200"', array( 'DATABASE_URL' => 'mysql://db:db@db/db' ), '200' ),
			'the cache of the site'    => array( 'BENCH_REDIS_DATABASE', array( 'BENCH_REDIS_DATABASE' => '0' ), '200' ),
			'the second volume'        => array( 'whole number: all', array(), '200 all' ),
		);
	}

	/**
	 * With a right database the script goes on to WP-CLI: the refusals above are not for another reason.
	 *
	 * @return void
	 */
	public function test_right_database(): void {
		$this->start( array(), '200' );

		self::assertFileExists( $this->directory . '/wp.called' );
	}

	/**
	 * Runs the script.
	 *
	 * @param array<string, string> $environment Environment variables.
	 * @param string                $arguments   Arguments.
	 * @return array{0: int, 1: string} Exit code and output.
	 */
	private function start( array $environment, string $arguments ): array {
		// Repository root: Unit -> tests -> mb-real-estate -> plugins -> app -> web -> root.
		$script       = dirname( __DIR__, 6 ) . '/bin/benchmark-scaling.sh';
		$environment += array(
			'PATH'      => $this->directory . ':' . getenv( 'PATH' ),
			'BENCH_OUT' => $this->directory . '/out',
			'WP_HOME'   => 'http://example.org',
			'WP_ENV'    => 'development',
		);
		$assignments  = array_map( static fn ( string $name, string $value ): string => escapeshellarg( "$name=$value" ), array_keys( $environment ), $environment );

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- The script is what the test runs.
		exec( 'env ' . implode( ' ', $assignments ) . ' bash ' . escapeshellarg( $script ) . " $arguments 2>&1", $lines, $status );

		return array( $status, implode( "\n", $lines ) );
	}
}
