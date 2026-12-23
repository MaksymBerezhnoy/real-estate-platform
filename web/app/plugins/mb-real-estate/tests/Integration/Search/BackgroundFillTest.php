<?php
/**
 * Tests for the filling of a new index.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Search;

use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\Meta\PropertyMeta;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\BackgroundFill;
use MB\RealEstate\Search\IndexRebuilder;
use MB\RealEstate\Search\IndexSchema;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexSync;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\PropertySearch;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Search\SearchCriteria;
use MB\RealEstate\Search\SearchResult;
use MB\RealEstate\Tests\Integration\Cli\FakeCli;
use RuntimeException;
use TypeError;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Filling tests: three published properties, batches of one, the table has just been created again.
 */
final class BackgroundFillTest extends WP_UnitTestCase {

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
	 * Published properties.
	 *
	 * @var array<int, int>
	 */
	private array $post_ids;

	/**
	 * PHP error log setting before the test.
	 *
	 * @var string
	 */
	private string $error_log;

	/**
	 * Creates the properties and the table.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->use_real_tables();
		$this->detach_sync();

		$this->error_log = (string) ini_set( 'error_log', '/dev/null' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Keeps the messages out of the test output.
		$this->table     = new IndexTable();
		$this->state     = new IndexState();
		$this->rebuilder = new IndexRebuilder( $this->table, $this->state, new RowBuilder(), 1 );
		$this->post_ids  = self::factory()->post->create_many( 3, array( 'post_type' => Property::POST_TYPE ) );

		$this->recreate_table();
	}

	/**
	 * Deletes what the table changes have committed and leaves an empty index.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		ini_set( 'error_log', $this->error_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restores the setting.

		foreach ( $this->post_ids as $post_id ) {
			wp_delete_post( $post_id, true );
		}

		$this->recreate_table();
		$this->state->mark_complete( microtime( true ) );
		delete_option( IndexRebuilder::REBUILT_OPTION );
		delete_option( IndexRebuilder::RUN_OPTION );
		delete_option( IndexState::SKIPPED_OPTION );
		wp_unschedule_hook( BackgroundFill::HOOK );
		self::commit_transaction();

		parent::tear_down();
	}

	/**
	 * A web request plans the filling; each cron run stops at its time limit and the next continues.
	 *
	 * @return void
	 */
	public function test_cron_fills_the_table_in_several_runs(): void {
		$this->assertSame( array( 1 ), $this->planned_attempts() );

		// With no time left a run processes a single batch.
		foreach ( array( 1, 2, 3 ) as $rows ) {
			$this->assertFalse( $this->state->is_complete() );
			$this->fill()->run( 1 );
			$this->assertSame( $rows, $this->table->count() );
			$this->assertSame( array( 1 ), $this->planned_attempts() );
		}

		$this->fill()->run( 1 );

		$this->assertTrue( $this->state->is_complete() );
		$this->assertSame( array(), $this->planned_attempts() );
	}

	/**
	 * WP-CLI fills the table before the process ends.
	 *
	 * @return void
	 */
	public function test_cli_fills_the_table_at_the_end_of_the_process(): void {
		$fill = new BackgroundFill( $this->rebuilder, $this->state, true );
		$fill->start();

		$this->assertSame( PHP_INT_MAX, has_action( 'shutdown', array( $fill, 'fill_now' ) ) );

		$fill->fill_now();

		$this->assertSame( 3, $this->table->count() );
		$this->assertTrue( $this->state->is_complete() );
		$this->assertSame( array(), $this->planned_attempts() );

		$fill->fill_now();
		$this->assertSame( 1, did_action( 'mbre_index_rebuilt' ), 'A complete index is not filled again.' );
	}

	/**
	 * Only a completed rebuild fills the index: as many rows as properties do not prove that they are right.
	 *
	 * @return void
	 */
	public function test_cli_rebuilds_a_table_with_the_right_number_of_rows(): void {
		$rows             = ( new RowBuilder() )->build_many( $this->post_ids );
		$rows[0]['price'] = 1;
		$this->table->write( $this->table->name(), $rows );

		( new BackgroundFill( $this->rebuilder, $this->state, true ) )->fill_now();

		$this->assertTrue( $this->state->is_complete() );
		$this->assertSame( 1, did_action( 'mbre_index_rebuilt' ) );
		$this->assertSame( 0, $this->search( array( 'price_min' => 1 ) )?->total );
		$this->assertSame( array(), $this->planned_attempts() );
	}

	/**
	 * A failed filling in WP-CLI is visible in the terminal and leaves the cron runs planned.
	 *
	 * @return void
	 */
	public function test_cli_shows_a_failed_filling(): void {
		require_once dirname( __DIR__, 2 ) . '/fixtures/wp-cli.php';

		$breaker = static fn ( string $query ): string => str_starts_with( $query, 'INSERT INTO `' . ( new IndexTable() )->name() ) ? '' : $query;
		FakeCli::take();

		add_filter( 'query', $breaker );
		( new BackgroundFill( $this->rebuilder, $this->state, true ) )->fill_now();
		remove_filter( 'query', $breaker );

		$this->assertStringStartsWith( 'Warning: The property index is not filled', FakeCli::take()[0] );
		$this->assertSame( array( 1 ), $this->planned_attempts() );
	}

	/**
	 * A manual rebuild replaces a started background run and cancels the planned ones.
	 *
	 * @return void
	 */
	public function test_manual_rebuild_replaces_the_background_one(): void {
		$this->fill()->run( 1 );
		$this->rebuilder->run();

		$this->assertSame( array(), $this->planned_attempts() );

		$this->fill()->run( 1 );
		$this->assertSame( 1, did_action( 'mbre_index_rebuilt' ) );
	}

	/**
	 * Cron leaves a running manual rebuild alone and looks again later.
	 *
	 * @return void
	 */
	public function test_cron_waits_for_a_manual_rebuild(): void {
		$token = $this->rebuilder->start()->token;

		$this->fill()->run( 3 );

		$this->assertSame( array( 3 ), $this->planned_attempts() );
		$this->assertSame( $token, $this->rebuilder->progress()->token );
	}

