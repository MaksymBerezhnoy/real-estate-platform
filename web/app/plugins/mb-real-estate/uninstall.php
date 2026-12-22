<?php
/**
 * Removes the plugin's derived data. WordPress runs this file when the plugin is deleted.
 *
 * Properties, terms, meta and media are content: they stay.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate;

use MB\RealEstate\Generator\PhotoLibrary;
use MB\RealEstate\Search\BackgroundFill;
use MB\RealEstate\Search\IndexRebuilder;
use MB\RealEstate\Search\IndexSchema;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// The plugin does not run without its dependencies either, and the names below come from its classes.
if ( ! is_readable( __DIR__ . '/vendor/autoload.php' ) ) {
	return;
}

require_once __DIR__ . '/vendor/autoload.php';

wp_unschedule_hook( BackgroundFill::HOOK );

$mbre_table = new IndexTable();

// The last one is left when a process is killed while the tables are swapped.
foreach ( array( $mbre_table->name(), $mbre_table->build_name(), $mbre_table->name() . '_old' ) as $mbre_name ) {
	$mbre_table->drop( $mbre_name );
}

$mbre_options = array(
	IndexSchema::VERSION_OPTION,
	IndexSchema::CHECKED_OPTION,
	IndexState::OPTION,
	IndexRebuilder::REBUILT_OPTION,
	IndexRebuilder::RUN_OPTION,
	PhotoLibrary::OPTION,
);

foreach ( $mbre_options as $mbre_option ) {
	delete_option( $mbre_option );
}

delete_transient( IndexSchema::ERROR_TRANSIENT );
