<?php
/**
 * Tests for the WP-CLI index command.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Cli;

use MB\RealEstate\Cli\IndexCommand;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexRebuilder;
use MB\RealEstate\Search\IndexSchema;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexStatus;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Tests\Integration\Search\BreaksQueries;
use MB\RealEstate\Tests\Integration\Search\DetachSync;
use MB\RealEstate\Tests\Integration\Search\RealTables;
use TypeError;
use WP_UnitTestCase;

/**
 * WP-CLI index command tests.
 */
final class IndexCommandTest extends WP_UnitTestCase {

	use BreaksQueries;
	use DetachSync;
	use RealTables;

	/**
	 * Index table.
	 *
	 * @var IndexTable
	 */
	private IndexTable $table;

	/**
	 * Rebuild service.
	 *
	 * @var IndexRebuilder
	 */
	private IndexRebuilder $rebuilder;

	/**
	 * Command under test.
	 *
	 * @var IndexCommand
	 */
	private IndexCommand $command;

	/**
	 * Published properties.
	 *
	 * @var array<int, int>
	 */
	private array $post_ids;

	/**
	 * Creates three properties that are not in the index.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		require_once dirname( __DIR__, 2 ) . '/fixtures/wp-cli.php';

		$this->use_real_tables();
		$this->detach_sync();

		$state = new IndexState();

		FakeCli::take();

		$this->table     = new IndexTable();
		$this->rebuilder = new IndexRebuilder( $this->table, $state, new RowBuilder(), 2 );
		$schema          = new IndexSchema( $this->table, $state );
		$this->command   = new IndexCommand( $this->rebuilder, $this->table, $schema, new IndexStatus( $this->table, $state, $schema, $this->rebuilder ) );
		$this->post_ids  = self::factory()->post->create_many( 3, array( 'post_type' => Property::POST_TYPE ) );
	}

	/**
	 * Deletes what the rebuild has committed and leaves an empty index.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		foreach ( $this->post_ids as $post_id ) {
			wp_delete_post( $post_id, true );
		}

		$state = new IndexState();

		delete_option( IndexRebuilder::REBUILT_OPTION );
		delete_option( IndexState::SKIPPED_OPTION );
		delete_option( IndexSchema::VERSION_OPTION );
		( new IndexSchema( $this->table, $state ) )->ensure();
		$state->mark_complete( microtime( true ) );
		self::commit_transaction();

		parent::tear_down();
	}

	/**
	 * A rebuild shows its progress and leaves a status without warnings; a property with a password is not counted.
	 *
	 * @return void
	 */
	public function test_rebuild_and_status(): void {
		$this->post_ids[] = self::factory()->post->create(
			array(
				'post_type'     => Property::POST_TYPE,
				'post_password' => 'secret',
			)
		);

		$this->command->rebuild( array(), array() );

		$output = FakeCli::take();
		$this->assertSame( array( 'Rebuilding the index: 3', 'tick 2', 'tick 1', 'tick 0', 'finish' ), array_slice( $output, 0, 5 ) );
		$this->assertStringStartsWith( 'Success: Indexed 3 properties', $output[5] );

		$this->command->status( array(), array() );

		$output = FakeCli::take();
		$this->assertCount( 5, $output );
		$this->assertSame( array( sprintf( 'Schema version: %1$d, expected %1$d', IndexSchema::VERSION ), 'Published properties without a password: 3', 'Index rows: 3', 'Filled: yes' ), array_slice( $output, 0, 4 ) );
		$this->assertStringContainsString( gmdate( 'Y-m-d' ), $output[4] );
	}

	/**
	 * A missing table is created and filled.
	 *
	 * @return void
	 */
	public function test_rebuild_creates_a_missing_table(): void {
		( new IndexState() )->mark_complete( microtime( true ) );
		$this->table->drop( $this->table->name() );

		$this->command->status( array(), array() );
		$output = FakeCli::take();
		$this->assertContains( 'Index rows: the table does not exist', $output );
		$this->assertContains( 'Filled: no, the search is unavailable', $output );
		$advice = 'The index does not match the published properties without a password. Run "wp mbre index rebuild".';
		$this->assertSame( 'Warning: ' . $advice, end( $output ) );

		$this->command->status( array(), array( 'format' => 'json' ) );
		$this->assertSame( array( $advice ), json_decode( FakeCli::take()[0], true )['problems'] );

		$this->command->rebuild( array(), array() );
		$this->assertSame( 3, $this->table->count() );
	}