	/**
	 * Runs without progress in a row are limited, and the status tells that the filling gave up.
	 *
	 * @return void
	 */
	public function test_failing_runs_stop(): void {
		$this->assertSame( BackgroundFill::MAX_ATTEMPTS, $this->fail_until_no_run_is_planned() );
		$this->assertStringStartsWith( 'The background filling gave up', (string) $this->state->problem() );
	}

	/**
	 * After the filling gave up, the rows that are there are not shown as the whole catalog.
	 *
	 * @return void
	 */
	public function test_search_refuses_after_the_filling_gave_up(): void {
		$this->fill()->run( 1 );
		$this->fail_until_no_run_is_planned();

		$this->assertSame( 1, $this->table->count() );
		$this->assertNull( $this->search() );
		$this->assertSame( 503, rest_do_request( new WP_REST_Request( 'GET', '/mbre/v1/properties' ) )->get_status() );

		$this->rebuilder->run();

		$this->assertSame( 3, $this->search()?->total );
		$this->assertSame( 200, rest_do_request( new WP_REST_Request( 'GET', '/mbre/v1/properties' ) )->get_status() );
	}

	/**
	 * A save that cannot write its row does not open a table that is still being filled. Once it is
	 * filled, the search answers and reports the lost row.
	 *
	 * @return void
	 */
	public function test_search_refuses_after_a_failed_write_during_the_filling(): void {
		$this->fill()->run( 1 );

		$breaker = static fn ( string $query ): string => str_starts_with( $query, 'REPLACE' ) ? '' : $query;
		$sync    = new IndexSync( $this->table, $this->state, new RowBuilder() );

		add_filter( 'query', $breaker );
		$sync->mark( $this->post_ids[0] );
		$sync->flush();
		remove_filter( 'query', $breaker );

		$this->assertNotSame( IndexState::NOT_FILLED, $this->state->problem() );
		$this->assertSame( 503, rest_do_request( new WP_REST_Request( 'GET', '/mbre/v1/properties' ) )->get_status() );

		foreach ( array( 2, 3, 3 ) as $rows ) {
			$this->assertNull( $this->search() );
			$this->fill()->run( 1 );
			$this->assertSame( $rows, $this->table->count() );
		}

		$this->assertSame( 3, $this->search()?->total );
		$this->assertFalse( $this->search()->is_complete );
	}

	/**
	 * When the end of the filling cannot be stored, the next runs stay planned and repair it.
	 *
	 * @return void
	 */
	public function test_unsaved_end_is_repaired(): void {
		$breaker = $this->break_option( 'mbre_index_filled' );

		foreach ( array( 1, 2, 3, 3 ) as $rows ) {
			$this->fill()->run( 1 );
			$this->assertSame( $rows, $this->table->count() );
		}

		remove_filter( 'query', $breaker );

		$this->assertNull( $this->search() );
		$this->assertFalse( $this->state->is_complete() );
		$this->assertSame( 0, did_action( 'mbre_index_rebuilt' ) );
		$this->assertCount( 1, $this->planned_attempts() );

		$this->run_planned();

		$this->assertSame( 3, $this->search()?->total );
		$this->assertTrue( $this->state->is_complete() );
	}

	/**
	 * When the end cannot be stored, a manual rebuild fails instead of reporting success.
	 *
	 * @return void
	 */
	public function test_rebuild_reports_an_unsaved_end(): void {
		$breaker = $this->break_option( 'mbre_index_filled' );

		try {
			$this->rebuilder->run();
			$this->fail( 'The rebuild has reported success.' );
		} catch ( RuntimeException $exception ) {
			$this->assertSame( 'The index is rebuilt, but its state cannot be saved.', $exception->getMessage() );
		} finally {
			remove_filter( 'query', $breaker );
		}

		$this->assertFalse( get_option( IndexRebuilder::REBUILT_OPTION ) );
	}

	/**
	 * WP-CLI does not accept the rows of the synchronization when that cannot be stored.
	 *
	 * @return void
	 */
	public function test_cli_keeps_the_runs_when_the_state_is_not_saved(): void {
		require_once dirname( __DIR__, 2 ) . '/fixtures/wp-cli.php';

		$this->table->write( $this->table->name(), ( new RowBuilder() )->build_many( $this->post_ids ) );
		FakeCli::take();

		$breaker = $this->break_option( 'mbre_index_filled' );
		( new BackgroundFill( $this->rebuilder, $this->state, true ) )->fill_now();
		remove_filter( 'query', $breaker );

		$this->assertStringStartsWith( 'Warning: The property index is not filled', FakeCli::take()[0] ?? '' );
		$this->assertSame( array( 1 ), $this->planned_attempts() );
	}

	/**
	 * A new table is filled although its problem could not be stored, also after a new activation.
	 *
	 * @return void
	 */
	public function test_unsaved_problem_of_a_new_table_is_repaired(): void {
		$this->state->mark_complete( microtime( true ) );

		$breaker = $this->break_option( 'mbre_index_incomplete' );
		$this->recreate_table();
		remove_filter( 'query', $breaker );

		$this->assertNull( $this->search() );

		wp_unschedule_hook( BackgroundFill::HOOK );
		\MB\RealEstate\activate();
		$this->assertSame( array( 1 ), $this->planned_attempts() );

		$this->run_planned();

		$this->assertSame( 3, $this->search()?->total );
	}

	/**
	 * After the filling gave up it is tried again an hour later, so a repaired database is enough.
	 *
	 * @return void
	 */
	public function test_filling_continues_after_it_gave_up(): void {
		$this->fail_until_no_run_is_planned();

		$planned = wp_next_scheduled( BackgroundFill::HOOK, array( 1 ) );
		$this->assertEqualsWithDelta( time() + HOUR_IN_SECONDS, $planned, 10 );

		$this->run_planned( DAY_IN_SECONDS );

		$this->assertSame( 3, $this->search()?->total );
		$this->assertTrue( $this->state->is_complete() );
	}

