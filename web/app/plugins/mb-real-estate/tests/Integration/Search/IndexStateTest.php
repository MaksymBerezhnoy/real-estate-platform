<?php
/**
 * Tests for the index completeness.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Search;

use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\PropertySearch;
use MB\RealEstate\Search\SearchCriteria;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The database is what other processes see.

/**
 * Completeness tests: when the search may answer from the index.
 */
final class IndexStateTest extends WP_UnitTestCase {

	private const FILLED_OPTION = 'mbre_index_filled';

	/**
	 * A site that has no flag yet, because the plugin was just updated, is judged by its stored problem.
	 *
	 * @dataProvider provide_old_problems
	 *
	 * @param string|null $problem     Stored problem, null for a complete index.
	 * @param bool        $can_answer Whether the search may answer.
	 * @return void
	 */
	public function test_update_from_a_version_without_the_flag( ?string $problem, bool $can_answer ): void {
		$this->store_old_problem( $problem );

		$this->assertSame( $can_answer, $this->can_search() );
	}

	/**
	 * A new problem does not change whether an updated site may answer.
	 *
	 * @dataProvider provide_old_problems
	 *
	 * @param string|null $problem     Stored problem, null for a complete index.
	 * @param bool        $can_answer Whether the search may answer.
	 * @return void
	 */
	public function test_new_problem_after_an_update( ?string $problem, bool $can_answer ): void {
		foreach ( array( 'A failed write.', IndexState::GAVE_UP . 'Test.' ) as $new_problem ) {
			$this->store_old_problem( $problem );
			( new IndexState() )->mark_incomplete( $new_problem );

			$this->assertSame( $can_answer, $this->can_search(), $new_problem );
		}
	}

	/**
	 * Provides the problems that a version without the flag could store.
	 *
	 * @return array<string, array{string|null, bool}>
	 */
	public static function provide_old_problems(): array {
		return array(
			'complete'       => array( null, true ),
			'failed write'   => array( 'Some changed properties could not be updated.', true ),
			'not filled yet' => array( IndexState::NOT_FILLED, false ),
			'gave up'        => array( 'The background filling gave up: A batch of the new index cannot be written.', false ),
		);
	}

	/**
	 * A later problem does not hide that the repair gave up: only a finished rebuild or a new table does.
	 *
	 * @return void
	 */
	public function test_giving_up_outlives_the_next_problem(): void {
		$state = new IndexState();
		$state->mark_complete( microtime( true ) );
		$state->mark_incomplete( 'A failed write.' );
		$this->assertFalse( $state->has_given_up() );

		$state->mark_incomplete( IndexState::GAVE_UP . 'Test.' );
		$started = microtime( true );
		$state->mark_incomplete( 'A failed write.' );
		$this->assertTrue( $state->has_given_up() );
		$this->assertSame( 'A failed write.', $state->problem() );

		// The write failed during this rebuild.
		$state->mark_complete( $started );
		$this->assertFalse( $state->has_given_up() );
		$this->assertSame( 'A failed write.', $state->problem() );
		$this->assertGreaterThanOrEqual( (int) $started, $state->problem_timestamp() );

		$state->mark_incomplete( IndexState::GAVE_UP . 'Test.' );
		$state->mark_not_filled();
		$this->assertFalse( $state->has_given_up() );
	}

	/**
	 * A process that has read the options before the filling ended does not take the flag back.
	 *
	 * @return void
	 */
	public function test_outdated_problem_does_not_replace_the_flag(): void {
		global $wpdb;

		$this->store_old_problem( IndexState::NOT_FILLED );
		$this->assertFalse( $this->can_search() );

		// Another process ends the filling.
		$wpdb->delete( $wpdb->options, array( 'option_name' => 'mbre_index_incomplete' ) );
		$wpdb->insert(
			$wpdb->options,
			array(
				'option_name'  => self::FILLED_OPTION,
				'option_value' => '1',
				'autoload'     => 'on',
			)
		);

		( new IndexState() )->mark_incomplete( 'A failed write.' );

		$this->assertTrue( $this->can_search() );
	}

