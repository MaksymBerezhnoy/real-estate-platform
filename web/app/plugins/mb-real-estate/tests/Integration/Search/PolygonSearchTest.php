<?php
/**
 * Tests for the search inside a polygon.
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
use MB\RealEstate\Search\SearchResult;
use WP_UnitTestCase;

/**
 * Polygon search tests on index rows without posts.
 */
final class PolygonSearchTest extends WP_UnitTestCase {

	/**
	 * A square in Kyiv, not closed.
	 */
	private const SQUARE = array( array( 30.5, 50.4 ), array( 30.6, 50.4 ), array( 30.6, 50.5 ), array( 30.5, 50.5 ) );

	/**
	 * The lower left half of the square.
	 */
	private const TRIANGLE = array( array( 30.5, 50.4 ), array( 30.6, 50.4 ), array( 30.5, 50.5 ) );

	/**
	 * Rows: what differs from an unsold English row of 2 rooms for 100 dollars without coordinates.
	 */
	private const ROWS = array(
		900101 => array(
			'lng'   => 30.56,
			'lat'   => 50.46,
			'price' => 300,
		),
		900102 => array(
			'lng'   => 30.52,
			'lat'   => 50.42,
			'rooms' => 3,
		),
		900103 => array(
			'lng'          => 30.53,
			'lat'          => 50.43,
			'price'        => 0,
			'published_at' => '2026-01-02 00:00:00',
		),
		// Outside.
		900104 => array(
			'lng' => 30.7,
			'lat' => 50.45,
		),
		// On the left edge.
		900105 => array(
			'lng' => 30.5,
			'lat' => 50.45,
		),
		// On a corner.
		900106 => array(
			'lng' => 30.6,
			'lat' => 50.5,
		),
		// No coordinates.
		900107 => array(),
		900108 => array(
			'lng'     => 30.55,
			'lat'     => 50.45,
			'is_sold' => 1,
		),
		900109 => array(
			'lng'  => 30.55,
			'lat'  => 50.45,
			'lang' => 'uk',
		),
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
	 * Service under test.
	 *
	 * @var PropertySearch
	 */
	private PropertySearch $search;

	/**
	 * Writes the rows and commits them, as the search tests do.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$table        = new IndexTable();
		$this->state  = new IndexState();
		$this->search = new PropertySearch( $table, $this->state );
		$rows         = array();

		foreach ( self::ROWS as $post_id => $row ) {
			$rows[] = array_merge(
				array(
					'post_id'      => $post_id,
					'lang'         => 'en',
					'price'        => 100,
					'rooms'        => 2,
					'is_sold'      => 0,
					'published_at' => '2026-01-01 00:00:00',
					'lat'          => 0.0,
					'lng'          => 0.0,
				),
				$row
			);
		}

		$this->assertTrue( $table->write( $table->name(), $rows ) );
		$this->was_filled = $this->state->is_filled();
		$this->state->mark_complete( microtime( true ) );
		self::commit_transaction();
	}

	/**
	 * Deletes the rows and restores the index state.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$table = new IndexTable();
		$table->delete( $table->name(), array_keys( self::ROWS ) );

		if ( ! $this->was_filled ) {
			$this->state->mark_not_filled();
		}

		self::commit_transaction();

		parent::tear_down();
	}

	/**
	 * Without a polygon the place does not matter.
	 *
	 * @return void
	 */
	public function test_no_polygon(): void {
		$this->assertSame( 7, $this->run_search( array(), null )->total );
	}

	/**
	 * A property inside or on the border is found; one outside, sold or without coordinates is not.
	 *
	 * @return void
	 */
	public function test_inside_and_on_the_border(): void {
		$result = $this->run_search( array(), self::SQUARE );

		$this->assertSame( array( 3, 6, 5, 2, 1 ), $this->digits( $result ) );
		$this->assertSame( 5, $result->total );
	}

	/**
	 * The shape decides, not its bounding box, and the direction of the ring does not matter.
	 *
	 * @return void
	 */
	public function test_shape(): void {
		$this->assertSame( array( 3, 5, 2 ), $this->digits( $this->run_search( array(), self::TRIANGLE ) ) );
		$this->assertSame( array( 3, 5, 2 ), $this->digits( $this->run_search( array(), array_reverse( self::TRIANGLE ) ) ) );
	}

	/**
	 * A closed ring finds the same as an open one.
	 *
	 * @return void
	 */
	public function test_closed_ring(): void {
		$this->assertSame( 5, $this->run_search( array(), array( ...self::SQUARE, self::SQUARE[0] ) )->total );
	}

	/**
	 * The polygon works together with filters, sorts, pages and the count.
	 *
	 * @return void
	 */
	public function test_with_filters_sort_and_pages(): void {
		$this->assertSame( array( 2 ), $this->digits( $this->run_search( array( 'rooms' => 3 ), self::SQUARE ) ) );
		$this->assertSame( array( 1 ), $this->digits( $this->run_search( array( 'price_min' => 200 ), self::SQUARE ) ) );
		$this->assertSame( array( 2, 5, 6, 1, 3 ), $this->digits( $this->run_search( array( 'sort' => 'price-asc' ), self::SQUARE ) ) );
		$this->assertSame( array( 1, 6, 5, 2, 3 ), $this->digits( $this->run_search( array( 'sort' => 'price-desc' ), self::SQUARE ) ) );

		$page = $this->run_search(
			array(
				'sort'     => 'price-asc',
				'per_page' => 2,
				'page'     => 3,
			),
			self::SQUARE
		);

		$this->assertSame( array( 3 ), $this->digits( $page ) );
		$this->assertSame( 5, $page->total );
		$this->assertSame( 3, $page->total_pages );
	}

	/**
	 * Each language finds its own properties in the polygon.
	 *
	 * @return void
	 */
	public function test_language(): void {
		$this->assertSame( array( 9 ), $this->digits( $this->run_search( array(), self::SQUARE, 'uk' ) ) );
		$this->assertSame( array(), $this->run_search( array(), self::SQUARE, 'de' )->ids );
	}

	/**
	 * The server can answer the condition from the spatial key.
	 *
	 * @return void
	 */
	public function test_spatial_key_serves_the_condition(): void {
		global $wpdb;

		$queries = array();
		$record  = static function ( string $query ) use ( &$queries ): string {
			$queries[] = $query;

			return $query;
		};

		add_filter( 'query', $record );
		$this->run_search( array(), self::SQUARE );
		remove_filter( 'query', $record );

		// MariaDB gets the statement with an optimizer switch in front.
		$count = current( array_filter( array_map( static fn ( string $query ): string => (string) strstr( $query, 'SELECT ' ), $queries ), static fn ( string $query ): bool => str_starts_with( $query, 'SELECT COUNT(*)' ) ) );
		$this->assertIsString( $count );
		$this->assertSame( 1, substr_count( $count, 'ST_Intersects' ) );
		$this->assertStringNotContainsString( 'Contains', $count );

		// phpcs:ignore WordPress.DB -- The query that the search has just prepared and run.
		$plan = $wpdb->get_row( 'EXPLAIN ' . str_replace( ' WHERE ', ' FORCE INDEX (location) WHERE ', $count ), ARRAY_A );

		$this->assertSame( 'location', $plan['key'] ?? null );
		$this->assertSame( 'range', $plan['type'] ?? null );
	}

	/**
	 * Runs a search that must succeed.
	 *
	 * @param array<string, mixed>                       $input    Input.
	 * @param array<int, array{0: float, 1: float}>|null $vertices Vertices of the polygon.
	 * @param string                                     $language Language.
	 * @return SearchResult
	 */
	private function run_search( array $input, ?array $vertices, string $language = 'en' ): SearchResult {
		$polygon = null === $vertices ? null : SearchPolygon::from_vertices( $vertices );
		$this->assertSame( null === $vertices, null === $polygon );

		$result = $this->search->search( SearchCriteria::from_input( $input, $polygon ), $language );
		$this->assertNotNull( $result );

		return $result;
	}

	/**
	 * Returns the last digits of the found IDs.
	 *
	 * @param SearchResult $result Result.
	 * @return array<int, int>
	 */
	private function digits( SearchResult $result ): array {
		return array_map( static fn ( int $post_id ): int => $post_id - 900100, $result->ids );
	}
}
