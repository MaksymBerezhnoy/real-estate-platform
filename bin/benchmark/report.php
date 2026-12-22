<?php

/**
 * Writes the tables of scaling.md and the chart scaling.svg from the files data/scaling-*.json.
 *
 *   php bin/benchmark/report.php [directory]
 *
 * The directory is docs/benchmarks by default. The text outside the two "results" comments is written by
 * hand and stays. The same files always give the same report.
 */

declare( strict_types=1 );

const MBRE_BENCH_CHART = 'Apartments, 2 rooms, cheapest';

$directory = rtrim( $argv[1] ?? dirname( __DIR__, 2 ) . '/docs/benchmarks', '/' );
$volumes   = array();

foreach ( glob( "$directory/data/scaling-*.json" ) ?: array() as $file ) {
	$volume                      = json_decode( (string) file_get_contents( $file ), true, 512, JSON_THROW_ON_ERROR );
	$volumes[ $volume['count'] ] = $volume;
}

$document = (string) file_get_contents( "$directory/scaling.md" );

if ( array() === $volumes || ! preg_match( '/<!-- results -->.*<!-- \/results -->/s', $document ) ) {
	fwrite( STDERR, "There are no data files in $directory/data, or scaling.md has no \"results\" comments.\n" );
	exit( 1 );
}

ksort( $volumes );
$last = $volumes[ array_key_last( $volumes ) ];

$ms    = static fn ( ?array $time ): string => null === $time ? '-' : sprintf( $time['median'] < 10 ? '%.1f (%.1f)' : '%.0f (%.0f)', $time['median'], $time['p95'] );
$table = static function ( array $head, array $rows ): string {
	$lines = array( $head, array( '---', ...array_fill( 0, count( $head ) - 1, '---:' ) ), ...$rows );

	return implode( "\n", array_map( static fn ( array $cells ): string => '| ' . implode( ' | ', $cells ) . ' |', $lines ) ) . "\n\n";
};
// The names of every volume: a file of an older version may have other ones.
$names = static fn ( string ...$path ): array => array_keys( array_merge( ...array_map( static fn ( array $volume ): array => array_reduce( $path, static fn ( array $part, string $key ): array => $part[ $key ], $volume ), array_values( $volumes ) ) ) );
// One row per name, one group of columns per volume.
$compare = static function ( string $title, array $names, array $columns, callable $cells ) use ( $volumes, $table ): string {
	$head = array( $title );

	foreach ( $volumes as $count => $volume ) {
		foreach ( $columns as $column ) {
			$head[] = trim( number_format( $count ) . ", $column", ', ' );
		}
	}

	$rows = array_map( static fn ( string $name ): array => array( $name, ...array_merge( ...array_map( static fn ( array $volume ): array => $cells( $volume, $name ), array_values( $volumes ) ) ) ), $names );

	return $table( $head, $rows );
};

$out  = "![Time of one search by the number of properties](scaling.svg)\n\n### Runs\n\n";
$out .= $table(
	array( 'Properties', 'Published', 'Photos', 'Meta rows', 'Old ones deleted, s', 'Generated, s', 'Index rebuilt, s', 'Posts and meta, MB', 'Index table, MB', 'Buffer pool, MB' ),
	array_map(
		static function ( array $volume ): array {
			$size = static fn ( string $pattern ): string => sprintf( '%.0f', array_sum( array_map( static fn ( array $row ): float => preg_match( $pattern, $row['name'] ) ? $row['data_mb'] + $row['keys_mb'] : 0.0, $volume['tables'] ) ) );

			return array( ...array_map( 'number_format', array( $volume['count'], $volume['published'], $volume['attachments'], $volume['meta_rows'], $volume['purge_seconds'], $volume['generate_seconds'] ) ), number_format( $volume['rebuild_seconds'], 1 ), $size( '/(posts|postmeta)$/' ), $size( '/property_index$/' ), (string) $volume['buffer_pool_mb'] );
		},
		array_values( $volumes )
	)
);

