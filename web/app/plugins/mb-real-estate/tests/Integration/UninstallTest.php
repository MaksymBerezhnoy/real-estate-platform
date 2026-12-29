<?php
/**
 * Tests for the removal of the plugin.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration;

use MB\RealEstate\Ai\CachedModel;
use MB\RealEstate\Ai\FailureLog;
use MB\RealEstate\Ai\RequestLimits;
use MB\RealEstate\Generator\PhotoLibrary;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\BackgroundFill;
use MB\RealEstate\Search\IndexRebuilder;
use MB\RealEstate\Search\IndexSchema;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Tests\Integration\Search\DetachSync;
use MB\RealEstate\Tests\Integration\Search\RealTables;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The database shows what is really left.

/**
 * Removal tests: derived data goes, content stays.
 */
final class UninstallTest extends WP_UnitTestCase {

	use DetachSync;
	use RealTables;

	/**
	 * Options that must be there before the removal: otherwise the test would not notice a forgotten one.
	 */
	private const OPTIONS = array(
		'_transient_mbre_ai_answer_test',
		'_transient_mbre_ai_limit_minute',
		'_transient_mbre_index_error',
		'_transient_timeout_mbre_ai_answer_test',
		'_transient_timeout_mbre_ai_limit_minute',
		'_transient_timeout_mbre_index_error',
		'mbre_ai_last_failure',
		'mbre_index_checked_at',
		'mbre_index_filled',
		'mbre_index_incomplete',
		'mbre_index_rebuild',
		'mbre_index_rebuilt_at',
		'mbre_index_schema_version',
		'mbre_index_skipped',
		'mbre_photo_metadata',
	);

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
	 * Property with an agency and a photo.
	 *
	 * @var int
	 */
	private int $post_id;

	/**
	 * Photo of the property.
	 *
	 * @var int
	 */
	private int $photo_id;

	/**
	 * Agency of the property.
	 *
	 * @var int
	 */
	private int $agency_id;

	/**
	 * Creates the content.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->use_real_tables();
		$this->detach_sync();

		$this->table     = new IndexTable();
		$this->state     = new IndexState();
		$this->agency_id = self::factory()->term->create( array( 'taxonomy' => Agency::TAXONOMY ) );
		$this->photo_id  = self::factory()->attachment->create();
		$this->post_id   = self::factory()->post->create(
			array(
				'post_type'  => Property::POST_TYPE,
				'meta_input' => array( MetaKey::Price->value => 90000 ),
			)
		);
		wp_set_object_terms( $this->post_id, $this->agency_id, Agency::TAXONOMY );
	}

	/**
	 * Deletes what the table changes have committed and leaves an empty index.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		wp_delete_post( $this->post_id, true );
		wp_delete_attachment( $this->photo_id, true );
		wp_delete_term( $this->agency_id, Agency::TAXONOMY );

		// After a failure all of this is still there and would break other tests.
		$this->table->drop( $this->table->name() . '_old' );
		delete_option( PhotoLibrary::OPTION );
		delete_option( FailureLog::OPTION );
		delete_option( IndexRebuilder::REBUILT_OPTION );
		delete_option( IndexState::SKIPPED_OPTION );

		delete_option( IndexSchema::VERSION_OPTION );
		( new IndexSchema( $this->table, $this->state ) )->ensure();
		$this->state->mark_complete( microtime( true ) );
		wp_unschedule_hook( BackgroundFill::HOOK );
		self::commit_transaction();

		parent::tear_down();
	}

	/**
	 * The tables, the options and the cron events are removed; the property, its terms and its photo are not.
	 *
	 * @return void
	 */
	public function test_only_derived_data_is_removed(): void {
		$this->create_derived_data();

		$this->assertCount( 3, $this->tables() );
		$this->assertSame( array(), array_diff( self::OPTIONS, $this->options() ), 'Options that the test did not create.' );
		$this->assertNotFalse( wp_next_scheduled( BackgroundFill::HOOK, array( 1 ) ) );

		$this->uninstall();

		$this->assertSame( array(), $this->tables() );
		$this->assertSame( array(), $this->options() );
		$this->assertFalse( wp_next_scheduled( BackgroundFill::HOOK, array( 1 ) ) );

		clean_post_cache( $this->post_id );
		$this->assertSame( Property::POST_TYPE, get_post_type( $this->post_id ) );
		$this->assertSame( '90000', (string) get_post_meta( $this->post_id, MetaKey::Price->value, true ) );
		$this->assertSame( array( $this->agency_id ), wp_get_object_terms( $this->post_id, Agency::TAXONOMY, array( 'fields' => 'ids' ) ) );
		$this->assertSame( 'attachment', get_post_type( $this->photo_id ) );
	}

