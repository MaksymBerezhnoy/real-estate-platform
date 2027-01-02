<?php
/**
 * Plugin Name:       MB Real Estate
 * Description:       Property catalog: post type, taxonomies, search index, REST search and blocks.
 * Version:           0.1.0
 * Requires at least: 7.0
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

use MB\RealEstate\Admin\IndexPage;
use MB\RealEstate\Ai\CachedModel;
use MB\RealEstate\Ai\ClaudeModel;
use MB\RealEstate\Ai\FailureLog;
use MB\RealEstate\Ai\NoModel;
use MB\RealEstate\Ai\QueryParser;
use MB\RealEstate\Ai\RequestLimits;
use MB\RealEstate\Ai\SearchMode;
use MB\RealEstate\Blocks\BlockFinder;
use MB\RealEstate\Blocks\BlockRegistrar;
use MB\RealEstate\Blocks\PropertyBreadcrumbs;
use MB\RealEstate\Cli\GenerateCommand;
use MB\RealEstate\Cli\IndexCommand;
use MB\RealEstate\Cli\LanguagesCommand;
use MB\RealEstate\Cli\PagesCommand;
use MB\RealEstate\Editor\BlockSettings;
use MB\RealEstate\Editor\PropertyPanel;
use MB\RealEstate\Grid\CatalogArchive;
use MB\RealEstate\Grid\CatalogMenuLink;
use MB\RealEstate\Grid\CatalogTerms;
use MB\RealEstate\Grid\PropertyGrid;
use MB\RealEstate\Grid\PropertyGridQuery;
use MB\RealEstate\Grid\PublicListings;
use MB\RealEstate\Grid\SimilarProperties;
use MB\RealEstate\I18n\CatalogTranslations;
use MB\RealEstate\I18n\CoreContextFallback;
use MB\RealEstate\I18n\CoreTranslations;
use MB\RealEstate\I18n\LanguageSetup;
use MB\RealEstate\I18n\PreviewLanguage;
use MB\RealEstate\I18n\TextDomain;
use MB\RealEstate\I18n\TranslatedContent;
use MB\RealEstate\I18n\TranslatedPassword;
use MB\RealEstate\I18n\TranslationAccess;
use MB\RealEstate\Media\GalleryCleanup;
use MB\RealEstate\Media\GalleryWriter;
use MB\RealEstate\Media\PhotoComments;
use MB\RealEstate\Media\PhotosField;
use MB\RealEstate\Media\ProtectedPhotos;
use MB\RealEstate\Media\SharedPhotos;
use MB\RealEstate\Media\WebpSizes;
use MB\RealEstate\Meta\PropertyMeta;
use MB\RealEstate\Meta\TermMeta;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Rest\IndexController;
use MB\RealEstate\Rest\MapCellsController;
use MB\RealEstate\Rest\ParseController;
use MB\RealEstate\Rest\PasswordAccess;
use MB\RealEstate\Rest\PropertiesController;
use MB\RealEstate\Rest\ProtectedTerms;
use MB\RealEstate\Search\BackgroundFill;
use MB\RealEstate\Search\IndexHealth;
use MB\RealEstate\Search\IndexRebuilder;
use MB\RealEstate\Search\IndexSchema;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexStatus;
use MB\RealEstate\Search\IndexSync;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\LocationSync;
use MB\RealEstate\Search\PropertySearch;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Seo\CatalogAlternates;
use MB\RealEstate\Seo\PropertySchema;
use MB\RealEstate\Seo\RandomContent;
use MB\RealEstate\Seo\SearchEngineTags;
use MB\RealEstate\Seo\SocialTags;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Feature;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyTerms;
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
	$index_state = new IndexState();
	$row_builder = new RowBuilder();
	$rebuilder   = new IndexRebuilder( $index_table, $index_state, $row_builder );
	$search      = new PropertySearch( $index_table, $index_state );
	$is_cli      = defined( 'WP_CLI' ) && WP_CLI;
	$access      = new PasswordAccess();

	$property_grid = new PropertyGrid(
		$search,
		new PropertyGridQuery( $search ),
		new SimilarProperties( $search, $row_builder ),
		__DIR__ . '/build/property-grid/render.php'
	);

	$index_sync   = new IndexSync( $index_table, $index_state, $row_builder );
	$schema       = new IndexSchema( $index_table, $index_state );
	$index_status = new IndexStatus( $index_table, $index_state, $schema, $rebuilder );
	$index_health = new IndexHealth( $index_table, $index_state, $schema );
	$properties   = new PropertiesController( $search );
	// Set from ANTHROPIC_API_KEY of .env in config/application.php. The key goes nowhere else.
	$ai_key      = defined( 'MBRE_AI_API_KEY' ) && is_string( constant( 'MBRE_AI_API_KEY' ) ) ? trim( constant( 'MBRE_AI_API_KEY' ) ) : '';
	$ai_failures = new FailureLog( '' !== $ai_key );
	$ai_model    = new CachedModel( '' === $ai_key ? new NoModel() : new ClaudeModel( $ai_key ), $ai_failures );

	$plugin = new Plugin(
		new TextDomain( dirname( plugin_basename( MBRE_PLUGIN_FILE ) ) . '/languages' ),
		new TranslatedContent(),
		new TranslatedPassword(),
		new TranslationAccess(),
		new CatalogTranslations(),
		new CoreContextFallback(),
		new PreviewLanguage(),
		new PropertyType(),
		new Location(),
		new Agency(),
		new Feature(),
		new PropertyTerms(),
		new Property(),
		new CatalogArchive(),
		new CatalogMenuLink(),
		new CatalogTerms(),
		new PublicListings(),
		new SearchEngineTags(),
		new CatalogAlternates( $search ),
		new SocialTags(),
		new PropertyMeta(),
		new TermMeta(),
		$access,
		new ProtectedTerms( $access ),
		new ProtectedPhotos( $access ),
		new SharedPhotos(),
		new WebpSizes(),
		new PhotoComments(),
		new GalleryCleanup(),
		new PhotosField( new GalleryWriter() ),
		new BlockRegistrar( new BlockFinder( __DIR__ . '/build' ), array( 'property-grid' => array( $property_grid, 'render' ) ) ),
		new PropertyBreadcrumbs(),
		new PropertySchema(),
		new RandomContent(),
		$schema,
		$index_sync,
		new LocationSync( $index_table, $index_state, $index_sync, $rebuilder ),
		new BackgroundFill( $rebuilder, $index_state, $is_cli ),
		$index_health,
		new PropertyPanel( __DIR__ . '/build/editor' ),
		new IndexPage( __DIR__ . '/build/admin' ),
		new BlockSettings(),
		$properties,
		new MapCellsController( $search, $properties ),
		new ParseController( new QueryParser( $ai_model, $properties ), new RequestLimits(), $properties, $ai_model ),
		new SearchMode( $ai_model ),
		$ai_failures,
		new IndexController( $rebuilder, $schema, $index_status, $index_health ),
	);

	$plugin->boot();

	if ( $is_cli ) {
		register_commands( new IndexCommand( $rebuilder, $index_table, $schema, $index_status ) );
	}
}
add_action( 'plugins_loaded', __NAMESPACE__ . '\\boot' );

/**
 * Registers the WP-CLI commands.
 *
 * @param IndexCommand $index_command Search index command.
 * @return void
 */