	/**
	 * The filling that starts again has all its attempts: one failed batch does not throw the others away.
	 *
	 * @return void
	 */
	public function test_filling_after_it_gave_up_survives_a_failed_batch(): void {
		$this->fail_until_no_run_is_planned();

		$this->fill()->run( $this->planned_attempts()[0] );
		$this->with_broken_queries( 'INSERT INTO `' . $this->table->name(), fn () => $this->fill()->run( $this->planned_attempts()[0] ) );
		$this->assertSame( 1, $this->rebuilder->progress()?->processed );

		$this->run_planned();

		$this->assertSame( 3, $this->search()?->total );
		$this->assertTrue( $this->state->is_complete() );
	}

	/**
	 * A row that could not be written while the database was failing is right after the filling.
	 *
	 * @return void
	 */
	public function test_filling_after_it_gave_up_repairs_a_lost_write(): void {
		( new PropertyMeta() )->register_meta();
		$this->fill()->run( 1 );

		// The filling has passed this property. Its new row is lost.
		update_post_meta( $this->post_ids[0], MetaKey::Price->value, 77 );
		$this->state->mark_incomplete( 'A failed write.' );

		$this->fail_until_no_run_is_planned();
		$this->run_planned( DAY_IN_SECONDS );

		$this->assertTrue( $this->state->is_complete() );
		$this->assertSame( array( $this->post_ids[0] ), $this->search( array( 'price_min' => 77 ) )?->ids );
	}

	/**
	 * An index that nobody is going to fill gets a planned run from the regular check of the table.
	 *
	 * @dataProvider provide_lost_runs
	 *
	 * @param callable(self): void $lose Leaves an index that is not filled without a planned run.
	 * @return void
	 */
	public function test_lost_run_is_planned_again( callable $lose ): void {
		// The table was lost after this rebuild: it does not delay the filling.
		update_option( IndexRebuilder::REBUILT_OPTION, time() );
		$lose( $this );
		$this->assertSame( array(), $this->planned_attempts() );
		$this->assertNull( $this->search() );

		// Most requests do not look for it.
		$this->check_table( 0 );
		$this->assertSame( array(), $this->planned_attempts() );

		$this->check_table( HOUR_IN_SECONDS );
		$this->assertSame( array( 1 ), $this->planned_attempts() );

		$this->run_planned();
		$this->assertSame( 3, $this->search()?->total );
		$this->assertTrue( $this->state->is_complete() );
	}

	/**
	 * Provides the ways to lose the planned run.
	 *
	 * @return array<string, array{callable(self): void}>
	 */
	public static function provide_lost_runs(): array {
		return array(
			'lost event'                        => array(
				static function (): void {
					wp_unschedule_hook( BackgroundFill::HOOK );
				},
			),
			'killed after creating the table'   => array(
				static function ( self $test ): void {
					wp_unschedule_hook( BackgroundFill::HOOK );
					remove_all_actions( 'mbre_index_recreated' );
					$test->recreate_table();
				},
			),
			// The version without the flag removes the problem and the runs, and leaves the flag at 0.
			'filled by a process with old code' => array(
				static function ( self $test ): void {
					$test->table->write( $test->table->name(), ( new RowBuilder() )->build_many( $test->post_ids ) );
					delete_option( 'mbre_index_incomplete' );
					wp_unschedule_hook( BackgroundFill::HOOK );
				},
			),
		);
	}

	/**
	 * The regular check leaves a planned run and a manual rebuild alone, but not an abandoned one.
	 *
	 * @return void
	 */
	public function test_check_does_not_disturb_the_filling(): void {
		wp_unschedule_hook( BackgroundFill::HOOK );
		wp_schedule_single_event( time() + HOUR_IN_SECONDS, BackgroundFill::HOOK, array( 3 ) );
		$this->check_table( HOUR_IN_SECONDS );
		$this->assertSame( array( 3 ), $this->planned_attempts() );

		wp_unschedule_hook( BackgroundFill::HOOK );
		$this->rebuilder->start();
		$this->check_table( HOUR_IN_SECONDS );
		$this->assertSame( array(), $this->planned_attempts() );

		$run            = get_option( IndexRebuilder::RUN_OPTION );
		$run['updated'] = time() - HOUR_IN_SECONDS;
		update_option( IndexRebuilder::RUN_OPTION, $run );
		$this->check_table( HOUR_IN_SECONDS );
		$this->assertSame( array( 1 ), $this->planned_attempts() );
	}

	/**
	 * A row that could not be written is repaired without anybody's help, and the search answers meanwhile.
	 *
	 * @return void
	 */
	public function test_failed_write_is_repaired(): void {
		$this->fill_and_forget( 2 * HOUR_IN_SECONDS );
		$this->lose_price( $this->post_ids[0], 77 );

		$this->assertSame( array(), $this->planned_attempts() );
		$this->check_table( HOUR_IN_SECONDS );

		// An hour has passed since the last rebuild, not since the failure: the repair starts at once.
		$this->assertSame( array( 1 ), $this->planned_attempts( 0 ) );

		foreach ( array( 1, 2, 3 ) as $batch ) {
			$this->fill()->run( 1 );
			$this->assertSame( $batch, $this->rebuilder->progress()?->processed );
			$this->assertSame( 3, $this->search()?->total );
		}

		$this->fill()->run( 1 );

		$this->assertTrue( $this->state->is_complete() );
		$this->assertSame( array( $this->post_ids[0] ), $this->search( array( 'price_min' => 77 ) )?->ids );
	}

	/**
	 * A write that fails while the repair runs is not forgotten at its end: another repair follows an hour later.
	 *
	 * @return void
	 */
	public function test_failure_during_the_repair_needs_another_one(): void {
		$this->fill_and_forget( 2 * HOUR_IN_SECONDS );
		$this->lose_price( $this->post_ids[0], 77 );
		$this->check_table( HOUR_IN_SECONDS );

		// The repair has passed this property when its next row is lost.
		$this->fill()->run( 1 );
		$this->lose_price( $this->post_ids[0], 88 );
		$this->run_planned();

		$this->assertNull( $this->rebuilder->progress() );
		$this->assertFalse( $this->state->is_complete() );
		$this->assertSame( 3, $this->search()?->total );

		$this->check_table( HOUR_IN_SECONDS );
		$this->assertSame( array(), $this->planned_attempts() );

		update_option( IndexRebuilder::REBUILT_OPTION, time() - HOUR_IN_SECONDS );
		$this->check_table( HOUR_IN_SECONDS );
		$this->run_planned();

		$this->assertTrue( $this->state->is_complete() );
		$this->assertSame( array( $this->post_ids[0] ), $this->search( array( 'price_min' => 88 ) )?->ids );
	}