	/**
	 * Everything is removed under the lock, which is given time to become free, and the cron event that
	 * the last step may have planned goes after it.
	 *
	 * @return void
	 */
	public function test_removal_order_and_lock_timeout(): void {
		$this->create_derived_data();

		$order    = array();
		$patterns = array(
			'lock'    => '/GET_LOCK\(.*, 30\)/',
			'tables'  => '/^DROP TABLE/',
			'options' => '/^DELETE FROM .*mbre_/',
			'unlock'  => '/RELEASE_LOCK/',
			'cron'    => "/^UPDATE .*'cron'/s",
		);
		$recorder = static function ( string $query ) use ( &$order, $patterns ): string {
			foreach ( $patterns as $name => $pattern ) {
				if ( preg_match( $pattern, $query ) && end( $order ) !== $name ) {
					$order[] = $name;
				}
			}

			return $query;
		};

		add_filter( 'query', $recorder );
		$this->uninstall();
		remove_filter( 'query', $recorder );

		$this->assertSame( array_keys( $patterns ), $order );
	}

	/**
	 * Runs the file the way WordPress does.
	 *
	 * @return void
	 */
	private function uninstall(): void {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'mb-real-estate/mb-real-estate.php' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The constant of WordPress.
		}

		require dirname( __DIR__, 2 ) . '/uninstall.php';
	}

	/**
	 * Leaves everything that the plugin can store: a finished rebuild, a running one, a killed one and errors.
	 *
	 * @return void
	 */
	private function create_derived_data(): void {
		$schema    = new IndexSchema( $this->table, $this->state );
		$rebuilder = new IndexRebuilder( $this->table, $this->state, new RowBuilder() );
		$breaker   = static fn ( string $query ): string => str_starts_with( $query, 'CREATE TABLE' ) ? '' : $query;

		delete_option( IndexSchema::VERSION_OPTION );
		add_filter( 'query', $breaker );
		$schema->ensure();
		remove_filter( 'query', $breaker );

		$this->table->create( $this->table->name() );
		$rebuilder->run();
		$rebuilder->start();
		$schema->ensure();
		$this->table->create( $this->table->name() . '_old' );
		$this->state->mark_incomplete( 'Test.' );

		update_option( PhotoLibrary::OPTION, array( 'photo.jpg' => array( 'width' => 1 ) ), false );
		( new FailureLog() )->record( 'Test.' );
		set_transient( CachedModel::PREFIX . 'test', array( 'rooms' => 2 ), MINUTE_IN_SECONDS );
		( new RequestLimits() )->admit( '192.0.2.1' );
		wp_schedule_single_event( time() + HOUR_IN_SECONDS, BackgroundFill::HOOK, array( 1 ) );
	}

	/**
	 * Returns the index tables in the database.
	 *
	 * @return array<int, string>
	 */
	private function tables(): array {
		global $wpdb;

		return $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $this->table->name() ) . '%' ) );
	}

	/**
	 * Returns the names of the plugin's options and transients. An option that the plugin gets later is
	 * found too. WordPress itself stores the "children" of a hierarchical taxonomy.
	 *
	 * @return array<int, string>
	 */
	private function options(): array {
		global $wpdb;

		return $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '%mbre\\_%' AND option_name NOT LIKE '%\\_children' ORDER BY option_name" );
	}
}
