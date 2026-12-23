<?php
/**
 * Tests for the limits of the load test that follow the speed of the machine.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Runs the scripts of tests/load with a load test that only prints its factor.
 *
 * phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- The unit tests run without WordPress and start the scripts.
 */
final class MachineSpeedTest extends TestCase {

	/**
	 * Time in ms on the reference machine.
	 *
	 * @var int
	 */
	private int $reference;

	/**
	 * Reads the reference from the script, so that a new one needs no change here.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		self::assertSame( 1, preg_match( '/^const MBRE_SPEED_REFERENCE += (\d+);/m', (string) file_get_contents( self::directory() . '/machine-speed.php' ), $found ) );
		$this->reference = (int) $found[1];
	}

	/**
	 * The time of a command is measured. A command that fails gives no speed.
	 *
	 * @return void
	 */
	public function test_measure(): void {
		$script = 'php ' . self::directory() . '/machine-speed.php measure ';

		$command = sys_get_temp_dir() . '/' . uniqid( 'mbre-wp-' );
		file_put_contents( $command, "#!/usr/bin/env bash\nsleep 0.05\n" );
		chmod( $command, 0755 );
		list( $status, $output ) = $this->run_command( $script . $command );
		file_put_contents( $command, "#!/usr/bin/env bash\nexit 1\n" );
		list( $failed ) = $this->run_command( $script . $command );
		unlink( $command );

		self::assertSame( 0, $status, $output );
		self::assertGreaterThanOrEqual( 50, (int) $output );
		self::assertSame( 1, $failed );
	}

	/**
	 * The reference machine keeps the limits, a faster one gets lower ones down to 80%, and both are printed.
	 *
	 * @return void
	 */
	public function test_factor(): void {
		$script = 'php ' . self::directory() . '/machine-speed.php factor ';

		list( $status, $output ) = $this->run_command( $script . $this->reference . ' 0.8' );
		self::assertSame( 0, $status, $output );
		self::assertStringEndsWith( "\n0.8", $output );
		self::assertStringContainsString( 'catalog   p95 limit 120 ms, on this machine 120 ms', $output );
		self::assertStringContainsString( 'api       p95 limit 80 ms, on this machine 80 ms', $output );

		list( $status, $output ) = $this->run_command( $script . 0.9 * $this->reference . ' 0.8' );
		self::assertSame( 0, $status, $output );
		self::assertStringEndsWith( "\n0.72", $output );
		self::assertStringContainsString( 'home      p95 limit 120 ms, on this machine 108 ms', $output );

		list( $status, $output ) = $this->run_command( $script . 0.6 * $this->reference . ' 0.8' );
		self::assertSame( 0, $status, $output );
		self::assertStringEndsWith( "\n0.64", $output );
		self::assertStringContainsString( 'home      p95 limit 120 ms, on this machine 96 ms', $output );
	}

	/**
	 * A machine far from the measured ones gets no limits: a very high one would let everything pass.
	 *
	 * @dataProvider machines
	 *
	 * @param float $share   Its time as a share of the reference.
	 * @param bool  $allowed Whether it gets limits.
	 * @return void
	 */
	public function test_range( float $share, bool $allowed ): void {
		list( $status, $output ) = $this->run_command( 'php ' . self::directory() . '/machine-speed.php factor ' . $share * $this->reference . ' 0.8' );

		self::assertSame( $allowed ? 0 : 1, $status, $output );
		self::assertSame( ! $allowed, str_ends_with( $output, 'runner speed out of range, rerun the job.' ), $output );
	}

	/**
	 * Returns machines on both sides of the borders.
	 *
	 * @return array<string, array{float, bool}>
	 */
	public static function machines(): array {
		return array(
			'slow'         => array( 1.29, true ),
			'too slow'     => array( 1.31, false ),
			'fast'         => array( 0.51, true ),
			'too fast'     => array( 0.49, false ),
			'not measured' => array( 0.0, false ),
		);
	}

	/**
	 * The test runs with the factor of the machine, its result stays, and a change of the speed makes it a failure.
	 *
	 * @dataProvider runs
	 *
	 * @param int    $load_status Exit code of the load test.
	 * @param float  $after       Time after the test as a share of the one before.
	 * @param int    $expected    Exit code of the whole run.
	 * @param string $message     Text that is printed.
	 * @return void
	 */
	public function test_run( int $load_status, float $after, int $expected, string $message ): void {
		$directory = sys_get_temp_dir() . '/' . uniqid( 'mbre-speed-' );
		mkdir( $directory );
		copy( self::directory() . '/run-scaled.sh', "$directory/run-scaled.sh" );
		copy( self::directory() . '/catalog.js', "$directory/catalog.js" );
		file_put_contents( "$directory/run.sh", "#!/usr/bin/env bash\necho \"factor \$LIMIT_FACTOR, arguments \$*\"\nexit $load_status\n" );
		chmod( "$directory/run.sh", 0755 );

		// The same script, but the measured times are given: first the one before the test, then the one after it.
		$script = (string) file_get_contents( self::directory() . '/machine-speed.php' );
		$fake   = sprintf(
			'if ( "measure" === $argv[1] ) { $first = ! file_exists( __DIR__ . "/measured" ); touch( __DIR__ . "/measured" ); echo $first ? %1$s : %2$s, "\n"; exit; }',
			$this->reference,
			$this->reference * $after
		);
		file_put_contents( "$directory/machine-speed.php", str_replace( 'declare( strict_types=1 );', "declare( strict_types=1 );\n$fake", $script ) );

		list( $status, $output ) = $this->run_command( "LIMIT_FACTOR=0.8 bash $directory/run-scaled.sh --quiet" );

		array_map( 'unlink', (array) glob( "$directory/*" ) );
		rmdir( $directory );

		self::assertSame( $expected, $status, $output );
		self::assertStringContainsString( 'factor 0.8, arguments --quiet', $output );
		self::assertStringContainsString( $message, $output );
	}

	/**
	 * Returns runs of the load test and what becomes of them.
	 *
	 * @return array<string, array{int, float, int, string}>
	 */
	public static function runs(): array {
		return array(
			'passed'                 => array( 0, 1.14, 0, '+14%' ),
			'failed'                 => array( 99, 0.86, 99, '-14%' ),
			'slower during the test' => array( 0, 1.16, 1, 'runner speed changed during the test, rerun the job.' ),
			'faster during the test' => array( 99, 0.84, 1, 'runner speed changed during the test, rerun the job.' ),
		);
	}

	/**
	 * Returns the directory of the load test.
	 *
	 * @return string
	 */
	private static function directory(): string {
		return dirname( __DIR__, 6 ) . '/tests/load';
	}

	/**
	 * Runs a command.
	 *
	 * @param string $command Command.
	 * @return array{int, string} Exit code and everything that was printed.
	 */
	private function run_command( string $command ): array {
		exec( "$command 2>&1", $lines, $status );

		return array( $status, implode( "\n", $lines ) );
	}
}
