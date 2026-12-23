<?php
/**
 * Tests for the index rebuild.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Search;

use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexRebuilder;
use MB\RealEstate\Search\IndexSchema;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexSync;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\LanguagesLostException;
use MB\RealEstate\Search\RebuildProgress;
use MB\RealEstate\Search\RebuildReplacedException;
use MB\RealEstate\Search\RebuildRunningException;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Taxonomies\Agency;
use RuntimeException;
use Throwable;
use TypeError;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The tests look at the table itself.

/**
 * Index rebuild tests: five published properties, batches of two.
 */
final class IndexRebuilderTest extends WP_UnitTestCase {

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
	 * Rebuild service under test.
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
	 * Other properties to delete after the test.
	 *
	 * @var array<int, int>
	 */
	private array $extra_ids = array();

	/**
	 * Agency to delete after the test.
	 *
	 * @var int
	 */
	private int $agency_id = 0;

	/**
	 * Draft property.
	 *
	 * @var int
	 */
	private int $draft_id;

	/**
	 * Creates the properties. The index is empty: nothing flushes the synchronization.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->use_real_tables();
		$this->detach_sync();

		$this->table     = new IndexTable();
		$this->state     = new IndexState();
		$this->rebuilder = $this->new_rebuilder();
		$this->post_ids  = self::factory()->post->create_many( 5, array( 'post_type' => Property::POST_TYPE ) );
		$this->draft_id  = self::factory()->post->create(
			array(
				'post_type'   => Property::POST_TYPE,
				'post_status' => 'draft',
			)
		);
	}

	/**
	 * Deletes what the rebuild has committed and leaves an empty index.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		foreach ( array( ...$this->post_ids, ...$this->extra_ids, $this->draft_id ) as $post_id ) {
			wp_delete_post( $post_id, true );
		}

		if ( $this->agency_id > 0 ) {
			wp_delete_term( $this->agency_id, Agency::TAXONOMY );
		}

		delete_option( IndexSchema::VERSION_OPTION );
		delete_option( IndexRebuilder::REBUILT_OPTION );
		delete_option( IndexRebuilder::RUN_OPTION );
		delete_option( IndexState::SKIPPED_OPTION );
		( new IndexSchema( $this->table, $this->state ) )->ensure();
		$this->state->mark_complete( microtime( true ) );
		self::commit_transaction();

		parent::tear_down();
	}

	/**
	 * The search sees the old index until the last batch, then the complete new one.
	 *
	 * Every step runs in a new service, the way separate requests would run it.
	 *
	 * @return void
	 */
	public function test_index_is_replaced_after_the_last_batch(): void {
		$stale  = 999999;
		$action = array();

		$this->table->write( $this->table->name(), array( $this->row( $stale ) ) );
		add_action(
			'mbre_index_rebuilt',
			function ( int $rows, float $seconds ) use ( &$action ): void {
				// The lock is free again: another process may take it.
				$action = array( $rows, $seconds > 0.0 && $seconds < 60.0, $this->is_locked() );
			},
			10,
			2
		);

		$token = $this->rebuilder->start()->token;
		$this->assertSame( array( 0, 5, false ), $this->progress() );

		foreach ( array( 2, 4 ) as $processed ) {
			$this->assertFalse( $this->new_rebuilder()->step( $token )->is_done );
			$this->assertSame( array( $processed, 5, false ), $this->progress() );
			$this->assertSame( array( $stale ), $this->indexed() );
		}

		$this->assertTrue( $this->new_rebuilder()->step( $token )->is_done );
		$this->assertSame( $this->post_ids, $this->indexed() );
		$this->assertNull( $this->rebuilder->progress() );
		$this->assertFalse( $this->table->exists( $this->table->build_name() ) );
		$this->assertFalse( $this->table->exists( $this->table->name() . '_old' ) );
		$this->assertSame( array( 5, true, false ), $action );
		$this->assertEqualsWithDelta( time(), get_option( IndexRebuilder::REBUILT_OPTION ), 5 );
	}

	/**
	 * Properties saved, unpublished, published and deleted during a rebuild are up to date after it.
	 *
	 * @return void
	 */
	public function test_changes_during_a_rebuild_are_kept(): void {
		global $wpdb;

		$sync  = $this->new_sync();
		$token = $this->rebuilder->start()->token;
		$this->rebuilder->step( $token );

		update_post_meta( $this->post_ids[0], MetaKey::Price->value, 77000 );
		wp_trash_post( $this->post_ids[1] );
		wp_delete_post( $this->post_ids[2], true );
		update_post_meta( $this->post_ids[4], MetaKey::Price->value, 88000 );
		wp_publish_post( $this->draft_id );
		$added = self::factory()->post->create_many( 3, array( 'post_type' => Property::POST_TYPE ) );
		$sync->flush();

		do {
			$progress = $this->rebuilder->step( $token );
			$this->assertLessThanOrEqual( $progress->total, $progress->processed );
		} while ( ! $progress->is_done );

		$this->assertSame( array( $this->post_ids[0], $this->post_ids[3], $this->post_ids[4], $this->draft_id, ...$added ), $this->indexed() );
		$this->assertSame( array( '77000', '88000' ), $wpdb->get_col( $wpdb->prepare( 'SELECT price FROM %i WHERE price > 0 ORDER BY post_id', $this->table->name() ) ) );

		$this->post_ids = array( ...$this->post_ids, ...$added );
	}