foreach ( $volumes as $count => $volume ) {
	$out .= sprintf( "- %s: %s, commit `%s`, %s; MariaDB or MySQL %s, PHP %s, object cache: %s, pages from %s.%s\n", number_format( $count ), $volume['date'], $volume['commit'], $volume['machine'], $volume['database'], $volume['php'], $volume['object_cache'], $volume['pages']['server'], $volume['without_photos'] ? ' Without photos: the pages are lighter than they should be.' : '' );
}

$out .= "\n### Search, ms: median (p95)\n\n";
$out .= $compare(
	'Scenario',
	$names( 'search', 'scenarios' ),
	array( 'found', '`WP_Query`', 'index' ),
	static function ( array $volume, string $name ) use ( $ms ): array {
		$row = $volume['search']['scenarios'][ $name ] ?? null;

		return null === $row ? array( '-', '-', '-' ) : array( number_format( $row['found'] ), $ms( $row['wp_query'] ), $ms( $row['index'] ) );
	}
);

$out .= "### Whole pages, ms: median (p95), number of queries and their time\n\n";

foreach ( array_keys( current( $last['pages']['pages'] ) ) as $state ) {
	$title = array(
		'cold' => 'Page, empty object cache',
		'warm' => 'Page, filled object cache',
		'none' => 'Page, no object cache',
	)[ $state ];
	$out  .= $compare(
		$title,
		$names( 'pages', 'pages' ),
		array( 'time', 'queries' ),
		static function ( array $volume, string $name ) use ( $ms, $state ): array {
			$page = $volume['pages']['pages'][ $name ][ $state ] ?? null;

			return null === $page ? array( '-', '-' ) : array( $ms( $page ), sprintf( '%d, %.1f ms', $page['queries'], $page['queries_ms'] ) );
		}
	);
}

$out .= "### The grid of the home page, ms: median (p95)\n\n";
$out .= $compare( 'Query', $names( 'grid' ), array( '' ), static fn ( array $volume, string $name ): array => array( $ms( $volume['grid'][ $name ] ?? null ) ) );
$out .= "### The password condition in the feed and in the sitemap, ms: median (p95)\n\n";
$out .= $compare( 'Query', $names( 'listings' ), array( 'without', 'with' ), static fn ( array $volume, string $name ): array => array( $ms( $volume['listings'][ $name ]['without'] ?? null ), $ms( $volume['listings'][ $name ]['with'] ?? null ) ) );

$plans = array();

foreach ( $last['search']['scenarios'] as $name => $row ) {
	foreach ( $row['plans'] as $part => $plan ) {
		$plans[] = array( 'query' => "$name, $part" ) + $plan;
	}
}

$out .= sprintf( "### Plans with %s properties\n\n", number_format( $last['count'] ) );
$out .= $table(
	array( 'Query', 'Rows', 'Type', 'Key', 'Extra' ),
	array_map( static fn ( array $plan ): array => array( $plan['query'], number_format( $plan['rows'] ), $plan['type'], $plan['key'] ?? '-', $plan['extra'] ), array( ...$plans, ...$last['listing_plans'] ) )
);

$document = preg_replace_callback( '/<!-- results -->.*<!-- \/results -->/s', static fn (): string => "<!-- results -->\n\n$out<!-- /results -->", $document );
file_put_contents( "$directory/scaling.md", (string) $document );

// The chart: 660 x 432, the plot from (70, 70) to (610, 340).
$drawn = array_filter( $volumes, static fn ( array $volume ): bool => isset( $volume['search']['scenarios'][ MBRE_BENCH_CHART ] ) );
$times = static fn ( string $side ): array => array_map( static fn ( array $volume ): float => (float) $volume['search']['scenarios'][ MBRE_BENCH_CHART ][ $side ]['median'], $drawn );
$lines = array(
	'meta'  => array( 'WP_Query, meta_query', $times( 'wp_query' ) ),
	'index' => array( 'Index table', $times( 'index' ) ),
);
$most  = max( 1.0, ...array_values( $lines['meta'][1] ), ...array_values( $lines['index'][1] ) );
$power = 10 ** floor( log10( $most / 4 ) );
$step  = $power;

foreach ( array( 1, 2, 2.5, 5, 10 ) as $factor ) {
	if ( $factor * $power * 4 >= $most ) {
		$step = $factor * $power;
		break;
	}
}

