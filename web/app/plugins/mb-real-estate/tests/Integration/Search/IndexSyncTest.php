<?php
/**
 * Tests for the index synchronization.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Search;

use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\Meta\PropertyMeta;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexSync;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Taxonomies\PropertyType;
use TypeError;
use WP_REST_Request;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The tests look at the table itself.

/**
 * Index synchronization tests. Calling flush() stands for the end of a request.
 */
final class IndexSyncTest extends WP_UnitTestCase {

	use BreaksQueries;
	use DetachSync;

	/**
	 * Synchronization under test.
	 *
	 * @var IndexSync
	 */
	private IndexSync $sync;

	/**
	 * Registers a synchronization with batches of two properties.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		// The test library unregisters all meta after every test.
		( new PropertyMeta() )->register_meta();

		$this->sync = new IndexSync( new IndexTable(), new IndexState(), new RowBuilder(), 2 );
		$this->detach_sync();
		$this->sync->register();
	}

	/**
	 * Hooks only mark a property: its row appears at the end of the request, written once.
	 *
	 * @return void
	 */
	public function test_row_is_written_once_at_the_end_of_the_request(): void {
		$post_id = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		update_post_meta( $post_id, MetaKey::Price->value, 90000 );
		update_post_meta( $post_id, MetaKey::Rooms->value, 3 );

		$this->assertNull( $this->row( $post_id ) );
		$this->assertSame( 1, $this->count_writes( array( $this->sync, 'flush' ) ) );
		$this->assertSame( array( '90000', '3' ), array( $this->row( $post_id )->price, $this->row( $post_id )->rooms ) );
		$this->assertSame( 0, $this->count_writes( array( $this->sync, 'flush' ) ) );
		$this->assertSame( PHP_INT_MAX, has_action( 'shutdown', array( $this->sync, 'flush' ) ) );
	}

	/**
	 * Every hook marks a property on its own: the others are removed.
	 *
	 * @dataProvider provide_hooks
	 *
	 * @param string   $hook   The only hook left.
	 * @param callable $change Changes the given property.
	 * @return void
	 */
	public function test_every_hook_is_needed( string $hook, callable $change ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$post_id = $this->create_indexed();
		add_post_meta( $post_id, MetaKey::Rooms->value, 1 );
		$this->sync->flush();

		$this->detach_sync( $hook );
		$change( $post_id );

		$this->assertSame( 1, $this->count_writes( array( $this->sync, 'flush' ) ) );
	}

	/**
	 * Provides the hooks with a change that fires them.
	 *
	 * @return array<string, array{string, callable(int): mixed}>
	 */
	public static function provide_hooks(): array {
		$title = static fn ( int $id ): array => array(
			'ID'         => $id,
			'post_title' => 'Будинок',
		);
		$rest  = static function ( int $id ): void {
			$request = new WP_REST_Request( 'POST', rest_get_route_for_post( $id ) );
			$request->set_body_params( array( 'title' => 'Будинок' ) );
			rest_do_request( $request );
		};

		return array(
			'post saved'     => array( 'save_post_' . Property::POST_TYPE, static fn ( int $id ) => wp_update_post( $title( $id ) ) ),
			'editor saved'   => array( 'rest_after_insert_' . Property::POST_TYPE, $rest ),
			'meta added'     => array( 'added_post_meta', static fn ( int $id ) => add_post_meta( $id, MetaKey::Price->value, 5 ) ),
			'meta updated'   => array( 'updated_post_meta', static fn ( int $id ) => update_post_meta( $id, MetaKey::Rooms->value, 2 ) ),
			'meta deleted'   => array( 'deleted_post_meta', static fn ( int $id ) => delete_post_meta( $id, MetaKey::Rooms->value ) ),
			'terms set'      => array( 'set_object_terms', static fn ( int $id ) => wp_set_object_terms( $id, 'house', PropertyType::TAXONOMY ) ),
			'term removed'   => array(
				'deleted_term_relationships',
				static function ( int $id ): void {
					wp_set_object_terms( $id, 'house', PropertyType::TAXONOMY );
					wp_remove_object_terms( $id, 'house', PropertyType::TAXONOMY );
				},
			),
			'term deleted'   => array(
				'deleted_term_relationships',
				static function ( int $id ): void {
					wp_set_object_terms( $id, 'house', PropertyType::TAXONOMY );
					wp_delete_term( get_term_by( 'slug', 'house', PropertyType::TAXONOMY )->term_id, PropertyType::TAXONOMY );
				},
			),
			'status changed' => array( 'transition_post_status', 'wp_trash_post' ),
			'post deleted'   => array( 'deleted_post', static fn ( int $id ) => wp_delete_post( $id, true ) ),
		);
	}