	/**
	 * A failed rebuild closes the progress bar and reports the error; --force takes over.
	 *
	 * @return void
	 */
	public function test_rebuild_reports_a_running_one(): void {
		$this->rebuilder->start();

		try {
			$this->command->rebuild( array(), array() );
			$this->fail( 'The second rebuild has started.' );
		} catch ( CommandStopped $exception ) {
			$this->assertSame( 'Another index rebuild is running. Use --force to take over.', $exception->getMessage() );
		}

		$output = FakeCli::take();
		$this->assertSame( 'finish', end( $output ) );

		$this->command->rebuild( array(), array( 'force' => true ) );
		$this->assertSame( 3, $this->table->count() );
	}

	/**
	 * An Error, for example from a filter, stops the command like any other failure and ends the rebuild.
	 *
	 * @return void
	 *
	 * @throws TypeError Never: the command catches it.
	 */
	public function test_rebuild_reports_an_error_in_code(): void {
		$break = static fn ( string $sql ): string => str_contains( $sql, 'ORDER BY ID LIMIT' ) ? throw new TypeError( 'Wrong type.' ) : $sql;
		add_filter( 'query', $break );

		try {
			$this->command->rebuild( array(), array() );
			$this->fail( 'The failure is hidden.' );
		} catch ( CommandStopped $exception ) {
			$this->assertStringStartsWith( 'Wrong type. (TypeError in ' . __FILE__, $exception->getMessage() );
		} finally {
			remove_filter( 'query', $break );
		}

		$output = FakeCli::take();
		$this->assertSame( 'finish', end( $output ) );
		$this->assertNull( $this->rebuilder->progress() );
	}

