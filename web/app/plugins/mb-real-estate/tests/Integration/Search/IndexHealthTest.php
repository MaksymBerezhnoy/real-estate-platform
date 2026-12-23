<?php
/**
 * Tests for the index in Site Health.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Search;

use MB\RealEstate\Search\IndexHealth;
use MB\RealEstate\Search\IndexSchema;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use WP_UnitTestCase;

/**
 * Site Health tests. They read the test that the plugin has registered.
 */
final class IndexHealthTest extends WP_UnitTestCase {

	use BreaksQueries;

	/**
	 * Index completeness.
	 *
	 * @var IndexState
	 */
	private IndexState $state;

	/**
	 * Starts from a complete index.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->state = new IndexState();
		$this->state->mark_complete( microtime( true ) );
	}

	/**
	 * A complete index is good, and that takes one query: the rows are not counted.
	 *
	 * @return void
	 */
	public function test_complete_index_is_good(): void {
		global $wpdb;

		$this->state->is_complete();
		$before = $wpdb->num_queries;
		$result = $this->check();

		$this->assertSame( 1, $wpdb->num_queries - $before );
		$this->assertSame( array( 'good', 'mbre_property_index' ), array( $result['status'], $result['test'] ) );
		$this->assertStringNotContainsString( 'wp mbre index rebuild', $result['description'] );
	}

	/**
	 * Outdated rows are worth a look: the search answers, and the repair starts by itself.
	 *
	 * @return void
	 */
	public function test_outdated_rows_are_a_recommendation(): void {
		update_option(
			IndexState::OPTION,
			array(
				'reason' => 'A <b>failed</b> write.',
				'since'  => (float) ( time() - 2 * HOUR_IN_SECONDS ),
			)
		);

		$result = $this->check();

		$this->assertSame( 'recommended', $result['status'] );
		$this->assertStringContainsString( '2 hours ago', $result['description'] );
		$this->assertStringContainsString( 'repaired automatically', $result['description'] );
		$this->assertStringContainsString( 'A &lt;b&gt;failed&lt;/b&gt; write.', $result['description'] );
		$this->assertStringContainsString( 'wp mbre index rebuild', $result['description'] );
	}

	/**
	 * A problem without a usable time is shown without its age.
	 *
	 * @return void
	 */
	public function test_problem_without_a_time_is_shown(): void {
		update_option(
			IndexState::OPTION,
			array(
				'reason' => 'A failed write.',
				'since'  => 'yesterday',
			)
		);

		$result = $this->check();

		$this->assertStringContainsString( 'Last problem: A failed write.', $result['description'] );
		$this->assertStringNotContainsString( ' ago', $result['description'] );
	}

	/**
	 * A repair that gave up has another text: somebody has to look at the database.
	 *
	 * @return void
	 */
	public function test_repair_that_gave_up_is_named(): void {
		$this->state->mark_incomplete( IndexState::GAVE_UP . 'Test.' );

		$result = $this->check();

		$this->assertSame( 'recommended', $result['status'] );
		$this->assertStringContainsString( 'keeps failing', $result['description'] );
		$this->assertStringNotContainsString( 'repaired automatically', $result['description'] );
	}

	/**
	 * A save that fails after the repair gave up does not bring back the promise of an automatic repair.
	 *
	 * @return void
	 */
	public function test_failed_write_after_giving_up_promises_nothing(): void {
		$this->state->mark_incomplete( IndexState::GAVE_UP . 'Test.' );
		$this->state->mark_incomplete( 'A failed write.' );

		$description = $this->check()['description'];

		$this->assertStringContainsString( 'keeps failing', $description );
		$this->assertStringContainsString( 'A failed write.', $description );
		$this->assertStringNotContainsString( 'repaired automatically', $description );
	}

