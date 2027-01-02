<?php
/**
 * Tests for the plan of a search inside a polygon.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Search;

use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\MapTile;
use MB\RealEstate\Search\PropertySearch;
use MB\RealEstate\Search\SearchCriteria;
use MB\RealEstate\Search\SearchPolygon;
use MB\RealEstate\Search\SearchSort;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB -- Statements of the test itself: statistics, autocommit and EXPLAIN of the queries of the search.

/**
 * Polygon search outside a transaction, on enough rows for MariaDB to read the spatial key through a rowid filter (MDEV-26123).
 */
final class PolygonPlanTest extends WP_UnitTestCase {

	private const FIRST_ID = 920000;

	/**
	 * Points of the grid for each of the two languages.
	 */
	private const POINTS = 4000;

	/**
	 * Points in a row of the grid, and the step between two points in degrees.
	 */
	private const COLUMNS = 80;

	private const STEP = 0.006;

	/**
	 * Areas between the points of the grid: west, south, east, north.
	 */
	private const AREAS = array(
		array( 30.497, 50.397, 30.603, 50.503 ),
		array( 30.449, 50.379, 30.651, 50.521 ),
		array( 30.401, 50.349, 30.701, 50.551 ),
		array( 30.329, 50.319, 30.749, 50.581 ),
	);

	/**
	 * Box of the map: west, south, east, north.
	 */
	private const BOX = array( 29.8, 49.9, 31.3, 50.9 );

	/**
	 * Filters to combine with every area.
	 */
	private const FILTERS = array(
		array(),
		array( 'rooms' => 2 ),
		array( 'price_max' => 120000 ),
		array( 'type' => 1 ),
		array( 'district' => 3 ),
	);

	/**
	 * Whether the index was filled before the test.
	 *
	 * @var bool
	 */
	private bool $was_filled;

	/**
	 * Index completeness.
	 *
	 * @var IndexState
	 */
	private IndexState $state;

	/**
	 * Queries of the last search.
	 *
	 * @var array<int, string>
	 */
	private array $queries = array();

	/**
	 * Writes the rows, commits them and refreshes the statistics that the optimizer reads.
	 *
	 * @return void
	 */
	public function set_up(): void {
		global $wpdb;

		parent::set_up();

		$table       = new IndexTable();
		$this->state = new IndexState();

		foreach ( array_chunk( range( 0, 2 * self::POINTS - 1 ), 500 ) as $numbers ) {
			$this->assertTrue( $table->write( $table->name(), array_map( array( self::class, 'row' ), $numbers ) ) );
		}

		$this->was_filled = $this->state->is_filled();
		$this->state->mark_complete( microtime( true ) );
		self::commit_transaction();

		$wpdb->query( $wpdb->prepare( 'ANALYZE TABLE %i', $table->name() ) );

		// As on a site. In the transaction of the test suite MariaDB answers the query that it refuses on its own.
		$wpdb->query( 'SET autocommit = 1' );
	}

