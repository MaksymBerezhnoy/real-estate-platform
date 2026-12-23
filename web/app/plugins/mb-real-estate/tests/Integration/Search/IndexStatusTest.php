<?php
/**
 * Tests for the index status.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Search;

use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexRebuilder;
use MB\RealEstate\Search\IndexSchema;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexStatus;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use WP_UnitTestCase;

/**
 * Status tests: what the status command does not print. IndexCommandTest covers the rest.
 */
final class IndexStatusTest extends WP_UnitTestCase {

	use BreaksQueries;
	use DetachSync;

	/**
	 * Rebuild service.
	 *
	 * @var IndexRebuilder
	 */
	private IndexRebuilder $rebuilder;

	/**
	 * Index status.
	 *
	 * @var IndexStatus
	 */
	private IndexStatus $status;

	/**
	 * Starts from a complete index without properties.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->detach_sync();

		$table = new IndexTable();
		$state = new IndexState();
		$state->mark_complete( microtime( true ) );
		delete_option( IndexRebuilder::REBUILT_OPTION );

		$this->rebuilder = new IndexRebuilder( $table, $state, new RowBuilder() );
		$this->status    = new IndexStatus( $table, $state, new IndexSchema( $table, $state ), $this->rebuilder );
	}

	/**
	 * The number of rows is compared with that of the properties.
	 *
	 * @return void
	 */
	public function test_rows_are_compared_with_the_properties(): void {
		$status = $this->status->collect();
		$this->assertSame( array( true, array() ), array( $status['is_matching'], $status['problems'] ) );

		self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		$status = $this->status->collect();
		$this->assertFalse( $status['is_matching'] );
		$this->assertSame( array( 'The index does not match the published properties without a password.' ), $status['problems'] );
	}

	/**
	 * A property left out of the last rebuild explains a missing row, but no other difference. Its row, once written, ends the problem.
	 *
	 * @return void
	 */
	public function test_property_left_out_explains_the_difference(): void {
		$post_ids = self::factory()->post->create_many( 2, array( 'post_type' => Property::POST_TYPE ) );
		$table    = new IndexTable();
		$rows     = ( new RowBuilder() )->build_many( $post_ids );
		$problem  = "Properties that could not be indexed: {$post_ids[0]}. The reasons are in the PHP error log.";
		( new IndexState() )->save_skipped( array( $post_ids[0] ) );

		$this->assertSame( array( $problem, IndexStatus::NOT_MATCHING ), $this->status->collect()['problems'] );

		$table->write( $table->name(), array( $rows[1] ) );
		$status = $this->status->collect();
		$this->assertSame( array( $problem ), $status['problems'] );
		$this->assertFalse( $status['is_matching'] );
		$this->assertTrue( $status['is_complete'] );

		$table->write( $table->name(), array( $rows[0] ) );
		$this->assertSame( array(), $this->status->collect()['problems'] );
	}

	/**
	 * Without a number there is nothing to compare: that is not a difference.
	 *
	 * @testWith ["COUNT(*) FROM wptests_posts"]
	 *           ["mbre_property_index`"]
	 *
	 * @param string $part Part of the query that fails.
	 * @return void
	 */
	public function test_failed_count_is_no_difference( string $part ): void {
		$status = array();
		$count  = $this->with_broken_queries(
			str_replace( 'wptests_', $GLOBALS['wpdb']->prefix, $part ),
			function () use ( &$status ): void {
				$status = $this->status->collect();
			}
		);

		$this->assertGreaterThan( 0, $count );
		$this->assertNull( $status['is_matching'] );
		$this->assertCount( 1, $status['problems'] );
	}

	/**
	 * A missing table does not match, whatever the number of properties is.
	 *
	 * @return void
	 */
	public function test_missing_table_does_not_match(): void {
		$missing = static fn ( string $query ): string => str_starts_with( $query, 'SHOW TABLES' ) ? "SHOW TABLES LIKE 'mbre_missing'" : $query;

		add_filter( 'query', $missing );
		$status = $this->status->collect();
		remove_filter( 'query', $missing );

		$this->assertSame( array( false, null, false ), array( $status['has_table'], $status['rows'], $status['is_matching'] ) );
	}

	/**
	 * The times are numbers too, and a rebuild tells whether it runs in the background.
	 *
	 * @return void
	 */
	public function test_times_and_the_running_rebuild(): void {
		$status = $this->status->collect();
		$this->assertSame( array( null, null, null, null ), array( $status['rebuilt_timestamp'], $status['last_rebuild'], $status['problem_timestamp'], $status['running'] ) );

		update_option( IndexRebuilder::REBUILT_OPTION, 1700000000, false );

		// Such a rebuild needs no second table: a temporary one of the test library cannot have a full-text key.
		( new IndexState() )->mark_not_filled();
		$this->rebuilder->start( false, true );
		$status = $this->status->collect();

		$this->assertSame( array( 1700000000, '2023-11-14 22:13:20 UTC' ), array( $status['rebuilt_timestamp'], $status['last_rebuild'] ) );
		$this->assertSame( array( true, false ), array( $status['running']['is_background'], $status['running']['is_abandoned'] ) );

		$this->with_broken_queries(
			"option_name = '" . IndexRebuilder::REBUILT_OPTION . "'",
			function () use ( &$status ): void {
				$status = $this->status->collect();
			}
		);
		$this->assertSame( array( null, null ), array( $status['rebuilt_timestamp'], $status['last_rebuild'] ), 'The time cannot be read.' );
	}

	/**
	 * A rebuild that nobody continues is abandoned, and the difference is not explained by it.
	 *
	 * @return void
	 */
	public function test_abandoned_rebuild(): void {
		self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		( new IndexState() )->mark_not_filled();
		$this->rebuilder->start();

		$status = $this->status->collect();
		$this->assertFalse( $status['running']['is_abandoned'] );
		$this->assertSame( IndexStatus::NOT_MATCHING . ' A rebuild is running.', end( $status['problems'] ) );

		$run            = get_option( IndexRebuilder::RUN_OPTION );
		$run['updated'] = time() - IndexRebuilder::ABANDONED_AFTER - 1;
		update_option( IndexRebuilder::RUN_OPTION, $run );

		$status = $this->status->collect();
		$this->assertTrue( $status['running']['is_abandoned'] );
		$this->assertSame( IndexStatus::NOT_MATCHING, end( $status['problems'] ) );
	}
}
