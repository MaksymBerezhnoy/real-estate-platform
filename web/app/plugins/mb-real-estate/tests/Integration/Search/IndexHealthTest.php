<?php
/**
 * Tests for the index in Site Health.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Search;

use MB\RealEstate\Search\IndexState;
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