function register_commands( IndexCommand $index_command ): void {
	\WP_CLI::add_command( 'mbre generate', GenerateCommand::class );
	\WP_CLI::add_command( 'mbre index', $index_command );
	\WP_CLI::add_command( 'mbre languages', new LanguagesCommand( new LanguageSetup(), new CoreTranslations() ) );
	// Bedrock keeps wp-content in web/app, two levels below the project root.
	\WP_CLI::add_command( 'mbre pages', new PagesCommand( dirname( WP_CONTENT_DIR, 2 ) . '/data/pages.json' ) );
}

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

	// The next request looks for the index table. A valid index keeps its rows.
	delete_option( IndexSchema::CHECKED_OPTION );

	$index_state = new IndexState();

	// Nobody has watched the properties since the deactivation. The first activation has no table yet.
	if ( false !== get_option( IndexSchema::VERSION_OPTION ) ) {
		$rebuilder = new IndexRebuilder( new IndexTable(), $index_state, new RowBuilder() );

		// Continued, an interrupted rebuild would miss the changes of the properties that it has passed.
		$rebuilder->discard( $rebuilder->progress()->token ?? '' );

		// Also for an index with another problem: a rebuild that could not be removed ends without removing a newer one.
		$index_state->mark_incomplete( 'The plugin was not active: changes made meanwhile are missing.' );
	}

	if ( ! $index_state->is_complete() ) {
		wp_schedule_single_event( time(), BackgroundFill::HOOK, array( 1 ) );
	}

	// The plugin was not loaded when the request began, so its services have no hooks yet.
	( new RandomContent() )->register();
	flush_rewrite_rules();
}
register_activation_hook( MBRE_PLUGIN_FILE, __NAMESPACE__ . '\\activate' );

/**
 * Removes the plugin's cron events and rewrite rules on deactivation.
 *
 * @return void
 */
function deactivate(): void {
	wp_unschedule_hook( BackgroundFill::HOOK );

	unregister_post_type( Property::POST_TYPE );
	unregister_taxonomy( PropertyType::TAXONOMY );
	unregister_taxonomy( Location::TAXONOMY );
	unregister_taxonomy( Agency::TAXONOMY );
	unregister_taxonomy( Feature::TAXONOMY );

	flush_rewrite_rules();
}
register_deactivation_hook( MBRE_PLUGIN_FILE, __NAMESPACE__ . '\\deactivate' );