	/**
	 * Deletes the rows and restores the index state and the transaction of the test suite.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		global $wpdb;

		$wpdb->query( 'SET autocommit = 0' );

		$table = new IndexTable();
		$table->delete( $table->name(), range( self::FIRST_ID, self::FIRST_ID + 2 * self::POINTS - 1 ) );

		if ( ! $this->was_filled ) {
			$this->state->mark_not_filled();
		}

		self::commit_transaction();

		parent::tear_down();
	}

	/**
	 * Every area is answered outside a transaction, with every filter and sort order, and on MariaDB no query can get a rowid filter.
	 *
	 * In most runs the optimizer would give some of these queries the refused plan, and without the switch the
	 * search itself fails here. The statistics are sampled, so in some runs it would not: then the check of the
	 * statement and of its plan is what guards the switch.
	 *
	 * @return void
	 */
	public function test_areas_are_answered_without_a_rowid_filter(): void {
		global $wpdb;

		$search     = new PropertySearch( new IndexTable(), $this->state );
		$is_mariadb = str_contains( $wpdb->db_server_info(), 'MariaDB' );

		foreach ( self::AREAS as list( $west, $south, $east, $north ) ) {
			$polygon = SearchPolygon::from_vertices( array( array( $west, $south ), array( $east, $south ), array( $east, $north ), array( $west, $north ) ) );
			$this->assertNotNull( $polygon );

			foreach ( self::FILTERS as $filters ) {
				$expected = count( array_filter( range( 0, self::POINTS - 1 ), static fn ( int $number ): bool => self::is_match( self::row( $number ), $filters, $west, $south, $east, $north ) ) );

				foreach ( SearchSort::cases() as $sort ) {
					$this->queries = array();

					add_filter( 'query', array( $this, 'record_query' ) );
					$result = $search->search( SearchCriteria::from_input( $filters + array( 'sort' => $sort->value ), $polygon ), 'en' );
					remove_filter( 'query', array( $this, 'record_query' ) );

					$this->assertNotNull( $result, $wpdb->last_error );
					$this->assertSame( $expected, $result->total );
					$this->assertCount( min( $expected, SearchCriteria::PER_PAGE ), $result->ids );
					$this->assertNotEmpty( $this->recorded() );

					foreach ( $is_mariadb ? $this->recorded() : array() as $query ) {
						$this->check_plan( $query );
					}
				}
			}
		}
	}

	/**
	 * The cells of the map tiles over an area count the properties of the area, each of them once, and a tile is read through the key of the map.
	 *
	 * @return void
	 */
	public function test_cells_of_areas(): void {
		global $wpdb;

		$search     = new PropertySearch( new IndexTable(), $this->state );
		$is_mariadb = str_contains( $wpdb->db_server_info(), 'MariaDB' );
		$zoom       = 11;
		// The tiles of the zoom over the whole grid of points.
		$columns = range( self::tile_number( ( 30.3 + 180 ) / 360, $zoom ), self::tile_number( ( 30.8 + 180 ) / 360, $zoom ) );
		$rows    = range( self::tile_number( self::row_share( 50.61 ), $zoom ), self::tile_number( self::row_share( 50.29 ), $zoom ) );

		foreach ( self::AREAS as list( $west, $south, $east, $north ) ) {
			$polygon = SearchPolygon::from_vertices( array( array( $west, $south ), array( $east, $south ), array( $east, $north ), array( $west, $north ) ) );

			foreach ( self::FILTERS as $filters ) {
				$expected      = count( array_filter( range( 0, self::POINTS - 1 ), static fn ( int $number ): bool => self::is_match( self::row( $number ), $filters, $west, $south, $east, $north ) ) );
				$found         = 0;
				$this->queries = array();

				add_filter( 'query', array( $this, 'record_query' ) );

				foreach ( $columns as $column ) {
					foreach ( $rows as $row ) {
						$tile  = MapTile::from_input( $zoom, $column, $row );
						$cells = null === $tile ? null : $search->cells( SearchCriteria::from_input( $filters, $polygon ), 'en', $tile, self::BOX );

						$this->assertIsArray( $cells, $wpdb->last_error );
						$this->assertLessThanOrEqual( MapTile::GRID ** 2, count( $cells ) );

						$found += array_sum( array_column( $cells, 'count' ) );
					}
				}

				remove_filter( 'query', array( $this, 'record_query' ) );

				$this->assertSame( $expected, $found );

				foreach ( $is_mariadb ? $this->recorded() : array() as $query ) {
					$this->check_plan( $query );
				}
			}
		}

		// Without an area and a filter: a range of the key that has everything the query reads.
		$this->queries = array();
		$tile          = MapTile::from_input( 13, 4793, 2763 );

		add_filter( 'query', array( $this, 'record_query' ) );
		$cells = null === $tile ? null : $search->cells( SearchCriteria::from_input( array() ), 'en', $tile, self::BOX );
		remove_filter( 'query', array( $this, 'record_query' ) );

		$this->assertNotEmpty( $cells );
		$this->assertCount( 1, $this->recorded() );

		$plan = $wpdb->get_row( 'EXPLAIN ' . $this->recorded()[0], ARRAY_A );

		$this->assertIsArray( $plan );
		$this->assertSame( array( 'range', 'map' ), array( $plan['type'], $plan['key'] ) );
		$this->assertStringContainsString( 'Using index', (string) $plan['Extra'] );
	}