	/**
	 * A scheduled property enters the index when cron publishes it.
	 *
	 * @return void
	 */
	public function test_scheduled_property_is_indexed_when_published(): void {
		global $wpdb;

		$post_id = self::factory()->post->create(
			array(
				'post_type'   => Property::POST_TYPE,
				'post_status' => 'future',
				'post_date'   => gmdate( 'Y-m-d H:i:s', time() + HOUR_IN_SECONDS ),
			)
		);
		$this->sync->flush();
		$this->assertNull( $this->row( $post_id ) );

		$past = gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_date'     => $past,
				'post_date_gmt' => $past,
			),
			array( 'ID' => $post_id )
		);
		clean_post_cache( $post_id );
		check_and_publish_future_post( $post_id );
		$this->sync->flush();

		$this->assertSame( $past, $this->row( $post_id )->published_at );
	}

	/**
	 * A draft never gets a row.
	 *
	 * @return void
	 */
	public function test_draft_is_not_indexed(): void {
		$post_id = self::factory()->post->create(
			array(
				'post_type'   => Property::POST_TYPE,
				'post_status' => 'draft',
			)
		);
		$this->sync->flush();

		$this->assertNull( $this->row( $post_id ) );
	}

	/**
	 * A failed batch is written row by row; what still fails is logged and the index is not complete.
	 *
	 * @return void
	 */
	public function test_failed_write_is_repeated_and_reported(): void {
		( new IndexState() )->mark_complete( microtime( true ) );
		list( $good, $bad ) = self::factory()->post->create_many( 2, array( 'post_type' => Property::POST_TYPE ) );

		$log = $this->flush_with_broken( "($bad," )[1];

		$this->assertNotNull( $this->row( $good ) );
		$this->assertNull( $this->row( $bad ) );
		$this->assertStringEndsWith( "not updated: $bad\n", $log );
		$this->assertFalse( ( new IndexState() )->is_complete() );
		$this->assertTrue( ( new IndexState() )->is_filled(), 'The search keeps answering.' );
	}

	/**
	 * A failed read is repeated once. If it fails again, the old row stays and the index is not complete.
	 *
	 * @dataProvider provide_failed_reads
	 *
	 * @param string $part     Part of the query that fails.
	 * @param int    $failures Number of reads that fail.
	 * @param int    $expected Number of reads in all.
	 * @param string $price    Expected price in the row.
	 * @return void
	 */
	public function test_failed_read_does_not_spoil_the_row( string $part, int $failures, int $expected, string $price ): void {
		$post_id = $this->create_indexed();
		update_post_meta( $post_id, MetaKey::Price->value, 90000 );
		update_post_meta( $post_id, MetaKey::Rooms->value, 3 );
		$this->sync->flush();
		$row = array( 'price' => $price ) + (array) $this->row( $post_id );

		( new IndexState() )->mark_complete( microtime( true ) );
		update_post_meta( $post_id, MetaKey::Price->value, 80000 );
		clean_post_cache( $post_id );
		list( $reads, $log ) = $this->flush_with_broken( $part, $failures );

		$this->assertSame( $expected, $reads );
		$this->assertEquals( $row, (array) $this->row( $post_id ) );
		$this->assertSame( 1 === $failures, ( new IndexState() )->is_complete() );
		$this->assertTrue( ( new IndexState() )->is_filled(), 'The search keeps answering.' );
		$this->assertSame( 1 === $failures ? '' : "not updated: $post_id\n", (string) strstr( $log, 'not updated' ) );
	}

	/**
	 * Provides a failure that passes and one that stays.
	 *
	 * @return array<string, array{string, int, int, string}>
	 */
	public static function provide_failed_reads(): array {
		$posts = "FROM {$GLOBALS['wpdb']->posts} WHERE ID";
		$meta  = "FROM {$GLOBALS['wpdb']->postmeta}";

		return array(
			'posts, one failure'  => array( $posts, 1, 2, '80000' ),
			'posts, all failures' => array( $posts, PHP_INT_MAX, 3, '90000' ),
			'meta, one failure'   => array( $meta, 1, 2, '80000' ),
			'meta, two failures'  => array( $meta, 2, 2, '90000' ),
		);
	}

	/**
	 * WordPress throws an Error when it cannot read a term. The save goes on, and the index is not complete.
	 *
	 * @return void
	 */
	public function test_error_while_terms_are_read_does_not_stop_the_save(): void {
		$post_id = $this->create_indexed();
		$term_id = self::factory()->term->create( array( 'taxonomy' => PropertyType::TAXONOMY ) );
		wp_set_object_terms( $post_id, $term_id, PropertyType::TAXONOMY );
		$this->sync->flush();
		$row = $this->row( $post_id );
		$this->assertSame( $term_id, (int) $row->type_id );

		( new IndexState() )->mark_complete( microtime( true ) );
		update_post_meta( $post_id, MetaKey::Price->value, 80000 );
		clean_post_cache( $post_id );
		// With the taxonomy, WordPress would read the terms again at once to build their tree.
		clean_term_cache( $term_id, PropertyType::TAXONOMY, false );
		list( $reads, $log ) = $this->flush_with_broken( 'SELECT t.*, tt.*' );

		$this->assertGreaterThan( 0, $reads );
		$this->assertEquals( $row, $this->row( $post_id ) );
		$this->assertFalse( ( new IndexState() )->is_complete() );
		$this->assertTrue( ( new IndexState() )->is_filled(), 'The search keeps answering.' );
		$this->assertStringEndsWith( "not updated: $post_id\n", $log );
	}

	/**
	 * A mistake in code is not hidden: its message is in the problem of the index, its place in the log.
	 *
	 * @return void
	 *
	 * @throws TypeError Never: the synchronization catches it.
	 */
	public function test_error_in_code_is_reported_with_its_place(): void {
		( new IndexState() )->mark_complete( microtime( true ) );
		$post_id = $this->create_indexed();
		update_post_meta( $post_id, MetaKey::Price->value, 80000 );

		$break = static fn ( mixed $value, int $id ): mixed => $id === $post_id ? throw new TypeError( 'Wrong type.' ) : $value;
		add_filter( 'get_post_metadata', $break, 10, 2 );
		$log   = $this->flush_with_broken( 'no such query' )[1];
		remove_filter( 'get_post_metadata', $break );

		$this->assertStringContainsString( 'Wrong type.', (string) ( new IndexState() )->problem() );
		$this->assertStringContainsString( 'TypeError: Wrong type. in ' . __FILE__, $log );
		$this->assertStringEndsWith( "not updated: $post_id\n", $log );
	}

	/**
	 * A mistake in one property does not keep back the others of its batch, and only that one is reported.
	 *
	 * @return void
	 *
	 * @throws TypeError Never: the synchronization catches it.
	 */
	public function test_error_in_one_property_does_not_stop_the_others(): void {
		$bad  = $this->create_indexed();
		$good = $this->create_indexed();
		$old  = $this->row( $bad );
		( new IndexState() )->mark_complete( microtime( true ) );
		update_post_meta( $bad, MetaKey::Price->value, 80000 );
		update_post_meta( $good, MetaKey::Price->value, 80000 );

		$break = static fn ( mixed $value, int $id ): mixed => $id === $bad ? throw new TypeError( 'Wrong type.' ) : $value;
		add_filter( 'get_post_metadata', $break, 10, 2 );
		$log   = $this->flush_with_broken( 'no such query' )[1];
		remove_filter( 'get_post_metadata', $break );

		$this->assertSame( 80000, (int) $this->row( $good )?->price );
		$this->assertEquals( $old, $this->row( $bad ) );
		$this->assertStringEndsWith( 'Cause: Wrong type.', (string) ( new IndexState() )->problem() );
		$this->assertSame( 1, substr_count( $log, 'TypeError: Wrong type.' ) );
		$this->assertStringEndsWith( "not updated: $bad\n", $log );
	}

	/**
	 * An error while the rows are written does not stop the save either: nobody else would report these properties.
	 *
	 * @return void
	 */
	public function test_error_while_writing_is_reported(): void {
		( new IndexState() )->mark_complete( microtime( true ) );
		$post_id = $this->create_indexed();
		update_post_meta( $post_id, MetaKey::Price->value, 80000 );

		$break = $this->break_writes();
		$log   = $this->flush_with_broken( 'no such query' )[1];
		remove_filter( 'query', $break );

		$this->assertStringEndsWith( 'Cause: Wrong query.', (string) ( new IndexState() )->problem() );
		$this->assertStringContainsString( 'TypeError: Wrong query. in ' . __FILE__, $log );
		$this->assertStringEndsWith( "not updated: $post_id\n", $log );
	}

	/**
	 * A property that is not public any more leaves the index even when another one of the same request cannot be written.
	 *
	 * @testWith [false]
	 *           [true]
	 *
	 * @param bool $is_running Whether a rebuild is running: then its table comes first.
	 * @return void
	 */
	public function test_hidden_property_is_removed_when_writing_throws( bool $is_running ): void {
		$edited = $this->create_indexed();
		$hidden = $this->create_indexed();
		update_post_meta( $edited, MetaKey::Price->value, 80000 );
		wp_update_post(
			array(
				'ID'            => $hidden,
				'post_password' => 'secret',
			)
		);

		$cleaned = array();
		$running = static function ( string $query ) use ( &$cleaned, $is_running ): string {
			if ( str_starts_with( $query, 'DELETE i FROM' ) ) {
				$cleaned[] = str_contains( $query, '_build`' );
			}

			return $is_running && str_starts_with( $query, 'SHOW TABLES' ) ? 'SELECT 1' : $query;
		};
		add_filter( 'query', $running );
		$break = $this->break_writes();
		$log   = $this->flush_with_broken( 'no such query' )[1];
		remove_filter( 'query', $break );
		remove_filter( 'query', $running );

		$this->assertNull( $this->row( $hidden ) );
		$this->assertNotNull( $this->row( $edited ) );
		$this->assertSame( $is_running, in_array( true, $cleaned, true ), 'The table of the rebuild is cleaned too.' );
		$this->assertStringEndsWith( "not updated: $edited, $hidden\n", $log );
	}

	/**
	 * An error in the table of a rebuild does not leave a hidden property in the live one.
	 *
	 * @return void
	 *
	 * @throws TypeError Never: the synchronization catches it.
	 */
	public function test_hidden_property_is_removed_when_the_table_of_a_rebuild_throws(): void {
		$post_id = $this->create_indexed();
		wp_trash_post( $post_id );

		$break = static function ( string $query ): string {
			if ( str_starts_with( $query, 'DELETE' ) && str_contains( $query, '_build`' ) ) {
				throw new TypeError( 'Wrong query.' );
			}

			return str_starts_with( $query, 'SHOW TABLES' ) ? 'SELECT 1' : $query;
		};
		add_filter( 'query', $break );
		$log = $this->flush_with_broken( 'no such query' )[1];
		remove_filter( 'query', $break );

		$this->assertNull( $this->row( $post_id ) );
		$this->assertStringContainsString( 'TypeError: Wrong query.', $log );
	}

	/**
	 * An error in the table of a rebuild does not keep the new price from the live one.
	 *
	 * @testWith ["REPLACE", false]
	 *           ["DELETE", true]
	 *
	 * @param string $statement Statement that fails in the table of the rebuild.
	 * @param bool   $has_bad   Whether another property of the request cannot be built, so that its row is only checked.
	 * @return void
	 *
	 * @throws TypeError Never: the synchronization catches it.
	 */
	public function test_live_row_is_updated_when_the_table_of_a_rebuild_throws( string $statement, bool $has_bad ): void {
		$bad  = $has_bad ? $this->create_indexed() : 0;
		$good = $this->create_indexed();
		update_post_meta( $good, MetaKey::Price->value, 80000 );

		if ( $has_bad ) {
			update_post_meta( $bad, MetaKey::Price->value, 80000 );
		}

		$break_meta = static fn ( mixed $value, int $id ): mixed => $id === $bad ? throw new TypeError( 'Wrong type.' ) : $value;
		$break      = static function ( string $query ) use ( $statement ): string {
			if ( str_starts_with( $query, $statement ) && str_contains( $query, '_build`' ) ) {
				throw new TypeError( 'Wrong query.' );
			}

			return str_starts_with( $query, 'SHOW TABLES' ) ? 'SELECT 1' : $query;
		};
		add_filter( 'get_post_metadata', $break_meta, 10, 2 );
		add_filter( 'query', $break );
		$log = $this->flush_with_broken( 'no such query' )[1];
		remove_filter( 'query', $break );
		remove_filter( 'get_post_metadata', $break_meta );

		$this->assertSame( '80000', $this->row( $good )?->price );
		$this->assertStringContainsString( 'TypeError: Wrong query.', $log );
		$this->assertStringContainsString( 'not updated: ', $log );
	}

	/**
	 * The log tells when a hidden property may still be in the search, and only then.
	 *
	 * @testWith ["no such query", false, ""]
	 *           ["DELETE i FROM", false, "mbre_missing"]
	 *           ["no such query", true, "TypeError: Wrong deletion."]
	 *
	 * @param string $broken    Part of the queries that the database refuses.
	 * @param bool   $is_thrown Whether the deletion throws an error.
	 * @param string $cause     Expected cause, empty when nothing is to be reported.
	 * @return void
	 *
	 * @throws TypeError Never: the synchronization catches it.
	 */
	public function test_failed_deletion_of_hidden_properties_is_logged( string $broken, bool $is_thrown, string $cause ): void {
		$post_id = $this->create_indexed();
		update_post_meta( $post_id, MetaKey::Price->value, 80000 );

		$break_deletion = static fn ( string $query ): string => $is_thrown && str_starts_with( $query, 'DELETE i FROM' ) ? throw new TypeError( 'Wrong deletion.' ) : $query;
		$break          = $this->break_writes();
		add_filter( 'query', $break_deletion );
		$log = $this->flush_with_broken( $broken )[1];
		remove_filter( 'query', $break_deletion );
		remove_filter( 'query', $break );

		$this->assertSame( '' === $cause ? 0 : 1, preg_match_all( '/hidden properties may still be in the search: .*' . preg_quote( $cause, '/' ) . '/', $log ) );
		$this->assertStringEndsWith( "not updated: $post_id\n", $log );
	}

	/**
	 * When both tables throw, the log has both errors.
	 *
	 * @return void
	 *
	 * @throws TypeError Never: the synchronization catches it.
	 */
	public function test_errors_of_both_tables_are_logged(): void {
		$post_id = $this->create_indexed();
		update_post_meta( $post_id, MetaKey::Price->value, 80000 );

		$break = static function ( string $query ): string {
			if ( str_starts_with( $query, 'REPLACE' ) ) {
				throw new TypeError( str_contains( $query, '_build`' ) ? 'Wrong build.' : 'Wrong query.' );
			}

			return str_starts_with( $query, 'SHOW TABLES' ) ? 'SELECT 1' : $query;
		};
		add_filter( 'query', $break );
		$log = $this->flush_with_broken( 'no such query' )[1];
		remove_filter( 'query', $break );

		$this->assertStringContainsString( 'TypeError: Wrong query.', $log );
		$this->assertStringContainsString( 'TypeError: Wrong build.', $log );
	}

	/**
	 * A deletion that fails without an error of the database is not explained with an old one.
	 *
	 * @return void
	 *
	 * @throws TypeError Never: the synchronization catches it.
	 */
	public function test_failed_deletion_without_a_cause_is_logged(): void {
		$post_id = $this->create_indexed();
		update_post_meta( $post_id, MetaKey::Price->value, 80000 );

		$break = static function ( string $query ): string {
			global $wpdb;

			if ( str_starts_with( $query, 'REPLACE' ) ) {
				$wpdb->last_error = 'Old error.';
				throw new TypeError( 'Wrong query.' );
			}

			return preg_match( '/^(SHOW TABLES|DELETE)/', $query ) ? '' : $query;
		};
		add_filter( 'query', $break );
		$log = $this->flush_with_broken( 'no such query' )[1];
		remove_filter( 'query', $break );

		$this->assertStringContainsString( "still be in the search: The database gave no reason.\n", $log );
		$this->assertStringNotContainsString( 'Old error.', $log );
	}

	/**
	 * When one property cannot be built and another one not written, both causes are in the log.
	 *
	 * @return void
	 *
	 * @throws TypeError Never: the synchronization catches it.
	 */
	public function test_both_causes_are_logged(): void {
		$bad  = $this->create_indexed();
		$good = $this->create_indexed();
		update_post_meta( $bad, MetaKey::Price->value, 80000 );
		update_post_meta( $good, MetaKey::Price->value, 80000 );

		$break_meta = static fn ( mixed $value, int $id ): mixed => $id === $bad ? throw new TypeError( 'Wrong type.' ) : $value;
		add_filter( 'get_post_metadata', $break_meta, 10, 2 );
		$break      = $this->break_writes();
		$log        = $this->flush_with_broken( 'no such query' )[1];
		remove_filter( 'query', $break );
		remove_filter( 'get_post_metadata', $break_meta );

		$this->assertStringContainsString( 'TypeError: Wrong type.', $log );
		$this->assertStringContainsString( 'TypeError: Wrong query.', $log );
		$this->assertStringEndsWith( "not updated: $bad, $good\n", $log );
	}

	/**
	 * When not even the problem can be stored, the log still has the IDs, and the save goes on.
	 *
	 * @return void
	 *
	 * @throws TypeError Never: the synchronization catches it.
	 */
	public function test_ids_are_logged_when_the_problem_cannot_be_stored(): void {
		$post_id = $this->create_indexed();
		update_post_meta( $post_id, MetaKey::Price->value, 80000 );

		$break_option = static fn ( string $query ): string => str_contains( $query, IndexState::OPTION ) ? throw new TypeError( 'Wrong option.' ) : $query;
		$break        = $this->break_writes();
		add_filter( 'query', $break_option );

		try {
			$log = $this->flush_with_broken( 'no such query' )[1];
		} finally {
			remove_filter( 'query', $break_option );
			remove_filter( 'query', $break );
		}

		$this->assertStringContainsString( "not updated: $post_id\n", $log );
		$this->assertStringContainsString( 'TypeError: Wrong option.', $log );
	}

	/**
	 * While a rebuild runs, the errors of its table are not shown. An error in code does not leave it that way.
	 *
	 * @return void
	 */
	public function test_error_while_writing_leaves_database_errors_visible(): void {
		global $wpdb;

		$post_id = $this->create_indexed();
		update_post_meta( $post_id, MetaKey::Price->value, 80000 );

		$running    = static fn ( string $query ): string => str_starts_with( $query, 'SHOW TABLES' ) ? 'SELECT 1' : $query;
		$break      = $this->break_writes();
		$suppressed = $wpdb->suppress_errors( false );
		$old_log    = ini_set( 'error_log', '/dev/null' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Keeps the message out of the test output.
		add_filter( 'query', $running );

		try {
			$this->sync->flush();
			$this->assertFalse( $wpdb->suppress_errors );
		} finally {
			remove_filter( 'query', $running );
			remove_filter( 'query', $break );
			$wpdb->suppress_errors( $suppressed );
			ini_set( 'error_log', (string) $old_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restores the setting.
		}
	}

	/**
	 * Polylang stores the language as a term, so a change of it needs no save of the property.
	 *
	 * @return void
	 */
	public function test_change_of_the_language_updates_the_row(): void {
		$post_id = $this->create_indexed();
		register_taxonomy( 'language', Property::POST_TYPE );

		wp_set_object_terms( $post_id, 'en', 'language' );
		$set = $this->count_writes( array( $this->sync, 'flush' ) );
		wp_remove_object_terms( $post_id, 'en', 'language' );
		$removed = $this->count_writes( array( $this->sync, 'flush' ) );
		unregister_taxonomy( 'language' );

		$this->assertSame( array( 1, 1 ), array( $set, $removed ) );
	}

	/**
	 * Pages have a language too, but no row.
	 *
	 * @return void
	 */
	public function test_language_of_a_page_is_ignored(): void {
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		register_taxonomy( 'language', array( Property::POST_TYPE, 'page' ) );

		wp_set_object_terms( $page_id, 'en', 'language' );
		wp_remove_object_terms( $page_id, 'en', 'language' );
		$writes = $this->count_writes( array( $this->sync, 'flush' ) );
		unregister_taxonomy( 'language' );

		$this->assertSame( 0, $writes );
	}

	/**
	 * Without Polylang its taxonomy does not exist, and nothing asks the database for it.
	 *
	 * @return void
	 */
	public function test_missing_language_taxonomy_is_not_read(): void {
		$this->assertFalse( taxonomy_exists( 'language' ) );

		$queries = array();
		$counter = static function ( string $query ) use ( &$queries ): string {
			$queries[] = $query;

			return $query;
		};
		add_filter( 'query', $counter );
		$post_id = $this->create_indexed();
		remove_filter( 'query', $counter );

		$this->assertNotNull( $this->row( $post_id ) );
		$this->assertSame( array(), preg_grep( "/'language'/", $queries ) );
	}

	/**
	 * A property that leaves the index needs no meta: its row is deleted even when meta cannot be read.
	 *
	 * @return void
	 */
	public function test_unpublished_property_is_removed_without_its_meta(): void {
		$post_id = $this->create_indexed();
		wp_trash_post( $post_id );
		$this->flush_with_broken( "FROM {$GLOBALS['wpdb']->postmeta}" );

		$this->assertNull( $this->row( $post_id ) );
	}

	/**
	 * The same when the meta of another property in the batch cannot be read: only that one is not updated.
	 *
	 * @return void
	 */
	public function test_protected_property_is_removed_when_another_one_cannot_be_read(): void {
		( new IndexState() )->mark_complete( microtime( true ) );
		$protected = $this->create_indexed();
		$edited    = $this->create_indexed();
		$before    = $this->row( $edited );

		wp_update_post(
			array(
				'ID'            => $protected,
				'post_password' => 'secret',
			)
		);
		update_post_meta( $edited, MetaKey::Price->value, 80000 );
		$log = $this->flush_with_broken( "FROM {$GLOBALS['wpdb']->postmeta}" )[1];

		$this->assertNull( $this->row( $protected ) );
		$this->assertEquals( $before, $this->row( $edited ) );
		$this->assertTrue( ( new IndexState() )->is_filled() );
		$this->assertStringEndsWith( "not updated: $edited\n", $log );
	}

	/**
	 * A deletion that fails besides the failed reads leaves every row, and every property is reported.
	 *
	 * @return void
	 */
	public function test_failed_deletion_after_a_failed_read_is_reported(): void {
		$protected = $this->create_indexed();
		$edited    = $this->create_indexed();

		wp_update_post(
			array(
				'ID'            => $protected,
				'post_password' => 'secret',
			)
		);
		update_post_meta( $edited, MetaKey::Price->value, 80000 );
		$log = '';
		$this->with_broken_queries(
			'DELETE ',
			function () use ( &$log ): void {
				$log = $this->flush_with_broken( "FROM {$GLOBALS['wpdb']->postmeta}" )[1];
			}
		);

		$this->assertNotNull( $this->row( $protected ) );
		$this->assertNotNull( $this->row( $edited ) );
		$this->assertStringEndsWith( "not updated: $protected, $edited\n", $log );
	}

	/**
	 * A save from the block editor writes meta and terms after save_post: the row has the new ones.
	 *
	 * @return void
	 */
	public function test_editor_save_is_synchronized(): void {
		$post_id = $this->create_indexed();
		$type    = self::factory()->term->create( array( 'taxonomy' => PropertyType::TAXONOMY ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$request = new WP_REST_Request( 'POST', rest_get_route_for_post( $post_id ) );
		$request->set_body_params(
			array(
				'title' => 'Нова назва',
				'meta'  => array( MetaKey::Price->value => 123000 ),
				get_taxonomy( PropertyType::TAXONOMY )->rest_base => array( $type ),
			)
		);

		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$this->assertSame( 1, $this->count_writes( array( $this->sync, 'flush' ) ) );

		$row = $this->row( $post_id );

		$this->assertSame( '123000', $row->price );
		$this->assertSame( (string) $type, $row->type_id );
		$this->assertSame( 'нова назва', $row->search_text );
	}

	/**
	 * A property leaves the index with the trash, returns when published again and leaves when deleted.
	 *
	 * @return void
	 */
	public function test_row_follows_the_status(): void {
		$post_id = $this->create_indexed();

		wp_trash_post( $post_id );
		$this->sync->flush();
		$this->assertNull( $this->row( $post_id ) );

		wp_untrash_post( $post_id );
		$this->sync->flush();
		$this->assertNull( $this->row( $post_id ), 'An untrashed post is a draft.' );

		wp_publish_post( $post_id );
		$this->sync->flush();
		$this->assertNotNull( $this->row( $post_id ) );

		wp_delete_post( $post_id, true );
		$this->sync->flush();
		$this->assertNull( $this->row( $post_id ) );
	}

	/**
	 * A password removes the row, and removing the password brings it back.
	 *
	 * @return void
	 */
	public function test_row_follows_the_password(): void {
		$post_id = $this->create_indexed();

		foreach ( array(
			'secret' => false,
			''       => true,
		) as $password => $is_indexed ) {
			wp_update_post(
				array(
					'ID'            => $post_id,
					'post_password' => (string) $password,
				)
			);
			$this->sync->flush();
			$this->assertSame( $is_indexed, null !== $this->row( $post_id ) );
		}
	}

	/**
	 * Autosaves, revisions, other post types and foreign meta do not touch the index.
	 *
	 * @return void
	 */
	public function test_unrelated_changes_are_ignored(): void {
		$post_id = $this->create_indexed();
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );

		wp_save_post_revision( $post_id );
		_wp_put_post_revision( $post_id, true );
		update_post_meta( $post_id, '_edit_lock', '1' );
		update_post_meta( $page_id, MetaKey::Price->value, 5 );

		// WordPress passes 0 when a key is deleted from all posts; get_post( 0 ) is the current post.
		$GLOBALS['post'] = get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulates the loop.
		$this->sync->mark_meta( array(), 0, MetaKey::Price->value );
		unset( $GLOBALS['post'] );

		$this->assertSame( 0, $this->count_writes( array( $this->sync, 'flush' ) ) );
	}

	/**
	 * A bulk operation writes every full batch at once and the rest at the end of the request.
	 *
	 * @return void
	 */
	public function test_bulk_changes_are_written_in_batches(): void {
		$post_ids = array();
		$create   = static function () use ( &$post_ids ): void {
			$post_ids = self::factory()->post->create_many( 5, array( 'post_type' => Property::POST_TYPE ) );
		};

		$this->assertSame( 2, $this->count_writes( $create ) );
		$this->assertNotNull( $this->row( $post_ids[3] ) );
		$this->assertNull( $this->row( $post_ids[4] ) );
		$this->assertSame( 1, $this->count_writes( array( $this->sync, 'flush' ) ) );
		$this->assertNotNull( $this->row( $post_ids[4] ) );
	}

	/**
	 * Creates a published property that is already in the index.
	 *
	 * @return int
	 */
	private function create_indexed(): int {
		$post_id = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		$this->sync->flush();

		return $post_id;
	}

	/**
	 * Flushes the synchronization while queries with a given part fail.
	 *
	 * @param string $part     Part of the queries.
	 * @param int    $failures Number of queries that fail.
	 * @return array{int, string} Number of such queries and the PHP error log.
	 */
	private function flush_with_broken( string $part, int $failures = PHP_INT_MAX ): array {
		$file    = wp_tempnam();
		$old_log = ini_set( 'error_log', $file ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Keeps the message out of the test output.

		try {
			$reads = $this->with_broken_queries( $part, array( $this->sync, 'flush' ), 1, $failures );

			return array( $reads, implode( '', (array) file( $file ) ) );
		} finally {
			ini_set( 'error_log', (string) $old_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restores the setting.
			wp_delete_file( $file );
		}
	}

	/**
	 * Throws an error, as a filter of another plugin may, while rows are written.
	 *
	 * @return callable The filter to remove.
	 *
	 * @throws TypeError Never: only the filter throws it.
	 */
	private function break_writes(): callable {
		$break = static fn ( string $query ): string => str_starts_with( $query, 'REPLACE INTO' ) ? throw new TypeError( 'Wrong query.' ) : $query;
		add_filter( 'query', $break );

		return $break;
	}

	/**
	 * Returns the index row of a property, read from the database on every call.
	 *
	 * @phpstan-impure
	 *
	 * @param int $post_id Property ID.
	 * @return object|null
	 */
	private function row( int $post_id ): ?object {
		global $wpdb;

		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE post_id = %d', ( new IndexTable() )->name(), $post_id ) );
	}

	/**
	 * Counts the statements that change the index table during a call.
	 *
	 * @param callable $callback Code to run.
	 * @return int
	 */
	private function count_writes( callable $callback ): int {
		$writes  = 0;
		$counter = static function ( string $query ) use ( &$writes ): string {
			$writes += preg_match( '/^(REPLACE|INSERT|DELETE|UPDATE).*mbre_property_index/i', $query );

			return $query;
		};

		add_filter( 'query', $counter );
		$callback();
		remove_filter( 'query', $counter );

		return $writes;
	}
}
