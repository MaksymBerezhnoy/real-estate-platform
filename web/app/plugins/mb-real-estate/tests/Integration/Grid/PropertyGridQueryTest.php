<?php
/**
 * Tests for the query behind the property grid.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Grid;

use MB\RealEstate\Grid\PropertyGridQuery;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexLanguage;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexSync;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\PropertySearch;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Search\SearchSort;
use RuntimeException;
use WP_Query;
use WP_UnitTestCase;

/**
 * Property grid query tests. Most of them run twice: with the search index and without it.
 */
final class PropertyGridQueryTest extends WP_UnitTestCase {

	/**
	 * Properties of the test.
	 *
	 * @var list<int>
	 */
	private array $post_ids = array();

	/**
	 * Says whether the index can answer.
	 *
	 * @return array<string, array{bool}>
	 */
	public static function provide_sources(): array {
		return array(
			'index' => array( true ),
			'posts' => array( false ),
		);
	}

	/**
	 * Every sort order compares numbers; equal values follow the ID in the direction of the order.
	 *
	 * @dataProvider provide_sources
	 *
	 * @param bool $is_indexed Whether the index can answer.
	 * @return void
	 */
	public function test_sort_orders( bool $is_indexed ): void {
		$recent = $this->create_property( '2024-03-01', 100_000, 62.4 );
		$old    = $this->create_property( '2024-01-01', 90_000, 62.5 );
		$middle = $this->create_property( '2024-02-01', 100_000, 110 );
		$large  = $this->create_property( '2023-01-01', 1_000_000, 110 );

		$this->assertSame( array( $recent, $middle, $old, $large ), $this->ids( $is_indexed, 8, SearchSort::Newest ) );
		$this->assertSame( array( $old, $recent, $middle, $large ), $this->ids( $is_indexed, 8, SearchSort::PriceAscending ) );
		$this->assertSame( array( $large, $middle, $recent, $old ), $this->ids( $is_indexed, 8, SearchSort::PriceDescending ) );
		$this->assertSame( array( $large, $middle, $old, $recent ), $this->ids( $is_indexed, 8, SearchSort::AreaDescending ) );
		$this->assertSame( array( $recent, $middle ), $this->ids( $is_indexed, 2, SearchSort::Newest ) );
	}

	/**
	 * Properties published at the same moment keep a fixed order: the later ID comes first.
	 *
	 * @dataProvider provide_sources
	 *
	 * @param bool $is_indexed Whether the index can answer.
	 * @return void
	 */
	public function test_same_date_is_ordered_by_id( bool $is_indexed ): void {
		$ids = array_map( fn (): int => $this->create_property( '2024-01-01', 90_000, 50 ), range( 1, 3 ) );

		$this->assertSame( array_reverse( $ids ), $this->ids( $is_indexed, 8, SearchSort::Newest ) );
	}

	/**
	 * A property without any meta rows is listed by date.
	 *
	 * @dataProvider provide_sources
	 *
	 * @param bool $is_indexed Whether the index can answer.
	 * @return void
	 */
	public function test_property_without_meta( bool $is_indexed ): void {
		$post_id          = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		$this->post_ids[] = $post_id;

		$this->assertSame( array(), get_post_meta( $post_id ) );
		$this->assertSame( array( $post_id ), $this->ids( $is_indexed, 8, SearchSort::Newest ) );
	}

	/**
	 * A property without a price or an area is listed by date but not by that value.
	 *
	 * @dataProvider provide_sources
	 *
	 * @param bool $is_indexed Whether the index can answer.
	 * @return void
	 */
	public function test_property_without_a_value( bool $is_indexed ): void {
		$full    = $this->create_property( '2024-01-01', 90_000, 0.01 );
		$zero    = $this->create_property( '2024-02-01', 0, 0 );
		$missing = $this->create_property( '2024-03-01', 0, 0 );
		delete_post_meta( $missing, MetaKey::Price->value );
		delete_post_meta( $missing, MetaKey::Area->value );

		$this->assertSame( array( $missing, $zero, $full ), $this->ids( $is_indexed, 8, SearchSort::Newest ) );
		$this->assertSame( array( $full ), $this->ids( $is_indexed, 8, SearchSort::PriceAscending ) );
		$this->assertSame( array( $full ), $this->ids( $is_indexed, 8, SearchSort::PriceDescending ) );
		$this->assertSame( array( $full ), $this->ids( $is_indexed, 8, SearchSort::AreaDescending ) );
	}