	/**
	 * Returns the column or the row of the tile with a line of the map.
	 *
	 * @param float $share Distance from the west or the north edge of the map as a share of its side.
	 * @param int   $zoom  Zoom level.
	 * @return int
	 */
	private static function tile_number( float $share, int $zoom ): int {
		return (int) floor( $share * 2 ** $zoom );
	}

	/**
	 * Returns the place of a latitude on the Web Mercator map.
	 *
	 * @param float $latitude Degrees.
	 * @return float Distance from the north edge of the map as a share of its height.
	 */
	private static function row_share( float $latitude ): float {
		return ( 1 - log( tan( deg2rad( $latitude ) ) + 1 / cos( deg2rad( $latitude ) ) ) / M_PI ) / 2;
	}

	/**
	 * Returns the queries of the last search.
	 *
	 * @return array<int, string>
	 */
	private function recorded(): array {
		return $this->queries;
	}

	/**
	 * Keeps a query of the search.
	 *
	 * @param string $query Query.
	 * @return string
	 */
	public function record_query( string $query ): string {
		$this->queries[] = $query;

		return $query;
	}

	/**
	 * Checks that a query of the search on MariaDB switches the rowid filter off and runs without one.
	 *
	 * @param string $query Query of the search.
	 * @return void
	 */
	private function check_plan( string $query ): void {
		global $wpdb;

		$switch = "SET STATEMENT optimizer_switch = 'rowid_filter=off' FOR ";

		$this->assertStringStartsWith( $switch . 'SELECT ', $query );

		$plan = $wpdb->get_row( $switch . 'EXPLAIN ' . substr( $query, strlen( $switch ) ), ARRAY_A );

		$this->assertIsArray( $plan );
		$this->assertStringNotContainsString( 'rowid filter', (string) $plan['Extra'] );
	}

	/**
	 * Returns a row of the grid.
	 *
	 * @param int $number Number of the row: the second half repeats the points of the first in Ukrainian.
	 * @return array<string, int|float|string>
	 */
	private static function row( int $number ): array {
		$point = $number % self::POINTS;

		return array(
			'post_id'      => self::FIRST_ID + $number,
			'lang'         => $number < self::POINTS ? 'en' : 'uk',
			'type_id'      => 1 + $point % 2,
			'district_id'  => 1 + $point % 12,
			'price'        => 50000 + ( $point * 7919 ) % 200000,
			'area'         => 30.0 + $point % 90,
			'rooms'        => 1 + $point % 4,
			'is_sold'      => 0,
			'published_at' => gmdate( 'Y-m-d H:i:s', 1767225600 + 3600 * $point ),
			'lat'          => round( 50.3 + self::STEP * intdiv( $point, self::COLUMNS ), 6 ),
			'lng'          => round( 30.3 + self::STEP * ( $point % self::COLUMNS ), 6 ),
		);
	}

	/**
	 * Checks a row against an area and filters.
	 *
	 * @param array<string, int|float|string> $row     Row.
	 * @param array<string, int>              $filters Filters.
	 * @param float                           $west    West border.
	 * @param float                           $south   South border.
	 * @param float                           $east    East border.
	 * @param float                           $north   North border.
	 * @return bool
	 */
	private static function is_match( array $row, array $filters, float $west, float $south, float $east, float $north ): bool {
		return $west < $row['lng'] && $row['lng'] < $east && $south < $row['lat'] && $row['lat'] < $north
			&& in_array( $filters['rooms'] ?? $row['rooms'], array( $row['rooms'] ), true )
			&& in_array( $filters['type'] ?? $row['type_id'], array( $row['type_id'] ), true )
			&& in_array( $filters['district'] ?? $row['district_id'], array( $row['district_id'] ), true )
			&& $row['price'] <= ( $filters['price_max'] ?? PHP_INT_MAX );
	}
}