	/**
	 * A property that is not public any more leaves the search at the next check, without waiting for a repair.
	 *
	 * @dataProvider provide_hidden_properties
	 *
	 * @param callable(int): mixed $hide Hides the property with the given ID.
	 * @return void
	 */
	public function test_hidden_property_does_not_wait_for_the_repair( callable $hide ): void {
		$this->fill_and_forget( MINUTE_IN_SECONDS );

		$hide( $this->post_ids[0] );
		$this->sync_with_broken( 'DELETE', $this->post_ids[0] );
		$this->assertSame( 3, $this->search()?->total );

		$this->check_table( HOUR_IN_SECONDS );

		$this->assertEqualsCanonicalizing( array_slice( $this->post_ids, 1 ), $this->search()?->ids );
		$this->assertSame( array(), $this->planned_attempts() );
		$this->assertFalse( $this->state->is_complete(), 'Other rows may be outdated.' );
	}

	/**
	 * Provides the ways to hide a property.
	 *
	 * @return array<string, array{callable(int): mixed}>
	 */
	public static function provide_hidden_properties(): array {
		return array(
			'password' => array( array( self::class, 'protect' ) ),
			'draft'    => array(
				static fn ( int $post_id ) => wp_update_post(
					array(
						'ID'          => $post_id,
						'post_status' => 'draft',
					)
				),
			),
			'trash'    => array( static fn ( int $post_id ) => wp_trash_post( $post_id ) ),
			'deletion' => array( static fn ( int $post_id ) => wp_delete_post( $post_id, true ) ),
		);
	}

	/**
	 * A check that cannot look for the hidden rows or delete them leaves that to the next one.
	 *
	 * @dataProvider provide_cleanup_queries
	 *
	 * @param string $part Part of the query that fails.
	 * @return void
	 */
	public function test_failed_cleanup_is_repeated_at_the_next_check( string $part ): void {
		$this->fill_and_forget( MINUTE_IN_SECONDS );
		self::protect( $this->post_ids[0] );
		$this->sync_with_broken( 'DELETE', $this->post_ids[0] );

		$this->assertSame( 1, $this->with_broken_queries( $part, fn () => $this->check_table( HOUR_IN_SECONDS ) ) );
		$this->assertSame( 3, $this->search()?->total );
		$this->assertFalse( $this->state->is_complete() );

		$this->check_table( HOUR_IN_SECONDS );
		$this->assertSame( 2, $this->search()?->total );
	}

	/**
	 * Provides the queries of the cleanup.
	 *
	 * @return array<string, array{string}>
	 */
	public static function provide_cleanup_queries(): array {
		return array(
			'search'   => array( 'SELECT i.post_id' ),
			'deletion' => array( 'DELETE i FROM' ),
		);
	}

	/**
	 * A property hidden after the rebuild has passed it does not come back to the search with the new rows.
	 *
	 * @testWith [true]
	 *           [false]
	 *
	 * @param bool $is_filled Whether this is a repair, not the first filling.
	 * @return void
	 */
	public function test_hidden_property_does_not_return_with_the_rebuild( bool $is_filled ): void {
		if ( $is_filled ) {
			$this->fill_and_forget( 2 * HOUR_IN_SECONDS );
			$this->lose_price( $this->post_ids[1], 77 );
			$this->check_table( HOUR_IN_SECONDS );
		}

		$this->fill()->run( 1 );
		self::protect( $this->post_ids[0] );
		$this->sync_with_broken( 'DELETE', $this->post_ids[0] );
		$this->run_planned();

		$this->assertNull( $this->rebuilder->progress() );
		$this->assertEqualsCanonicalizing( array_slice( $this->post_ids, 1 ), $this->search()?->ids );
	}

	/**
	 * A repair that keeps failing is limited, tells that it gave up, and the search answers from the old rows.
	 *
	 * @return void
	 */
	public function test_failing_repair_gives_up(): void {
		$this->fill_and_forget( 2 * HOUR_IN_SECONDS );
		$this->lose_price( $this->post_ids[0], 77 );
		$this->check_table( HOUR_IN_SECONDS );

		$this->assertSame( BackgroundFill::MAX_ATTEMPTS, $this->fail_until_no_run_is_planned() );
		$this->assertStringStartsWith( IndexState::GAVE_UP, (string) $this->state->problem() );
		$this->assertSame( 3, $this->search()?->total );

		$this->check_table( HOUR_IN_SECONDS );
		$this->assertSame( array(), $this->planned_attempts( 5 * MINUTE_IN_SECONDS ) );
		$this->assertSame( array( 1 ), $this->planned_attempts() );
	}

	/**
	 * A rebuild whose end cannot be stored starts from the beginning: that is limited too.
	 *
	 * @return void
	 */
	public function test_failing_end_is_limited(): void {
		$breaker = $this->break_option( IndexState::FILLED_OPTION );

		// With enough time one run gets from the first batch to the end.
		( new BackgroundFill( $this->rebuilder, $this->state, false ) )->run( 1 );
		$this->assertSame( array( 2 ), $this->planned_attempts() );

		wp_unschedule_hook( BackgroundFill::HOOK );
		wp_schedule_single_event( time(), BackgroundFill::HOOK, array( 1 ) );
		$runs = $this->run_planned();
		remove_filter( 'query', $breaker );

		// Three batches of one property and an empty one, every time.
		$this->assertSame( 4 * BackgroundFill::MAX_ATTEMPTS, $runs );
		$this->assertStringStartsWith( IndexState::GAVE_UP, (string) $this->state->problem() );
		$this->assertSame( array(), $this->planned_attempts( 5 * MINUTE_IN_SECONDS ) );
		$this->assertSame( array( 1 ), $this->planned_attempts() );
	}