	/**
	 * A property unpublished between building and writing its row does not stay in the index.
	 *
	 * @return void
	 */
	public function test_property_unpublished_during_a_batch_leaves_no_row(): void {
		$sync  = $this->new_sync();
		$token = $this->rebuilder->start()->token;

		// The rows are built when their INSERT is about to run.
		$unpublish = function ( string $query ) use ( &$unpublish, $sync ): string {
			if ( str_starts_with( $query, 'INSERT INTO `' . $this->table->build_name() ) ) {
				remove_filter( 'query', $unpublish );
				wp_trash_post( $this->post_ids[0] );
				$sync->flush();
			}

			return $query;
		};
		add_filter( 'query', $unpublish );

		do {
			$progress = $this->rebuilder->step( $token );
		} while ( ! $progress->is_done );

		$this->assertSame( 'trash', get_post_status( $this->post_ids[0] ) );
		$this->assertSame( array_slice( $this->post_ids, 1 ), $this->indexed() );
	}

	/**
	 * A property with a password gets no row and does not count as processed.
	 *
	 * @return void
	 */
	public function test_protected_property_is_left_out(): void {
		$this->extra_ids[] = self::factory()->post->create(
			array(
				'post_type'     => Property::POST_TYPE,
				'post_password' => 'secret',
			)
		);

		$progress = $this->rebuilder->run();

		$this->assertSame( $this->post_ids, $this->indexed() );
		$this->assertSame( array( 5, 5 ), array( $progress->processed, $progress->total ) );
	}

	/**
	 * A property that gets a password between building and writing its row does not stay in the index.
	 *
	 * @return void
	 */
	public function test_property_protected_during_a_batch_leaves_no_row(): void {
		$sync  = $this->new_sync();
		$token = $this->rebuilder->start()->token;

		$protect = function ( string $query ) use ( &$protect, $sync ): string {
			if ( str_starts_with( $query, 'INSERT INTO `' . $this->table->build_name() ) ) {
				remove_filter( 'query', $protect );
				wp_update_post(
					array(
						'ID'            => $this->post_ids[0],
						'post_password' => 'secret',
					)
				);
				$sync->flush();
			}

			return $query;
		};
		add_filter( 'query', $protect );

		do {
			$progress = $this->rebuilder->step( $token );
		} while ( ! $progress->is_done );

		$this->assertSame( array_slice( $this->post_ids, 1 ), $this->indexed() );
	}

	/**
	 * A table that was never filled is filled directly and becomes complete.
	 *
	 * @return void
	 */
	public function test_empty_table_is_filled_directly(): void {
		$this->state->mark_not_filled();

		$token = $this->rebuilder->start()->token;
		$this->rebuilder->step( $token );

		$this->assertFalse( $this->table->exists( $this->table->build_name() ) );
		$this->assertSame( array_slice( $this->post_ids, 0, 2 ), $this->indexed() );
		$this->assertFalse( $this->state->is_complete() );

		$this->rebuilder->step( $token );
		$this->rebuilder->step( $token );

		$this->assertSame( $this->post_ids, $this->indexed() );
		$this->assertTrue( $this->state->is_complete() );
	}

	/**
	 * An index that was filled while there were no properties answers during the next rebuild: its table
	 * must not show a part of them.
	 *
	 * @return void
	 */
	public function test_filled_empty_table_is_replaced(): void {
		$this->state->mark_complete( microtime( true ) );
		$this->state->mark_incomplete( 'Test.' );

		$this->rebuilder->step( $this->rebuilder->start()->token );

		$this->assertSame( array(), $this->indexed() );
	}

	/**
	 * A problem reported while the rebuild runs is not forgotten at its end.
	 *
	 * @return void
	 */
	public function test_problem_during_a_rebuild_is_kept(): void {
		$this->rebuilder->run( fn () => $this->state->mark_incomplete( 'Test.' ) );
		$this->assertSame( 'Test.', $this->state->problem() );

		$this->rebuilder->run();
		$this->assertTrue( $this->state->is_complete() );
	}

	/**
	 * A missing live table does not stop the rebuild.
	 *
	 * @return void
	 */
	public function test_missing_live_table_is_replaced(): void {
		$this->table->drop( $this->table->name() );

		$this->rebuilder->run();

		$this->assertSame( $this->post_ids, $this->indexed() );
	}