	/**
	 * A property that cannot be indexed is named after the rebuild and in the status, which does not advise another rebuild.
	 *
	 * @return void
	 *
	 * @throws TypeError Never: the rebuild catches it.
	 */
	public function test_property_left_out_is_named(): void {
		$bad     = $this->post_ids[1];
		$break   = static fn ( mixed $value, int $id ): mixed => $id === $bad ? throw new TypeError( 'Wrong type.' ) : $value;
		$old_log = (string) ini_set( 'error_log', '/dev/null' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Keeps the messages out of the test output.
		add_filter( 'get_post_metadata', $break, 10, 2 );

		try {
			$this->command->rebuild( array(), array() );
		} finally {
			remove_filter( 'get_post_metadata', $break );
			ini_set( 'error_log', $old_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restores the setting.
		}

		$output = FakeCli::take();
		$this->assertStringStartsWith( "Warning: Properties that could not be indexed: $bad.", $output[ count( $output ) - 2 ] );
		$this->assertStringStartsWith( 'Success: Indexed 2 properties', end( $output ) );

		$this->command->status( array(), array() );

		$output = FakeCli::take();
		$this->assertCount( 6, $output );
		$this->assertStringStartsWith( "Warning: Properties that could not be indexed: $bad.", $output[5] );
	}

	/**
	 * A rebuild that cannot read the properties stops with an error and leaves the old index in place.
	 *
	 * @return void
	 */
	public function test_rebuild_stops_when_properties_cannot_be_read(): void {
		global $wpdb;

		$this->command->rebuild( array(), array() );

		$breaker    = static fn ( string $query ): string => str_contains( $query, 'ORDER BY ID LIMIT' ) ? 'SELECT ID FROM mbre_missing' : $query;
		$suppressed = $wpdb->suppress_errors( true );
		add_filter( 'query', $breaker );

		try {
			$this->command->rebuild( array(), array() );
			$this->fail( 'The failure is hidden.' );
		} catch ( CommandStopped $exception ) {
			$this->assertSame( 'The next properties cannot be read.', $exception->getMessage() );
		} finally {
			remove_filter( 'query', $breaker );
			$wpdb->suppress_errors( $suppressed );
		}

		$this->assertSame( 3, $this->table->count() );
	}

	/**
	 * The status shows a running rebuild, the known problem and a wrong number of rows.
	 *
	 * @return void
	 */
	public function test_status_shows_problems(): void {
		$this->rebuilder->step( $this->rebuilder->start()->token );
		( new IndexState() )->mark_incomplete( 'Test.' );

		$this->command->status( array(), array() );

		$output = FakeCli::take();
		$this->assertContains( 'Running rebuild: 2 of 3', $output );
		$this->assertContains( 'Warning: Test.', $output );
		$this->assertSame( 'Warning: The index does not match the published properties without a password. A rebuild is running.', end( $output ) );

		$this->command->status( array(), array( 'format' => 'json' ) );
		$status = json_decode( FakeCli::take()[0], true );

		$this->assertSame( array( 3, 0, false, 2 ), array( $status['published'], $status['rows'], $status['is_complete'], $status['running']['processed'] ) );
		$this->assertSame( array( 'schema_version', 'expected_schema_version', 'published', 'has_table', 'rows', 'is_filled', 'is_complete', 'running', 'last_rebuild', 'last_problem', 'problems' ), array_keys( $status ) );
		$this->assertSame( array( 'processed', 'total', 'is_abandoned' ), array_keys( $status['running'] ) );
	}

	/**
	 * Rows that cannot be counted are unknown, not missing: the status does not advise a rebuild.
	 *
	 * @return void
	 */
	public function test_status_does_not_take_a_failed_count_for_an_empty_index(): void {
		$this->command->rebuild( array(), array() );
		FakeCli::take();

		$this->with_broken_queries(
			"COUNT(*) FROM `{$this->table->name()}`",
			function (): void {
				$this->command->status( array(), array() );
				$this->command->status( array(), array( 'format' => 'json' ) );
			}
		);

		$output = FakeCli::take();
		$status = json_decode( (string) array_pop( $output ), true );

		$this->assertContains( 'Index rows: unknown', $output );
		$this->assertContains( 'Filled: yes', $output );
		$this->assertSame( 'Warning: The rows of the index cannot be counted.', end( $output ) );
		$this->assertSame( array( null, true, true ), array( $status['rows'], $status['is_filled'], $status['is_complete'] ) );
	}

	/**
	 * Properties that cannot be counted are unknown too, and a rebuild goes on without their number.
	 *
	 * @return void
	 */
	public function test_failed_count_of_properties_is_no_reason_for_a_rebuild(): void {
		global $wpdb;

		$count = "COUNT(*) FROM $wpdb->posts";
		$this->with_broken_queries( $count, fn () => $this->command->rebuild( array(), array() ) );
		$output = FakeCli::take();
		$this->assertStringStartsWith( 'Success: Indexed 3 properties', (string) end( $output ) );

		$this->with_broken_queries(
			$count,
			function (): void {
				$this->command->status( array(), array() );
				$this->command->status( array(), array( 'format' => 'json' ) );
			}
		);

		$output = FakeCli::take();
		$status = json_decode( (string) array_pop( $output ), true );

		$this->assertContains( 'Published properties without a password: unknown', $output );
		$this->assertSame( array( 'The published properties cannot be counted.' ), $status['problems'] );
		$this->assertSame( array( null, 3, true ), array( $status['published'], $status['rows'], $status['is_complete'] ) );
	}

	/**
	 * The status tells when the last problem was reported.
	 *
	 * @return void
	 */
	public function test_status_shows_the_age_of_the_problem(): void {
		$timestamp = time() - 2 * HOUR_IN_SECONDS;
		$this->command->rebuild( array(), array() );
		update_option(
			IndexState::OPTION,
			array(
				'reason' => 'Test.',
				'since'  => (float) $timestamp,
			)
		);
		FakeCli::take();

		$this->command->status( array(), array() );
		$this->assertStringContainsString( 'UTC, 2 hours ago', implode( "\n", preg_grep( '/^Last problem: /', FakeCli::take() ) ) );

		$this->command->status( array(), array( 'format' => 'json' ) );
		$this->assertSame( gmdate( 'Y-m-d H:i:s', $timestamp ) . ' UTC', json_decode( FakeCli::take()[0], true )['last_problem'] );
	}

	/**
	 * A table that cannot be looked for is not reported as missing.
	 *
	 * @return void
	 */
	public function test_status_does_not_take_a_failed_check_for_a_missing_table(): void {
		$this->command->rebuild( array(), array() );
		FakeCli::take();

		$this->with_broken_queries( 'SHOW TABLES', fn () => $this->command->status( array(), array( 'format' => 'json' ) ) );
		$status = json_decode( FakeCli::take()[0], true );

		$this->assertSame( array( null, 3, true, array() ), array( $status['has_table'], $status['rows'], $status['is_filled'], $status['problems'] ) );
	}

	/**
	 * The status tells that the search is unavailable, whatever the last problem was.
	 *
	 * @return void
	 */
	public function test_status_shows_a_table_that_is_not_filled(): void {
		$state = new IndexState();
		$state->mark_not_filled();
		$state->mark_incomplete( 'Test.' );

		$this->command->status( array(), array() );
		$this->assertContains( 'Filled: no, the search is unavailable', FakeCli::take() );

		$this->command->status( array(), array( 'format' => 'json' ) );
		$this->assertFalse( json_decode( FakeCli::take()[0], true )['is_filled'] );

		// The problem was lost: the status still names one.
		delete_option( 'mbre_index_incomplete' );
		$this->command->status( array(), array() );
		$this->assertContains( 'Warning: ' . IndexState::NOT_FILLED, FakeCli::take() );
	}

	/**
	 * The commands are registered under their names.
	 *
	 * @return void
	 */
	public function test_commands_are_registered(): void {
		\MB\RealEstate\register_commands( $this->command );

		$this->assertSame( array( 'command mbre generate', 'command mbre index', 'command mbre languages', 'command mbre pages' ), FakeCli::take() );
	}
}
