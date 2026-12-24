<?php
/**
 * Tests for the property search.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Search;

use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\PropertySearch;
use MB\RealEstate\Search\SearchCriteria;
use MB\RealEstate\Search\SearchResult;
use WP_UnitTestCase;

/**
 * Property search tests on index rows without posts.
 */
final class PropertySearchTest extends WP_UnitTestCase {

	/**
	 * Rows: what differs from a sold-free English row of 2 rooms on the 3rd floor, 50 square meters and 100 dollars.
	 */
	private const ROWS = array(
		900001 => array(
			'type_id'     => 1,
			'search_text' => "2-кімнатна квартира, вулиця сім\u{02BC}ї хохлових, 8 вулиця сім\u{02BC}ї хохлових, 8",
		),
		900002 => array(
			'district_id' => 1,
			'price'       => 200,
			'search_text' => 'вулиця садова, 12',
		),
		900003 => array(
			'agency_id'   => 1,
			'price'       => 200,
			'search_text' => 'проспект садовий, 120',
		),
		900004 => array(
			'rooms'       => 4,
			'floor'       => 9,
			'area'        => 80.5,
			'search_text' => 'протасів яр, 12/14',
		),
		900005 => array(
			'rooms'        => 6,
			'floor'        => 0,
			'area'         => 80.5,
			'published_at' => '2026-01-02 00:00:00',
			'search_text'  => 'house for sale in the park, 9а, 1205 | оболонський район, оболонь',
		),
		900006 => array(
			'price'       => 0,
			'area'        => 0.0,
			'search_text' => 'вулиця лісова, 9-а',
		),
		900007 => array( 'is_sold' => 1 ),
		900008 => array( 'lang' => 'uk' ),
	);

	/**
	 * Rows of the district and the agency 2, for the tests of the cheapest first.
	 */
	private const MORE_ROWS = array(
		900011 => array( 'price' => 0 ),
		900012 => array( 'price' => 50 ),
		900013 => array( 'price' => 0 ),
		900014 => array( 'price' => 50 ),
		900015 => array( 'price' => 10 ),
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
	 * Writes the rows. FULLTEXT finds committed rows only.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$table        = new IndexTable();
		$this->state  = new IndexState();
		$this->search = new PropertySearch( $table, $this->state );
		$this->write_rows( self::ROWS );
		$this->was_filled = $this->state->is_filled();
		$this->state->mark_complete( microtime( true ) );
		self::commit_transaction();
	}

	/**
	 * Writes rows over a sold-free English row; the extra rows belong to the district and the agency 2.
	 *
	 * @param array<int, array<string, int|float|string>> $changes Columns that differ, by post ID.
	 * @return void
	 */
	private function write_rows( array $changes ): void {
		$table = new IndexTable();
		$rows  = array();

		foreach ( $changes as $post_id => $row ) {
			$more   = isset( self::MORE_ROWS[ $post_id ] ) ? array(
				'district_id' => 2,
				'agency_id'   => 2,
			) : array();
			$rows[] = array_merge(
				array(
					'post_id'      => $post_id,
					'lang'         => 'en',
					'type_id'      => 0,
					'district_id'  => 0,
					'agency_id'    => 0,
					'price'        => 100,
					'area'         => 50.0,
					'rooms'        => 2,
					'floor'        => 3,
					'is_sold'      => 0,
					'published_at' => '2026-01-01 00:00:00',
					'search_text'  => '',
				),
				$more,
				$row
			);
		}

		$this->assertTrue( $table->write( $table->name(), $rows ) );
	}

	/**
	 * Deletes the rows and restores the index state.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$table = new IndexTable();
		$table->delete( $table->name(), array( ...array_keys( self::ROWS ), ...array_keys( self::MORE_ROWS ) ) );

		if ( ! $this->was_filled ) {
			$this->state->mark_not_filled();
		}

		self::commit_transaction();

		parent::tear_down();
	}

	/**
	 * Each filter and sort finds its rows in a stable order.
	 *
	 * @dataProvider provide_searches
	 *
	 * @param array<string, mixed> $input    Input.
	 * @param array<int, int>      $expected Last digits of the IDs.
	 * @return void
	 */
	public function test_search( array $input, array $expected ): void {
		$result = $this->run_search( $input );

		$this->assertSame( $expected, $this->digits( $result ) );
		$this->assertSame( count( $expected ), $result->total );
		$this->assertTrue( $result->is_complete );
	}

