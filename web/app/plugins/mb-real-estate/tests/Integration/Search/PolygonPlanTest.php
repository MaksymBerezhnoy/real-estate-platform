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

		// The statistics are sampled: about one sample in eight leaves MariaDB without the plan under test.
		$attempts = 0;

		do {
			$wpdb->query( $wpdb->prepare( 'ANALYZE TABLE %i', $table->name() ) );
			++$attempts;
		} while ( $attempts < 20 && 0 === $this->count_filtered_plans( $table->name() ) );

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
	 * Every area is answered, with every filter and sort order, although the plain query of some is refused by MariaDB.
	 *
	 * @return void
	 */
	public function test_areas_are_answered_without_a_rowid_filter(): void {
		global $wpdb;

		$search     = new PropertySearch( new IndexTable(), $this->state );
		$is_mariadb = str_contains( $wpdb->db_server_info(), 'MariaDB' );
		$filtered   = 0;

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

					foreach ( $this->recorded() as $query ) {
						$filtered += $is_mariadb ? $this->check_plans( $query ) : 0;
					}
				}
			}
		}

		// Otherwise the test proves nothing: the areas or the rows have to change.
		if ( $is_mariadb ) {
			$this->assertGreaterThan( 0, $filtered, 'No query would read the spatial key through a rowid filter.' );
		}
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
	 * Checks that a query of the search runs without a rowid filter.
	 *
	 * @param string $query Query of the search on MariaDB.
	 * @return int 1 when the same query without the switch would read the spatial key through a rowid filter, or 0.
	 */
	private function check_plans( string $query ): int {
		global $wpdb;

		$switch = "SET STATEMENT optimizer_switch = 'rowid_filter=off' FOR ";

		$this->assertStringStartsWith( $switch . 'SELECT ', $query );

		$plan  = $wpdb->get_row( $switch . 'EXPLAIN ' . substr( $query, strlen( $switch ) ), ARRAY_A );
		$plain = $wpdb->get_row( 'EXPLAIN ' . substr( $query, strlen( $switch ) ), ARRAY_A );

		$this->assertStringNotContainsString( 'rowid filter', (string) $plan['Extra'] );

		return (int) self::is_filtered( $plain );
	}

	/**
	 * Counts the areas whose plain count would read the spatial key through a rowid filter.
	 *
	 * @param string $table Table name.
	 * @return int
	 */
	private function count_filtered_plans( string $table ): int {
		global $wpdb;

		$count = 0;

		foreach ( self::AREAS as list( $west, $south, $east, $north ) ) {
			$wkt    = "POLYGON(($west $south,$east $south,$east $north,$west $north,$west $south))";
			$count += (int) self::is_filtered( $wpdb->get_row( $wpdb->prepare( "EXPLAIN SELECT COUNT(*) FROM %i WHERE lang = 'en' AND is_sold = 0 AND ST_Intersects( ST_GeomFromText( %s, 0 ), location )", $table, $wkt ), ARRAY_A ) );
		}

		return $count;
	}

	/**
	 * Checks whether a plan reads the spatial key through a rowid filter.
	 *
	 * @param array<string, mixed>|null $plan Row of EXPLAIN.
	 * @return bool
	 */
	private static function is_filtered( ?array $plan ): bool {
		return str_starts_with( (string) ( $plan['key'] ?? '' ), 'location|' ) && str_contains( (string) ( $plan['Extra'] ?? '' ), 'rowid filter' );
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