	/**
	 * While the table cannot be created, nothing fills it: the text names the error of the database instead.
	 *
	 * @testWith [false]
	 *           [true]
	 *
	 * @param bool $has_given_up Whether the filling gave up before.
	 * @return void
	 */
	public function test_table_that_cannot_be_created_is_named( bool $has_given_up ): void {
		$this->state->mark_not_filled();

		if ( $has_given_up ) {
			$this->state->mark_incomplete( IndexState::GAVE_UP . 'Test.' );
		}

		set_transient( IndexSchema::ERROR_TRANSIENT, 'The table cannot be created: <b>disk full</b>', MINUTE_IN_SECONDS );
		$result = $this->check();

		$this->assertSame( 'critical', $result['status'] );
		$this->assertStringContainsString( 'cannot be created and is tried again every few minutes', $result['description'] );
		$this->assertStringContainsString( 'Last problem: The table cannot be created: &lt;b&gt;disk full&lt;/b&gt;', $result['description'] );
		$this->assertStringNotContainsString( 'filled automatically', $result['description'] );
		$this->assertStringNotContainsString( 'keeps failing', $result['description'] );
		$this->assertStringNotContainsString( (string) $this->state->problem(), $result['description'] );
	}

	/**
	 * An index that is not filled is critical: the search does not answer.
	 *
	 * @return void
	 */
	public function test_unfilled_index_is_critical(): void {
		$this->state->mark_not_filled();
		$this->assertSame( 'critical', $this->check()['status'] );

		$this->state->mark_incomplete( IndexState::GAVE_UP . 'Test.' );
		$result = $this->check();
		$this->assertSame( 'critical', $result['status'] );
		$this->assertStringContainsString( 'keeps failing', $result['description'] );
	}

	/**
	 * A missing table is critical whatever the stored state says.
	 *
	 * @return void
	 */
	public function test_missing_table_is_critical(): void {
		$missing = static fn ( string $query ): string => str_starts_with( $query, 'SHOW TABLES' ) ? "SHOW TABLES LIKE 'mbre_missing'" : $query;

		add_filter( 'query', $missing );
		$result = $this->check();
		remove_filter( 'query', $missing );

		$this->assertSame( 'critical', $result['status'] );
	}

	/**
	 * When the database does not answer, nothing is known: no rebuild is advised.
	 *
	 * @return void
	 */
	public function test_unknown_state_gives_no_advice(): void {
		$result = array();
		$this->with_broken_queries(
			'SHOW TABLES',
			function () use ( &$result ): void {
				$result = $this->check();
			}
		);

		$this->assertSame( 'recommended', $result['status'] );
		$this->assertStringContainsString( 'cannot be checked', $result['label'] );
		$this->assertStringNotContainsString( 'wp mbre index rebuild', $result['description'] );
	}

	/**
	 * The summary says the same in plain texts, without the command.
	 *
	 * @dataProvider provide_problems
	 *
	 * @param string|null $problem Problem, null for a complete index.
	 * @return void
	 */
	public function test_summary_says_the_same( ?string $problem ): void {
		if ( null !== $problem ) {
			$this->state->mark_incomplete( $problem );
		}

		$result     = $this->check();
		$summary    = ( new IndexHealth( new IndexTable(), $this->state, new IndexSchema( new IndexTable(), $this->state ) ) )->summary();
		$paragraphs = array_map( 'esc_html', $summary['paragraphs'] );

		if ( null !== $problem ) {
			$this->assertStringEndsWith( $problem, (string) end( $summary['paragraphs'] ) );
			$paragraphs[] = 'To rebuild the index at once, run &quot;wp mbre index rebuild&quot; in WP-CLI.';
		}

		$this->assertSame( array( 'status', 'label', 'paragraphs' ), array_keys( $summary ) );
		$this->assertSame( array( $result['status'], $result['label'] ), array( $summary['status'], $summary['label'] ) );
		$this->assertSame( $result['description'], '<p>' . implode( '</p><p>', $paragraphs ) . '</p>' );
	}

	/**
	 * Provides the states of the index.
	 *
	 * @return array<string, array{string|null}>
	 */
	public static function provide_problems(): array {
		return array(
			'complete'   => array( null ),
			'outdated'   => array( 'A <b>failed</b> write.' ),
			'gave up'    => array( IndexState::GAVE_UP . 'Test.' ),
			'not filled' => array( IndexState::NOT_FILLED ),
		);
	}

	/**
	 * Runs the registered test.
	 *
	 * @return array{label: string, status: string, badge: array{label: string, color: string}, description: string, actions: string, test: string}
	 */
	private function check(): array {
		$tests = apply_filters(
			'site_status_tests', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- A hook of WordPress.
			array(
				'direct' => array(),
				'async'  => array(),
			)
		);

		return $tests['direct']['mbre_property_index']['test']();
	}
}
