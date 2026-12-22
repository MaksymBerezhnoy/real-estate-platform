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
			*'fill.php generate'*) [ -n "$GENERATOR_WORKS" ] ;;
			*pages.php*) exit 1 ;;
		esac
		SH;

	/**
	 * A site with Redis.
	 */
	private const SITE = array(
		'DB_NAME'           => 'db',
		'WP_REDIS_HOST'     => 'redis',
		'WP_REDIS_DATABASE' => '1',
	);

	/**
	 * WordPress and WP-CLI for fill.php. The generator changes the number of properties to the first argument.
	 */
	private const WORDPRESS = <<<'PHP'
		define( 'DB_NAME', $argv[1] );
		define( 'WP_CONTENT_DIR', '/site/web/app' );
		function content_url( string $path ): string { return "http://example.org/app$path"; }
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
		final class Photos {
			public function __construct( private string $manifest, private string $source ) {}
			public function check(): void {
				global $argv;
				if ( '' !== $argv[4] ) { throw new RuntimeException( "$argv[4] $this->source" ); }
			}
		}
		class_alias( 'Photos', 'MB\RealEstate\Generator\PhotoLibrary' );
		$basedir = '/site/web/app/uploads';
		function update_option( string $name, string $value ): void { global $basedir, $argv; 'upload_path' !== $name || '' !== $argv[5] || $basedir = $value; }
		function wp_upload_dir( ?string $time, bool $create, bool $refresh ): array { return array( 'basedir' => $refresh ? $GLOBALS['basedir'] : '' ); }
		function wp_json_encode( mixed $value ): string { return json_encode( $value ); }
		$args = array( 'generate', '/dev/null', '200', $argv[6] );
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
			'Redis database 0'         => array( 'BENCH_REDIS_DATABASE must be above 0', array( 'BENCH_REDIS_DATABASE' => '0' ), '200' ),
			'the cache of the site'    => array( 'The site uses the Redis database 1', self::SITE, '200' ),
			'the cache by number'      => array(
				'The site uses the Redis database 3',
				array(
					'WP_REDIS_DATABASE'    => '3',
					'BENCH_REDIS_DATABASE' => '3',
				) + self::SITE,
				'200',
			),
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
	 * Another number than the one of the site is fine, and so is the same one when the site is the benchmark itself.
	 *
	 * @dataProvider free_caches
	 *
	 * @param array<string, string> $environment Environment variables.
	 * @return void
	 */
	public function test_free_cache( array $environment ): void {
		$this->start( $environment + self::SITE, '200' );
		$calls = $this->calls();

		self::assertStringContainsString( 'fill.php generate', (string) end( $calls ) );
	}

	/**
	 * Returns the sites whose cache is safe.
	 *
	 * @return array<string, array{0: array<string, string>}>
	 */
	public function free_caches(): array {
		return array(
			'another number'       => array( array( 'BENCH_REDIS_DATABASE' => '2' ) ),
			'a benchmark server'   => array( array( 'DB_NAME' => 'mbre_bench' ) ),
			'a site without Redis' => array( array( 'WP_REDIS_HOST' => '' ) ),
		);
	}

	/**
	 * The temporary files are deleted even when PHP's server is dead before the script ends.
	 *
	 * @return void
	 */
	public function test_dead_server(): void {
		// The server cannot start on a port that is taken.
		$socket = stream_socket_server( 'tcp://127.0.0.1:0' );
		self::assertIsResource( $socket );
		$port = (string) substr( (string) strrchr( (string) stream_socket_get_name( $socket, false ), ':' ), 1 );
		mkdir( $this->directory . '/tmp' );
		file_put_contents( $this->directory . '/wp', str_replace( '*pages.php*) exit 1', '*pages.php*) sleep 1; exit 1', self::WP ) );

		list( $status, $output ) = $this->start(
			array(
				'GENERATOR_WORKS' => '1',
				'BENCH_PORT'      => $port,
				'TMPDIR'          => $this->directory . '/tmp',
			),
			'200'
		);

		self::assertSame( 1, $status, $output );
		self::assertStringContainsString( 'in use', $output );
		self::assertTrue( rmdir( $this->directory . '/tmp' ) );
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
	 * @param string $photos   Problem with the photo set.
	 * @param string $fixed    Not empty when the uploads directory cannot be changed.
	 * @param string $flag     "skip-photos" or an empty string.
	 * @return void
	 */
	public function test_fill( int $status, string $output, string $database, string $created, string $cache, string $photos = '', string $fixed = '', string $flag = '' ): void {
		list( $actual, $text ) = $this->run_in_root( array( 'DB_NAME' => 'mbre_bench' ), array( 'php', '-r', self::WORDPRESS, '--', $database, $created, $cache, $photos, $fixed, $flag ) );

		self::assertSame( $output, $text );
		self::assertSame( $status, $actual );
	}

	/**
	 * Returns the states of the database.
	 *
	 * @return array<string, array{0: int, 1: string, 2: string, 3: string, 4: string, 5?: string, 6?: string, 7?: string}>
	 */
	public function fills(): array {
		$both = "mbre generate\nmbre generate";

		return array(
			'right'               => array( 0, $both, 'mbre_bench', '200', 'OFF' ),
			'another database'    => array( 1, 'Nothing was changed: this is the database "live", the benchmark expects "mbre_bench".', 'live', '200', 'OFF' ),
			'another bench'       => array( 1, 'Nothing was changed: this is the database "bench_2", the benchmark expects "mbre_bench".', 'bench_2', '200', 'OFF' ),
			'half of the objects' => array( 1, "$both\nThe database has 90 properties instead of 200.", 'mbre_bench', '90', 'OFF' ),
			'query cache'         => array( 1, 'The query cache of the database is ON, it must be OFF.', 'mbre_bench', '200', 'ON' ),
			'no photo'            => array( 1, 'Missing in /site/data/photos', 'mbre_bench', '200', 'OFF', 'Missing in' ),
			'photos not needed'   => array( 0, $both, 'mbre_bench', '200', 'OFF', 'Missing in', '', 'skip-photos' ),
			'photos of the site'  => array( 1, 'The photos would not go to /site/web/app/uploads/mbre_bench.', 'mbre_bench', '200', 'OFF', '', 'fixed' ),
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
