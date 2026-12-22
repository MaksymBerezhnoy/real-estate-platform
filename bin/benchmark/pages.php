<?php

/**
 * Times whole pages with an empty and with a filled object cache and counts their queries. Prints JSON.
 *
 *   wp eval-file bin/benchmark/pages.php <server of router.php> <server to time>
 *
 * Run by bin/benchmark-scaling.sh. It empties the object cache.
 */

// No strict_types: "wp eval-file" evaluates the file after code of its own.

use MB\RealEstate\Search\IndexLanguage;
use MB\RealEstate\Search\IndexTable;

if ( ! str_contains( DB_NAME, 'bench' ) || ( wp_using_ext_object_cache() && 0 === (int) constant( 'WP_REDIS_DATABASE' ) ) ) {
	WP_CLI::error( 'The database name must contain "bench", and the Redis database must not be the one of the site.' );
}

require_once __DIR__ . '/functions.php';

global $wpdb;

$counter = $args[0] ?? '';
$timed   = $args[1] ?? '';

$runs     = (int) getenv( 'MBRE_BENCH_RUNS' );
$table    = ( new IndexTable() )->name();
$language = ( new IndexLanguage() )->current();
$newest   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM $table WHERE lang = %s AND is_sold = 0 ORDER BY published_at DESC, post_id DESC LIMIT 1", $language ) );
$total    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE lang = %s AND is_sold = 0", $language ) );
$type     = get_term_by( 'slug', 'apartment', 'mbre_property_type' )->term_id;
$district = get_term_by( 'slug', 'holosiivskyi', 'mbre_location' )->term_id;

$pages = array(
	'Home'                            => '/',
	'Catalog'                         => '/properties/',
	'Catalog, 4 filters'              => "/properties/?mbre_type=$type&mbre_district=$district&mbre_rooms=2&mbre_price_max=100000",
	'Property'                        => (string) wp_parse_url( (string) get_permalink( $newest ), PHP_URL_PATH ),
	'Endpoint'                        => '/wp-json/mbre/v1/properties',
	'Endpoint, 4 filters'             => "/wp-json/mbre/v1/properties?type=$type&district=$district&rooms=2&price_max=100000",
	'Feed of the catalog'             => '/properties/feed/',
	'Sitemap of properties, page 1'   => '/wp-sitemap-posts-mbre_property-1.xml',
);

$total_header = '';
$curl         = curl_init();
curl_setopt_array(
	$curl,
	array(
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_TIMEOUT        => 120,
		CURLOPT_HEADERFUNCTION => static function ( CurlHandle $handle, string $line ) use ( &$total_header ): int {
			if ( 0 === stripos( $line, 'X-WP-Total:' ) ) {
				$total_header = trim( substr( $line, 11 ) );
			}

			return strlen( $line );
		},
	)
);

$get = static function ( string $url, array $headers = array() ) use ( $curl ): string {
	curl_setopt( $curl, CURLOPT_URL, $url );
	curl_setopt( $curl, CURLOPT_HTTPHEADER, $headers );
	$body   = curl_exec( $curl );
	$status = curl_getinfo( $curl, CURLINFO_RESPONSE_CODE );

	// A redirect or an error page would be fast.
	if ( 200 !== $status || ! is_string( $body ) ) {
		WP_CLI::error( sprintf( '%s answered %d. %s', $url, $status, curl_error( $curl ) ) );
	}

	return $body;
};

// The server may still be starting.
for ( $attempt = 0; $attempt < 50 && false === @fsockopen( '127.0.0.1', (int) wp_parse_url( $counter, PHP_URL_PORT ) ); $attempt++ ) {
	usleep( 100000 );
}

// Only in the object cache: a server that shows this name reads the cache that is emptied below.
$mark = wp_generate_uuid4();

if ( wp_using_ext_object_cache() ) {
	wp_cache_set( 'alloptions', array( 'blogname' => $mark ) + wp_load_alloptions(), 'options' );
}

foreach ( array( $counter, $timed ) as $server ) {
	if ( wp_using_ext_object_cache() && ( json_decode( $get( $server . '/wp-json/' ), true )['name'] ?? '' ) !== $mark ) {
		WP_CLI::error( "$server uses another object cache than this process: its cache would never be empty." );
	}

	$get( $server . $pages['Endpoint'] );

	if ( (int) $total_header !== $total ) {
		WP_CLI::error( sprintf( '%s has %s properties, the database %s has %d: it is another site.', $server, $total_header, DB_NAME, $total ) );
	}
}

$flush   = static function (): void {
	if ( ! wp_cache_flush() ) {
		WP_CLI::error( 'The object cache was not emptied.' );
	}
};
$results = array();

foreach ( $pages as $name => $path ) {
	foreach ( wp_using_ext_object_cache() ? array( 'cold', 'warm' ) : array( 'none' ) as $state ) {
		$before = 'cold' === $state ? $flush : null;
		$times  = mbre_bench_measure( static fn (): string => $get( $timed . $path ), $runs, $before );
		$counts = array();
		$spent  = array();

		// The first one only fills the cache.
		for ( $run = 0; $run <= 11; $run++ ) {
			if ( null !== $before ) {
				$before();
			}

			if ( ! preg_match( '/\nmbre-bench:(\d+):([\d.]+)$/', $get( $counter . $path, array( 'X-Benchmark-Queries: 1' ) ), $match ) ) {
				WP_CLI::error( "$counter$path did not report its queries." );
			}

			$counts[] = (float) $match[1];
			$spent[]  = (float) $match[2];
		}

		$results[ $name ][ $state ] = $times + array(
			'queries'    => (int) mbre_bench_percentiles( array_slice( $counts, 1 ) )['median'],
			'queries_ms' => mbre_bench_percentiles( array_slice( $spent, 1 ) )['median'],
		);
	}
}

echo wp_json_encode(
	array(
		'server' => $counter === $timed ? "PHP's own server" : 'the server at BENCH_URL',
		'pages'  => $results,
	)
);
