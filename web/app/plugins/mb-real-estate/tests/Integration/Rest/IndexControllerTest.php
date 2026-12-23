<?php
/**
 * Tests for the endpoint of the search index.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Rest;

use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Rest\IndexController;
use MB\RealEstate\Search\BackgroundFill;
use MB\RealEstate\Search\IndexHealth;
use MB\RealEstate\Search\IndexRebuilder;
use MB\RealEstate\Search\IndexSchema;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexStatus;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Tests\Integration\Search\BreaksQueries;
use MB\RealEstate\Tests\Integration\Search\DetachSync;
use MB\RealEstate\Tests\Integration\Search\RealTables;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTest_Factory;
use WP_UnitTestCase;

/**
 * Index endpoint tests: five published properties, batches of two.
 */
final class IndexControllerTest extends WP_UnitTestCase {

	use BreaksQueries;
	use DetachSync;
	use RealTables;

	private const INDEX = '/mbre/v1/index';

	private const START = '/mbre/v1/index/rebuild';

	private const STEP = '/mbre/v1/index/rebuild/step';

	/**
	 * Users by role.
	 *
	 * @var array<string, int>
	 */
	private static array $user_ids = array();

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
	 * Published properties.
	 *
	 * @var array<int, int>
	 */
	private array $post_ids;

	/**
	 * Location to delete after the test.
	 *
	 * @var int
	 */
	private int $term_id = 0;

	/**
	 * Path of the error log during a test.
	 *
	 * @var string
	 */
	private string $log;

	/**
	 * Error log of PHP to put back.
	 *
	 * @var string
	 */
	private string $old_log;

	/**
	 * Creates the users once: a new table commits the transaction, so they are deleted by hand.
	 *
	 * @param WP_UnitTest_Factory $factory Factory.
	 * @return void
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ): void {
		foreach ( array( 'administrator', 'editor' ) as $role ) {
			self::$user_ids[ $role ] = $factory->user->create( array( 'role' => $role ) );
		}
	}

	/**
	 * Deletes the users.
	 *
	 * @return void
	 */
	public static function wpTearDownAfterClass(): void {
		array_map( array( self::class, 'delete_user' ), self::$user_ids );
	}

	/**
	 * Creates the properties and an index with one old row. The administrator is logged in.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->use_real_tables();
		$this->detach_sync();

		$this->log       = (string) tempnam( get_temp_dir(), 'mbre' );
		$this->old_log   = (string) ini_set( 'error_log', $this->log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- The tests read the log.
		$this->table     = new IndexTable();
		$this->rebuilder = new IndexRebuilder( $this->table, new IndexState(), new RowBuilder(), 2 );
		$this->post_ids  = self::factory()->post->create_many( 5, array( 'post_type' => Property::POST_TYPE ) );

		$old_row = ( new RowBuilder() )->build( get_post( $this->post_ids[0] ) );
		$this->table->write( $this->table->name(), array( array( 'post_id' => 999999 ) + $old_row ) );
		wp_set_current_user( self::$user_ids['administrator'] );
	}

	/**
	 * Deletes what the rebuild has committed and leaves an empty index.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		ini_set( 'error_log', $this->old_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- See set_up().
		wp_delete_file( $this->log );

		foreach ( $this->post_ids as $post_id ) {
			wp_delete_post( $post_id, true );
		}

		if ( $this->term_id > 0 ) {
			wp_delete_term( $this->term_id, Location::TAXONOMY );
		}

		delete_option( IndexSchema::VERSION_OPTION );
		delete_option( IndexRebuilder::REBUILT_OPTION );
		( new IndexSchema( $this->table, new IndexState() ) )->ensure();
		( new IndexState() )->mark_complete( microtime( true ) );
		wp_unschedule_hook( BackgroundFill::HOOK );
		self::commit_transaction();

		parent::tear_down();
	}

	/**
	 * Nobody else learns anything or starts anything.
	 *
	 * @testWith ["", 401]
	 *           ["editor", 403]
	 *
	 * @param string $role   Role, empty for a visitor.
	 * @param int    $status Expected status.
	 * @return void
	 */
	public function test_only_an_administrator_rebuilds( string $role, int $status ): void {
		$token = $this->rebuilder->start()->token;
		wp_set_current_user( self::$user_ids[ $role ] ?? 0 );

		foreach ( array(
			self::START => array( 'force' => true ),
			self::STEP  => array( 'token' => $token ),
		) as $route => $params ) {
			$response = $this->post( $route, $params );

			$this->assertSame( $status, $response->get_status() );
			$this->assertSame( 'rest_forbidden', $response->get_data()['code'] );
			$this->assertSame( array( 'status' => $status ), $response->get_data()['data'] );
		}

		$progress = $this->rebuilder->progress();
		$this->assertNotNull( $progress );
		$this->assertSame( array( $token, 0 ), array( $progress->token, $progress->processed ) );
	}

