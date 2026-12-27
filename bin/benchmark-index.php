<?php

/**
 * Compares the property index with WP_Query and measures sets of index keys.
 *
 * Run with WP-CLI on a database made for it (the name must contain "bench"): the script adds
 * rows to the index table, changes its keys and saves properties.
 *
 *   MBRE_BENCH_WP_QUERY=1 wp eval-file bin/benchmark-index.php
 *
 * MBRE_BENCH_KEYS      sold (schema version 3, the default), spec (versions 1 and 2), covering or sold-narrow.
 * MBRE_BENCH_RUNS      Measured runs per scenario after one warm-up run, 21 by default.
 * MBRE_BENCH_WP_QUERY  Measure WP_Query too.
 * MBRE_BENCH_VERBOSE   Print the SQL and the WP_Query arguments of every scenario.
 * MBRE_BENCH_JSON      Write the results to this file too. A difference between the two sides is an error then.
 *
 * The output is Markdown. Times are in milliseconds, measured in PHP. The catalog scenarios run PropertySearch, so
 * the queries are those of the site; the map has no code yet, its query is written here.
 */

// No strict_types: "wp eval-file" evaluates the file after code of its own.

use MB\RealEstate\Search\IndexLanguage;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexSync;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\PropertySearch;
use MB\RealEstate\Search\SearchCriteria;

if ( ! str_contains( DB_NAME, 'bench' ) ) {
	WP_CLI::error( 'The database name must contain "bench".' );
}

require_once __DIR__ . '/benchmark/functions.php';

global $wpdb;

$runs    = (int) ( getenv( 'MBRE_BENCH_RUNS' ) ?: 21 );
$key_set = getenv( 'MBRE_BENCH_KEYS' ) ?: 'sold';
$table   = ( new IndexTable() )->name();

$spec = array(
	'newest'           => 'lang, published_at, post_id',
	'by_price'         => 'lang, price, post_id',
	'by_area'          => 'lang, area, post_id',
	'district_newest'  => 'lang, district_id, published_at',
	'type_rooms_price' => 'lang, type_id, rooms, price',
	'agency_newest'    => 'agency_id, published_at',
);
$sold = array(
	'newest'           => 'lang, is_sold, published_at, post_id',
	'by_price'         => 'lang, is_sold, price, post_id',
	'by_area'          => 'lang, is_sold, area, post_id',
	'district_newest'  => 'lang, is_sold, district_id, published_at',
	'type_rooms_price' => 'lang, is_sold, type_id, rooms, price',
	'agency_newest'    => 'lang, is_sold, agency_id, published_at',
	'map'              => 'lang, is_sold, lat, lng, price',
);

$key_sets = array(
	'spec'        => $spec,
	'covering'    => array_diff_key( $spec, array( 'type_rooms_price' => '' ) ) + array(
		'filters' => 'lang, is_sold, price, type_id, district_id, rooms, area',
		'map'     => 'lang, is_sold, lat, lng, price',
	),
	'sold'        => $sold,
	'sold-narrow' => $sold + array( 'price_area' => 'lang, is_sold, price, area' ),
);

// The benchmark runs without Polylang, so there are no English versions: the second language is a copy of every
// row with a neutral text, so that a text search finds one language only.
$language = ( new IndexLanguage() )->current();
$other    = 'en' === $language ? 'uk' : 'en';

// Not checked, a failed copy would leave every scenario of the second language without rows.
if ( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE lang = '$other'" ) && false === $wpdb->query( mbre_bench_copy_language_sql( $table, $other ) ) ) {
	WP_CLI::error( 'The rows of the second language cannot be added: ' . $wpdb->last_error );
}

// The spatial key stays, like the FULLTEXT one: every set is measured with the keys that the site always has.
$current = array_unique( $wpdb->get_col( "SHOW INDEX FROM $table WHERE Key_name NOT IN ('PRIMARY', 'search_text', 'location')", 2 ) );
$changes = array_map( static fn ( string $name ): string => "DROP KEY $name", $current );

foreach ( $key_sets[ $key_set ] as $name => $columns ) {
	$changes[] = "ADD KEY $name ($columns)";
}

$wpdb->query( "ALTER TABLE $table " . implode( ', ', $changes ) );
// Rebuilt, so that the size does not depend on the order in which the sets are measured.
$wpdb->query( "ALTER TABLE $table FORCE" );
$wpdb->query( "ANALYZE TABLE $table" );

