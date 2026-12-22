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
 * reads the real configuration, writes down its arguments and fails in the generator. The scripts run in a temporary
 * project: the .env of this checkout must not change the results.
 *
 * phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- The unit tests run without WordPress and start the scripts.
 */
final class BenchmarkScalingTest extends TestCase {

	private const WP = <<<'SH'
		#!/bin/sh
		echo "$*" >> "$0.log"
		case "$*" in
			*'config get DB_NAME') [ -n "$OTHER_DATABASE" ] && echo "$OTHER_DATABASE" || exec php -r 'require "vendor/autoload.php"; require "config/application.php"; echo DB_NAME;' ;;
			*'fill.php generate'*) [ -n "$GENERATOR_WORKS" ] && echo '{}' > "$7" ;;
			*'fill.php rebuild'*) echo '{}' > "$7" ;;
			*benchmark-index.php) echo '{}' > "$MBRE_BENCH_JSON" ;;
			*pages.php*) pkill -P "$PPID" -f router.php; sleep 1; echo '{}'; exit "$PAGES_STATUS" ;;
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
				echo implode( ' ', $command ), ", photos at $GLOBALS[address]\n";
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
		function update_option( string $name, string $value ): void { global $basedir, $address, $argv; 'upload_url_path' !== $name || $address = $value; 'upload_path' !== $name || '' !== $argv[5] || $basedir = $value; }
		function wp_upload_dir( ?string $time, bool $create, bool $refresh ): array { return array( 'basedir' => $refresh ? $GLOBALS['basedir'] : '' ); }
		function wp_json_encode( mixed $value ): string { return json_encode( $value ); }
		$args = array( 'generate', '/dev/null', '200', $argv[6] );
		require 'bin/benchmark/fill.php';
		PHP;

	/**
	 * Root of the temporary project.
	 *
	 * @var string
	 */
	private string $directory;

	/**
	 * Creates the project with a stand-in for WP-CLI. The configuration is a copy, because it looks for .env next to itself.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		// Unit -> tests -> mb-real-estate -> plugins -> app -> web -> root.
		$root            = dirname( __DIR__, 6 );
		$this->directory = sys_get_temp_dir() . '/' . uniqid( 'mbre-benchmark-' );

		foreach ( array( '', '/config', '/config/environments', '/web', '/tmp' ) as $directory ) {
			mkdir( $this->directory . $directory );
		}

		foreach ( array( 'bin', 'docs', 'vendor' ) as $name ) {
			symlink( "$root/$name", "$this->directory/$name" );
		}

		foreach ( (array) glob( "$root/config/{*,*/*}.php", GLOB_BRACE ) as $file ) {
			copy( (string) $file, $this->directory . substr( (string) $file, strlen( $root ) ) );
		}

		file_put_contents( $this->directory . '/wp', self::WP );
		chmod( $this->directory . '/wp', 0755 );
	}

	/**
	 * Deletes the project. "rm" removes the links and not what they lead to.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		exec( 'rm -r ' . escapeshellarg( $this->directory ) );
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
		self::assertSame( array(), $this->changes() );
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
	 * A variable of the shell cannot hide the cache of the site: its web server reads .env.
	 *
	 * @dataProvider disguises
	 *
	 * @param array<string, string> $environment Environment variables.
	 * @return void
	 */
	public function test_hidden_site( array $environment ): void {
		$this->write_env( self::SITE );
		list( $status, $output ) = $this->start( $environment, '200' );

		self::assertSame( 1, $status, $output );
		self::assertStringContainsString( 'The site uses the Redis database 1', $output );
		self::assertSame( array(), $this->calls() );
	}

	/**
	 * A number that .env writes with a space is still the number of the site.
	 *
	 * @return void
	 */
	public function test_number_with_space(): void {
		$this->write_env( array( 'WP_REDIS_DATABASE' => '1 ' ) + self::SITE );
		list( $status, $output ) = $this->start( array(), '200' );

		self::assertSame( 1, $status, $output );
		self::assertStringContainsString( 'The site uses the Redis database 1', $output );
		self::assertSame( array(), $this->calls() );
	}

	/**
	 * Every command waits for Redis longer than the plugin does: emptying a full one takes seconds.
	 *
	 * @return void
	 */
	public function test_redis_timeout(): void {
		$this->start( array( 'BENCH_SKIP_PHOTOS' => '1' ), '200' );
		$calls = $this->calls();

		self::assertNotEmpty( $calls );
		self::assertSame( array(), preg_grep( '/--exec=define\( "WP_REDIS_READ_TIMEOUT", 120 \);/', $calls, PREG_GREP_INVERT ) );
	}

	/**
	 * Returns the variables that win over .env.
	 *
	 * @return array<string, array{0: array<string, string>}>
	 */
	public function disguises(): array {
		return array(
			'nothing'              => array( array() ),
			'a benchmark database' => array( array( 'DB_NAME' => 'mbre_bench_200' ) ),
			'a benchmark URL'      => array( array( 'DATABASE_URL' => 'mysql://db:db@db/mbre_bench_200' ) ),
			'another number'       => array( array( 'WP_REDIS_DATABASE' => '2' ) ),
			'no Redis'             => array( array( 'WP_REDIS_HOST' => '' ) ),
			'all of them'          => array(
				array(
					'DB_NAME'           => 'mbre_bench_200',
					'WP_REDIS_HOST'     => 'other',
					'WP_REDIS_DATABASE' => '2',
				),
			),
		);
	}

	/**
	 * Another number than the one of the site is fine, and so is the same one when .env itself names the benchmark.
	 *
	 * @dataProvider free_caches
	 *
	 * @param array<string, string> $file        Changes of .env.
	 * @param array<string, string> $environment Environment variables.
	 * @return void
	 */
	public function test_free_cache( array $file, array $environment ): void {
		$this->write_env( $file + self::SITE );
		$this->start( $environment, '200' );
		$calls = $this->calls();

		self::assertStringContainsString( 'fill.php generate', (string) end( $calls ) );
	}

	/**
	 * Returns the sites whose cache is safe.
	 *
	 * @return array<string, array{0: array<string, string>, 1: array<string, string>}>
	 */
	public function free_caches(): array {
		return array(
			'another number'       => array( array(), array( 'BENCH_REDIS_DATABASE' => '2' ) ),
			'a benchmark server'   => array( array( 'DB_NAME' => 'mbre_bench' ), array() ),
			'a site without Redis' => array( array( 'WP_REDIS_HOST' => '' ), array() ),
		);
	}

	/**
	 * When PHP's server has died, a finished volume is still written and the temporary files are still deleted.
	 *
	 * @dataProvider page_results
	 *
	 * @param string $status Exit code of the step that times the pages.
	 * @param int    $files  Expected number of data files.
	 * @return void
	 */
	public function test_dead_server( string $status, int $files ): void {
		$this->start(
			array(
				'GENERATOR_WORKS' => '1',
				'PAGES_STATUS'    => $status,
			),
			'200'
		);

		self::assertCount( $files, (array) glob( $this->directory . '/out/data/scaling-200.json' ) );
		self::assertSame( array(), glob( $this->directory . '/tmp/*' ) );
	}

	/**
	 * Returns the results of the step that times the pages.
	 *
	 * @return array<string, array{0: string, 1: int}>
	 */
	public function page_results(): array {
		return array(
			'timed'  => array( '0', 1 ),
			'failed' => array( '1', 0 ),
		);
	}

	/**
	 * A server that an interrupted run has left would be measured, so the script stops before the first change.
	 *
	 * @return void
	 */
	public function test_busy_port(): void {
		$socket = stream_socket_server( 'tcp://127.0.0.1:0' );
		self::assertIsResource( $socket );
		$port = substr( (string) strrchr( (string) stream_socket_get_name( $socket, false ), ':' ), 1 );

		list( $status, $output ) = $this->start( array( 'BENCH_PORT' => $port ), '200' );

		self::assertSame( 1, $status, $output );
		self::assertStringContainsString( "Port $port is not free", $output );
		self::assertSame( array(), $this->changes() );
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
	 * @param string $url      BENCH_URL.
	 * @return void
	 */
	public function test_fill( int $status, string $output, string $database, string $created, string $cache, string $photos = '', string $fixed = '', string $flag = '', string $url = '' ): void {
		list( $actual, $text ) = $this->run_in_root(
			array(
				'DB_NAME'   => 'mbre_bench',
				'WP_HOME'   => 'http://127.0.0.1:8099',
				'BENCH_URL' => $url,
			),
			array( 'php', '-r', self::WORDPRESS, '--', $database, $created, $cache, $photos, $fixed, $flag )
		);

		self::assertSame( $output, $text );
		self::assertSame( $status, $actual );
	}

	/**
	 * Returns the states of the database.
	 *
	 * @return array<string, array{0: int, 1: string, 2: string, 3: string, 4: string, 5?: string, 6?: string, 7?: string, 8?: string}>
	 */
	public function fills(): array {
		$line  = 'mbre generate, photos at http://127.0.0.1:8099/app/uploads/mbre_bench';
		$nginx = 'mbre generate, photos at http://127.0.0.1/app/uploads/mbre_bench';
		$both  = "$line\n$line";

		return array(
			'right'               => array( 0, $both, 'mbre_bench', '200', 'OFF' ),
			'another database'    => array( 1, 'Nothing was changed: this is the database "live", the benchmark expects "mbre_bench".', 'live', '200', 'OFF' ),
			'another bench'       => array( 1, 'Nothing was changed: this is the database "bench_2", the benchmark expects "mbre_bench".', 'bench_2', '200', 'OFF' ),
			'half of the objects' => array( 1, "$both\nThe database has 90 properties instead of 200.", 'mbre_bench', '90', 'OFF' ),
			'query cache'         => array( 1, 'The query cache of the database is ON, it must be OFF.', 'mbre_bench', '200', 'ON' ),
			'no photo'            => array( 1, 'Missing in /site/data/photos', 'mbre_bench', '200', 'OFF', 'Missing in' ),
			'photos not needed'   => array( 0, $both, 'mbre_bench', '200', 'OFF', 'Missing in', '', 'skip-photos' ),
			'another server'      => array( 0, "$nginx\n$nginx", 'mbre_bench', '200', 'OFF', '', '', '', 'http://127.0.0.1/' ),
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
	 * Returns the calls of WP-CLI that do more than read the name of the database.
	 *
	 * @return list<string>
	 */
	private function changes(): array {
		return array_values( preg_grep( '/config get DB_NAME$/', $this->calls(), PREG_GREP_INVERT ) );
	}

	/**
	 * Writes the .env of the project.
	 *
	 * @param array<string, string> $values Values by name.
	 * @return void
	 */
	private function write_env( array $values ): void {
		$values += array(
			'DB_USER'     => 'db',
			'DB_PASSWORD' => 'db',
			'WP_HOME'     => 'http://example.org',
			'WP_SITEURL'  => 'http://example.org/wp',
		);

		file_put_contents( $this->directory . '/.env', implode( "\n", array_map( static fn ( string $name, string $value ): string => "$name='$value'", array_keys( $values ), $values ) ) );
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
			'PATH'       => $this->directory . ':' . getenv( 'PATH' ),
			'TMPDIR'     => $this->directory . '/tmp',
			'BENCH_OUT'  => $this->directory . '/out',
			'BENCH_PORT' => '18099',
			'WP_HOME'    => 'http://example.org',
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
	 * Runs a command in the root of the project.
	 *
	 * @param array<string, string> $environment Environment variables.
	 * @param array<int, string>    $command     Command.
	 * @return array{0: int, 1: string} Exit code and output.
	 */
	private function run_in_root( array $environment, array $command ): array {
		$assignments = array_map( static fn ( string $name, string $value ): string => "$name=$value", array_keys( $environment ), $environment );

		exec( 'cd ' . escapeshellarg( $this->directory ) . ' && env ' . implode( ' ', array_map( 'escapeshellarg', array( ...$assignments, ...$command ) ) ) . ' 2>&1', $lines, $status );

		return array( $status, implode( "\n", $lines ) );
	}
}