	/**
	 * The last attempt does not report a failure when another process has filled the index meanwhile.
	 *
	 * @return void
	 */
	public function test_index_filled_by_another_process_is_no_failure(): void {
		$this->rebuilder->start( false, true );
		$this->run_last_attempt_after( fn () => $this->rebuilder->run() );

		$this->assertNull( $this->state->problem() );
		$this->assertSame( array(), $this->planned_attempts() );
	}

	/**
	 * Nor when another rebuild has replaced this one: it looks again later.
	 *
	 * @return void
	 */
	public function test_replaced_rebuild_is_no_failure(): void {
		$this->rebuilder->start( false, true );
		$this->run_last_attempt_after( fn () => $this->rebuilder->start() );

		$this->assertSame( IndexState::NOT_FILLED, $this->state->problem() );
		$this->assertFalse( $this->rebuilder->progress()?->is_background );
		$this->assertSame( array( BackgroundFill::MAX_ATTEMPTS ), $this->planned_attempts( 5 * MINUTE_IN_SECONDS ) );
	}

	/**
	 * Nor when another process has finished a rebuild and a save has failed after it: the next repair waits for the hour.
	 *
	 * @return void
	 */
	public function test_rebuild_finished_by_another_process_is_no_failure(): void {
		$this->fill_and_forget( 2 * HOUR_IN_SECONDS );
		$this->lose_price( $this->post_ids[0], 77 );
		$this->rebuilder->start( false, true );

		$this->run_last_attempt_after(
			function (): void {
				$this->rebuilder->run();
				$this->lose_price( $this->post_ids[0], 88 );
			}
		);

		$this->assertStringStartsNotWith( IndexState::GAVE_UP, (string) $this->state->problem() );
		$this->assertSame( array(), $this->planned_attempts() );

		$this->check_table( HOUR_IN_SECONDS );
		$this->assertSame( array(), $this->planned_attempts() );

		update_option( IndexRebuilder::REBUILT_OPTION, time() - HOUR_IN_SECONDS );
		$this->check_table( HOUR_IN_SECONDS );
		$this->assertSame( array( 1 ), $this->planned_attempts() );
	}

	/**
	 * Nor when another rebuild starts at the same moment: the attempt is not used up.
	 *
	 * @return void
	 */
	public function test_rebuild_started_by_another_process_is_no_failure(): void {
		$this->run_last_attempt_after( fn () => $this->rebuilder->start() );

		$this->assertSame( IndexState::NOT_FILLED, $this->state->problem() );
		$this->assertSame( array( BackgroundFill::MAX_ATTEMPTS ), $this->planned_attempts( 5 * MINUTE_IN_SECONDS ) );
	}