$term         = static fn ( string $taxonomy, string $slug ): int => get_term_by( 'slug', $slug, $taxonomy )->term_id;
$apartment    = $term( 'mbre_property_type', 'apartment' );
$pecherskyi   = $term( 'mbre_location', 'pecherskyi' );
$holosiivskyi = $term( 'mbre_location', 'holosiivskyi' );
$house        = $term( 'mbre_property_type', 'house' );
$agency       = (int) $wpdb->get_var( "SELECT agency_id FROM $table GROUP BY agency_id ORDER BY COUNT(*) DESC LIMIT 1" );

$in       = static fn ( string $taxonomy, int $id ): array => array(
	'taxonomy'         => $taxonomy,
	'terms'            => $id,
	'include_children' => false,
);
$meta     = static fn ( string $key, mixed $value, string $compare = '=', string $type = 'NUMERIC' ): array => compact( 'key', 'value', 'compare', 'type' );
$search   = new PropertySearch( new IndexTable(), new IndexState() );
$criteria = static fn ( mixed ...$input ): SearchCriteria => SearchCriteria::from_input( $input );
$by_date  = array(
	'orderby' => array(
		'date' => 'DESC',
		'ID'   => 'DESC',
	),
);
$by_meta  = static fn ( string $key, string $order ): array => array(
	'meta_key' => $key,
	'orderby'  => array(
		'meta_value_num' => $order,
		'ID'             => $order,
	),
);

// Name => search criteria (for the map a condition on the index), WP_Query order, meta and taxonomy conditions, other arguments.
$scenarios = array(
	'No filters, newest'                                => array( $criteria(), $by_date, array(), array() ),
	'No filters, cheapest'                              => array( $criteria( sort: 'price-asc' ), $by_meta( 'mbre_price', 'ASC' ), array(), array() ),
	'No filters, most expensive'                        => array( $criteria( sort: 'price-desc' ), $by_meta( 'mbre_price', 'DESC' ), array(), array() ),
	'No filters, largest'                               => array( $criteria( sort: 'area-desc' ), $by_meta( 'mbre_area', 'DESC' ), array(), array() ),
	'Price to 150,000, largest'                         => array( $criteria( price_max: 150000, sort: 'area-desc' ), $by_meta( 'mbre_area', 'DESC' ), array( $meta( 'mbre_price', 150000, '<=' ) ), array() ),
	'Price to 50,000, newest'                           => array( $criteria( price_max: 50000 ), $by_date, array( $meta( 'mbre_price', 50000, '<=' ) ), array() ),
	'District, newest'                                  => array( $criteria( district: $pecherskyi ), $by_date, array(), array( $in( 'mbre_location', $pecherskyi ) ) ),
	'Apartments, 3 rooms, newest'                       => array( $criteria( type: $apartment, rooms: 3 ), $by_date, array( $meta( 'mbre_rooms', 3 ) ), array( $in( 'mbre_property_type', $apartment ) ) ),
	'Apartments, 2 rooms, cheapest'                     => array( $criteria( type: $apartment, rooms: 2, sort: 'price-asc' ), $by_meta( 'mbre_price', 'ASC' ), array( $meta( 'mbre_rooms', 2 ) ), array( $in( 'mbre_property_type', $apartment ) ) ),
	'Apartments, district, 2 rooms, to 100,000, newest' => array(
		$criteria( type: $apartment, district: $holosiivskyi, rooms: 2, price_max: 100000 ),
		$by_date,
		array( $meta( 'mbre_rooms', 2 ), $meta( 'mbre_price', 100000, '<=' ) ),
		array( $in( 'mbre_property_type', $apartment ), $in( 'mbre_location', $holosiivskyi ) ),
	),
	'Rare: house, district, 3 rooms, to 100,000'        => array(
		$criteria( type: $house, district: $holosiivskyi, rooms: 3, price_max: 100000 ),
		$by_date,
		array( $meta( 'mbre_rooms', 3 ), $meta( 'mbre_price', 100000, '<=' ) ),
		array( $in( 'mbre_property_type', $house ), $in( 'mbre_location', $holosiivskyi ) ),
	),
	'Agency, newest'                                    => array( $criteria( agency: $agency ), $by_date, array(), array( $in( 'mbre_agency', $agency ) ) ),
	'Text: one street'                                  => array(
		$criteria( text: 'Васильк' ),
		$by_date,
		array(),
		array(),
		array(
			's'              => 'Васильк',
			'search_columns' => array( 'post_title' ),
		),
	),
	'Text: a word in most addresses'                    => array(
		$criteria( text: 'вулиця' ),
		$by_date,
		array(),
		array(),
		array(
			's'              => 'вулиця',
			'search_columns' => array( 'post_title' ),
		),
	),
);

