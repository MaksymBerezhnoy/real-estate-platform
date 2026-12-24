<?php
/**
 * Tests for the index after a change of the location tree.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Search;

use MB\RealEstate\Meta\TermMetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexRebuilder;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexSync;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\LocationSync;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Taxonomies\Location;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The tests look at the table itself.

/**
 * Location synchronization tests. Calling end_request() stands for the end of a request.
 */
final class LocationSyncTest extends WP_UnitTestCase {

	use BreaksQueries;
	use DetachSync;

	private const LIMIT = 2;

	/**
	 * Index completeness.
	 *
	 * @var IndexState
	 */
	private IndexState $state;

	/**
	 * Property synchronization that writes the rows.
	 *
	 * @var IndexSync
	 */
	private IndexSync $sync;

	/**
	 * Synchronization under test.
	 *
	 * @var LocationSync
	 */
	private LocationSync $locations;

	/**
	 * IDs of a city with two districts, and of a block in the first of them.
	 *
	 * @var array{city: int, podil: int, obolon: int, block: int}
	 */
	private array $tree;

	/**
	 * Creates the locations and starts both synchronizations.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$city       = $this->create_location( 0 );
		$podil      = $this->create_location( $city );
		$this->tree = array(
			'city'   => $city,
			'podil'  => $podil,
			'obolon' => $this->create_location( $city ),
			'block'  => $this->create_location( $podil ),
		);

		$table           = new IndexTable();
		$this->state     = new IndexState();
		$this->sync      = new IndexSync( $table, $this->state, new RowBuilder() );
		$this->locations = new LocationSync( $table, $this->state, $this->sync, new IndexRebuilder( $table, $this->state, new RowBuilder() ), self::LIMIT );
		$this->detach_sync();
		$this->sync->register();
		$this->locations->register();
		$this->state->mark_complete( microtime( true ) );
	}

	/**
	 * A block that moves to another district takes its properties along, and only them.
	 *
	 * @return void
	 */
	public function test_moved_location_takes_its_properties_along(): void {
		$post_id   = $this->create_property( $this->tree['block'] );
		$unchanged = $this->create_property( $this->tree['podil'] );
		$this->forge_price( $unchanged );
		$this->assertSame( $this->tree['podil'], $this->district_of( $post_id ) );

		$this->move( $this->tree['block'], $this->tree['obolon'] );
		$this->end_request();

		$this->assertSame( $this->tree['obolon'], $this->district_of( $post_id ) );
		$this->assertTrue( $this->is_forged( $unchanged ) );
		$this->assertTrue( $this->state->is_complete() );
	}

	/**
	 * The locations are checked before the rows are written.
	 *
	 * @return void
	 */
	public function test_locations_come_before_the_rows(): void {
		$this->assertSame( PHP_INT_MAX - 1, has_action( 'shutdown', array( $this->locations, 'flush' ) ) );
		$this->assertSame( PHP_INT_MAX, has_action( 'shutdown', array( $this->sync, 'flush' ) ) );
	}

	/**
	 * A change of a location also concerns the properties of the locations below it.
	 *
	 * @return void
	 */
	public function test_moved_district_changes_the_locations_below(): void {
		$post_id = $this->create_property( $this->create_location( $this->tree['block'] ) );
		$this->assertSame( $this->tree['podil'], $this->district_of( $post_id ) );

		$this->move( $this->tree['podil'], $this->tree['obolon'] );
		$this->end_request();

		$this->assertSame( $this->tree['obolon'], $this->district_of( $post_id ) );
	}

	/**
	 * WordPress moves the blocks of a deleted district up to the city: they become districts.
	 *
	 * @return void
	 */
	public function test_deleted_district_makes_its_blocks_districts(): void {
		$post_id = $this->create_property( $this->tree['block'] );

		wp_delete_term( $this->tree['podil'], Location::TAXONOMY );
		$this->end_request();

		$this->assertSame( $this->tree['block'], $this->district_of( $post_id ) );
	}

	/**
	 * A change that neither moves nor renames a district writes nothing: the name of a block is not in the rows.
	 *
	 * @return void
	 */
	public function test_new_name_of_a_block_writes_nothing(): void {
		$post_id = $this->create_property( $this->tree['block'] );
		$this->forge_price( $post_id );

		wp_update_term( $this->tree['block'], Location::TAXONOMY, array( 'name' => 'Поділ' ) );
		wp_update_term( $this->tree['podil'], Location::TAXONOMY, array( 'description' => 'Район' ) );
		$this->end_request();

		$this->assertTrue( $this->is_forged( $post_id ) );
	}

