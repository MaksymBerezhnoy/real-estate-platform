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
 * reads the real configuration, writes down its arguments and fails in the generator.
 *
 * phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- The unit tests run without WordPress and start the scripts.
 */
final class BenchmarkScalingTest extends TestCase {

	private const WP = <<<'SH'
		#!/bin/sh
		echo "$*" >> "$0.log"
		case "$*" in
			*'config get DB_NAME') [ -n "$OTHER_DATABASE" ] && echo "$OTHER_DATABASE" || exec php -r 'require "vendor/autoload.php"; require "config/application.php"; echo DB_NAME;' ;;
			*'fill.php generate'*) exit 1 ;;
		esac
		SH;

	/**
	 * WordPress and WP-CLI for fill.php. The generator changes the number of properties to the first argument.
	 */
	private const WORDPRESS = <<<'PHP'
		define( 'DB_NAME', $argv[1] );
		final class WP_CLI {
			public static function error( string $message ): never { echo $message; exit( 1 ); }
			public static function run_command( array $command, array $options ): void {
				global $wpdb, $argv;
				echo implode( ' ', $command ), "\n";
				$wpdb->properties = 0 === $options['count'] ? 0 : (int) $argv[2];
			}
		}
		$wpdb = new class( $argv[3] ) {
			public string $posts = 'wp_posts';
			public int $properties = 7;
			public function __construct( private string $cache ) {}
			public function get_var(): string { return (string) $this->properties; }
			public function get_row(): object { return (object) array( 'Value' => $this->cache ); }
		};
		function wp_json_encode( mixed $value ): string { return json_encode( $value ); }
		$args = array( 'generate', '/dev/null', '200' );
		require 'bin/benchmark/fill.php';
		PHP;

	/**
	 * Temporary directory.
	 *
	 * @var string
	 */
	private string $directory;

	/**
	 * Creates the stand-in for WP-CLI.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->directory = sys_get_temp_dir() . '/' . uniqid( 'mbre-benchmark-' );
		mkdir( $this->directory );
		file_put_contents( $this->directory . '/wp', self::WP );
		chmod( $this->directory . '/wp', 0755 );
	}

	/**
	 * Deletes the directory.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		array_map( 'unlink', (array) glob( $this->directory . '/{wp*,out/*.*,out/data/*}', GLOB_BRACE ) );
		array_map( 'rmdir', array_filter( array( $this->directory . '/out/data', $this->directory . '/out', $this->directory ), 'is_dir' ) );
	}

	/**
	 * Nothing is changed with a wrong database or a wrong argument, even when another volume is right.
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
		self::assertSame( array(), array_values( preg_grep( '/config get DB_NAME$/', $this->calls(), PREG_GREP_INVERT ) ) );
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
			'WP-CLI of another site'   => array( 'the database "live" instead of "mbre_bench_200"', array( 'OTHER_DATABASE' => 'live' ), '200' ),
			'the cache of the site'    => array( 'BENCH_REDIS_DATABASE', array( 'BENCH_REDIS_DATABASE' => '0' ), '200' ),
			'the second volume'        => array( 'whole number: all', array(), '200 all' ),
			'an unreachable server'    => array( 'BENCH_URL does not answer', array( 'BENCH_URL' => 'http://127.0.0.1:1' ), '200' ),
		);
	}

	/**
	 * A generator that fails ends the run: the old properties are not measured under the new number.
	 *
	 * @return void
	 */
	public function test_failed_generator(): void {
		list( $status ) = $this->start( array( 'BENCH_SKIP_PHOTOS' => '--count=5' ), '200' );
		$calls          = $this->calls();

		self::assertNotSame( 0, $status );
		self::assertStringEndsWith( '/generate.json 200 skip-photos', (string) end( $calls ) );
		self::assertSame( array(), glob( $this->directory . '/out/data/*' ) );

		// A configuration of WP-CLI cannot lead to another site.
		self::assertSame( $calls, array_values( preg_grep( '~^--ssh= --path=/\S+/web/wp ~', $calls ) ) );
	}

	/**
	 * The step that deletes checks its own database first and the number of properties last.
	 *
	 * @dataProvider fills
	 *
	 * @param int    $status   Expected exit code.
	 * @param string $output   Expected output.
	 * @param string $database Database of the process, "mbre_bench" is the expected one.
	 * @param string $created  Number of properties that the generator creates instead of 200.
	 * @param string $cache    State of the query cache.
	 * @return void
	 */
	public function test_fill( int $status, string $output, string $database, string $created, string $cache ): void {
		list( $actual, $text ) = $this->run_in_root( array( 'DB_NAME' => 'mbre_bench' ), array( 'php', '-r', self::WORDPRESS, '--', $database, $created, $cache ) );

		self::assertSame( $output, $text );
		self::assertSame( $status, $actual );
	}

	/**
	 * Returns the states of the database.
	 *
	 * @return array<string, array{0: int, 1: string, 2: string, 3: string, 4: string}>
	 */
	public function fills(): array {
		$both = "mbre generate\nmbre generate";

		return array(
			'right'               => array( 0, $both, 'mbre_bench', '200', 'OFF' ),
			'another database'    => array( 1, 'Nothing was changed: this is the database "live", the benchmark expects "mbre_bench".', 'live', '200', 'OFF' ),
			'another bench'       => array( 1, 'Nothing was changed: this is the database "bench_2", the benchmark expects "mbre_bench".', 'bench_2', '200', 'OFF' ),
			'half of the objects' => array( 1, "$both\nThe database has 90 properties instead of 200.", 'mbre_bench', '90', 'OFF' ),
			'query cache'         => array( 1, 'The query cache of the database is ON, it must be OFF.', 'mbre_bench', '200', 'ON' ),
		);
	}

	/**
	 * Returns the arguments of every call of WP-CLI.
	 *
	 * @return list<string>
	 */
	private function calls(): array {
		return is_file( $this->directory . '/wp.log' ) ? (array) file( $this->directory . '/wp.log', FILE_IGNORE_NEW_LINES ) : array();
	}

	/**
	 * Runs the script.
	 *
	 * @param array<string, string> $environment Environment variables.
	 * @param string                $arguments   Arguments.
	 * @return array{0: int, 1: string} Exit code and output.
	 */
	private function start( array $environment, string $arguments ): array {
		$environment += array(
			'PATH'      => $this->directory . ':' . getenv( 'PATH' ),
			'BENCH_OUT' => $this->directory . '/out',
			'WP_HOME'   => 'http://example.org',
		);

		// Production refuses placeholder salts.
		foreach ( array( 'AUTH', 'SECURE_AUTH', 'LOGGED_IN', 'NONCE' ) as $name ) {
			$environment += array(
				$name . '_KEY'  => 'test',
				$name . '_SALT' => 'test',
			);
		}

		return $this->run_in_root( $environment, array( 'bash', 'bin/benchmark-scaling.sh', ...explode( ' ', $arguments ) ) );
	}

	/**
	 * Runs a command in the root of the repository.
	 *
	 * @param array<string, string> $environment Environment variables.
	 * @param array<int, string>    $command     Command.
	 * @return array{0: int, 1: string} Exit code and output.
	 */
	private function run_in_root( array $environment, array $command ): array {
		// Unit -> tests -> mb-real-estate -> plugins -> app -> web -> root.
		$root        = dirname( __DIR__, 6 );
		$assignments = array_map( static fn ( string $name, string $value ): string => "$name=$value", array_keys( $environment ), $environment );

		exec( 'cd ' . escapeshellarg( $root ) . ' && env ' . implode( ' ', array_map( 'escapeshellarg', array( ...$assignments, ...$command ) ) ) . ' 2>&1', $lines, $status );

		return array( $status, implode( "\n", $lines ) );
	}
}
