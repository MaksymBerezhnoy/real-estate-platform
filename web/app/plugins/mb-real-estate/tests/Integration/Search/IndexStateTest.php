<?php
/**
 * Tests for the index completeness.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Search;

use MB\RealEstate\Search\IndexLanguage;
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
		delete_option( 'mbre_index_incomplete' );
		delete_option( self::FILLED_OPTION );

		if ( null !== $problem ) {
			( new IndexState() )->mark_incomplete( $problem );
		}

		$this->assertSame( $can_answer, $this->can_search() );
	}

	/**
	 * Provides the problems that a version without the flag could store.
	 *
	 * @return array<string, array{string|null, bool}>
	 */
	public static function provide_old_problems(): array {
		return array(
			'complete'       => array( null, true ),
			'failed write'   => array( 'Some changed properties could not be written.', true ),
			'not filled yet' => array( IndexState::NOT_FILLED, false ),
			'gave up'        => array( 'The background filling gave up: A batch of the new index cannot be written.', false ),
		);
	}

	/**
	 * A failed write right after the update does not hide that the table is still being filled.
	 *
	 * @return void
	 */
	public function test_failed_write_after_an_update_during_the_filling(): void {
		$state = new IndexState();
		$state->mark_incomplete( IndexState::NOT_FILLED );
		delete_option( self::FILLED_OPTION );

		$state->mark_incomplete( 'A failed write.' );

		$this->assertFalse( $this->can_search() );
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
	 * Checks whether the search answers.
	 *
	 * @return bool
	 */
	private function can_search(): bool {
		return null !== ( new PropertySearch( new IndexTable(), new IndexState(), new IndexLanguage() ) )->search( SearchCriteria::from_input( array() ) );
	}
}