	/**
	 * Only published properties without a password are listed, even for an administrator.
	 *
	 * @dataProvider provide_sources
	 *
	 * @param bool $is_indexed Whether the index can answer.
	 * @return void
	 */
	public function test_only_public_properties( bool $is_indexed ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$public = $this->create_property( '2024-01-01', 90_000, 50 );
		$this->create_property( '2024-02-01', 90_000, 50, array( 'post_status' => 'draft' ) );
		$this->create_property( '2024-02-01', 90_000, 50, array( 'post_status' => 'private' ) );
		$this->create_property( '2024-02-01', 90_000, 50, array( 'post_password' => 'secret' ) );
		$this->create_property( '2024-02-01', 90_000, 50, array( 'post_type' => 'post' ) );

		$this->assertSame( array( $public ), $this->ids( $is_indexed, 8, SearchSort::Newest ) );
	}

	/**
	 * A sold property stays published but is not for sale, whatever the sort order.
	 *
	 * @dataProvider provide_sources
	 *
	 * @param bool $is_indexed Whether the index can answer.
	 * @return void
	 */
	public function test_sold_properties_are_left_out( bool $is_indexed ): void {
		$never_sold = $this->create_property( '2024-01-01', 90_000, 50 );
		$returned   = $this->create_property( '2024-02-01', 80_000, 60 );
		$sold       = $this->create_property( '2024-03-01', 70_000, 70 );
		update_post_meta( $returned, MetaKey::Sold->value, false );
		update_post_meta( $sold, MetaKey::Sold->value, true );

		foreach ( SearchSort::cases() as $sort ) {
			$expected = SearchSort::PriceDescending === $sort ? array( $never_sold, $returned ) : array( $returned, $never_sold );

			$this->assertSame( $expected, $this->ids( $is_indexed, 8, $sort ), $sort->value );
		}
	}

	/**
	 * A count out of range is not the "all posts" or the site default of WP_Query.
	 *
	 * @dataProvider provide_sources
	 *
	 * @param bool $is_indexed Whether the index can answer.
	 * @return void
	 */
	public function test_count_out_of_range( bool $is_indexed ): void {
		foreach ( range( 1, PropertyGridQuery::MAX_COUNT + 1 ) as $day ) {
			$recent = $this->create_property( sprintf( '2024-01-%02d', $day ), 90_000, 50 );
		}

		$this->assertSame( array( $recent ), $this->ids( $is_indexed, -1, SearchSort::Newest ) );
		$this->assertSame( array( $recent ), $this->ids( $is_indexed, 0, SearchSort::Newest ) );
		$this->assertCount( PropertyGridQuery::MAX_COUNT, $this->ids( $is_indexed, 100, SearchSort::Newest ) );
	}

	/**
	 * Both ways list the same properties in the same order.
	 *
	 * @return void
	 */
	public function test_both_ways_agree(): void {
		for ( $number = 0; $number < 40; $number++ ) {
			$post_id = $this->create_property(
				sprintf( '2024-01-%02d', 1 + $number * 7 % 10 ),
				$number * 3 % 8 * 50_000,
				$number * 5 % 9 * 10.5,
				array(
					'post_status'   => 0 === $number % 11 ? 'draft' : 'publish',
					'post_password' => 0 === $number % 13 ? 'secret' : '',
				)
			);

			if ( 0 === $number % 3 ) {
				update_post_meta( $post_id, MetaKey::Sold->value, 0 === $number % 2 );
			}
		}

		foreach ( SearchSort::cases() as $sort ) {
			$from_index = $this->ids( true, PropertyGridQuery::MAX_COUNT, $sort );

			$this->assertGreaterThan( 15, count( $from_index ) );
			$this->assertSame( $from_index, $this->ids( false, PropertyGridQuery::MAX_COUNT, $sort ), $sort->value );
		}
	}

	/**
	 * An index that may lack properties is not used, although it answers.
	 *
	 * @return void
	 */
	public function test_incomplete_index(): void {
		$indexed = $this->create_property( '2024-01-01', 90_000, 50 );
		$this->index();
		$lost = $this->create_property( '2024-02-01', 90_000, 50 );

		$this->assertSame( array( $indexed ), $this->query()->ids( 8, SearchSort::Newest ) );

		( new IndexState() )->mark_incomplete( 'A failed write.' );
		$this->assertSame( array( $lost, $indexed ), $this->query()->ids( 8, SearchSort::Newest ) );
	}