$x   = static fn ( int $count ): string => sprintf( '%.1f', 70 + 540 * $count / max( array_keys( $volumes ) ) );
$y   = static fn ( float $time ): string => sprintf( '%.1f', 340 - 270 * $time / ( 4 * $step ) );
$svg = '';

for ( $tick = 0; $tick <= 4; $tick++ ) {
	$svg .= sprintf( "<line class=\"%s\" x1=\"70\" x2=\"610\" y1=\"%3\$s\" y2=\"%3\$s\"/>\n<text x=\"60\" y=\"%3\$s\" dy=\"4\" text-anchor=\"end\">%2\$s</text>\n", 0 === $tick ? 'axis' : 'grid', number_format( $tick * $step, $step < 1 ? 1 : 0 ), $y( $tick * $step ) );
}

foreach ( array_keys( $volumes ) as $count ) {
	$svg .= sprintf( "<text x=\"%s\" y=\"376\" text-anchor=\"middle\">%s</text>\n", $x( $count ), number_format( $count ) );
}

foreach ( $lines as $class => [$label, $values] ) {
	$points = array_map( static fn ( int $count, float $time ): string => $x( $count ) . ',' . $y( $time ), array_keys( $values ), $values );
	$svg   .= sprintf( "<polyline class=\"%s\" points=\"%s\"/>\n", $class, implode( ' ', $points ) );

	foreach ( $values as $count => $time ) {
		$svg .= sprintf( "<circle class=\"%s\" cx=\"%s\" cy=\"%s\" r=\"4\"/>\n<text class=\"value\" x=\"%2\$s\" y=\"%3\$s\" dy=\"%5\$d\" text-anchor=\"middle\">%4\$s</text>\n", $class, $x( $count ), $y( $time ), number_format( $time, $time < 10 ? 1 : 0 ), 'meta' === $class ? -10 : 18 );
	}

	$key  = 'meta' === $class ? 70 : 250;
	$svg .= sprintf( "<line class=\"%s\" x1=\"%d\" x2=\"%d\" y1=\"46\" y2=\"46\"/>\n<text x=\"%d\" y=\"50\">%s</text>\n", $class, $key, $key + 20, $key + 28, $label );
}

$machines = array_unique( array_column( $volumes, 'machine' ) );
$note     = htmlspecialchars( ( 1 === count( $machines ) ? current( $machines ) : 'Several machines, see the table' ) . '; warm database', ENT_XML1 );

$title = sprintf( 'One search by the number of properties: %s', MBRE_BENCH_CHART );
file_put_contents(
	"$directory/scaling.svg",
	<<<SVG
	<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 660 432" role="img" aria-label="$title">
	<style>
	text { font: 12px system-ui, sans-serif; fill: #666666 }
	.title { font-size: 15px; font-weight: 600 }
	.note { font-size: 11px }
	.title, .value { fill: #191919 }
	.back { fill: #ffffff }
	.grid, .axis { stroke: #e4e4e4 }
	.axis { stroke: #9c9c9c }
	.meta, .index { fill: none; stroke-width: 2; stroke-linejoin: round }
	.meta { stroke: #f47230 }
	line.meta, polyline.meta { stroke-dasharray: 7 4 }
	.index { stroke: #257de0 }
	circle.meta { fill: #f47230; stroke: #ffffff }
	circle.index { fill: #257de0; stroke: #ffffff }
	@media (prefers-color-scheme: dark) {
	text { fill: #9c9c9c }
	.title, .value { fill: #efefef }
	.back { fill: #191919 }
	.grid { stroke: #333333 }
	.axis { stroke: #666666 }
	.meta { stroke: #e76624 }
	.index { stroke: #338ced }
	circle.meta { fill: #e76624; stroke: #191919 }
	circle.index { fill: #338ced; stroke: #191919 }
	}
	</style>
	<rect class="back" width="660" height="432" rx="6"/>
	<text class="title" x="20" y="26">$title</text>
	$svg<text x="340" y="398" text-anchor="middle">Properties in the database</text>
	<text class="note" x="330" y="420" text-anchor="middle">$note</text>
	<text transform="translate(18 205) rotate(-90)" text-anchor="middle">Median time, ms</text>
	</svg>

	SVG
);