	/**
	 * The problem of a new table is enough to refuse, whatever the flag says: it may not have been
	 * saved, or a version without the flag has created the table.
	 *
	 * @return void
	 */
	public function test_new_table_is_never_searched(): void {
		update_option( self::FILLED_OPTION, 1 );
		( new IndexState() )->mark_incomplete( IndexState::NOT_FILLED );

		$this->assertFalse( $this->can_search() );

		( new IndexState() )->mark_incomplete( 'A failed write.' );
		$this->assertFalse( $this->can_search(), 'The next problem does not open the table.' );
	}

	/**
	 * A process that has read the options while a rebuild was ending does not take the flag back.
	 *
	 * @return void
	 */
	public function test_outdated_contradiction_does_not_replace_the_flag(): void {
		global $wpdb;

		update_option( self::FILLED_OPTION, 1 );
		( new IndexState() )->mark_incomplete( IndexState::NOT_FILLED );
		update_option( self::FILLED_OPTION, 1 );
		$this->assertFalse( $this->can_search() );

		// The rebuild removes the problem.
		$wpdb->delete( $wpdb->options, array( 'option_name' => 'mbre_index_incomplete' ) );
		( new IndexState() )->mark_incomplete( 'A failed write.' );

		$this->assertTrue( $this->can_search() );
	}

	/**
	 * An index that is not filled is never complete, also without a stored problem.
	 *
	 * @return void
	 */
	public function test_not_filled_is_a_problem(): void {
		delete_option( 'mbre_index_incomplete' );
		update_option( self::FILLED_OPTION, 0 );

		$this->assertFalse( ( new IndexState() )->is_complete() );
		$this->assertSame( IndexState::NOT_FILLED, ( new IndexState() )->problem() );
	}