	/**
	 * Without the table the posts answer, and nothing is printed.
	 *
	 * @return void
	 */
	public function test_missing_table(): void {
		global $wpdb;

		$post_id = $this->create_property( '2024-01-01', 90_000, 50 );
		$this->index();

		$breaker = static fn ( string $query ): string => str_replace( 'mbre_property_index', 'mbre_missing', $query );
		$shown   = $wpdb->show_errors();
		$log     = ini_set( 'error_log', '/dev/null' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- The expected error is not for the console.

		add_filter( 'query', $breaker );
		ob_start();
		$ids    = $this->query()->ids( 8, SearchSort::Newest );
		$output = ob_get_clean();
		remove_filter( 'query', $breaker );

		ini_set( 'error_log', (string) $log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restored.
		$wpdb->show_errors( $shown );

		$this->assertSame( array( $post_id ), $ids );
		$this->assertSame( '', $output );
	}

	/**
	 * The next request after a save shows the change, with the index written at the end of the first one.
	 *
	 * @return void
	 */
	public function test_change_is_shown_after_the_request(): void {
		$sync = new IndexSync( new IndexTable(), new IndexState(), new RowBuilder() );
		$sync->register();

		$first  = $this->create_property( '2024-01-01', 90_000, 50 );
		$second = $this->create_property( '2024-02-01', 80_000, 50 );
		$sync->flush();
		( new IndexState() )->mark_complete( microtime( true ) );
		$this->assertSame( array( $second, $first ), $this->query()->ids( 8, SearchSort::Newest ) );

		update_post_meta( $second, MetaKey::Sold->value, true );
		$sync->flush();
		$this->assertSame( array( $first ), $this->query()->ids( 8, SearchSort::Newest ) );
	}

	/**
	 * The condition for unsold properties belongs to one query and goes away, also after an error.
	 *
	 * @return void
	 */
	public function test_condition_stays_in_its_query(): void {
		( new IndexState() )->mark_not_filled();
		$requests = array();
		$filters  = $GLOBALS['wp_filter']['posts_where']->callbacks ?? array();

		// Another query runs while the one of the grid does.
		$other = static function ( string $selection ) use ( &$requests, &$other ): void {
			remove_action( 'posts_selection', $other );
			$requests = array( $selection, ( new WP_Query( array( 'post_type' => Property::POST_TYPE ) ) )->request );

			throw new RuntimeException( 'Stop.' );
		};
		add_action( 'posts_selection', $other );

		try {
			$this->query()->ids( 8, SearchSort::Newest );
			$this->fail( 'The query must be stopped.' );
		} catch ( RuntimeException $exception ) {
			$this->assertSame( 'Stop.', $exception->getMessage() );
		}

		$this->assertStringContainsString( 'mbre_sold', $requests[0] );
		$this->assertStringNotContainsString( 'mbre_sold', $requests[1] );
		$this->assertSame( $filters, $GLOBALS['wp_filter']['posts_where']->callbacks ?? array() );
	}

	/**
	 * Returns the IDs of a grid and checks where they come from.
	 *
	 * @param bool       $is_indexed Whether the index can answer.
	 * @param int        $count      Number of properties.
	 * @param SearchSort $sort       Sort order.
	 * @return list<int>
	 */
	private function ids( bool $is_indexed, int $count, SearchSort $sort ): array {
		if ( $is_indexed ) {
			$this->index();
		} else {
			( new IndexState() )->mark_not_filled();
		}

		$before = did_action( 'pre_get_posts' );
		$ids    = $this->query()->ids( $count, $sort );

		$this->assertSame( $is_indexed ? 0 : 1, did_action( 'pre_get_posts' ) - $before, 'Number of WP_Query runs.' );

		return $ids;
	}

	/**
	 * Returns the service under test.
	 *
	 * @return PropertyGridQuery
	 */
	private function query(): PropertyGridQuery {
		return new PropertyGridQuery( new PropertySearch( new IndexTable(), new IndexState(), new IndexLanguage() ) );
	}

	/**
	 * Writes the properties of the test to the search index.
	 *
	 * @return void
	 */
	private function index(): void {
		$table = new IndexTable();

		$this->assertTrue( $table->write( $table->name(), ( new RowBuilder() )->build_many( $this->post_ids ) ) );
		( new IndexState() )->mark_complete( microtime( true ) );
	}

	/**
	 * Creates a property.
	 *
	 * @param string                $date  Publication date.
	 * @param int                   $price Price.
	 * @param float                 $area  Area.
	 * @param array<string, string> $args  Post fields.
	 * @return int
	 */
	private function create_property( string $date, int $price, float $area, array $args = array() ): int {
		$post_id = self::factory()->post->create(
			$args + array(
				'post_type'  => Property::POST_TYPE,
				'post_date'  => $date . ' 12:00:00',
				'meta_input' => array(
					MetaKey::Price->value => $price,
					MetaKey::Area->value  => $area,
				),
			)
		);

		$this->post_ids[] = $post_id;

		return $post_id;
	}
}