	/**
	 * Provides input and the rows found.
	 *
	 * @return array<string, array{array<string, mixed>, array<int, int>}>
	 */
	public static function provide_searches(): array {
		return array(
			'newest, ties by ID'           => array( array(), array( 5, 6, 4, 3, 2, 1 ) ),
			'cheapest, unknown last'       => array( array( 'sort' => 'price-asc' ), array( 1, 4, 5, 2, 3, 6 ) ),
			'cheapest within a limit'      => array(
				array(
					'sort'      => 'price-asc',
					'price_min' => 100,
				),
				array( 1, 4, 5, 2, 3 ),
			),
			'most expensive, unknown last' => array( array( 'sort' => 'price-desc' ), array( 3, 2, 5, 4, 1, 6 ) ),
			'largest, unknown last'        => array( array( 'sort' => 'area-desc' ), array( 5, 4, 3, 2, 1, 6 ) ),
			'type'                         => array( array( 'type' => 1 ), array( 1 ) ),
			'district'                     => array( array( 'district' => 1 ), array( 2 ) ),
			'agency'                       => array( array( 'agency' => 1 ), array( 3 ) ),
			'unknown term'                 => array( array( 'type' => PHP_INT_MAX ), array() ),
			'exact rooms'                  => array( array( 'rooms' => 2 ), array( 6, 3, 2, 1 ) ),
			'four rooms or more'           => array( array( 'rooms' => 4 ), array( 5, 4 ) ),
			'price from'                   => array( array( 'price_min' => 200 ), array( 3, 2 ) ),
			'price to, no unknown price'   => array( array( 'price_max' => 100 ), array( 5, 4, 1 ) ),
			'area from'                    => array( array( 'area_min' => 80.5 ), array( 5, 4 ) ),
			'area to, no unknown area'     => array( array( 'area_max' => 50 ), array( 3, 2, 1 ) ),
			'floor from'                   => array( array( 'floor_min' => 5 ), array( 4 ) ),
			'floor to, no unknown floor'   => array( array( 'floor_max' => 3 ), array( 6, 3, 2, 1 ) ),
			'floor range the wrong way'    => array(
				array(
					'floor_min' => 9,
					'floor_max' => 3,
				),
				array(),
			),
			'floor range'                  => array(
				array(
					'floor_min' => 3,
					'floor_max' => 9,
				),
				array( 6, 4, 3, 2, 1 ),
			),
			'limits the wrong way round'   => array(
				array(
					'price_min' => 200,
					'price_max' => 100,
				),
				array(),
			),
			'filters together'             => array(
				array(
					'district'  => 1,
					'rooms'     => 2,
					'price_max' => 200,
					'text'      => 'Садова',
				),
				array( 2 ),
			),
			'text: prefix'                 => array( array( 'text' => 'САДОВ' ), array( 3, 2 ) ),
			'text: ASCII apostrophe'       => array( array( 'text' => "сім'ї" ), array( 1 ) ),
			'text: U+2019'                 => array( array( 'text' => "Сім\u{2019}ї Хохлових" ), array( 1 ) ),
			'text: whole house number'     => array( array( 'text' => 'садов 12' ), array( 2 ) ),
			'text: only a number'          => array( array( 'text' => '12' ), array( 4, 2 ) ),
			'text: three digits'           => array( array( 'text' => '120' ), array( 3 ) ),
			'text: number with a letter'   => array( array( 'text' => '9' ), array( 5, 6 ) ),
			'text: second number'          => array( array( 'text' => '14' ), array( 4 ) ),
			'text: only a short word'      => array( array( 'text' => 'яр' ), array( 4 ) ),
			'text: short, inside a word'   => array( array( 'text' => 'ва' ), array() ),
			'text: short word and long'    => array( array( 'text' => 'Протасів Яр' ), array( 4 ) ),
			'text: stopwords'              => array( array( 'text' => 'for the park' ), array( 5 ) ),
			'text: common word checked'    => array( array( 'text' => 'вул. Садов' ), array( 2 ) ),
			'text: common word alone'      => array( array( 'text' => 'вулиця' ), array( 6, 2, 1 ) ),
			'text: 11th word dropped'      => array( array( 'text' => 'house for sale in the park 9 1205 h s missing' ), array( 5 ) ),
			'text: common words only'      => array( array( 'text' => '2-кімнатна квартира' ), array( 1 ) ),
			'text: operators are not run'  => array( array( 'text' => '-садова* +"(яр' ), array() ),
			'text: quotes and wildcards'   => array( array( 'text' => "садова%' OR 1=1 --" ), array() ),
			'text: name of a district'     => array( array( 'text' => 'Оболонський район' ), array( 5 ) ),
			'text: short name of it'       => array( array( 'text' => 'Оболонь' ), array( 5 ) ),
			'text: district and street'    => array( array( 'text' => 'park оболонь' ), array( 5 ) ),
			'text: only signs, no filter'  => array( array( 'text' => '***' ), array( 5, 6, 4, 3, 2, 1 ) ),
		);
	}

