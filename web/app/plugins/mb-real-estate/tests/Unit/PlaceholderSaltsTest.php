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
	 * Loads the configuration of the site without WordPress.
	 *
	 * @param string                $environment Value of WP_ENV.
	 * @param array<string, string> $salts       Keys and salts that differ from the real ones.
	 * @return string Everything the process has printed.
	 */
	private function load_config( string $environment, array $salts ): string {
		$variables = array(
			'WP_ENV'      => $environment,
			'WP_HOME'     => 'https://example.org',
			'WP_SITEURL'  => 'https://example.org/wp',
			'DB_NAME'     => 'db',
			'DB_USER'     => 'db',
			'DB_PASSWORD' => 'db',
		);

		foreach ( self::SALTS as $name ) {
			$variables[ $name ] = $salts[ $name ] ?? "real value of $name";
		}

		$root = dirname( __DIR__, 6 );
		$code = "require 'vendor/autoload.php'; require 'config/application.php'; echo 'The site has started.';";

		// Variables of the process win over a .env file of the checkout.
		$process = proc_open( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- A fixed command.
			array( PHP_BINARY, '-d', 'display_errors=1', '-d', 'log_errors=0', '-r', $code ),
			array( 1 => array( 'pipe', 'w' ) ),
			$pipes,
			$root,
			$variables
		);
		$this->assertIsResource( $process );

		$output = (string) stream_get_contents( $pipes[1] );
		proc_close( $process );

		return $output;
	}
}
