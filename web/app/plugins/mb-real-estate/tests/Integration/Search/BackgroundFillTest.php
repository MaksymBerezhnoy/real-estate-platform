<?php
/**
 * Tests for the filling of a new index.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Search;

use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\BackgroundFill;
use MB\RealEstate\Search\IndexLanguage;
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
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Filling tests: three published properties, batches of one, the table has just been created again.
 */
final class BackgroundFillTest extends WP_UnitTestCase {

	use DetachSync;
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
		$fill = new BackgroundFill( $this->rebuilder, $this->table, $this->state, true );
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
	 * WP-CLI does not rebuild an index that the synchronization has filled without a failure. A property
	 * with a password has no row and is not missing.
	 *
	 * @return void
	 */
	public function test_cli_accepts_rows_written_by_the_synchronization(): void {
		$fill             = new BackgroundFill( $this->rebuilder, $this->table, $this->state, true );
		$this->post_ids[] = self::factory()->post->create(
			array(
				'post_type'     => Property::POST_TYPE,
				'post_password' => 'secret',
			)
		);
		$this->table->write( $this->table->name(), ( new RowBuilder() )->build_many( $this->post_ids ) );

		$fill->fill_now();

		$this->assertTrue( $this->state->is_complete() );
		$this->assertSame( 0, did_action( 'mbre_index_rebuilt' ) );
		$this->assertSame( array(), $this->planned_attempts() );

		$this->state->mark_incomplete( 'A failed write.' );
		$fill->fill_now();

		$this->assertTrue( $this->state->is_complete() );
		$this->assertSame( 1, did_action( 'mbre_index_rebuilt' ) );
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
		( new BackgroundFill( $this->rebuilder, $this->table, $this->state, true ) )->fill_now();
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
	 * Runs without progress are limited, and the status tells that the filling gave up.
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
		( new BackgroundFill( $this->rebuilder, $this->table, $this->state, true ) )->fill_now();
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
	 * Executes the planned runs while no row can be written.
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
	 * @return int Number of runs.
	 */
	private function run_planned(): int {
		$runs = 0;

		while ( array() !== $this->planned_attempts() && $runs < 20 ) {
			$attempt = $this->planned_attempts()[0];
			wp_unschedule_hook( BackgroundFill::HOOK );
			$this->fill()->run( $attempt );
			++$runs;
		}

		return $runs;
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
	 * Searches without a filter.
	 *
	 * @return SearchResult|null
	 */
	private function search(): ?SearchResult {
		return ( new PropertySearch( $this->table, $this->state, new IndexLanguage() ) )->search( SearchCriteria::from_input( array() ) );
	}

	/**
	 * Returns a filling service whose cron runs have no time for a second batch.
	 *
	 * @return BackgroundFill
	 */
	private function fill(): BackgroundFill {
		return new BackgroundFill( $this->rebuilder, $this->table, $this->state, false, 0 );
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
	 * @return array<int, int>
	 */
	private function planned_attempts(): array {
		$attempts = array();

		foreach ( _get_cron_array() as $hooks ) {
			foreach ( $hooks[ BackgroundFill::HOOK ] ?? array() as $event ) {
				$attempts[] = $event['args'][0];
			}
		}

		return $attempts;
	}
}
