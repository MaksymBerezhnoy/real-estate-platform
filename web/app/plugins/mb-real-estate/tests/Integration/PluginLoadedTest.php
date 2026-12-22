<?php
/**
 * Tests that the plugin is loaded in the WordPress test environment.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration;

use MB\RealEstate\Editor\BlockSettings;
use MB\RealEstate\Editor\PropertyPanel;
use WP_UnitTestCase;

/**
 * Plugin loading tests.
 */
final class PluginLoadedTest extends WP_UnitTestCase {

	/**
	 * The version constant matches the Version header of the main file.
	 *
	 * @return void
	 */
	public function test_version_constant_matches_plugin_header(): void {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		$plugin_data = get_plugin_data( MBRE_PLUGIN_FILE, false, false );

		$this->assertSame( $plugin_data['Version'], MBRE_VERSION );
	}

	/**
	 * The main file constant points to the plugin inside the plugins directory.
	 *
	 * @return void
	 */
	public function test_plugin_file_resolves_to_plugin_basename(): void {
		$this->assertSame( 'mb-real-estate/mb-real-estate.php', plugin_basename( MBRE_PLUGIN_FILE ) );
	}

	/**
	 * The plugin boots on plugins_loaded, which has already fired.
	 *
	 * @return void
	 */
	public function test_plugin_boots_on_plugins_loaded(): void {
		$this->assertSame( 10, has_action( 'plugins_loaded', 'MB\\RealEstate\\boot' ) );
		$this->assertSame( 1, did_action( 'plugins_loaded' ) );
	}

	/**
	 * No service is registered twice: the same method of a class is on a hook once.
	 *
	 * @return void
	 */
	public function test_services_are_registered_once(): void {
		global $wp_filter;

		$callbacks = array();

		foreach ( $wp_filter as $hook => $filter ) {
			foreach ( array_merge( ...array_values( $filter->callbacks ) ) as $callback ) {
				$callable = $callback['function'];

				if ( is_array( $callable ) && is_object( $callable[0] ) && str_starts_with( $callable[0]::class, 'MB\\RealEstate\\' ) ) {
					$callbacks[] = "$hook: " . $callable[0]::class . '::' . $callable[1];
				}
			}
		}

		$this->assertContains( 'enqueue_block_editor_assets: ' . PropertyPanel::class . '::enqueue', $callbacks );
		$this->assertContains( 'enqueue_block_editor_assets: ' . BlockSettings::class . '::print_settings', $callbacks );
		$this->assertSame( array(), array_values( array_diff_key( $callbacks, array_unique( $callbacks ) ) ) );
	}
}