	/**
	 * The flag is stored although this process still has the value that another one has replaced.
	 *
	 * @return void
	 */
	public function test_outdated_cache_does_not_lose_the_flag(): void {
		global $wpdb;

		$state = new IndexState();
		$state->mark_complete( microtime( true ) );
		$this->assertTrue( $this->can_search() );

		$this->assertSame( 1, $wpdb->update( $wpdb->options, array( 'option_value' => '0' ), array( 'option_name' => self::FILLED_OPTION ) ) );
		$state->mark_complete( microtime( true ) );

		$this->assertSame( '1', $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::FILLED_OPTION ) ) );
	}

	/**
	 * A problem reported while the end of a rebuild removes the old one is not lost with it.
	 *
	 * @return void
	 */
	public function test_problem_reported_while_the_old_one_is_removed_stays(): void {
		( new IndexState() )->mark_incomplete( 'An old problem.' );

		$this->run_before_query( 'DELETE', fn () => ( new IndexState() )->mark_incomplete( 'A new problem.' ), fn () => ( new IndexState() )->mark_complete( microtime( true ) ) );

		$this->assertSame( 'A new problem.', ( new IndexState() )->problem() );
		$this->assertTrue( $this->can_search() );
	}

	/**
	 * A problem that replaces an old one is stored also when a rebuild removes the old one right before.
	 *
	 * @return void
	 */
	public function test_problem_is_stored_when_the_old_one_disappears(): void {
		global $wpdb;

		( new IndexState() )->mark_incomplete( 'An old problem.' );

		$this->run_before_query( 'UPDATE', fn () => $wpdb->delete( $wpdb->options, array( 'option_name' => IndexState::OPTION ) ), fn () => ( new IndexState() )->mark_incomplete( 'A new problem.' ) );

		wp_cache_delete( 'alloptions', 'options' );
		$this->assertSame( 'A new problem.', ( new IndexState() )->problem() );
	}

	/**
	 * A persistent cache may still hold the old problem under its own key. The new one is stored all the same.
	 *
	 * @return void
	 */
	public function test_problem_is_stored_when_the_cache_holds_the_old_one(): void {
		global $wpdb;

		( new IndexState() )->mark_incomplete( 'An old problem.' );

		$this->run_before_query(
			'UPDATE',
			static function () use ( $wpdb ): void {
				$wpdb->delete( $wpdb->options, array( 'option_name' => IndexState::OPTION ) );
				wp_cache_set( IndexState::OPTION, maybe_serialize( array( 'reason' => 'An old problem.' ) ), 'options' );
			},
			fn () => ( new IndexState() )->mark_incomplete( 'A new problem.' )
		);

		$this->assertStringContainsString( 'A new problem.', (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", IndexState::OPTION ) ) );
	}

	/**
	 * A removed problem that is left in a persistent cache does not outlive the next rebuild.
	 *
	 * @return void
	 */
	public function test_cached_problem_is_forgotten(): void {
		delete_option( IndexState::OPTION );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_set( IndexState::OPTION, maybe_serialize( array( 'reason' => 'An old problem.' ) ), 'options' );
		$this->assertFalse( ( new IndexState() )->is_complete() );

		( new IndexState() )->mark_complete( microtime( true ) );

		$this->assertTrue( ( new IndexState() )->is_complete() );
	}

	/**
	 * A problem damaged in the database is removed by the next rebuild too.
	 *
	 * @testWith ["a:1:{s:6:\"reason\";s:9:\"Test.\";}"]
	 *           [""]
	 *
	 * @param string $value Stored value: after a search and replace, or emptied by hand.
	 * @return void
	 */
	public function test_unreadable_problem_is_removed( string $value ): void {
		global $wpdb;

		( new IndexState() )->mark_incomplete( 'Test.' );
		$this->assertSame( 1, $wpdb->update( $wpdb->options, array( 'option_value' => $value ), array( 'option_name' => IndexState::OPTION ) ) );
		wp_cache_delete( 'alloptions', 'options' );
		$this->assertFalse( ( new IndexState() )->is_complete() );

		( new IndexState() )->mark_complete( microtime( true ) );

		$this->assertTrue( ( new IndexState() )->is_complete() );
	}

	/**
	 * The message of an exception may hold anything. WordPress does not save invalid UTF-8, and the problem would be lost.
	 *
	 * @return void
	 */
	public function test_any_message_can_be_stored(): void {
		( new IndexState() )->mark_complete( microtime( true ) );
		( new IndexState() )->mark_incomplete( "Cause: \xC3\x28 " . str_repeat( 'ї', 5000 ) );
		wp_cache_flush();

		$problem = (string) ( new IndexState() )->problem();
		$this->assertStringStartsWith( 'Cause: ', $problem );
		$this->assertStringEndsWith( 'ї', $problem );
		$this->assertTrue( wp_is_valid_utf8( $problem ) );
		$this->assertSame( 500, mb_strlen( $problem ) );
	}

	/**
	 * The time of the last problem is known until the index is complete.
	 *
	 * @return void
	 */
	public function test_time_of_the_problem(): void {
		$state = new IndexState();
		$state->mark_incomplete( 'Test.' );
		$this->assertEqualsWithDelta( time(), $state->problem_timestamp(), 2 );

		update_option( IndexState::OPTION, 'text' );
		$this->assertNull( $state->problem_timestamp() );

		$state->mark_complete( microtime( true ) );
		$this->assertNull( $state->problem_timestamp() );
	}

	/**
	 * Runs code while another process does something right before a query that changes the problem.
	 *
	 * @param string   $type   Beginning of the query.
	 * @param callable $change Work of the other process.
	 * @param callable $code   Code to run.
	 * @return void
	 */
	private function run_before_query( string $type, callable $change, callable $code ): void {
		$once = static function ( string $query ) use ( &$once, $type, $change ): string {
			if ( str_starts_with( $query, $type ) && str_contains( $query, IndexState::OPTION ) ) {
				remove_filter( 'query', $once );
				$change();
			}

			return $query;
		};

		add_filter( 'query', $once );
		$code();
		$this->assertFalse( has_filter( 'query', $once ) );
	}

	/**
	 * Stores what a version without the flag would.
	 *
	 * @param string|null $problem Problem, null for a complete index.
	 * @return void
	 */
	private function store_old_problem( ?string $problem ): void {
		delete_option( self::FILLED_OPTION );
		delete_option( 'mbre_index_incomplete' );

		if ( null !== $problem ) {
			update_option(
				'mbre_index_incomplete',
				array(
					'reason' => $problem,
					'since'  => 1.0,
				)
			);
		}
	}

	/**
	 * Checks whether the search answers.
	 *
	 * @return bool
	 */
	private function can_search(): bool {
		return null !== ( new PropertySearch( new IndexTable(), new IndexState() ) )->search( SearchCriteria::from_input( array() ), 'en' );
	}
}