	/**
	 * The state of the index and the messages of the database are for administrators only.
	 *
	 * @testWith ["", 401]
	 *           ["editor", 403]
	 *
	 * @param string $role   Role, empty for a visitor.
	 * @param int    $status Expected status.
	 * @return void
	 */
	public function test_only_an_administrator_sees_the_index( string $role, int $status ): void {
		wp_set_current_user( self::$user_ids[ $role ] ?? 0 );
		$response = $this->get();

		$this->assertSame( $status, $response->get_status() );
		$this->assertSame( array( 'code', 'message', 'data' ), array_keys( $response->get_data() ) );
		$this->assertSame( array( 'status' => $status ), $response->get_data()['data'] );
	}

	/**
	 * The numbers may differ while Site Health has nothing to say: it does not count the properties.
	 *
	 * @return void
	 */
	public function test_index_does_not_match(): void {
		delete_option( IndexRebuilder::REBUILT_OPTION );
		$response = $this->get();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				'summary'      => ( new IndexHealth( $this->table, new IndexState(), new IndexSchema( $this->table, new IndexState() ) ) )->summary(),
				'published'    => 5,
				'rows'         => 1,
				'is_matching'  => false,
				'last_rebuild' => null,
				'running'      => null,
				'problems'     => array( 'The index does not match the published properties without a password.' ),
			),
			$response->get_data()
		);
		$this->assertSame( 'good', $response->get_data()['summary']['status'] );
		$this->assert_schema( $response );
	}

	/**
	 * After a rebuild the numbers match and its time is known.
	 *
	 * @return void
	 */
	public function test_index_after_a_rebuild(): void {
		$this->rebuilder->run();
		$response = $this->get();
		$data     = $response->get_data();

		$this->assertSame( array( 5, 5, true ), array( $data['published'], $data['rows'], $data['is_matching'] ) );
		$this->assertSame( $this->rebuilder->rebuilt_timestamp(), rest_parse_date( $data['last_rebuild'] ) );
		$this->assert_schema( $response );
	}

	/**
	 * The state tells a repair in the background from a rebuild of somebody else, but not the token.
	 *
	 * @return void
	 */
	public function test_index_during_a_rebuild(): void {
		$this->rebuilder->step( $this->rebuilder->start( false, true )->token );
		$response = $this->get();

		$this->assertSame(
			array(
				'processed'     => 2,
				'total'         => 5,
				'is_background' => true,
				'is_abandoned'  => false,
			),
			$response->get_data()['running']
		);
		$this->assert_schema( $response );
	}

	/**
	 * The page shows the problem of the index in the words of Site Health.
	 *
	 * @return void
	 */
	public function test_index_with_a_problem(): void {
		( new IndexState() )->mark_incomplete( 'The disk is full.' );
		$summary = $this->get()->get_data()['summary'];

		$this->assertSame( 'recommended', $summary['status'] );
		$this->assertStringContainsString( 'The disk is full.', implode( ' ', $summary['paragraphs'] ) );
	}

	/**
	 * Why the table cannot be created is both in the text and in the technical messages.
	 *
	 * @return void
	 */
	public function test_index_without_a_table(): void {
		$this->table->drop( $this->table->name() );
		set_transient( IndexSchema::ERROR_TRANSIENT, 'The table cannot be created: CREATE command denied' );

		$response = $this->get();
		$data     = $response->get_data();
		delete_transient( IndexSchema::ERROR_TRANSIENT );

		$this->assertSame( 'critical', $data['summary']['status'] );
		$this->assertContains( 'Last problem: The table cannot be created: CREATE command denied', $data['summary']['paragraphs'] );
		$this->assertSame( array( null, false ), array( $data['rows'], $data['is_matching'] ) );
		$this->assertContains( 'The table cannot be created: CREATE command denied', $data['problems'] );
		$this->assert_schema( $response );
	}

	/**
	 * A login cookie without a nonce is not enough: another site could send such a request.
	 *
	 * @return void
	 */
	public function test_cookie_needs_a_nonce(): void {
		$GLOBALS['wp_rest_auth_cookie'] = true; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- What WordPress sets for a cookie.

		try {
			rest_cookie_check_errors( null );
		} finally {
			unset( $GLOBALS['wp_rest_auth_cookie'] );
		}

		$this->assertSame( 401, $this->post( self::START )->get_status() );
		$this->assertNull( $this->rebuilder->progress() );
	}

	/**
	 * The plugin registers both routes, and together they rebuild the index.
	 *
	 * @return void
	 */
	public function test_rebuild(): void {
		$started = $this->post( self::START );

		$this->assertSame( 200, $started->get_status() );
		$this->assertSame( array( 0, 5, false ), $this->describe( $started ) );

		$finished = $this->post( self::STEP, array( 'token' => $started->get_data()['token'] ) );

		$this->assertSame( 200, $finished->get_status() );
		$this->assertSame( array( 5, 5, true ), $this->describe( $finished ) );
		$this->assertSame( $this->post_ids, $this->indexed() );
	}

	/**
	 * The search sees the old index until the last step, so a closed page breaks nothing.
	 *
	 * @return void
	 */
	public function test_old_index_stays_until_the_last_step(): void {
		$token = $this->rebuilder->start()->token;

		foreach ( array( 2, 4 ) as $processed ) {
			$this->assertSame( array( $processed, 5, false ), $this->describe( $this->step( $token ) ) );
			$this->assertSame( array( 999999 ), $this->indexed() );
		}

		$this->assertSame( array( 5, 5, true ), $this->describe( $this->step( $token ) ) );
		$this->assertSame( $this->post_ids, $this->indexed() );
	}

	/**
	 * One request does as many batches as fit into its time.
	 *
	 * @return void
	 */
	public function test_step_does_several_batches(): void {
		$this->assertSame( array( 5, 5, true ), $this->describe( $this->step( $this->rebuilder->start()->token, 60.0 ) ) );
	}

	/**
	 * A rebuild of somebody else goes on unless it is replaced on purpose.
	 *
	 * @return void
	 */
	public function test_running_rebuild_is_replaced_only_by_force(): void {
		$token    = $this->rebuilder->start()->token;
		$response = $this->post( self::START );

		$this->assert_error( 409, 'mbre_index_rebuild_running', 'Another index rebuild is running.', $response );
		$this->assertSame( $token, $this->rebuilder->progress()?->token );

		$this->assertSame( 200, $this->post( self::START, array( 'force' => true ) )->get_status() );
		$this->assert_error( 409, 'mbre_index_rebuild_replaced', 'This index rebuild is no longer running: it was finished or replaced.', $this->post( self::STEP, array( 'token' => $token ) ) );
		$this->assertNotNull( $this->rebuilder->progress() );
	}

	/**
	 * A repair in the background gives way: the administrator does not have to wait for WP-Cron.
	 *
	 * @return void
	 */
	public function test_background_rebuild_is_replaced(): void {
		$token = $this->rebuilder->start( false, true )->token;

		$this->assertSame( 200, $this->post( self::START )->get_status() );
		$this->assertNotSame( $token, $this->rebuilder->progress()?->token );
	}

	/**
	 * After a failed read or write the next rebuild starts at once.
	 *
	 * @testWith ["ORDER BY ID LIMIT", "The next properties cannot be read."]
	 *           ["_mbre_property_index_build` (", "A batch of the new index cannot be written."]
	 *
	 * @param string $part    Part of the queries that fail.
	 * @param string $details Expected technical message.
	 * @return void
	 */
	public function test_failed_step_ends_the_rebuild( string $part, string $details ): void {
		$token = $this->rebuilder->start()->token;

		$this->with_broken_queries(
			$part,
			function () use ( $token, $details ): void {
				$this->assert_error( 500, 'mbre_index_rebuild_failed', $details, $this->post( self::STEP, array( 'token' => $token ) ) );
			}
		);

		$this->assertStringContainsString( "MB Real Estate index, not rebuilt: {$details} (RuntimeException in ", (string) file_get_contents( $this->log ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.

		$this->assertNull( $this->rebuilder->progress() );
		$this->assertSame( array( 999999 ), $this->indexed() );
		$this->assertSame( 200, $this->post( self::START )->get_status() );
	}

	/**
	 * WordPress throws an Error, not an exception, when it finds a term of a property and cannot read it.
	 *
	 * @return void
	 */
	public function test_unreadable_term_ends_the_rebuild(): void {
		$this->term_id = self::factory()->term->create( array( 'taxonomy' => Location::TAXONOMY ) );
		wp_set_object_terms( $this->post_ids[0], $this->term_id, Location::TAXONOMY );
		$token = $this->rebuilder->start()->token;
		wp_cache_flush();

		$this->with_broken_queries(
			'SELECT t.*, tt.*',
			function () use ( $token ): void {
				$response = $this->post( self::STEP, array( 'token' => $token ) );

				$this->assertSame( 500, $response->get_status() );
				$this->assertSame( 'mbre_index_rebuild_failed', $response->get_data()['code'] );
				$this->assertStringContainsString( 'on null', $response->get_data()['data']['details'] );
			}
		);

		$this->assertNull( $this->rebuilder->progress() );
		$this->assertMatchesRegularExpression( '~on null \(Error in \S+class-wp-term-query\.php:\d+\)~', (string) file_get_contents( $this->log ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
	}

	/**
	 * When the options cannot be read, nobody has replaced the rebuild: the database has failed.
	 *
	 * @return void
	 */
	public function test_unreadable_options_are_a_failure(): void {
		$token = $this->rebuilder->start()->token;

		$this->with_broken_queries(
			"option_name = 'mbre_index_rebuild'",
			function () use ( $token ): void {
				$this->assert_error( 500, 'mbre_index_rebuild_failed', 'The state of the index rebuild cannot be read.', $this->post( self::STEP, array( 'token' => $token ) ) );
			}
		);

		$this->assertSame( $token, $this->rebuilder->progress()?->token );
	}

	/**
	 * The new index may be in place although the last step has failed: a client has to read the state again.
	 *
	 * @return void
	 */
	public function test_unsaved_state_after_the_last_step(): void {
		update_option( IndexState::FILLED_OPTION, 0 );
		$token = $this->rebuilder->start()->token;

		$this->with_broken_queries(
			"`option_name` = 'mbre_index_filled'",
			function () use ( $token ): void {
				$this->assert_error( 500, 'mbre_index_rebuild_failed', 'The index is rebuilt, but its state cannot be saved.', $this->post( self::STEP, array( 'token' => $token ) ) );
			}
		);

		$this->assertSame( $this->post_ids, $this->indexed() );
	}

	/**
	 * A step of a rebuild that another process has finished.
	 *
	 * @return void
	 */
	public function test_rebuild_finished_elsewhere(): void {
		$token = $this->rebuilder->start()->token;

		do {
			$progress = $this->rebuilder->step( $token );
		} while ( ! $progress->is_done );

		$this->assert_error( 409, 'mbre_index_rebuild_replaced', 'This index rebuild is no longer running: it was finished or replaced.', $this->post( self::STEP, array( 'token' => $token ) ) );
		$this->assertSame( $this->post_ids, $this->indexed() );
	}

	/**
	 * A start fails after the check of the index table.
	 *
	 * @return void
	 */
	public function test_failed_start(): void {
		$this->with_broken_queries(
			'CREATE TABLE',
			function (): void {
				$this->assert_error( 500, 'mbre_index_rebuild_failed', 'The table for the new index cannot be created.', $this->post( self::START ) );
			}
		);

		$this->assertSame( 200, $this->post( self::START )->get_status() );
	}

	/**
	 * Other code may throw an Error while the start is saved.
	 *
	 * @return void
	 */
	public function test_error_during_the_start(): void {
		$filter   = static fn ( string $value ): string => $value; // The state is an array.
		add_filter( 'pre_update_option_mbre_index_rebuild', $filter );
		$response = $this->post( self::START );
		remove_filter( 'pre_update_option_mbre_index_rebuild', $filter );

		$this->assertSame( 500, $response->get_status() );
		$this->assertSame( 'mbre_index_rebuild_failed', $response->get_data()['code'] );
		$this->assertStringContainsString( 'must be of type string, array given', $response->get_data()['data']['details'] );
		$this->assertStringContainsString( ' (TypeError in ', (string) file_get_contents( $this->log ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		$this->assertSame( 200, $this->post( self::START )->get_status() );
	}

	/**
	 * Nobody has replaced a rebuild whose table is lost, and the next one starts at once.
	 *
	 * @return void
	 */
	public function test_lost_table_is_a_failure(): void {
		$token = $this->rebuilder->start()->token;
		$this->table->drop( $this->table->build_name() );

		$this->assert_error( 500, 'mbre_index_rebuild_failed', 'The table of this index rebuild is lost: the rebuild has to start again.', $this->post( self::STEP, array( 'token' => $token ) ) );
		$this->assertSame( 200, $this->post( self::START )->get_status() );
	}

	/**
	 * A missing table is created first, as in WP-CLI, and the reason is shown when it cannot be.
	 *
	 * @return void
	 */
	public function test_missing_table_is_created(): void {
		$this->table->drop( $this->table->name() );
		delete_option( IndexSchema::VERSION_OPTION );

		$this->with_broken_queries(
			'CREATE TABLE',
			function (): void {
				$response = $this->post( self::START );

				$this->assertSame( 500, $response->get_status() );
				$this->assertStringStartsWith( 'The table cannot be created: ', $response->get_data()['data']['details'] );
			}
		);

		$this->assertSame( 200, $this->post( self::START )->get_status() );
		$this->assertTrue( $this->table->exists( $this->table->name() ) );
	}

	/**
	 * Wrong parameters are refused.
	 *
	 * @testWith ["/mbre/v1/index/rebuild", {"force": "maybe"}, "rest_invalid_param"]
	 *           ["/mbre/v1/index/rebuild/step", {}, "rest_missing_callback_param"]
	 *           ["/mbre/v1/index/rebuild/step", {"token": "1"}, "rest_invalid_param"]
	 *
	 * @param string               $route  Route.
	 * @param array<string, mixed> $params Parameters.
	 * @param string               $code   Expected code.
	 * @return void
	 */
	public function test_wrong_parameters( string $route, array $params, string $code ): void {
		$response = $this->post( $route, $params );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( $code, $response->get_data()['code'] );
	}

	/**
	 * Sends a request through the REST server.
	 *
	 * @param string               $route  Route.
	 * @param array<string, mixed> $params Parameters.
	 * @return WP_REST_Response
	 */
	private function post( string $route, array $params = array() ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', $route );
		$request->set_body_params( $params );

		return rest_do_request( $request );
	}

	/**
	 * Reads the state of the index.
	 *
	 * @return WP_REST_Response
	 */
	private function get(): WP_REST_Response {
		return rest_do_request( new WP_REST_Request( 'GET', self::INDEX ) );
	}

	/**
	 * Checks the state against the schema that the route publishes.
	 *
	 * @param WP_REST_Response $response Response.
	 * @return void
	 */
	private function assert_schema( WP_REST_Response $response ): void {
		$options = rest_get_server()->get_route_options( self::INDEX );
		$this->assertNotNull( $options );
		$schema = call_user_func( $options['schema'] );

		$this->assertSame( array_keys( $schema['properties'] ), array_keys( $response->get_data() ) );
		$this->assertTrue( rest_validate_value_from_schema( $response->get_data(), $schema, 'index' ) );
	}

	/**
	 * Continues a rebuild in batches of two.
	 *
	 * @param string $token Token of the rebuild.
	 * @param float  $limit Seconds per request, 0 for one batch.
	 * @return WP_REST_Response
	 */
	private function step( string $token, float $limit = 0.0 ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', self::STEP );
		$request->set_param( 'token', $token );

		$state      = new IndexState();
		$schema     = new IndexSchema( $this->table, $state );
		$status     = new IndexStatus( $this->table, $state, $schema, $this->rebuilder );
		$controller = new IndexController( $this->rebuilder, $schema, $status, new IndexHealth( $this->table, $state, $schema ), $limit );
		$response   = $controller->step( $request );
		$this->assertInstanceOf( WP_REST_Response::class, $response );

		return $response;
	}

	/**
	 * Returns the numbers of a response.
	 *
	 * @param WP_REST_Response $response Response.
	 * @return array{int, int, bool} Processed, total and whether the rebuild is done.
	 */
	private function describe( WP_REST_Response $response ): array {
		$data = $response->get_data();

		return array( $data['processed'], $data['total'], $data['is_done'] );
	}

	/**
	 * Checks an error with its technical message.
	 *
	 * @param int              $status   Expected status.
	 * @param string           $code     Expected code.
	 * @param string           $details  Expected technical message.
	 * @param WP_REST_Response $response Response.
	 * @return void
	 */
	private function assert_error( int $status, string $code, string $details, WP_REST_Response $response ): void {
		$this->assertSame( $code, $response->get_data()['code'] );
		$this->assertSame(
			array(
				'status'  => $status,
				'details' => $details,
			),
			$response->get_data()['data']
		);
	}

	/**
	 * Returns the properties in the live index.
	 *
	 * @return array<int, int>
	 */
	private function indexed(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The test looks at the table itself.
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT post_id FROM %i ORDER BY post_id', $this->table->name() ) ) );
	}
}