	/**
	 * After direct SQL the rows come from the database, not from the copies in the object cache.
	 *
	 * @return void
	 */
	public function test_rebuild_ignores_cached_copies(): void {
		global $wpdb;

		$post_id = $this->post_ids[0];
		$agency  = self::factory()->term->create_and_get( array( 'taxonomy' => Agency::TAXONOMY ) );

		update_post_meta( $post_id, MetaKey::Price->value, 100 );
		( new RowBuilder() )->build_many( $this->post_ids ); // Fills the object cache.

		$wpdb->update( $wpdb->posts, array( 'post_title' => 'Imported' ), array( 'ID' => $post_id ) );
		$wpdb->update(
			$wpdb->postmeta,
			array( 'meta_value' => 200 ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One property.
			array(
				'post_id'  => $post_id,
				'meta_key' => MetaKey::Price->value, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One property.
			)
		);
		$wpdb->insert(
			$wpdb->term_relationships,
			array(
				'object_id'        => $post_id,
				'term_taxonomy_id' => $agency->term_taxonomy_id,
			)
		);

		$this->rebuilder->run();

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT price, agency_id, search_text FROM %i WHERE post_id = %d', $this->table->name(), $post_id ), ARRAY_A );
		wp_delete_term( $agency->term_id, Agency::TAXONOMY );

		$this->assertSame( array( '200', (string) $agency->term_id ), array( $row['price'], $row['agency_id'] ) );
		$this->assertStringContainsString( 'imported', $row['search_text'] );
	}

	/**
	 * A second rebuild waits for the first one unless forced; the replaced one cannot go on.
	 *
	 * @return void
	 */
	public function test_only_one_rebuild_runs(): void {
		$first = $this->rebuilder->start()->token;

		try {
			$this->rebuilder->start();
			$this->fail( 'The second rebuild has started.' );
		} catch ( RuntimeException $exception ) {
			$this->assertInstanceOf( RebuildRunningException::class, $exception );
		}

		$this->rebuilder->start( true );

		$this->expectException( RebuildReplacedException::class );
		$this->rebuilder->step( $first );
	}

	/**
	 * A batch whose position cannot be saved is a failure, not an endless repetition. The next step repeats it.
	 *
	 * @return void
	 */
	public function test_unsaved_position_is_a_failure(): void {
		global $wpdb;

		$this->rebuilder->run();
		$token = $this->rebuilder->start()->token;

		$failure = $this->fail_with_broken( "`option_name` = '" . IndexRebuilder::RUN_OPTION . "'", fn () => $this->rebuilder->step( $token ) );

		$this->assertSame( 'The position of the index rebuild cannot be saved.', $failure->getMessage() );
		$this->assertSame( '2', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $this->table->build_name() ) ), 'The rows of the batch are written.' );
		$this->assertSame( array( 0, 5, false ), $this->progress() );

		$this->rebuilder->step( $token );
		$this->assertSame( array( 2, 5, false ), $this->progress() );

