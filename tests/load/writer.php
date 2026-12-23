<?php

/**
 * Saves a few properties while the load test runs, checks the index and puts the old values back.
 *
 * Run by tests/load/run.sh. By hand, where the site is:
 *
 *   wp eval-file tests/load/writer.php run 60 1   Saves a property every second for 60 seconds.
 *   wp eval-file tests/load/writer.php stop       Ends a running writer and waits for it.
 *   wp eval-file tests/load/writer.php restore    Puts the values of a killed writer back.
 *   wp eval-file tests/load/writer.php checksum   Prints a checksum of the properties and the index.
 *
 * The old values are kept in an option until they are back.
 */

// No strict_types: "wp eval-file" evaluates the file after code of its own.

use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\Search\IndexLanguage;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexSync;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;

global $wpdb;

const MBRE_WRITER_BACKUP = 'mbre_load_test_backup';
const MBRE_WRITER_LOCK   = 'mbre_load_test_writer';
const MBRE_WRITER_STOP   = 'mbre_load_test_stop';

$action = $args[0] ?? '';
$price  = MetaKey::Price->value;
$index  = ( new IndexTable() )->name();

$restore = static function () use ( $wpdb, $price, $index ): void {
	// Without those that somebody has deleted since.
	$backup = array_filter( get_option( MBRE_WRITER_BACKUP, array() ), static fn ( int $post_id ): bool => null !== get_post( $post_id ), ARRAY_FILTER_USE_KEY );
	$rows   = new RowBuilder();
	$sync   = new IndexSync( new IndexTable(), new IndexState(), $rows );

	foreach ( $backup as $post_id => $old ) {
		// This process may still hold the values from before the saves and would not write them.
		clean_post_cache( $post_id );
		update_post_meta( $post_id, $price, $old['price'] );
		$wpdb->update( $wpdb->posts, $old['dates'], array( 'ID' => $post_id ) );
		clean_post_cache( $post_id );
		$sync->mark( $post_id );
	}

	// Now, not at the end of the process: without the backup nothing would correct a row that was not written.
	$sync->flush();

	// A property that is no longer public has no row.
	$public = array_column( $rows->build_many( array_keys( $backup ) ), 'post_id' );

	foreach ( $backup as $post_id => $old ) {
		$expected = in_array( $post_id, $public, true ) ? (int) $old['price'] : null;
		$row      = $wpdb->get_var( $wpdb->prepare( "SELECT price FROM $index WHERE post_id = %d", $post_id ) );

		if ( ( null === $row ? null : (int) $row ) !== $expected ) {
			WP_CLI::error( sprintf( 'Property %d: the index does not have the old price. The old values are kept, to give them up: wp option delete %s', $post_id, MBRE_WRITER_BACKUP ) );
		}
	}

	delete_option( MBRE_WRITER_BACKUP );
};

if ( 'checksum' === $action ) {
	$tables = implode( ', ', array( $wpdb->posts, $wpdb->postmeta, $wpdb->term_relationships, $index ) );
	WP_CLI::line( implode( ' ', $wpdb->get_col( "CHECKSUM TABLE $tables EXTENDED", 1 ) ) );
	return;
}

if ( 'stop' === $action ) {
	// The writer looks at the first lock. It holds the second one until its process ends, with the index written.
	$wpdb->query( $wpdb->prepare( 'DO GET_LOCK( %s, 0 )', MBRE_WRITER_STOP ) );

	if ( '1' !== $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 60 )', MBRE_WRITER_LOCK ) ) ) {
		WP_CLI::error( 'The writer is still running.' );
	}
	return;
}

if ( ! in_array( $action, array( 'run', 'restore' ), true ) ) {
	WP_CLI::error( 'Use run, stop, restore or checksum.' );
}

if ( '1' !== $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', MBRE_WRITER_LOCK ) ) ) {
	WP_CLI::error( 'Another writer is running. To end it: wp eval-file tests/load/writer.php stop' );
}

$restore();

if ( 'restore' === $action ) {
	return;
}

// The newest properties: they are on the home page and on the first page of the catalog. In the language of the search
// below: a price is shared with the other language, so the two versions would overwrite each other.
$query  = "SELECT post_id FROM $index WHERE lang = %s AND is_sold = 0 AND price > 0 ORDER BY published_at DESC, post_id DESC LIMIT 10";
$ids    = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( $query, ( new IndexLanguage() )->current() ) ) );
$backup = array();

foreach ( $ids as $post_id ) {
	$backup[ $post_id ] = array(
		'price' => get_post_meta( $post_id, $price, true ),
		'dates' => $wpdb->get_row( $wpdb->prepare( "SELECT post_modified, post_modified_gmt FROM $wpdb->posts WHERE ID = %d", $post_id ), ARRAY_A ),
	);
}

add_option( MBRE_WRITER_BACKUP, $backup, '', false );

$end    = microtime( true ) + (int) ( $args[1] ?? 60 );
$pause  = (float) ( $args[2] ?? 1 );
$saved  = array();
$errors = array();

// phpcs:ignore Generic.CodeAnalysis.ForLoopWithTestFunctionCall -- The clock is the condition.
for ( $number = 0; microtime( true ) < $end && '1' === $wpdb->get_var( $wpdb->prepare( 'SELECT IS_FREE_LOCK( %s )', MBRE_WRITER_STOP ) ); $number++ ) {
	$post_id = $ids[ $number % count( $ids ) ];
	$value   = (int) $backup[ $post_id ]['price'] + 1 + intdiv( $number, count( $ids ) );

	// A process per save, because the index is written at the end of a request. Without revisions: they would stay.
	$result = WP_CLI::runcommand(
		sprintf( "post update %d --meta_input='{\"%s\":%d}' --exec='WP_CLI::add_wp_hook( \"wp_revisions_to_keep\", \"__return_zero\" );'", $post_id, $price, $value ),
		array(
			'return'     => 'all',
			'exit_error' => false,
		)
	);

	$saved[ $post_id ] = $value;
	$row               = (int) $wpdb->get_var( $wpdb->prepare( "SELECT price FROM $index WHERE post_id = %d", $post_id ) );

	if ( 0 !== $result->return_code || $row !== $value ) {
		$errors[] = "Property $post_id: saved $value, the index has $row. $result->stderr";
	}

	usleep( (int) ( $pause * 1_000_000 ) );
}

// The same question over HTTP: the search by the exact price and the price from the cache.
foreach ( $saved as $post_id => $value ) {
	$url   = add_query_arg( array( 'price_min' => $value, 'price_max' => $value, 'per_page' => 100 ), rest_url( 'mbre/v1/properties' ) );
	$found = json_decode( wp_remote_retrieve_body( wp_remote_get( $url, array( 'sslverify' => false, 'timeout' => 30 ) ) ), true );

	if ( $value !== ( array_column( (array) $found, 'price', 'id' )[ $post_id ] ?? null ) ) {
		$errors[] = "Property $post_id: the search does not find the saved price $value.";
	}
}

// First: a failed restore ends the process.
if ( array() !== $errors ) {
	WP_CLI::error_multi_line( $errors );
}

$restore();

if ( array() !== $errors ) {
	WP_CLI::error( sprintf( '%d problems after %d saves.', count( $errors ), $number ) );
}

WP_CLI::success( sprintf( '%d saves of %d properties: the index and the search had every value.', $number, count( $saved ) ) );
