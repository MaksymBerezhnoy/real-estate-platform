<?php
/**
 * Plugin Name:       MB Real Estate
 * Description:       Property catalog: post type, taxonomies, search index, REST search and blocks.
 * Version:           0.1.0
 * Requires at least: 6.7
 * Requires PHP:      8.3
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mb-real-estate
 * Domain Path:       /languages
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate;

use MB\RealEstate\Blocks\BlockFinder;
use MB\RealEstate\Blocks\BlockRegistrar;
use MB\RealEstate\Cli\GenerateCommand;
use MB\RealEstate\Cli\IndexCommand;
use MB\RealEstate\I18n\TextDomain;
use MB\RealEstate\Media\GalleryCleanup;
use MB\RealEstate\Media\SharedPhotos;
use MB\RealEstate\Meta\PropertyMeta;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexRebuilder;
use MB\RealEstate\Search\IndexSchema;
use MB\RealEstate\Search\IndexSync;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Feature;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;

defined( 'ABSPATH' ) || exit;

define( 'MBRE_VERSION', '0.1.0' );
define( 'MBRE_PLUGIN_FILE', __FILE__ );

/**
 * Displays an admin notice when Composer dependencies are not installed.
 *
 * @return void
 */
function display_missing_autoloader_notice(): void {
	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html__( 'MB Real Estate is not running: run "composer install" in the plugin directory.', 'mb-real-estate' )
	);
}

if ( ! is_readable( __DIR__ . '/vendor/autoload.php' ) ) {
	add_action( 'admin_notices', __NAMESPACE__ . '\\display_missing_autoloader_notice' );
	return;
}

require_once __DIR__ . '/vendor/autoload.php';

/**
 * Builds the plugin and registers its services.
 *
 * @return void
 */
function boot(): void {
	$index_table = new IndexTable();
	$row_builder = new RowBuilder();
	$rebuilder   = new IndexRebuilder( $index_table, $row_builder );

	$plugin = new Plugin(
		new TextDomain( dirname( plugin_basename( MBRE_PLUGIN_FILE ) ) . '/languages' ),
		new PropertyType(),
		new Location(),
		new Agency(),
		new Feature(),
		new Property(),
		new PropertyMeta(),
		new SharedPhotos(),
		new GalleryCleanup(),
		new BlockRegistrar( new BlockFinder( __DIR__ . '/build' ) ),
		new IndexSchema( $index_table ),
		new IndexSync( $index_table, $row_builder ),
		$rebuilder,
	);

	$plugin->boot();

	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		\WP_CLI::add_command( 'mbre generate', GenerateCommand::class );
		\WP_CLI::add_command( 'mbre index', new IndexCommand( $rebuilder, $index_table ) );
	}
}
add_action( 'plugins_loaded', __NAMESPACE__ . '\\boot' );

/**
 * Registers the content types and rebuilds rewrite rules on activation.
 *
 * @return void
 */
function activate(): void {
	( new PropertyType() )->register_taxonomy();
	( new Location() )->register_taxonomy();
	( new Agency() )->register_taxonomy();
	( new Feature() )->register_taxonomy();
	( new Property() )->register_post_type();

	// Changes made while the plugin was inactive are not in the index: the next request recreates it.
	delete_option( IndexSchema::VERSION_OPTION );

	flush_rewrite_rules();
}
register_activation_hook( MBRE_PLUGIN_FILE, __NAMESPACE__ . '\\activate' );

/**
 * Removes the plugin's rewrite rules on deactivation.
 *
 * @return void
 */
function deactivate(): void {
	unregister_post_type( Property::POST_TYPE );
	unregister_taxonomy( PropertyType::TAXONOMY );
	unregister_taxonomy( Location::TAXONOMY );
	unregister_taxonomy( Agency::TAXONOMY );
	unregister_taxonomy( Feature::TAXONOMY );

	flush_rewrite_rules();
}
register_deactivation_hook( MBRE_PLUGIN_FILE, __NAMESPACE__ . '\\deactivate' );