foreach ( array(
	'Map, 2 x 2 km'   => 0.009,
	'Map, whole city' => 0.3,
) as $name => $half ) {
	$lat = array( 50.45 - $half, 50.45 + $half );
	$lng = array( 30.52 - 1.57 * $half, 30.52 + 1.57 * $half );

	$scenarios[ $name ] = array(
		"lat BETWEEN $lat[0] AND $lat[1] AND lng BETWEEN $lng[0] AND $lng[1]",
		array( 'orderby' => 'none' ),
		array( $meta( 'mbre_latitude', $lat, 'BETWEEN', 'DECIMAL(9,6)' ), $meta( 'mbre_longitude', $lng, 'BETWEEN', 'DECIMAL(9,6)' ) ),
		array(),
		array(
			'posts_per_page' => 500,
			'no_found_rows'  => true,
		),
	);
}

$size = $wpdb->get_row( "SELECT TABLE_ROWS AS total, DATA_LENGTH / 1e6 AS data, INDEX_LENGTH / 1e6 AS keys_size FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table'" );

printf( "Keys: %s. Rows: %d. Data: %.0f MB, keys: %.0f MB. Buffer pool: %d MB. %s. Runs: %d.\n\n", $key_set, $wpdb->get_var( "SELECT COUNT(*) FROM $table" ), $size->data, $size->keys_size, $wpdb->get_var( 'SELECT @@innodb_buffer_pool_size' ) / 1048576, $wpdb->db_server_info(), $runs );
echo "| Scenario | Found | Index median | Index p95 | 20 ms | WP_Query median | WP_Query p95 | Same IDs |\n| --- | ---: | ---: | ---: | --- | ---: | ---: | --- |\n";

$plans = '';
$used  = array();
$data  = array();

foreach ( $scenarios as $name => $scenario ) {
	[$wanted, $query_order, $meta_query, $tax_query] = $scenario;

	$is_map = is_string( $wanted );
	$result = null;

	if ( $is_map ) {
		$callback = static function () use ( $wpdb, $table, $language, $wanted, &$result ): void {
			$result = $wpdb->get_col( "SELECT post_id, lat, lng, price FROM $table WHERE lang = '$language' AND is_sold = 0 AND $wanted LIMIT 500" );
		};
	} else {
		$callback = static function () use ( $search, $language, $wanted, &$result ): void {
			$result = $search->search( $wanted, $language );
		};
	}

	$index   = mbre_bench_measure( $callback, $runs );
	$queries = mbre_bench_queries( $callback, $table );

	if ( null === $result ) {
		WP_CLI::error( 'The index cannot answer. Run "wp mbre index rebuild".' );
	}

	$ids   = array_map( 'intval', $is_map ? $result : $result->ids );
	$found = $is_map ? count( $ids ) : $result->total;
	$line  = array( '-', '-', '-' );
	$row   = array(
		'found' => $found,
		'index' => $index,
	);
	$args  = $query_order + ( $scenario[4] ?? array() ) + array(
		'post_type'      => 'mbre_property',
		'post_status'    => 'publish',
		'posts_per_page' => 12,
		'fields'         => 'ids',
		'cache_results'  => false,
		// Every generated property has this meta, so one join is enough.
		'meta_query'     => array(
			array(
				'key'     => 'mbre_sold',
				'value'   => '1',
				'compare' => '!=',
			),
			...$meta_query,
		),
		'tax_query'      => $tax_query,
	);

	if ( getenv( 'MBRE_BENCH_WP_QUERY' ) ) {
		$query = new WP_Query();
		$times = mbre_bench_measure( static fn (): array => $query->query( $args ), $runs );
		$same  = $is_map ? 'no order' : ( $query->posts === $ids && $query->found_posts === $found ? 'yes' : 'NO' );
		$line  = array( sprintf( '%.0f', $times['median'] ), sprintf( '%.0f', $times['p95'] ), $same );
		$row  += array(
			'wp_query' => $times,
			'same_ids' => $same,
		);
	}

	printf( "| %s | %s | %.1f | %.1f | %s | %s |\n", $name, $is_map ? "first $found" : number_format( $found ), $index['median'], $index['p95'], $index['median'] <= 20 ? 'pass' : '**miss**', implode( ' | ', $line ) );

	foreach ( $queries as $sql ) {
		$part   = str_contains( $sql, 'COUNT(*)' ) ? 'count' : ( $is_map ? 'points' : 'page' );
		$part  .= str_contains( $sql, 'price = 0' ) ? ' of unknown prices' : '';
		$plan   = $wpdb->get_row( "EXPLAIN $sql" );
		$used[] = (string) $plan->key;
		$plans .= sprintf( "| %s, %s | %s | %s | %s | %s |\n", $name, $part, $plan->type, $plan->key ?? '-', number_format( (int) $plan->rows ), $plan->Extra );

		$row['plans'][ $part ] = array(
			'type'  => $plan->type,
			'key'   => $plan->key,
			'rows'  => (int) $plan->rows,
			'extra' => $plan->Extra,
		);
	}

	$data[ $name ] = $row;

	if ( getenv( 'MBRE_BENCH_VERBOSE' ) ) {
		fwrite( STDERR, "$name\n" . implode( "\n", $queries ) . "\n" . wp_json_encode( $args, JSON_UNESCAPED_UNICODE ) . "\n\n" );
	}
}

