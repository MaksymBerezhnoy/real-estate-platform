<?php
/**
 * Tests for a change of the location tree during an index rebuild.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Search;

use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexRebuilder;
use MB\RealEstate\Search\IndexSchema;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexSync;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\LocationSync;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Taxonomies\Location;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The tests look at the table itself.

/**
 * Three properties in a block of a district, and a rebuild that writes them one by one.
 */
final class LocationRebuildTest extends WP_UnitTestCase {

	use BreaksQueries;
	use DetachSync;
	use ReadsLog;
	use RealTables;

	/**
	 * Index table.
	 *
	 * @var IndexTable
	 */
	private IndexTable $table;

	/**
	 * Index completeness.
	 *
	 * @var IndexState
	 */
	private IndexState $state;

	/**
	 * Rebuild service.
	 *
	 * @var IndexRebuilder
	 */
	private IndexRebuilder $rebuilder;

	/**
	 * Synchronization under test. More than two properties are left to the repair.
	 *
	 * @var LocationSync
	 */
	private LocationSync $locations;

	/**
	 * Property synchronization that writes the rows.
	 *
	 * @var IndexSync
	 */
	private IndexSync $sync;

	/**
	 * Properties in the block.
	 *
	 * @var array<int, int>
	 */
	private array $post_ids;

	/**
	 * IDs of a city with two districts, and of a block in the first of them.
	 *
	 * @var array{city: int, podil: int, obolon: int, block: int}
	 */
	private array $tree;

	/**
	 * Creates the locations with their properties and a complete index.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->use_real_tables();
		$this->detach_sync();

		$city       = $this->create_location( 0 );
		$podil      = $this->create_location( $city );
		$this->tree = array(
			'city'   => $city,
			'podil'  => $podil,
			'obolon' => $this->create_location( $city ),
			'block'  => $this->create_location( $podil ),
		);

		$this->post_ids = self::factory()->post->create_many( 3, array( 'post_type' => Property::POST_TYPE ) );

		foreach ( $this->post_ids as $post_id ) {
			wp_set_object_terms( $post_id, $this->tree['block'], Location::TAXONOMY );
		}

		$this->table     = new IndexTable();
		$this->state     = new IndexState();
		$this->rebuilder = new IndexRebuilder( $this->table, $this->state, new RowBuilder(), 1 );
		$this->sync      = new IndexSync( $this->table, $this->state, new RowBuilder() );
		$this->locations = new LocationSync( $this->table, $this->state, $this->sync, $this->rebuilder, 2 );
		$this->locations->register();
		$this->rebuilder->run();
	}

	/**
	 * Deletes what the table changes have committed.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		foreach ( $this->post_ids as $post_id ) {
			wp_delete_post( $post_id, true );
		}

		foreach ( array_reverse( $this->tree ) as $term_id ) {
			wp_delete_term( $term_id, Location::TAXONOMY );
		}

		delete_option( IndexSchema::VERSION_OPTION );
		delete_option( IndexRebuilder::REBUILT_OPTION );
		delete_option( IndexRebuilder::RUN_OPTION );
		delete_option( IndexState::SKIPPED_OPTION );
		$this->table->drop( $this->table->build_name() );
		( new IndexSchema( $this->table, $this->state ) )->ensure();
		$this->state->mark_complete( microtime( true ) );
		self::commit_transaction();

		parent::tear_down();
	}

	/**
	 * A repair has written the rows of a moved block when the block moves back: the old rows are right again, the new ones are not.
	 *
	 * @testWith ["too many"]
	 *           ["failed"]
	 *
	 * @param string $reason Why the first change was left to the repair.
	 * @return void
	 */
	public function test_block_that_moves_back_during_the_repair_is_repaired_again( string $reason ): void {
		$this->move( $this->tree['obolon'] );

		if ( 'failed' === $reason ) {
			$this->log_of( fn () => $this->with_broken_queries( 'SELECT DISTINCT i.post_id', array( $this->locations, 'flush' ) ) );
		} else {
			$this->end_request();
		}

		$this->assertFalse( $this->state->is_complete() );
		$this->assertSame( array_fill( 0, 3, $this->tree['podil'] ), $this->districts() );

		$token = $this->rebuilder->start()->token;
		$this->rebuilder->step( $token );
		$this->move( $this->tree['podil'] );
		$this->end_request();
		$this->finish( $token );

		$this->assert_repaired_later();
	}

	/**
	 * A property whose row is only in the new table would not be found in the present one.
	 *
	 * @return void
	 */
	public function test_property_without_a_row_is_repaired_again(): void {
		$token = $this->rebuilder->start()->token;
		$this->rebuilder->step( $token );
		$this->table->delete( $this->table->name(), array( $this->post_ids[0] ) );

		$this->move( $this->tree['obolon'] );
		$this->end_request();
		$this->finish( $token );

		$this->assert_repaired_later();
	}

	/**
	 * A process that has read the locations before another one moves them starts a rebuild with the new tree.
	 *
	 * @return void
	 */
	public function test_rebuild_does_not_start_with_old_locations(): void {
		global $wpdb;

		get_term( $this->tree['block'] );
		// Past the cache of this process, as a change in another one.
		$wpdb->update( $wpdb->term_taxonomy, array( 'parent' => $this->tree['obolon'] ), array( 'term_id' => $this->tree['block'] ) );
		$this->assertSame( $this->tree['podil'], get_term( $this->tree['block'] )->parent );

		$this->finish( $this->rebuilder->start()->token );

		$this->assertSame( array_fill( 0, 3, $this->tree['obolon'] ), $this->districts() );
	}

	/**
	 * The index with the wrong rows is not complete, and the next rebuild makes it right.
	 *
	 * @return void
	 */
	private function assert_repaired_later(): void {
		$district = get_term( $this->tree['block'] )->parent;

		$this->assertContains( $district === $this->tree['podil'] ? $this->tree['obolon'] : $this->tree['podil'], $this->districts() );
		$this->assertFalse( $this->state->is_complete() );

		$this->rebuilder->run();
		$this->assertSame( array_fill( 0, 3, $district ), $this->districts() );
		$this->assertTrue( $this->state->is_complete() );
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
	 * Moves the block to a district.
	 *
	 * @param int $district_id District.
	 * @return void
	 */
	private function move( int $district_id ): void {
		$this->assertIsArray( wp_update_term( $this->tree['block'], Location::TAXONOMY, array( 'parent' => $district_id ) ) );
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
	 * Runs the steps that are left.
	 *
	 * @param string $token Token of the rebuild.
	 * @return void
	 */
	private function finish( string $token ): void {
		do {
			$progress = $this->rebuilder->step( $token );
		} while ( ! $progress->is_done );
	}

	/**
	 * Returns the districts in the rows of the properties.
	 *
	 * @phpstan-impure
	 *
	 * @return array<int, int>
	 */
	private function districts(): array {
		global $wpdb;

		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT district_id FROM %i ORDER BY post_id', $this->table->name() ) ) );
	}
}
