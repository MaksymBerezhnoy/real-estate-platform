<?php

/**
 * Measures three doubtful places: the COUNT(*) of a grid without pages, the password condition of
 * PublicListings in the feed and in the sitemap, and the number of rows found in the feed. Prints JSON.
 *
 *   wp eval-file bin/benchmark/listings.php
 *
 * Run by bin/benchmark-scaling.sh.
 */

// No strict_types: "wp eval-file" evaluates the file after code of its own.

use MB\RealEstate\Grid\PublicListings;
use MB\RealEstate\Search\IndexLanguage;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\PropertySearch;
use MB\RealEstate\Search\SearchCriteria;

if ( ! str_contains( DB_NAME, 'bench' ) ) {
	WP_CLI::error( 'The database name must contain "bench".' );
}

require_once __DIR__ . '/functions.php';

global $wpdb;

$runs = (int) getenv( 'MBRE_BENCH_RUNS' );

// The grid of the home page: four newest properties. The queries are the ones that PropertySearch sends.
$search   = new PropertySearch( new IndexTable(), new IndexState(), new IndexLanguage() );
$criteria = SearchCriteria::from_input( array( 'per_page' => 4 ) );
$queries  = array();
$record   = static function ( string $sql ) use ( &$queries ): string {
	$queries[] = $sql;

	return $sql;
};

add_filter( 'query', $record );
$search->search( $criteria );
remove_filter( 'query', $record );

$queries = array_values( array_filter( $queries, static fn ( string $sql ): bool => str_contains( $sql, ( new IndexTable() )->name() ) && str_starts_with( $sql, 'SELECT' ) ) );

if ( 2 !== count( $queries ) || ! str_contains( $queries[0], 'COUNT(*)' ) ) {
	WP_CLI::error( 'The search is expected to send a count and a page query.' );
}

$grid = array(
	'Search, as it is' => mbre_bench_measure( static fn () => $search->search( $criteria ), $runs ),
	'COUNT(*) only'    => mbre_bench_measure( static fn () => $wpdb->get_var( $queries[0] ), $runs ),
	'Page only'        => mbre_bench_measure( static fn () => $wpdb->get_col( $queries[1] ), $runs ),
);

// The condition belongs to the main query only, so this one is made the main query. No cache: every run asks the database.
$feed    = static function ( bool $no_found_rows ): void {
	$GLOBALS['wp_the_query'] = new WP_Query();
	$GLOBALS['wp_the_query']->query(
		array(
			'post_type'     => 'mbre_property',
			'feed'          => 'feed',
			'cache_results' => false,
			'no_found_rows' => $no_found_rows,
		)
	);
};
$sitemap = new WP_Sitemaps_Posts();
add_filter( 'wp_sitemaps_posts_query_args', static fn ( array $query ): array => array( 'cache_results' => false ) + $query );

$parts = array(
	'Feed, as it is'          => static fn () => $feed( false ),
	'Feed, no_found_rows'     => static fn () => $feed( true ),
	'Sitemap, number of pages' => static fn () => $sitemap->get_max_num_pages( 'mbre_property' ),
	'Sitemap, list of page 1' => static fn () => $sitemap->get_url_list( 1, 'mbre_property' ),
);

$listings = array();
$explain  = array();
$measure  = static function ( string $state ) use ( $parts, $runs, $wpdb, &$listings, &$explain ): void {
	foreach ( $parts as $name => $callback ) {
		$listings[ $name ][ $state ] = mbre_bench_measure( $callback, $runs );
		$sql                         = '';
		$capture                     = static function ( string $query ) use ( &$sql ): string {
			$sql = '' === $sql && str_contains( $query, 'mbre_property' ) ? $query : $sql;

			return $query;
		};

		add_filter( 'query', $capture );
		$callback();
		remove_filter( 'query', $capture );

		if ( str_contains( $sql, 'post_password' ) !== ( 'with' === $state ) ) {
			WP_CLI::error( "$name: the password condition is not where it is expected." );
		}

		$plan      = $wpdb->get_row( "EXPLAIN $sql" );
		$explain[] = array(
			'query' => "$name, $state the condition",
			'type'  => $plan->type,
			'key'   => $plan->key,
			'rows'  => (int) $plan->rows,
			'extra' => $plan->Extra,
		);
	}
};

$measure( 'with' );

foreach ( $GLOBALS['wp_filter']['posts_where']->callbacks as $priority => $callbacks ) {
	foreach ( $callbacks as $callback ) {
		if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof PublicListings ) {
			remove_filter( 'posts_where', $callback['function'], $priority );
		}
	}
}

$measure( 'without' );

$tables = $wpdb->get_results(
	"SELECT TABLE_NAME AS name, ROUND( DATA_LENGTH / 1e6, 1 ) AS data_mb, ROUND( INDEX_LENGTH / 1e6, 1 ) AS keys_mb
	FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND DATA_LENGTH + INDEX_LENGTH > 1e6 ORDER BY DATA_LENGTH DESC"
);

echo wp_json_encode(
	array(
		'database'       => $wpdb->db_server_info(),
		'buffer_pool_mb' => (int) $wpdb->get_var( 'SELECT @@innodb_buffer_pool_size / 1048576' ),
		'php'            => PHP_VERSION,
		'object_cache'   => wp_using_ext_object_cache() ? 'Redis' : 'none',
		'published'      => (int) wp_count_posts( 'mbre_property' )->publish,
		'attachments'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_type = 'attachment'" ),
		'meta_rows'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->postmeta" ),
		'tables'         => $tables,
		'grid'           => $grid,
		'listings'       => $listings,
		'listing_plans'  => $explain,
	),
	JSON_NUMERIC_CHECK
);