	/**
	 * Pages do not overlap, and a page after the last one is empty but knows the total.
	 *
	 * @return void
	 */
	public function test_pages(): void {
		foreach ( array(
			1 => array( 5, 6, 4, 3 ),
			2 => array( 2, 1 ),
			3 => array(),
		) as $page => $expected ) {
			$result = $this->run_search(
				array(
					'page'     => $page,
					'per_page' => 4,
				)
			);

			$this->assertSame( $expected, $this->digits( $result ) );
			$this->assertSame( array( 6, 2 ), array( $result->total, $result->total_pages ) );
		}
	}

	/**
	 * Unknown prices come after the known ones on every page, sorted by one query or read in two.
	 *
	 * @dataProvider provide_unknown_price_searches
	 *
	 * @param array<string, mixed> $input    Filters.
	 * @param array<int, int>      $expected Last digits of the IDs, cheapest first.
	 * @param bool                 $is_one   Whether one query sorts the matches.
	 * @return void
	 */
	public function test_unknown_price_last_on_every_page( array $input, array $expected, bool $is_one ): void {
		$this->write_rows( self::MORE_ROWS );

		$queries = array();
		$record  = static function ( string $query ) use ( &$queries ): string {
			$queries[] = $query;
			return $query;
		};
		add_filter( 'query', $record );

		// With an odd and an even number of known prices one of the sizes puts the last known price and
		// the first unknown one on one page, read from the start or from the end of the known ones.
		foreach ( array( 2, 3, 4 ) as $per_page ) {
			$pages   = array_chunk( $expected, $per_page );
			$pages[] = array();

			foreach ( $pages as $index => $page ) {
				$result = $this->run_search(
					$input + array(
						'sort'     => 'price-asc',
						'page'     => $index + 1,
						'per_page' => $per_page,
					)
				);

				$this->assertSame( $page, $this->digits( $result ), 'Page ' . ( $index + 1 ) . " of $per_page" );
				$this->assertSame( count( $expected ), $result->total );
			}
		}

		remove_filter( 'query', $record );
		$sorted = array_filter( $queries, static fn ( string $query ): bool => str_contains( $query, 'ORDER BY price = 0, price, post_id' ) );
		$ranges = array_filter( $queries, static fn ( string $query ): bool => str_contains( $query, 'AND price > 0' ) );

		$this->assertSame( array( $is_one, ! $is_one ), array( array() !== $sorted, array() !== $ranges ) );
	}

	/**
	 * Provides filters, the order and the form of the query.
	 *
	 * @return array<string, array{array<string, mixed>, array<int, int>, bool}>
	 */
	public static function provide_unknown_price_searches(): array {
		return array(
			'district: one query'        => array( array( 'district' => 2 ), array( 15, 12, 14, 11, 13 ), true ),
			'agency: one query'          => array( array( 'agency' => 2 ), array( 15, 12, 14, 11, 13 ), true ),
			'district and floor'         => array(
				array(
					'district'  => 2,
					'floor_min' => 1,
				),
				array( 15, 12, 14, 11, 13 ),
				true,
			),
			'floor: two ranges'          => array( array( 'floor_min' => 3 ), array( 15, 12, 14, 1, 4, 2, 3, 6, 11, 13 ), false ),
			'text: one query'            => array( array( 'text' => 'вулиця' ), array( 1, 2, 6 ), true ),
			'no filter: two ranges'      => array( array(), array( 15, 12, 14, 1, 4, 5, 2, 3, 6, 11, 13 ), false ),
			'rooms: two ranges'          => array( array( 'rooms' => 2 ), array( 15, 12, 14, 1, 2, 3, 6, 11, 13 ), false ),
			'type and rooms: two ranges' => array(
				array(
					'type'  => 1,
					'rooms' => 2,
				),
				array( 1 ),
				false,
			),
		);
	}