	/**
	 * The time of the last rebuild is read again: another process may have finished one since this one has cached it.
	 *
	 * @return void
	 */
	public function test_repair_waits_after_a_rebuild_of_another_process(): void {
		global $wpdb;

		$this->fill_and_forget( 2 * HOUR_IN_SECONDS );
		$this->lose_price( $this->post_ids[0], 77 );
		get_option( IndexRebuilder::REBUILT_OPTION );
		$wpdb->update( $wpdb->options, array( 'option_value' => time() ), array( 'option_name' => IndexRebuilder::REBUILT_OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Another process does not change the cache of this one.

		$this->fill()->resume();

		$this->assertSame( array(), $this->planned_attempts() );
	}

	/**
	 * The last attempt leaves the rebuild of another process and does not say that it gave up: that one may still end well.
	 *
	 * A slow step of WP-CLI looks abandoned while it holds the lock.
	 *
	 * @return void
	 */
	public function test_last_attempt_leaves_the_rebuild_of_another_process(): void {
		$token          = $this->rebuilder->start()->token;
		$run            = get_option( IndexRebuilder::RUN_OPTION );
		$run['updated'] = time() - IndexRebuilder::ABANDONED_AFTER - 1;
		update_option( IndexRebuilder::RUN_OPTION, $run );

		$this->with_broken_queries( 'GET_LOCK', fn () => $this->fill()->run( BackgroundFill::MAX_ATTEMPTS ), 1, 1 );

		$this->assertSame( IndexState::NOT_FILLED, $this->state->problem() );
		$this->assertSame( $token, $this->rebuilder->progress()?->token );
		$this->assertCount( 1, $this->planned_attempts() );

		// If that process was killed, the index is not left empty for an hour.
		$this->assertEqualsWithDelta( time() + IndexRebuilder::ABANDONED_AFTER, wp_next_scheduled( BackgroundFill::HOOK, array( 1 ) ), 10 );
	}

	/**
	 * When the options cannot be read, the index looks complete. That is a failure, not the work of another process.
	 *
	 * @return void
	 */
	public function test_unreadable_options_are_a_failure(): void {
		global $wpdb;

		$is_broken  = false;
		$breaker    = static function ( string $query ) use ( &$is_broken ): string {
			$is_broken = $is_broken || str_contains( $query, 'GET_LOCK' );

			return $is_broken && preg_match( "/^SELECT option_name, option_value FROM|option_name = 'mbre_index/", $query ) ? 'SELECT ID FROM mbre_missing' : $query;
		};
		$suppressed = $wpdb->suppress_errors( true );
		add_filter( 'query', $breaker );

		try {
			$log = $this->log_of( fn () => $this->fill()->run( 1 ) );
		} finally {
			remove_filter( 'query', $breaker );
			$wpdb->suppress_errors( $suppressed );
			wp_cache_flush();
		}

		$this->assertStringContainsString( 'not rebuilt: The state of the index rebuild cannot be read.', $log );
		$this->assertSame( array( 2 ), $this->planned_attempts() );
	}

	/**
	 * An error of other code that hears about the end of a rebuild is logged, although the index is complete.
	 *
	 * @return void
	 *
	 * @throws TypeError Never: the background run catches it.
	 */
	public function test_error_after_the_rebuild_is_logged(): void {
		$break = static fn () => throw new TypeError( 'Wrong type.' );
		add_action( 'mbre_index_rebuilt', $break );

		try {
			$log = $this->log_of( fn () => ( new BackgroundFill( $this->rebuilder, $this->state, false ) )->run( 1 ) );
		} finally {
			remove_action( 'mbre_index_rebuilt', $break );
		}

		$this->assertStringContainsString( 'Wrong type. (TypeError in ' . __FILE__, $log );
		$this->assertNull( $this->state->problem() );
		$this->assertSame( array(), $this->planned_attempts() );
	}

	/**
	 * A rebuild that another process has ended without filling the index is no failure: the filling starts again at once.
	 *
	 * @return void
	 */
	public function test_rebuild_ended_by_another_process_starts_again(): void {
		$token = $this->rebuilder->start( false, true )->token;
		$this->run_last_attempt_after( fn () => $this->rebuilder->discard( $token ) );

		$this->assertSame( IndexState::NOT_FILLED, $this->state->problem() );
		$this->assertSame( array( 1 ), $this->planned_attempts( MINUTE_IN_SECONDS / 2 ) );
	}

	/**
	 * An own failure is counted, whenever the last rebuild was and also when the running one cannot be read.
	 *
	 * @testWith [7200, "INSERT INTO `%s"]
	 *           [0, "INSERT INTO `%s"]
	 *           [7200, "option_name = 'mbre_index_rebuild'"]
	 *
	 * @param int    $age  Age of the last rebuild in seconds.
	 * @param string $part Part of the queries that fail, with a placeholder for the table.
	 * @return void
	 */
	public function test_own_failure_is_counted( int $age, string $part ): void {
		$this->fill_and_forget( $age );
		$this->lose_price( $this->post_ids[0], 77 );

		$this->with_broken_queries( sprintf( $part, $this->table->name() ), fn () => $this->fill()->run( BackgroundFill::MAX_ATTEMPTS ) );

		$this->assertStringStartsWith( IndexState::GAVE_UP, (string) $this->state->problem() );
		$this->assertSame( array( 1 ), $this->planned_attempts() );
	}

	/**
	 * An error in one property neither stops the filling nor repeats it every hour: the search gets the others.
	 *
	 * @return void
	 *
	 * @throws TypeError Never: the rebuild catches it.
	 */
	public function test_error_in_one_property_does_not_stop_the_filling(): void {
		$bad   = $this->post_ids[1];
		$break = static fn ( mixed $value, int $id ): mixed => $id === $bad ? throw new TypeError( 'Wrong type.' ) : $value;
		wp_schedule_single_event( time(), BackgroundFill::HOOK, array( 1 ) );
		add_filter( 'get_post_metadata', $break, 10, 2 );

		try {
			$this->run_planned();
		} finally {
			remove_filter( 'get_post_metadata', $break );
		}

		$this->assertTrue( $this->state->is_complete() );
		$this->assertEqualsCanonicalizing( array( $this->post_ids[0], $this->post_ids[2] ), $this->search()?->ids );

		$this->check_table( 2 * HOUR_IN_SECONDS );
		$this->assertSame( array(), $this->planned_attempts() );
	}

	/**
	 * An error in every property is a mistake in code: the filling gives up after a few attempts.
	 *
	 * @return void
	 *
	 * @throws TypeError Never: the rebuild catches it.
	 */
	public function test_error_in_every_property_is_limited(): void {
		require_once dirname( __DIR__, 2 ) . '/fixtures/wp-cli.php';

		$break = fn ( mixed $value, int $id ): mixed => in_array( $id, $this->post_ids, true ) ? throw new TypeError( 'Wrong type.' ) : $value;
		FakeCli::take();
		wp_schedule_single_event( time(), BackgroundFill::HOOK, array( 1 ) );

		$problem = '';
		add_filter( 'get_post_metadata', $break, 10, 2 );

		try {
			$messages = $this->log_of(
				function () use ( &$problem ): void {
					$this->run_planned();
					$problem = (string) $this->state->problem();
					( new BackgroundFill( $this->rebuilder, $this->state, true ) )->fill_now();
				}
			);
		} finally {
			remove_filter( 'get_post_metadata', $break );
		}

		$this->assertStringStartsWith( IndexState::GAVE_UP . 'No property could be indexed.', $problem );
		$this->assertFalse( $this->state->is_filled() );
		$this->assertStringContainsString( 'TypeError: Wrong type. in ' . __FILE__, $messages );
		$this->assertStringContainsString( 'No property could be indexed.', FakeCli::take()[0] );
	}

	/**
	 * A rebuild whose second table was lost starts again instead of failing until it gives up.
	 *
	 * @return void
	 */
	public function test_rebuild_without_its_table_starts_again(): void {
		$this->fill_and_forget( 2 * HOUR_IN_SECONDS );
		$this->lose_price( $this->post_ids[0], 77 );
		$this->check_table( HOUR_IN_SECONDS );
		$this->fill()->run( 1 );
		$this->table->drop( $this->table->build_name() );

		$this->run_planned();

		$this->assertTrue( $this->state->is_complete() );
		$this->assertSame( array( $this->post_ids[0] ), $this->search( array( 'price_min' => 77 ) )?->ids );
	}

	/**
	 * A property changed while the plugin was inactive gets its new row after the activation, a hidden one leaves the search at once.
	 *
	 * @return void
	 */
	public function test_changes_without_the_plugin_are_found_after_the_activation(): void {
		$this->fill_and_forget( 0 );
		update_post_meta( $this->post_ids[0], MetaKey::Price->value, 77 );
		self::protect( $this->post_ids[1] );

		\MB\RealEstate\activate();
		$this->assertSame( array( 1 ), $this->planned_attempts( 0 ) );
		$this->check_table( HOUR_IN_SECONDS );
		$this->assertEqualsCanonicalizing( array( $this->post_ids[0], $this->post_ids[2] ), $this->search()?->ids );
		$this->assertSame( 0, $this->search( array( 'price_min' => 77 ) )?->total );

		$this->run_planned();
		$this->assertSame( 1, $this->search( array( 'price_min' => 77 ) )->total );
		$this->assertTrue( $this->state->is_complete() );
	}

	/**
	 * The first request after the activation removes hidden properties, however recent the last check is.
	 *
	 * @return void
	 */
	public function test_activation_does_not_wait_for_the_next_check(): void {
		$this->fill_and_forget( 0 );
		self::protect( $this->post_ids[1] );
		update_option( IndexSchema::CHECKED_OPTION, time() );

		\MB\RealEstate\activate();
		( new IndexSchema( $this->table, $this->state ) )->maybe_upgrade();

		$this->assertSame( 2, $this->table->count() );
	}

	/**
	 * A rebuild interrupted by the deactivation starts from the beginning: a property that it has passed may have changed.
	 *
	 * @testWith [true]
	 *           [false]
	 *
	 * @param bool $is_filled Whether the index was filled before that rebuild.
	 * @return void
	 */
	public function test_interrupted_rebuild_starts_again_after_the_activation( bool $is_filled ): void {
		$this->interrupt_rebuild( $is_filled );

		\MB\RealEstate\activate();
		$this->assertNull( $this->rebuilder->progress() );
		$this->assertSame( $is_filled, $this->state->is_filled() );

		$this->run_planned();
		$this->assertSame( 1, $this->search( array( 'price_min' => 77 ) )?->total );
		$this->assertTrue( $this->state->is_complete() );
	}

	/**
	 * A step that is still working keeps its rebuild: the result does not count as complete, and a repair follows.
	 *
	 * @return void
	 */
	public function test_rebuild_working_during_the_activation_is_repaired(): void {
		$this->interrupt_rebuild( true );
		$busy = static fn ( string $query ): string => str_contains( $query, 'GET_LOCK' ) ? 'SELECT 0' : $query;

		add_filter( 'query', $busy );
		\MB\RealEstate\activate();
		remove_filter( 'query', $busy );

		$this->run_planned();
		$this->assertNull( $this->rebuilder->progress() );
		$this->assertFalse( $this->state->is_complete() );

		update_option( IndexRebuilder::REBUILT_OPTION, time() - 2 * HOUR_IN_SECONDS );
		$this->check_table( HOUR_IN_SECONDS );
		$this->run_planned();
		$this->assertSame( 1, $this->search( array( 'price_min' => 77 ) )?->total );
		$this->assertTrue( $this->state->is_complete() );
	}

	/**
	 * The first activation has nothing to repair: the table does not exist yet.
	 *
	 * @return void
	 */
	public function test_first_activation_reports_no_problem(): void {
		$this->state->mark_complete( microtime( true ) );
		delete_option( IndexSchema::VERSION_OPTION );

		\MB\RealEstate\activate();

		$this->assertNull( $this->state->problem() );
	}

	/**
	 * A rebuild that nobody continues, such as one in a closed browser tab, does not stay beside a complete index.
	 *
	 * @testWith [true, true, false]
	 *           [true, false, true]
	 *           [false, true, false]
	 *
	 * @param bool $has_run       Whether the rebuild is recorded, not only its table.
	 * @param bool $is_abandoned  Whether it has made no step for a while.
	 * @param bool $is_left_alone Whether the table is expected to stay.
	 * @return void
	 */
	public function test_abandoned_rebuild_is_removed_from_a_complete_index( bool $has_run, bool $is_abandoned, bool $is_left_alone ): void {
		$this->fill_and_forget( 0 );
		$this->rebuilder->start();
		$run            = get_option( IndexRebuilder::RUN_OPTION );
		$run['updated'] = time() - ( $is_abandoned ? IndexRebuilder::ABANDONED_AFTER + 1 : 0 );
		update_option( IndexRebuilder::RUN_OPTION, $run );

		if ( ! $has_run ) {
			delete_option( IndexRebuilder::RUN_OPTION );
		}

		$this->check_table( HOUR_IN_SECONDS );

		$this->assertSame( $is_left_alone, $this->table->exists( $this->table->build_name() ) );
		$this->assertSame( $is_left_alone, null !== $this->rebuilder->progress() );
		$this->assertSame( 3, $this->search()?->total );
	}

	/**
	 * A slow filling in the background is not abandoned: the next cron run continues it.
	 *
	 * @return void
	 */
	public function test_slow_filling_is_continued(): void {
		$token          = $this->rebuilder->start( false, true )->token;
		$run            = get_option( IndexRebuilder::RUN_OPTION );
		$run['updated'] = time() - HOUR_IN_SECONDS;
		update_option( IndexRebuilder::RUN_OPTION, $run );

		$this->check_table( HOUR_IN_SECONDS );

		$this->assertSame( $token, $this->rebuilder->progress()?->token );
	}

	/**
	 * A step that is still working holds the lock, however long it takes: its table stays.
	 *
	 * @return void
	 */
	public function test_locked_rebuild_is_not_removed(): void {
		$this->fill_and_forget( 0 );
		$token          = $this->rebuilder->start()->token;
		$run            = get_option( IndexRebuilder::RUN_OPTION );
		$run['updated'] = time() - HOUR_IN_SECONDS;
		update_option( IndexRebuilder::RUN_OPTION, $run );

		$busy = static fn ( string $query ): string => str_contains( $query, 'GET_LOCK' ) ? 'SELECT 0' : $query;
		add_filter( 'query', $busy );
		$this->check_table( HOUR_IN_SECONDS );
		remove_filter( 'query', $busy );

		$this->assertSame( $token, $this->rebuilder->progress()?->token );
		$this->assertTrue( $this->table->exists( $this->table->build_name() ) );
	}

	/**
	 * The usual request makes no query for an index that is not filled.
	 *
	 * @return void
	 */
	public function test_usual_request_makes_no_query(): void {
		global $wpdb;

		$this->check_table( 0 );
		$before = $wpdb->num_queries;
		( new IndexSchema( $this->table, $this->state ) )->maybe_upgrade();

		$this->assertSame( $before, $wpdb->num_queries );
	}

	/**
	 * Deactivation cancels the planned runs; activation plans them again for an incomplete index.
	 *
	 * @return void
	 */
	public function test_deactivation_cancels_the_runs(): void {
		\MB\RealEstate\deactivate();
		$this->assertSame( array(), $this->planned_attempts() );

		\MB\RealEstate\activate();
		$this->assertSame( array( 1 ), $this->planned_attempts() );
	}

	/**
	 * Fills the index and moves the end of the rebuild to the past.
	 *
	 * @param int $age Seconds since the end of the rebuild.
	 * @return void
	 */
	private function fill_and_forget( int $age ): void {
		( new PropertyMeta() )->register_meta();
		$this->rebuilder->run();
		wp_unschedule_hook( BackgroundFill::HOOK );
		update_option( IndexRebuilder::REBUILT_OPTION, time() - $age );
	}

	/**
	 * Deactivates the plugin during a background rebuild and changes the price of the property that it has passed.
	 *
	 * @param bool $is_filled Whether the index was filled before that rebuild.
	 * @return void
	 */
	private function interrupt_rebuild( bool $is_filled ): void {
		( new PropertyMeta() )->register_meta();

		if ( $is_filled ) {
			$this->fill_and_forget( 0 );
			$this->state->mark_incomplete( 'Test.' );
		}

		$this->rebuilder->step( $this->rebuilder->start( false, true )->token );
		$this->assertSame( 1, $this->rebuilder->progress()?->processed );

		\MB\RealEstate\deactivate();
		( new Property() )->register_post_type();
		update_post_meta( $this->post_ids[0], MetaKey::Price->value, 77 );
	}

	/**
	 * Gives a property a password.
	 *
	 * @param int $post_id Property ID.
	 * @return void
	 */
	public static function protect( int $post_id ): void {
		wp_update_post(
			array(
				'ID'            => $post_id,
				'post_password' => 'secret',
			)
		);
	}

	/**
	 * Changes the price of a property and loses its new row.
	 *
	 * @param int $post_id Property ID.
	 * @param int $price   New price.
	 * @return void
	 */
	private function lose_price( int $post_id, int $price ): void {
		update_post_meta( $post_id, MetaKey::Price->value, $price );
		$this->sync_with_broken( 'REPLACE', $post_id );
	}

	/**
	 * Synchronizes a property while queries with a given part fail.
	 *
	 * @param string $part    Part of the queries.
	 * @param int    $post_id Property ID.
	 * @return void
	 */
	private function sync_with_broken( string $part, int $post_id ): void {
		$sync = new IndexSync( $this->table, $this->state, new RowBuilder() );
		$sync->mark( $post_id );

		$this->assertGreaterThan( 0, $this->with_broken_queries( $part, array( $sync, 'flush' ) ) );
		$this->assertFalse( $this->state->is_complete() );
	}

	/**
	 * Makes the last attempt while another process changes the rebuild right before its first batch.
	 *
	 * @param callable $change Work of the other process.
	 * @return void
	 */
	private function run_last_attempt_after( callable $change ): void {
		$once = static function ( string $query ) use ( &$once, $change ): string {
			if ( str_contains( $query, 'GET_LOCK' ) ) {
				remove_filter( 'query', $once );
				$change();
			}

			return $query;
		};

		add_filter( 'query', $once );
		$this->fill()->run( BackgroundFill::MAX_ATTEMPTS );
		$this->assertFalse( has_filter( 'query', $once ) );
	}

	/**
	 * Executes the planned runs while no row can be written, until the filling gives up.
	 *
	 * @return int Number of runs.
	 */
	private function fail_until_no_run_is_planned(): int {
		$breaker = static fn ( string $query ): string => str_starts_with( $query, 'INSERT INTO `' . ( new IndexTable() )->name() ) ? '' : $query;

		add_filter( 'query', $breaker );
		$runs = $this->run_planned();
		remove_filter( 'query', $breaker );

		return $runs;
	}

	/**
	 * Executes the planned runs until none is left.
	 *
	 * @param int $horizon Seconds from now; later runs are left alone.
	 * @return int Number of runs.
	 */
	private function run_planned( int $horizon = 5 * MINUTE_IN_SECONDS ): int {
		$runs = 0;

		while ( array() !== $this->planned_attempts( $horizon ) && $runs < 30 ) {
			$attempt = $this->planned_attempts( $horizon )[0];
			wp_unschedule_hook( BackgroundFill::HOOK );
			$this->fill()->run( $attempt );
			++$runs;
		}

		return $runs;
	}

	/**
	 * Runs the check of the table that every request makes.
	 *
	 * @param int $age Seconds since the last full check.
	 * @return void
	 */
	private function check_table( int $age ): void {
		update_option( IndexSchema::CHECKED_OPTION, time() - $age );
		( new IndexSchema( $this->table, $this->state ) )->maybe_upgrade();
	}

	/**
	 * Makes every write of an option fail.
	 *
	 * @param string $option Option name.
	 * @return callable(string): string Filter to remove.
	 */
	private function break_option( string $option ): callable {
		$breaker = static fn ( string $query ): string => str_contains( $query, "'$option'" ) && preg_match( '/^(INSERT|UPDATE)/', $query ) ? '' : $query;

		add_filter( 'query', $breaker );

		return $breaker;
	}

	/**
	 * Searches in the index.
	 *
	 * @param array<string, mixed> $input Filters.
	 * @return SearchResult|null
	 */
	private function search( array $input = array() ): ?SearchResult {
		return ( new PropertySearch( $this->table, $this->state ) )->search( SearchCriteria::from_input( $input ), 'en' );
	}

	/**
	 * Returns a filling service whose cron runs have no time for a second batch.
	 *
	 * @return BackgroundFill
	 */
	private function fill(): BackgroundFill {
		return new BackgroundFill( $this->rebuilder, $this->state, false, 0 );
	}

	/**
	 * Creates the table again, the way a schema change does.
	 *
	 * @return void
	 */
	private function recreate_table(): void {
		delete_option( IndexSchema::VERSION_OPTION );
		( new IndexSchema( $this->table, $this->state ) )->ensure();
	}

	/**
	 * Returns the attempt numbers of the planned cron runs.
	 *
	 * @param int $horizon Seconds from now; later runs are left out.
	 * @return array<int, int>
	 */
	private function planned_attempts( int $horizon = YEAR_IN_SECONDS ): array {
		$attempts = array();

		foreach ( _get_cron_array() as $timestamp => $hooks ) {
			if ( $timestamp > time() + $horizon ) {
				continue;
			}

			foreach ( $hooks[ BackgroundFill::HOOK ] ?? array() as $event ) {
				$attempts[] = $event['args'][0];
			}
		}

		return $attempts;
	}
}