echo "\n| Query | Type | Key | Rows | Extra |\n| --- | --- | --- | ---: | --- |\n$plans\n";
echo 'Keys no scenario uses: ', implode( ', ', array_diff( array_keys( $key_sets[ $key_set ] ), $used ) ) ?: 'none', ".\n";

// A save is wp_update_post() with a new excerpt plus one changed meta value, the price. The row
// is written by a separate flush() call, which a request makes at shutdown. The plugin's own
// synchronization is used: a second one would write every row twice.
$sync = null;

foreach ( $GLOBALS['wp_filter']['shutdown']->callbacks[ PHP_INT_MAX ] ?? array() as $callback ) {
	if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof IndexSync ) {
		$sync = $callback['function'][0];
	}
}

if ( null === $sync ) {
	WP_CLI::error( 'The index synchronization of the plugin is not registered.' );
}

$saves  = array();
$writes = array();

foreach ( $wpdb->get_col( "SELECT post_id FROM $table WHERE lang = '$language' ORDER BY RAND(7) LIMIT 301" ) as $post_id ) {
	$price   = get_post_meta( (int) $post_id, 'mbre_price', true );
	$started = hrtime( true );
	wp_update_post(
		array(
			'ID'           => $post_id,
			'post_excerpt' => wp_generate_uuid4(),
		)
	);
	update_post_meta( (int) $post_id, 'mbre_price', $price + 1 );
	$saved = hrtime( true );
	$sync->flush();
	$saves[]  = ( $saved - $started ) / 1e6;
	$writes[] = ( hrtime( true ) - $saved ) / 1e6;
}

vprintf( 'Save without the index: median %.2f, p95 %.2f. ', array_values( mbre_bench_percentiles( $saves ) ) );
vprintf( "Index row: median %.2f, p95 %.2f. Saves: %d.\n", array( ...array_values( mbre_bench_percentiles( $writes ) ), count( $writes ) ) );

if ( getenv( 'MBRE_BENCH_JSON' ) ) {
	if ( in_array( 'NO', array_column( $data, 'same_ids' ), true ) ) {
		WP_CLI::error( 'The index and WP_Query found different properties.' );
	}

	// Two empty results are equal too. A small trial cannot fill every scenario.
	if ( $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE lang = '$language'" ) > 9000 && in_array( 0, array_column( $data, 'found' ), true ) ) {
		WP_CLI::error( 'A scenario found nothing: ' . implode( ', ', array_keys( array_filter( $data, static fn ( array $row ): bool => 0 === $row['found'] ) ) ) );
	}

	$json = array(
		'runs'      => $runs,
		'rows'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" ),
		'scenarios' => $data,
		'save'      => mbre_bench_percentiles( $saves ),
		'index_row' => mbre_bench_percentiles( $writes ),
	);
	file_put_contents( (string) getenv( 'MBRE_BENCH_JSON' ), (string) wp_json_encode( $json ) );
}