	/**
	 * The total does not depend on the sort order.
	 *
	 * @return void
	 */
	public function test_total_does_not_depend_on_the_sort(): void {
		$this->write_rows( self::MORE_ROWS );

		foreach ( array( 'newest', 'price-asc', 'price-desc', 'area-desc' ) as $sort ) {
			$totals = array();

			foreach ( array( array(), array( 'district' => 2 ), array( 'rooms' => 2 ) ) as $input ) {
				$result   = $this->run_search(
					$input + array(
						'sort'     => $sort,
						'per_page' => 1,
						'page'     => 4,
					)
				);
				$totals[] = $result->total;
			}

			$this->assertSame( array( 11, 5, 9 ), $totals, $sort );
		}
	}

	/**
	 * Only properties of the given language are found.
	 *
	 * @return void
	 */
	public function test_language(): void {
		$this->assertSame( array( 8 ), $this->digits( $this->run_search( array(), 'uk' ) ) );
		$this->assertCount( 6, $this->run_search( array() )->ids );
		$this->assertSame( array(), $this->run_search( array(), 'de' )->ids );
	}

	/**
	 * An agency has as many properties as its page of the catalog: of the language and not sold.
	 *
	 * @return void
	 */
	public function test_count_by_agency(): void {
		$this->write_rows(
			array(
				900021 => array( 'agency_id' => 1 ),
				900022 => array( 'agency_id' => 3 ),
				900023 => array(
					'agency_id' => 3,
					'is_sold'   => 1,
				),
				900024 => array(
					'agency_id' => 3,
					'lang'      => 'uk',
				),
			)
		);

		$counts = $this->search->count_by_agency( 'en' );
		$this->assertIsArray( $counts );
		ksort( $counts );
		$this->assertSame(
			array(
				1 => 2,
				3 => 1,
			),
			$counts
		);
		$this->assertSame( array( 3 => 1 ), $this->search->count_by_agency( 'uk' ) );
		$this->assertSame( $this->run_search( array( 'agency' => 1 ) )->total, $counts[1] );

		$this->state->mark_not_filled();
		$this->assertNull( $this->search->count_by_agency( 'en' ), 'Zeros would look like empty agencies.' );
	}

	/**
	 * An index with a failed write still answers and says so; one that is being filled does not answer.
	 *
	 * @return void
	 */
	public function test_incomplete_index(): void {
		$this->state->mark_incomplete( 'A failed write.' );
		$this->assertFalse( $this->run_search( array() )->is_complete );

		$this->state->mark_not_filled();
		$this->assertNull( $this->search->search( SearchCriteria::from_input( array() ), 'en' ) );
	}

	/**
	 * A failed query is not an empty catalog and prints nothing.
	 *
	 * @dataProvider provide_broken_queries
	 *
	 * @param string $start Start of the query that fails.
	 * @param string $part  Another part of that query.
	 * @param string $sort  Sort order.
	 * @return void
	 */
	public function test_failed_query( string $start, string $part, string $sort ): void {
		global $wpdb;

		$breaker = static fn ( string $query ): string => str_starts_with( $query, $start ) && str_contains( $query, $part ) ? str_replace( 'mbre_property_index', 'mbre_missing', $query ) : $query;
		$shown   = $wpdb->show_errors();
		$log     = ini_set( 'error_log', '/dev/null' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- The expected error is not for the console.

		add_filter( 'query', $breaker );
		ob_start();
		$result = $this->search->search( SearchCriteria::from_input( array( 'sort' => $sort ) ), 'en' );
		$output = ob_get_clean();
		remove_filter( 'query', $breaker );

		ini_set( 'error_log', (string) $log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restored.
		$is_still_shown = $wpdb->show_errors( $shown );

		$this->assertNull( $result );
		$this->assertSame( '', $output );
		$this->assertTrue( $is_still_shown );
	}

	/**
	 * Provides the parts of every query and the sort order that runs it.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function provide_broken_queries(): array {
		return array(
			'count'          => array( 'SELECT COUNT(*)', '', 'newest' ),
			'page'           => array( 'SELECT post_id', '', 'newest' ),
			'unknown prices' => array( 'SELECT COUNT(*)', 'AND price = 0', 'price-asc' ),
			'known range'    => array( 'SELECT post_id', 'AND price > 0', 'price-asc' ),
			'unknown range'  => array( 'SELECT post_id', 'AND price = 0', 'price-asc' ),
		);
	}

	/**
	 * Runs a search that must succeed.
	 *
	 * @param array<string, mixed> $input    Input.
	 * @param string               $language Language.
	 * @return SearchResult
	 */
	private function run_search( array $input, string $language = 'en' ): SearchResult {
		$result = $this->search->search( SearchCriteria::from_input( $input ), $language );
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
		return array_map( static fn ( int $post_id ): int => $post_id - 900000, $result->ids );
	}
}
