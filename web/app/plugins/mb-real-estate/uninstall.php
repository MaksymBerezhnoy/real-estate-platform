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

use MB\RealEstate\Ai\FailureLog;
use MB\RealEstate\Generator\PhotoLibrary;
use MB\RealEstate\Search\BackgroundFill;
use MB\RealEstate\Search\IndexRebuilder;
use MB\RealEstate\Search\IndexSchema;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Not the autoloader of Composer: without vendor/ the plugin is broken, and that is when it gets deleted.
spl_autoload_register(
	static function ( string $class_name ): void {
		$file = __DIR__ . '/src/' . str_replace( array( __NAMESPACE__ . '\\', '\\' ), array( '', '/' ), $class_name ) . '.php';

		if ( str_starts_with( $class_name, __NAMESPACE__ . '\\' ) && is_readable( $file ) ) {
			require_once $file;
		}
	}
);

$mbre_table = new IndexTable();

// Lets a running step of a rebuild end: it would store its options again. After the timeout the data goes anyway.
// A process that has loaded the plugin earlier, such as a cron busy with another event, may still start a filling
// afterwards and leave the build table and the option of the run. The content is not at risk.
$mbre_is_locked = $mbre_table->lock( 30 );

// The last one is left when a process is killed while the tables are swapped.
foreach ( array( $mbre_table->name(), $mbre_table->build_name(), $mbre_table->name() . '_old' ) as $mbre_name ) {
	$mbre_table->drop( $mbre_name );
}

$mbre_options = array(
	IndexSchema::VERSION_OPTION,
	IndexSchema::CHECKED_OPTION,
	IndexState::OPTION,
	IndexState::FILLED_OPTION,
	IndexState::SKIPPED_OPTION,
	IndexRebuilder::REBUILT_OPTION,
	IndexRebuilder::RUN_OPTION,
	PhotoLibrary::OPTION,
	FailureLog::OPTION,
);

foreach ( $mbre_options as $mbre_option ) {
	delete_option( $mbre_option );
}

delete_transient( IndexSchema::ERROR_TRANSIENT );

global $wpdb;

// Request counters and kept answers of the AI search, with their timeouts. Answers in a persistent object cache expire there.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- No function of WordPress deletes options by a part of the name.
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s', $wpdb->options, 'mbre\\_ai\\_limit\\_%', '\\_transient\\_mbre\\_ai\\_%', '\\_transient\\_timeout\\_mbre\\_ai\\_%' ) );

if ( $mbre_is_locked ) {
	$mbre_table->unlock();
}

// Last: a step of the background filling plans the next one.
wp_unschedule_hook( BackgroundFill::HOOK );
