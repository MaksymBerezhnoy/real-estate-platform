<?php
/**
 * Tests for the removal of the plugin without its Composer dependencies.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Runs uninstall.php in a separate PHP process: in this one the autoloader has already been loaded.
 */
final class UninstallTest extends TestCase {

	/**
	 * The few WordPress functions that the file needs. The output is what was removed and which files were loaded.
	 */
	private const WORDPRESS = <<<'PHP'
		const ABSPATH             = '/';
		const WP_UNINSTALL_PLUGIN = 'mb-real-estate/mb-real-estate.php';
		const MINUTE_IN_SECONDS   = 60;
		const DB_NAME             = 'test';

		$removed = array();
		$wpdb    = new class() {
			public string $prefix = 'wp_';

			public string $options = 'wp_options';

			public function prepare( string $query, mixed ...$values ): string {
				return vsprintf( str_replace( '%i', '%s', $query ), $values );
			}

			public function get_var( string $query ): string {
				return '1';
			}

			public function query( string $query ): bool {
				$GLOBALS['removed'][] = $query;

				return true;
			}
		};

		function delete_option( string $name ): void {
			$GLOBALS['removed'][] = $name;
		}

		function delete_transient( string $name ): void {
			$GLOBALS['removed'][] = $name;
		}

		function wp_unschedule_hook( string $name ): void {
			$GLOBALS['removed'][] = $name;
		}

		function wp_cache_delete_multiple( array $names, string $group ): void {}

		require $argv[1];

		echo json_encode( array( 'removed' => $removed, 'files' => get_included_files() ) );
		PHP;

	/**
	 * A deployment without "composer install" leaves data that only this file can remove.
	 *
	 * @return void
	 */
	public function test_removal_does_not_need_the_autoloader(): void {
		$file    = dirname( __DIR__, 2 ) . '/uninstall.php';
		$command = array( PHP_BINARY, '-d', 'display_errors=1', '-r', self::WORDPRESS, '--', $file );

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec -- A PHP process without the classes of this one.
		$output = (string) shell_exec( implode( ' ', array_map( 'escapeshellarg', $command ) ) );
		$result = json_decode( $output, true );

		$this->assertIsArray( $result, $output );
		$this->assertContains( 'DROP TABLE IF EXISTS wp_mbre_property_index', $result['removed'] );
		$this->assertContains( 'mbre_index_schema_version', $result['removed'] );
		$this->assertContains( 'mbre_photo_metadata', $result['removed'] );
		$this->assertContains( 'mbre_ai_last_failure', $result['removed'] );
		$this->assertContains( 'DELETE FROM wp_options WHERE option_name LIKE mbre\\_ai\\_limit\\_% OR option_name LIKE \\_transient\\_mbre\\_ai\\_% OR option_name LIKE \\_transient\\_timeout\\_mbre\\_ai\\_%', $result['removed'] );
		$this->assertContains( 'mbre_fill_index', $result['removed'] );
		$this->assertSame( array(), preg_grep( '~/vendor/~', $result['files'] ) );
	}
}
