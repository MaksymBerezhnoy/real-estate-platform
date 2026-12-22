<?php
/**
 * Tests that the site does not start with the salts of .env.example.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Loads config/application.php in a process of its own, because it defines constants.
 */
final class PlaceholderSaltsTest extends TestCase {

	private const SALTS = array(
		'AUTH_KEY',
		'SECURE_AUTH_KEY',
		'LOGGED_IN_KEY',
		'NONCE_KEY',
		'AUTH_SALT',
		'SECURE_AUTH_SALT',
		'LOGGED_IN_SALT',
		'NONCE_SALT',
	);

	/**
	 * One forgotten placeholder is enough, whichever it is.
	 *
	 * @dataProvider provide_salts
	 *
	 * @param string $name Key or salt that was not replaced.
	 * @return void
	 */
	public function test_a_placeholder_stops_the_site( string $name ): void {
		$output = $this->load_config( 'production', array( $name => 'generateme' ) );

		$this->assertStringContainsString( "Replace the placeholder in $name.", $output );
		$this->assertStringNotContainsString( 'The site has started.', $output );
	}

	/**
	 * Names of the keys and salts.
	 *
	 * @return array<string, array{string}>
	 */
	public function provide_salts(): array {
		$cases = array();

		foreach ( self::SALTS as $name ) {
			$cases[ $name ] = array( $name );
		}

		return $cases;
	}

	/**
	 * Every environment except development is protected, and all placeholders are named at once.
	 *
	 * @return void
	 */
	public function test_staging_names_every_placeholder(): void {
		$output = $this->load_config( 'staging', array_fill_keys( self::SALTS, 'generateme' ) );

		$this->assertStringContainsString( 'Replace the placeholder in ' . implode( ', ', self::SALTS ) . '.', $output );
	}

	/**
	 * Real values do not stop the site.
	 *
	 * @return void
	 */
	public function test_real_salts_start_the_site(): void {
		$this->assertSame( 'The site has started.', $this->load_config( 'production', array() ) );
	}

	/**
	 * A copy of .env.example works for local development.
	 *
	 * @return void
	 */
	public function test_development_accepts_placeholders(): void {
		$output = $this->load_config( 'development', array_fill_keys( self::SALTS, 'generateme' ) );

		$this->assertSame( 'The site has started.', $output );
	}

	/**
	 * A visitor learns nothing about the server, even where PHP shows errors; the log gets the message.
	 *
	 * @dataProvider provide_server_options
	 *
	 * @param array<int, string> $options Options of PHP.
	 * @return void
	 */
	public function test_the_web_response_does_not_show_the_reason( array $options ): void {
		$response = $this->request_home_page( $options, 'production', array( 'NONCE_SALT' => 'generateme' ) );

		$this->assertStringContainsString( ' 500 ', $response['status'], $response['log'] );
		$this->assertSame( '', $response['body'] );
		$this->assertStringContainsString( 'Replace the placeholder in NONCE_SALT.', $response['log'] );
	}

	/**
	 * Servers that show errors.
	 *
	 * @return array<string, array{array<int, string>}>
	 */
	public function provide_server_options(): array {
		return array(
			'errors are shown'                      => array( array() ),
			'and a script cannot change the option' => array( array( '-d', 'disable_functions=ini_set' ) ),
		);
	}

	/**
	 * Loads the configuration of the site without WordPress.
	 *
	 * @param string                $environment Value of WP_ENV.
	 * @param array<string, string> $salts       Keys and salts that differ from the real ones.
	 * @return string Everything the process has printed.
	 */
	private function load_config( string $environment, array $salts ): string {
		$code = "require 'vendor/autoload.php'; require 'config/application.php'; echo 'The site has started.';";

		list( $process, $pipes ) = $this->start_php( array( '-d', 'log_errors=0', '-r', $code ), $environment, $salts );
		$output                  = (string) stream_get_contents( $pipes[1] );
		proc_close( $process );

		return $output;
	}

	/**
	 * Opens the home page on the web server of PHP.
	 *
	 * @param array<int, string>    $options     Options of PHP.
	 * @param string                $environment Value of WP_ENV.
	 * @param array<string, string> $salts       Keys and salts that differ from the real ones.
	 * @return array{status: string, body: string, log: string}
	 */
	private function request_home_page( array $options, string $environment, array $salts ): array {
		// The system picks a free port.
		$socket = stream_socket_server( 'tcp://127.0.0.1:0' );
		$this->assertIsResource( $socket );
		$address = (string) stream_socket_get_name( $socket, false );
		fclose( $socket ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- A socket.

		array_push( $options, '-d', 'log_errors=1', '-d', 'error_log=/dev/stderr', '-S', $address, '-t', 'web' );

		list( $process, $pipes ) = $this->start_php( $options, $environment, $salts );

		$status = '';
		$body   = '';

		try {
			$is_ready = $this->wait_for_server( $process, $address );

			if ( $is_ready ) {
				$context = stream_context_create( array( 'http' => array( 'ignore_errors' => true ) ) );
				$body    = (string) file_get_contents( "http://$address/index.php", false, $context ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- WordPress is not loaded.
				$status  = $http_response_header[0] ?? '';
			}
		} finally {
			proc_terminate( $process );
			$log = (string) stream_get_contents( $pipes[2] );
			proc_close( $process );
		}

		$this->assertTrue( $is_ready, "The web server has not started on $address: $log" );

		return array(
			'status' => $status,
			'body'   => $body,
			'log'    => $log,
		);
	}

	/**
	 * Waits until the web server answers, up to 5 seconds.
	 *
	 * @param resource $process Process of the server.
	 * @param string   $address Host and port.
	 * @return bool False if the process has ended, even when another one answers on its port.
	 */
	private function wait_for_server( $process, string $address ): bool {
		for ( $attempt = 0; $attempt < 50; $attempt++ ) {
			usleep( 100000 );

			if ( ! proc_get_status( $process )['running'] ) {
				return false;
			}

			$connection = @stream_socket_client( "tcp://$address" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Fails until the server is up.

			if ( is_resource( $connection ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Starts PHP with display_errors on and the settings of the site in its environment.
	 *
	 * @param array<int, string>    $arguments   Arguments of PHP.
	 * @param string                $environment Value of WP_ENV.
	 * @param array<string, string> $salts       Keys and salts that differ from the real ones.
	 * @return array{resource, array<int, resource>} The process with its output (1) and its errors (2).
	 */
	private function start_php( array $arguments, string $environment, array $salts ): array {
		$variables = array(
			'WP_ENV'      => $environment,
			'WP_HOME'     => 'https://example.org',
			'WP_SITEURL'  => 'https://example.org/wp',
			'DB_NAME'     => 'db',
			'DB_USER'     => 'db',
			'DB_PASSWORD' => 'db',
			// Nothing listens there: a site that starts by mistake touches no database.
			'DB_HOST'     => '127.0.0.1:1',
		);

		foreach ( self::SALTS as $name ) {
			$variables[ $name ] = $salts[ $name ] ?? "real value of $name";
		}

		// Variables of the process win over a .env file of the checkout.
		$process = proc_open( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- A fixed command.
			array_merge( array( PHP_BINARY, '-d', 'display_errors=1' ), $arguments ),
			array(
				1 => array( 'pipe', 'w' ),
				2 => array( 'pipe', 'w' ),
			),
			$pipes,
			dirname( __DIR__, 6 ),
			$variables
		);
		$this->assertIsResource( $process );

		return array( $process, $pipes );
	}
}