		$this->rebuilder->step( $token );
		$this->assertTrue( $this->rebuilder->step( $token )->is_done );
		$this->assertSame( $this->post_ids, $this->indexed() );
	}

	/**
	 * A start that cannot be saved returns no token and leaves no table.
	 *
	 * @return void
	 */
	public function test_unsaved_start_is_a_failure(): void {
		$failure = $this->fail_with_broken( "VALUES ('" . IndexRebuilder::RUN_OPTION . "'", fn () => $this->rebuilder->start() );

		$this->assertSame( 'The position of the index rebuild cannot be saved.', $failure->getMessage() );
		$this->assertFalse( $this->table->exists( $this->table->build_name() ) );
		$this->assertNull( $this->rebuilder->progress() );
	}

	/**
	 * A rebuild that cannot be read is neither finished nor missing: a start does not drop its table.
	 *
	 * @return void
	 */
	public function test_unreadable_rebuild_is_not_taken_for_none(): void {
		$token = $this->rebuilder->start()->token;
		$part  = "option_name = '" . IndexRebuilder::RUN_OPTION . "'";

		foreach ( array( fn () => $this->rebuilder->step( $token ), fn () => $this->rebuilder->start(), fn () => $this->rebuilder->start( true ) ) as $code ) {
			$failure = $this->fail_with_broken( $part, $code );

			$this->assertNotInstanceOf( RebuildReplacedException::class, $failure );
			$this->assertStringContainsString( 'cannot be read', $failure->getMessage() );
		}

		$this->with_broken_queries(
			$part,
			function () use ( $token ): void {
				$this->assertNull( $this->rebuilder->progress() );
				$this->assertFalse( $this->rebuilder->discard( $token ) );
			}
		);

		$this->assertTrue( $this->table->exists( $this->table->build_name() ) );
		$this->rebuilder->step( $token );
		$this->assertSame( array( 2, 5, false ), $this->progress() );
	}

	/**
	 * The error of an earlier query of somebody else does not concern the rebuild.
	 *
	 * @return void
	 */
	public function test_error_of_another_query_is_ignored(): void {
		global $wpdb;

		$break = static function () use ( $wpdb ): void {
			$suppressed = $wpdb->suppress_errors( true );
			$wpdb->query( 'SELECT ID FROM mbre_missing' );
			$wpdb->suppress_errors( $suppressed );
		};

		$break();
		$this->assertNotSame( '', $wpdb->last_error );
		$this->assertNull( $this->rebuilder->progress() );

		$break();
		$token = $this->rebuilder->start()->token;

		$break();
		$this->assertSame( $token, $this->rebuilder->progress()?->token );

		// Only here nothing else clears the old error: start() and discard() ask for the lock first.
		$run    = get_option( IndexRebuilder::RUN_OPTION );
		$answer = static fn (): array => $run;
		add_filter( 'pre_option_' . IndexRebuilder::RUN_OPTION, $answer );
		$break();
		$progress = $this->rebuilder->progress();
		remove_filter( 'pre_option_' . IndexRebuilder::RUN_OPTION, $answer );
		$this->assertSame( $token, $progress?->token, 'A plugin answers without a query.' );
	}

	/**
	 * While the record of a rebuild cannot be deleted, its table stays: the rebuild can go on.
	 *
	 * @return void
	 */
	public function test_rebuild_that_cannot_be_deleted_keeps_its_table(): void {
		$token  = $this->rebuilder->start()->token;
		$delete = "DELETE FROM `{$GLOBALS['wpdb']->options}`";

		$failure = $this->fail_with_broken( $delete, fn () => $this->rebuilder->start( true ) );
		$this->assertSame( 'The old index rebuild cannot be removed.', $failure->getMessage() );
		$this->assertTrue( $this->table->exists( $this->table->build_name() ) );

		$this->with_broken_queries( $delete, fn () => $this->assertFalse( $this->rebuilder->discard( $token ) ) );
		$this->assertTrue( $this->table->exists( $this->table->build_name() ) );

		$this->rebuilder->step( $token );
		$this->assertSame( array( 2, 5, false ), $this->progress() );
	}

	/**
	 * A forced start that fails has ended the old rebuild: the next start needs no force, and the old one touches nothing.
	 *
	 * @return void
	 */
	public function test_failed_forced_start_leaves_no_rebuild(): void {
		$old = $this->rebuilder->start()->token;
		$this->fail_with_broken( 'CREATE TABLE', fn () => $this->rebuilder->start( true ) );

		$new = $this->rebuilder->start()->token;

		try {
			$this->rebuilder->step( $old );
			$this->fail( 'The old rebuild goes on.' );
		} catch ( RuntimeException $exception ) {
			$this->assertInstanceOf( RebuildReplacedException::class, $exception );
		}

		$this->assertTrue( $this->rebuilder->discard( $old ) );
		$this->assertSame( $new, $this->rebuilder->progress()?->token );
		$this->assertTrue( $this->table->exists( $this->table->build_name() ) );
	}

	/**
	 * A failed rebuild is removed only under the lock. The caller learns when somebody else holds it.
	 *
	 * @return void
	 */
	public function test_discard_tells_whether_it_could(): void {
		$token = $this->rebuilder->start()->token;
		$waits = array();
		$busy  = static function ( string $query ) use ( &$waits ): string {
			if ( ! str_contains( $query, 'GET_LOCK' ) ) {
				return $query;
			}

			$waits[] = (int) substr( $query, (int) strrpos( $query, ',' ) + 1 );

			return 'SELECT 0';
		};

		add_filter( 'query', $busy );

		try {
			$is_gone = $this->rebuilder->discard( $token );
		} finally {
			remove_filter( 'query', $busy );
		}

		$this->assertFalse( $is_gone );
		$this->assertSame( array( 5 ), $waits );
		$this->assertSame( $token, $this->rebuilder->progress()?->token );

		$this->assertTrue( $this->rebuilder->discard( $token ) );
		$this->assertNull( $this->rebuilder->progress() );
		$this->assertFalse( $this->is_locked() );
	}

	/**
	 * A property that cannot be built is left out, also when it is alone in the last batch. The next rebuild forgets it.
	 *
	 * @testWith [1]
	 *           [4]
	 *
	 * @param int $index Position of the broken property.
	 * @return void
	 */
	public function test_property_that_cannot_be_built_is_left_out( int $index ): void {
		$bad      = $this->post_ids[ $index ];
		$progress = null;
		$messages = $this->log_of(
			function () use ( $bad, &$progress ): void {
				$progress = $this->run_with_broken( array( $bad ) );
			}
		);

		$this->assertTrue( $progress?->is_done );
		$this->assertSame( array( $bad ), $progress->skipped );
		$this->assertSame( array( $bad ), $this->state->skipped() );
		$this->assertSame( array_values( array_diff( $this->post_ids, array( $bad ) ) ), $this->indexed() );
		$this->assertTrue( $this->state->is_complete() );
		$this->assertStringContainsString( "property $bad could not be indexed: TypeError: Wrong type. in " . __FILE__, $messages );

		$this->rebuilder->run();
		$this->assertSame( array(), $this->table->missing( $this->state->skipped() ) );
		$this->assertSame( $this->post_ids, $this->indexed() );
	}

	/**
	 * A failure that is over before the properties are tried one by one leaves none out.
	 *
	 * @return void
	 */
	public function test_short_failure_of_a_batch_leaves_nothing_out(): void {
		$count = $this->with_broken_queries( 'INSERT INTO `' . $this->table->build_name(), fn () => $this->rebuilder->run(), 1, 1 );

		$this->assertGreaterThan( 1, $count );
		$this->assertSame( array(), $this->state->skipped() );
		$this->assertSame( $this->post_ids, $this->indexed() );
	}

	/**
	 * A catalog without properties is no failure.
	 *
	 * @return void
	 */
	public function test_empty_catalog_is_rebuilt(): void {
		$this->rebuilder->run();

		foreach ( $this->post_ids as $post_id ) {
			wp_trash_post( $post_id );
		}

		$this->assertTrue( $this->rebuilder->run()->is_done );
		$this->assertSame( array(), $this->indexed() );
	}

	/**
	 * A row that the synchronization has written earlier does not prove that the database still takes rows.
	 *
	 * @return void
	 */
	public function test_row_that_was_there_does_not_prove_that_the_database_works(): void {
		global $wpdb;

		$this->rebuilder->run();

		$first     = $this->post_ids[0];
		$rebuilder = new IndexRebuilder( $this->table, $this->state, new RowBuilder(), 10 );
		$token     = $rebuilder->start()->token;
		$insert    = 'INSERT INTO `' . $this->table->build_name();
		$this->table->write( $this->table->build_name(), ( new RowBuilder() )->build_many( array( $first ) ) );

		$break   = static fn ( string $query ): string => str_starts_with( $query, $insert ) && ( ! str_contains( $query, "VALUES ($first, " ) || str_contains( $query, '), (' ) ) ? 'SELECT ID FROM mbre_missing' : $query;
		$message = '';
		add_filter( 'query', $break );
		$suppressed = $wpdb->suppress_errors( true );

		$this->log_of(
			static function () use ( $rebuilder, $token, &$message ): void {
				try {
					$rebuilder->step( $token );
				} catch ( RuntimeException $exception ) {
					$message = $exception->getMessage();
				}
			}
		);
		$wpdb->suppress_errors( $suppressed );
		remove_filter( 'query', $break );

		$this->assertSame( 'A batch of the new index cannot be written.', $message );
		$this->assertSame( $this->post_ids, $this->indexed() );
	}

	/**
	 * Without the list of the properties left out nobody would learn that they are missing: the old index stays.
	 *
	 * @return void
	 */
	public function test_unsaved_list_of_properties_left_out_is_a_failure(): void {
		global $wpdb;

		$this->rebuilder->run();
		$break   = static fn ( string $query ): string => preg_match( '/^(INSERT|UPDATE).*mbre_index_skipped/s', $query ) ? 'SELECT ID FROM mbre_missing' : $query;
		$message = '';
		add_filter( 'query', $break );
		$suppressed = $wpdb->suppress_errors( true );

		$this->log_of(
			function () use ( &$message ): void {
				try {
					$this->run_with_broken( array( $this->post_ids[1] ) );
				} catch ( Throwable $exception ) {
					$message = $exception->getMessage();
				}
			}
		);
		$wpdb->suppress_errors( $suppressed );
		remove_filter( 'query', $break );

		$this->assertSame( 'The list of the properties left out cannot be saved.', $message );
		$this->assertSame( $this->post_ids, $this->indexed() );
	}

	/**
	 * A rebuild that fails at the end does not forget the properties that the old index still lacks.
	 *
	 * @return void
	 */
	public function test_failed_swap_keeps_the_list_of_the_old_index(): void {
		$bad = $this->post_ids[1];
		$this->log_of( fn () => $this->run_with_broken( array( $bad ) ) );

		$this->log_of( fn () => $this->fail_with_broken( 'RENAME TABLE', fn () => $this->rebuilder->run() ) );

		$this->assertNotContains( $bad, $this->indexed() );
		$this->assertSame( array( $bad ), $this->table->missing( $this->state->skipped() ) );
	}

	/**
	 * A row that the database rejects is left out when it takes others of the same batch.
	 *
	 * @return void
	 */
	public function test_rejected_row_is_left_out(): void {
		$bad      = $this->post_ids[1];
		$messages = $this->log_of( fn () => $this->with_broken_queries( "($bad, ", fn () => $this->rebuilder->run() ) );

		$this->assertSame( array( $bad ), $this->state->skipped() );
		$this->assertSame( array_values( array_diff( $this->post_ids, array( $bad ) ) ), $this->indexed() );
		$this->assertTrue( $this->state->is_complete() );
		$this->assertMatchesRegularExpression( "/property $bad could not be indexed: .*mbre_missing/", $messages );
	}

	/**
	 * When the database takes no row of a batch, the data is not to blame: the rebuild fails and the old index stays.
	 *
	 * @testWith [false]
	 *           [true]
	 *
	 * @param bool $is_last Whether only the row that is alone in the last batch is rejected.
	 * @return void
	 */
	public function test_batch_without_a_written_row_is_a_failure( bool $is_last ): void {
		$this->rebuilder->run();

		$exception = null;
		$messages  = $this->log_of(
			function () use ( $is_last, &$exception ): void {
				$exception = $this->fail_with_broken( $is_last ? "({$this->post_ids[4]}, " : 'INSERT INTO `' . $this->table->build_name(), fn () => $this->rebuilder->run() );
			}
		);

		$this->assertStringContainsString( 'property ' . $this->post_ids[ $is_last ? 4 : 0 ] . ' could not be indexed: ', $messages );
		$this->assertSame( 'A batch of the new index cannot be written.', $exception?->getMessage() );
		$this->assertSame( $this->post_ids, $this->indexed() );
		$this->assertSame( array(), $this->state->skipped() );
		$this->assertNull( $this->rebuilder->progress() );
	}

	/**
	 * Many broken properties are a mistake in code or a broken database: the rebuild fails with the first cause.
	 *
	 * @testWith [10, true]
	 *           [11, false]
	 *
	 * @param int  $count      Number of the broken properties.
	 * @param bool $is_rebuilt Whether the new index is expected to replace the old one.
	 * @return void
	 */
	public function test_number_of_properties_left_out_is_limited( int $count, bool $is_rebuilt ): void {
		$this->extra_ids = self::factory()->post->create_many( 10, array( 'post_type' => Property::POST_TYPE ) );
		$post_ids        = array( ...$this->post_ids, ...$this->extra_ids );
		$bad             = array_slice( $post_ids, 2, $count );
		$message         = '';
		$this->rebuilder->run();

		$messages = $this->log_of(
			function () use ( $bad, &$message ): void {
				try {
					$this->run_with_broken( $bad );
				} catch ( TypeError $error ) {
					$message = $error->getMessage();
				}
			}
		);

		$this->assertSame( $count, preg_match_all( '/property \d+ could not be indexed: TypeError/', $messages ) );
		$this->assertSame( $is_rebuilt ? '' : 'Wrong type.', $message );
		$this->assertSame( $is_rebuilt ? array_values( array_diff( $post_ids, $bad ) ) : $post_ids, $this->indexed() );
		$this->assertSame( $is_rebuilt ? $bad : array(), $this->state->skipped() );
	}

	/**
	 * An empty index never replaces a filled one, however small the catalog is.
	 *
	 * @return void
	 */
	public function test_index_without_any_property_is_a_failure(): void {
		$this->rebuilder->run();
		$message = '';

		$this->log_of(
			function () use ( &$message ): void {
				try {
					$this->run_with_broken( $this->post_ids );
				} catch ( Throwable $exception ) {
					$message = $exception->getMessage();
				}
			}
		);

		$this->assertStringStartsWith( 'No property could be indexed.', $message );
		$this->assertSame( $this->post_ids, $this->indexed() );
	}

	/**
	 * A failed read is not the fault of the property, whatever error follows it and in whichever attempt.
	 *
	 * @testWith [1, false]
	 *           [2, false]
	 *           [1, true]
	 *           [2, true]
	 *
	 * @param int  $attempt           Attempt to build the property that meets the failure.
	 * @param bool $is_about_language Whether Polylang cannot read its languages, instead of a failed query.
	 * @return void
	 *
	 * @throws Throwable Never: the test catches it.
	 */
	public function test_failed_read_is_not_a_broken_property( int $attempt, bool $is_about_language ): void {
		global $wpdb;

		$this->rebuilder->run();

		$bad   = $this->post_ids[1];
		$calls = 0;
		$break = static function ( mixed $value, int $id ) use ( $wpdb, $bad, $attempt, $is_about_language, &$calls ): mixed {
			if ( $id !== $bad ) {
				return $value;
			}

			++$calls;

			if ( $calls === $attempt && $is_about_language ) {
				throw new LanguagesLostException( 'Test.' );
			}

			if ( $calls === $attempt ) {
				$wpdb->query( 'SELECT ID FROM mbre_missing' );
			}

			throw new TypeError( 'Test.' );
		};

		$is_failed  = false;
		$suppressed = $wpdb->suppress_errors( true );
		add_filter( 'get_post_metadata', $break, 10, 2 );

		try {
			$this->rebuilder->run();
		} catch ( Throwable ) {
			$is_failed = true;
		} finally {
			remove_filter( 'get_post_metadata', $break );
			$wpdb->suppress_errors( $suppressed );
		}

		$this->assertTrue( $is_failed );
		$this->assertSame( $attempt, $calls );
		$this->assertSame( $this->post_ids, $this->indexed() );
	}

	/**
	 * A failed rebuild leaves nothing behind: the next one starts at once.
	 *
	 * @return void
	 */
	public function test_failed_rebuild_is_discarded(): void {
		$failure = static function (): void {
			throw new RuntimeException( 'Test.' );
		};

		try {
			$this->rebuilder->run( $failure );
			$this->fail( 'The failure is hidden.' );
		} catch ( RuntimeException $exception ) {
			$this->assertSame( 'Test.', $exception->getMessage() );
		}

		$this->assertNull( $this->rebuilder->progress() );
		$this->assertFalse( $this->table->exists( $this->table->build_name() ) );
		$this->assertTrue( $this->rebuilder->run()->is_done );
	}

	/**
	 * A property protected during a rebuild leaves the second table too, even when the meta of another one cannot be read.
	 *
	 * @return void
	 */
	public function test_protected_property_leaves_a_running_rebuild_without_meta(): void {
		global $wpdb;

		$this->rebuilder->run();
		$token = $this->rebuilder->start()->token;
		$this->rebuilder->step( $token );

		$sync = $this->new_sync();
		wp_update_post(
			array(
				'ID'            => $this->post_ids[0],
				'post_password' => 'secret',
			)
		);
		update_post_meta( $this->post_ids[1], MetaKey::Price->value, 5 );

		$old_log = ini_set( 'error_log', '/dev/null' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Keeps the message out of the test output.

		try {
			// Twice for both properties, then for the edited one alone.
			$this->assertSame( 3, $this->with_broken_queries( "FROM $wpdb->postmeta", array( $sync, 'flush' ) ) );
		} finally {
			ini_set( 'error_log', (string) $old_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restores the setting.
		}

		$this->assertSame( array_slice( $this->post_ids, 1 ), $this->indexed() );

		$this->rebuilder->step( $token );
		$this->rebuilder->step( $token );
		$this->assertSame( array_slice( $this->post_ids, 1 ), $this->indexed() );
	}

	/**
	 * A change reaches the second table also when the database does not tell whether that table exists.
	 *
	 * @return void
	 */
	public function test_change_reaches_a_rebuild_that_cannot_be_looked_for(): void {
		global $wpdb;

		$this->rebuilder->run();
		$token = $this->rebuilder->start()->token;
		$this->rebuilder->step( $token );

		$sync = $this->new_sync();
		update_post_meta( $this->post_ids[0], MetaKey::Price->value, 5 );
		$this->assertGreaterThan( 0, $this->with_broken_queries( 'SHOW TABLES', array( $sync, 'flush' ) ) );

		while ( ! $this->rebuilder->step( $token )->is_done ) {
			continue;
		}

		$this->assertSame( '5', $wpdb->get_var( $wpdb->prepare( 'SELECT price FROM %i WHERE post_id = %d', $this->table->name(), $this->post_ids[0] ) ) );
	}

	/**
	 * A change that may have missed the second table leaves the index incomplete.
	 *
	 * @return void
	 */
	public function test_change_that_may_miss_a_rebuild_is_reported(): void {
		$this->rebuilder->run();
		$this->rebuilder->start();

		$sync = $this->new_sync();
		update_post_meta( $this->post_ids[0], MetaKey::Price->value, 5 );
		$old_log = ini_set( 'error_log', '/dev/null' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Keeps the message out of the test output.

		try {
			$this->with_broken_queries( 'SHOW TABLES', fn () => $this->with_broken_queries( "REPLACE INTO `{$this->table->build_name()}`", array( $sync, 'flush' ) ) );
		} finally {
			ini_set( 'error_log', (string) $old_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restores the setting.
		}

		$this->assertFalse( $this->state->is_complete() );
		$this->assertTrue( $this->state->is_filled() );
	}

	/**
	 * A rebuild ends in place also when the database does not tell which tables exist.
	 *
	 * @return void
	 */
	public function test_rebuild_does_not_depend_on_looking_for_the_tables(): void {
		$this->rebuilder->run();
		$this->table->delete( $this->table->name(), $this->post_ids );

		$this->assertGreaterThan( 0, $this->with_broken_queries( 'SHOW TABLES', fn () => $this->rebuilder->run() ) );

		$this->assertSame( $this->post_ids, $this->indexed() );
		$this->assertTrue( $this->state->is_complete() );
	}

	/**
	 * A table that cannot be read is not empty: the rebuild fills a second one, and outdated rows do not stay.
	 *
	 * @return void
	 */
	public function test_unreadable_table_is_not_filled_directly(): void {
		$this->table->write( $this->table->name(), array( $this->row( PHP_INT_MAX ) ) );
		$this->state->mark_not_filled();

		$this->with_broken_queries( "FROM `{$this->table->name()}`", array( $this->rebuilder, 'start' ) );
		$token = get_option( IndexRebuilder::RUN_OPTION )['token'];

		$this->assertTrue( $this->table->exists( $this->table->build_name() ) );

		while ( ! $this->rebuilder->step( $token )->is_done ) {
			continue;
		}

		$this->assertSame( $this->post_ids, $this->indexed() );
	}

	/**
	 * Data that cannot be read is not missing data: the step writes nothing, fails and can be repeated.
	 *
	 * @dataProvider provide_failed_reads
	 *
	 * @param bool   $is_direct Whether the live table is filled directly.
	 * @param string $part      Part of the query that fails.
	 * @param string $message   Expected message.
	 * @param string $broken    Query sent instead.
	 * @return void
	 */
	public function test_failed_read_does_not_end_the_rebuild( bool $is_direct, string $part, string $message, string $broken = 'SELECT ID FROM mbre_missing' ): void {
		global $wpdb;

		$this->agency_id = self::factory()->term->create( array( 'taxonomy' => Agency::TAXONOMY ) );

		foreach ( $this->post_ids as $post_id ) {
			update_post_meta( $post_id, MetaKey::Price->value, 90000 );
			wp_set_object_terms( $post_id, $this->agency_id, Agency::TAXONOMY );
		}

		if ( $is_direct ) {
			$this->state->mark_not_filled();
		} else {
			$this->rebuilder->run();
			$this->state->mark_incomplete( 'Test.' );
		}

		$token = $this->rebuilder->start( false, true )->token;
		$this->assertSame( ! $is_direct, $this->table->exists( $this->table->build_name() ) );

		$this->rebuilder->step( $token );
		$before  = $this->indexed();
		$rebuilt = did_action( 'mbre_index_rebuilt' );

		$breaker    = static fn ( string $query ): string => str_contains( $query, $part ) ? $broken : $query;
		$suppressed = $wpdb->suppress_errors( true );
		add_filter( 'query', $breaker );

		try {
			$this->rebuilder->step( $token );
			$this->fail( 'The failure is hidden.' );
		} catch ( RuntimeException $exception ) {
			$this->assertSame( $message, $exception->getMessage() );
		} finally {
			remove_filter( 'query', $breaker );
			$wpdb->suppress_errors( $suppressed );
		}

		$this->assertSame( $rebuilt, did_action( 'mbre_index_rebuilt' ) );
		$this->assertSame( $before, $this->indexed() );
		$this->assertSame( $is_direct ? IndexState::NOT_FILLED : 'Test.', $this->state->problem() );
		$this->assertSame( array( 2, 5, false ), $this->progress() );

		$this->rebuilder->step( $token );
		$this->assertTrue( $this->rebuilder->step( $token )->is_done );
		$this->assertSame( $this->post_ids, $this->indexed() );
		$this->assertSame(
			array( array( '90000', (string) $this->agency_id ) ),
			$wpdb->get_results( $wpdb->prepare( 'SELECT DISTINCT price, agency_id FROM %i', $this->table->name() ), ARRAY_N )
		);
		$this->assertTrue( $this->state->is_complete() );
	}

	/**
	 * Provides the failures. After a lost connection WordPress may leave no error message.
	 *
	 * @return array<string, array{0: bool, 1: string, 2: string, 3?: string}>
	 */
	public static function provide_failed_reads(): array {
		$next = array( 'ORDER BY ID LIMIT', 'The next properties cannot be read.' );
		$rows = 'The posts, the meta or the terms of the properties cannot be read.';

		return array(
			'properties, second table'     => array( false, ...$next ),
			'properties, live table'       => array( true, ...$next ),
			'properties, no error message' => array( false, ...$next, '' ),
			'posts, second table'          => array( false, "FROM {$GLOBALS['wpdb']->posts} WHERE ID", $rows ),
			'posts, live table'            => array( true, "FROM {$GLOBALS['wpdb']->posts} WHERE ID", $rows ),
			'meta, second table'           => array( false, 'FROM ' . $GLOBALS['wpdb']->postmeta, $rows ),
			'meta, live table'             => array( true, 'FROM ' . $GLOBALS['wpdb']->postmeta, $rows ),
			'terms, second table'          => array( false, 'tr.object_id', $rows ),
			'terms, live table'            => array( true, 'tr.object_id', $rows ),
		);
	}

	/**
	 * A rebuild without a step for a while counts as abandoned and is replaced.
	 *
	 * @return void
	 */
	public function test_abandoned_rebuild_is_replaced(): void {
		$first = $this->rebuilder->start()->token;

		$run            = get_option( IndexRebuilder::RUN_OPTION );
		$run['updated'] = time() - IndexRebuilder::ABANDONED_AFTER - 1;
		update_option( IndexRebuilder::RUN_OPTION, $run );

		$this->assertTrue( $this->rebuilder->progress()->is_abandoned );
		$this->assertNotSame( $first, $this->rebuilder->start()->token );
	}

	/**
	 * A new schema version stops a running rebuild.
	 *
	 * @return void
	 */
	public function test_schema_change_stops_a_rebuild(): void {
		$token = $this->rebuilder->start()->token;
		delete_option( IndexSchema::VERSION_OPTION );
		( new IndexSchema( $this->table, $this->state ) )->ensure();

		$this->assertFalse( $this->table->exists( $this->table->build_name() ) );

		$this->expectException( RuntimeException::class );
		$this->rebuilder->step( $token );
	}

	/**
	 * Builds a rebuild service with batches of two properties.
	 *
	 * @return IndexRebuilder
	 */
	private function new_rebuilder(): IndexRebuilder {
		return new IndexRebuilder( $this->table, $this->state, new RowBuilder(), 2 );
	}

	/**
	 * Runs a rebuild while the meta of some properties throws an error.
	 *
	 * @param array<int, int> $post_ids Property IDs.
	 * @return RebuildProgress
	 *
	 * @throws TypeError When the rebuild passes it on.
	 */
	private function run_with_broken( array $post_ids ): RebuildProgress {
		$break = static fn ( mixed $value, int $id ): mixed => in_array( $id, $post_ids, true ) ? throw new TypeError( 'Wrong type.' ) : $value;
		add_filter( 'get_post_metadata', $break, 10, 2 );

		try {
			return $this->rebuilder->run();
		} finally {
			remove_filter( 'get_post_metadata', $break );
		}
	}

	/**
	 * Runs code that has to fail while queries with a given part do.
	 *
	 * @param string   $part Part of the queries.
	 * @param callable $code Code to run.
	 * @return RuntimeException
	 */
	private function fail_with_broken( string $part, callable $code ): RuntimeException {
		try {
			$this->with_broken_queries( $part, $code );
		} catch ( RuntimeException $exception ) {
			return $exception;
		}

		$this->fail( 'The failure is hidden.' );
	}

	/**
	 * Registers a synchronization.
	 *
	 * @return IndexSync
	 */
	private function new_sync(): IndexSync {
		$sync = new IndexSync( $this->table, $this->state, new RowBuilder() );
		$sync->register();

		return $sync;
	}

	/**
	 * Returns the stored progress.
	 *
	 * @return array{int, int, bool}
	 */
	private function progress(): array {
		$progress = $this->new_rebuilder()->progress();

		return array( $progress->processed, $progress->total, $progress->is_abandoned );
	}

	/**
	 * Checks whether a table lock of this connection is held.
	 *
	 * @return bool
	 */
	private function is_locked(): bool {
		global $wpdb;

		return null !== $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK(%s)', 'mbre_index_' . md5( DB_NAME . '.' . $this->table->name() ) ) );
	}

	/**
	 * Returns the indexed property IDs.
	 *
	 * @phpstan-impure
	 *
	 * @return array<int, int>
	 */
	private function indexed(): array {
		global $wpdb;

		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT post_id FROM %i ORDER BY post_id', $this->table->name() ) ) );
	}

	/**
	 * Builds a row of a property that does not exist.
	 *
	 * @param int $post_id Property ID.
	 * @return array<string, int|string>
	 */
	private function row( int $post_id ): array {
		return array(
			'post_id'      => $post_id,
			'published_at' => '2026-12-01 10:00:00',
		);
	}
}