	/**
	 * The text search knows a district by its present names.
	 *
	 * @return void
	 */
	public function test_new_names_of_a_district_are_written(): void {
		$post_id = $this->create_property( $this->tree['block'] );
		$other   = $this->create_property( $this->tree['obolon'] );
		$this->forge_price( $other );

		wp_update_term( $this->tree['podil'], Location::TAXONOMY, array( 'name' => 'Подільський район' ) );
		$this->end_request();
		$this->assertStringEndsWith( ' | подільський район', $this->text_of( $post_id ) );

		update_term_meta( $this->tree['podil'], TermMetaKey::OtherNames->value, 'Поділ' );
		$this->end_request();
		$this->assertStringEndsWith( ' | подільський район, поділ', $this->text_of( $post_id ) );

		delete_term_meta( $this->tree['podil'], TermMetaKey::OtherNames->value );
		$this->end_request();
		$this->assertStringEndsWith( ' | подільський район', $this->text_of( $post_id ) );
		$this->assertTrue( $this->is_forged( $other ) );
	}

	/**
	 * Every save of a property updates the counts of its terms: that is no change of the tree.
	 *
	 * @return void
	 */
	public function test_new_count_checks_nothing(): void {
		$this->end_request();
		wp_set_object_terms( self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) ), $this->tree['block'], Location::TAXONOMY );

		$this->assertSame( 0, $this->count_queries( array( $this->locations, 'flush' ) ) );
	}

	/**
	 * The second end of a request has nothing left to check.
	 *
	 * @return void
	 */
	public function test_change_is_checked_once(): void {
		$this->move( $this->tree['block'], $this->tree['obolon'] );

		$this->assertGreaterThan( 0, $this->count_queries( array( $this->locations, 'flush' ) ) );
		$this->assertSame( 0, $this->count_queries( array( $this->locations, 'flush' ) ) );
	}

	/**
	 * Too many properties for one request are left to the repair.
	 *
	 * @testWith [2, true]
	 *           [3, false]
	 *
	 * @param int  $count      Number of properties in the moved block.
	 * @param bool $is_written Whether their rows are written at once.
	 * @return void
	 */
	public function test_large_change_is_left_to_the_repair( int $count, bool $is_written ): void {
		$post_ids = array();

		for ( $i = 0; $i < $count; $i++ ) {
			$post_ids[] = $this->create_property( $this->tree['block'] );
		}

		$this->move( $this->tree['block'], $this->tree['obolon'] );
		$this->end_request();

		$expected = $is_written ? $this->tree['obolon'] : $this->tree['podil'];
		$this->assertSame( array_fill( 0, $count, $expected ), array_map( array( $this, 'district_of' ), $post_ids ) );
		$this->assertSame( $is_written, $this->state->is_complete() );
		$this->assertSame( $is_written ? null : 'A change of the locations concerns more than 2 properties.', $this->state->problem() );
	}

	/**
	 * A check that cannot read the database leaves the work to the repair and lets the request end.
	 *
	 * @testWith ["SELECT term_id FROM", "The locations or their properties cannot be read."]
	 *           ["WHERE t.term_id IN", "The locations or their properties cannot be read."]
	 *           ["SELECT DISTINCT i.post_id", "The locations or their properties cannot be read."]
	 *           ["mbre_index_rebuild", "The state of the index rebuild cannot be read."]
	 *
	 * @param string $query Part of the query that fails.
	 * @param string $cause Message of the error.
	 * @return void
	 */
	public function test_failed_check_is_left_to_the_repair( string $query, string $cause ): void {
		$this->create_property( $this->tree['block'] );
		$this->move( $this->tree['block'], $this->tree['obolon'] );
		wp_cache_delete_multiple( $this->tree, 'terms' );

		$file    = wp_tempnam();
		$old_log = (string) ini_set( 'error_log', $file ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restored below.

		try {
			$count = $this->with_broken_queries( $query, array( $this->locations, 'flush' ) );
			$log   = implode( '', (array) file( $file ) );
		} finally {
			ini_set( 'error_log', $old_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restores the setting.
			wp_delete_file( $file );
		}

		$this->assertGreaterThan( 0, $count );
		$this->assertStringContainsString( "MB Real Estate index, locations not checked: RuntimeException: $cause", $log );
		$this->assertFalse( $this->state->is_complete() );
		$this->assertSame( "The properties of the changed locations could not be checked. Cause: $cause", $this->state->problem() );
	}

	/**
	 * An import may suspend additions to the cache. The locations are read once all the same: a later read could fail unseen.
	 *
	 * @return void
	 */
	public function test_locations_are_read_once_when_cache_additions_are_suspended(): void {
		$post_id = $this->create_property( $this->tree['block'] );
		$this->move( $this->tree['block'], $this->tree['obolon'] );
		wp_cache_delete_multiple( $this->tree, 'terms' );
		wp_suspend_cache_addition( true );

		try {
			$reads        = $this->with_broken_queries( 'WHERE t.term_id', array( $this->locations, 'flush' ), 2 );
			$is_suspended = wp_suspend_cache_addition();
		} finally {
			wp_suspend_cache_addition( false );
		}

		$this->sync->flush();

		$this->assertSame( $this->tree['obolon'], $this->district_of( $post_id ) );
		$this->assertSame( 1, $reads );
		$this->assertTrue( $is_suspended );
	}

	/**
	 * The limit counts the properties of all the changed districts together.
	 *
	 * @return void
	 */
	public function test_limit_counts_all_districts_together(): void {
		$block    = $this->create_location( $this->tree['obolon'] );
		$post_ids = array(
			$this->create_property( $this->tree['block'] ),
			$this->create_property( $this->tree['block'] ),
			$this->create_property( $block ),
		);

		$this->move( $this->tree['block'], $this->tree['obolon'] );
		$this->move( $block, $this->tree['podil'] );
		$this->end_request();

		$this->assertSame( array( $this->tree['podil'], $this->tree['podil'], $this->tree['obolon'] ), array_map( array( $this, 'district_of' ), $post_ids ) );
		$this->assertFalse( $this->state->is_complete() );
	}

	/**
	 * A property with a city next to its district is written again after every change of the city, with the same district.
	 *
	 * @return void
	 */
	public function test_property_with_a_city_and_a_district_keeps_the_district(): void {
		$post_id = $this->create_property( $this->tree['podil'] );
		wp_set_object_terms( $post_id, array( $this->tree['city'], $this->tree['podil'] ), Location::TAXONOMY );
		$this->end_request();
		$this->forge_price( $post_id );

		wp_update_term( $this->tree['city'], Location::TAXONOMY, array( 'name' => 'Київ' ) );
		$this->end_request();

		$this->assertFalse( $this->is_forged( $post_id ) );
		$this->assertSame( $this->tree['podil'], $this->district_of( $post_id ) );
	}

	/**
	 * Creates a location.
	 *
	 * @param int $parent_id Parent location, 0 for a city.
	 * @return int
	 */
	private function create_location( int $parent_id ): int {
		return self::factory()->term->create(
			array(
				'taxonomy' => Location::TAXONOMY,
				'parent'   => $parent_id,
			)
		);
	}

	/**
	 * Creates a property with its row in the index.
	 *
	 * @param int $location_id Location.
	 * @return int
	 */
	private function create_property( int $location_id ): int {
		$post_id = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		wp_set_object_terms( $post_id, $location_id, Location::TAXONOMY );
		$this->end_request();

		return $post_id;
	}

	/**
	 * Gives a location another parent.
	 *
	 * @param int $term_id   Location.
	 * @param int $parent_id New parent.
	 * @return void
	 */
	private function move( int $term_id, int $parent_id ): void {
		$this->assertIsArray( wp_update_term( $term_id, Location::TAXONOMY, array( 'parent' => $parent_id ) ) );
	}

	/**
	 * Does what WordPress does at the end of a request.
	 *
	 * @return void
	 */
	private function end_request(): void {
		$this->locations->flush();
		$this->sync->flush();
	}

	/**
	 * Returns the district in the row of a property.
	 *
	 * @phpstan-impure
	 *
	 * @param int $post_id Property ID.
	 * @return int
	 */
	private function district_of( int $post_id ): int {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT district_id FROM %i WHERE post_id = %d', ( new IndexTable() )->name(), $post_id ) );
	}

	/**
	 * Returns the searchable text in the row of a property.
	 *
	 * @phpstan-impure
	 *
	 * @param int $post_id Property ID.
	 * @return string
	 */
	private function text_of( int $post_id ): string {
		global $wpdb;

		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT search_text FROM %i WHERE post_id = %d', ( new IndexTable() )->name(), $post_id ) );
	}

	/**
	 * Puts a price into the row of a property that a new row would not have.
	 *
	 * @param int $post_id Property ID.
	 * @return void
	 */
	private function forge_price( int $post_id ): void {
		global $wpdb;

		$this->assertSame( 1, $wpdb->query( $wpdb->prepare( 'UPDATE %i SET price = 777 WHERE post_id = %d', ( new IndexTable() )->name(), $post_id ) ) );
	}

	/**
	 * Checks that the row of a property was not written again.
	 *
	 * @param int $post_id Property ID.
	 * @return bool
	 */
	private function is_forged( int $post_id ): bool {
		global $wpdb;

		return '777' === $wpdb->get_var( $wpdb->prepare( 'SELECT price FROM %i WHERE post_id = %d', ( new IndexTable() )->name(), $post_id ) );
	}

	/**
	 * Counts the queries of a call.
	 *
	 * @param callable $callback Code to run.
	 * @return int
	 */
	private function count_queries( callable $callback ): int {
		global $wpdb;

		$before = $wpdb->num_queries;
		$callback();

		return $wpdb->num_queries - $before;
	}
}
