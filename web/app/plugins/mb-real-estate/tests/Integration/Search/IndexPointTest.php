<?php
/**
 * Tests of the point of a property in the search index.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Search;

use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\Meta\PropertyMeta;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexRebuilder;
use MB\RealEstate\Search\IndexSchema;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexSync;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The tests look at the table itself.

/**
 * Checks that every writer of a row stores the point of the property: x is the longitude, y the latitude.
 */
final class IndexPointTest extends WP_UnitTestCase {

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
	 * A property with coordinates and one without.
	 *
	 * @var array{int, int}
	 */
	private array $post_ids;

	/**
	 * Creates the properties while nothing synchronizes them.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->use_real_tables();
		$this->detach_sync();

		// The test library unregisters all meta after every test.
		( new PropertyMeta() )->register_meta();

		$this->table    = new IndexTable();
		$this->state    = new IndexState();
		$this->post_ids = array(
			self::factory()->post->create(
				array(
					'post_type'  => Property::POST_TYPE,
					'meta_input' => array(
						MetaKey::Latitude->value  => 50.4621,
						MetaKey::Longitude->value => 30.4789,
					),
				)
			),
			self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) ),
		);
	}

	/**
	 * Leaves an empty table of the current version for the other tests.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		foreach ( $this->post_ids as $post_id ) {
			wp_delete_post( $post_id, true );
		}

		delete_option( IndexSchema::VERSION_OPTION );
		delete_option( IndexRebuilder::REBUILT_OPTION );
		( new IndexSchema( $this->table, $this->state ) )->ensure();
		$this->state->mark_complete( microtime( true ) );
		self::commit_transaction();

		parent::tear_down();
	}

	/**
	 * A rebuild stores the longitude and the latitude of a property, and (0, 0) for one without coordinates.
	 *
	 * @return void
	 */
	public function test_rebuild_stores_the_point(): void {
		$this->rebuild();

		$this->assertSame( array( 30.4789, 50.4621 ), $this->point( $this->post_ids[0] ) );
		$this->assertSame( array( 0.0, 0.0 ), $this->point( $this->post_ids[1] ) );
	}

	/**
	 * A change of the coordinates moves the point when the synchronization writes the row.
	 *
	 * @return void
	 */
	public function test_sync_moves_the_point(): void {
		$this->rebuild();

		$sync = new IndexSync( $this->table, $this->state, new RowBuilder() );
		$sync->register();

		update_post_meta( $this->post_ids[0], MetaKey::Latitude->value, 50.4501 );
		update_post_meta( $this->post_ids[0], MetaKey::Longitude->value, 30.5234 );
		delete_post_meta( $this->post_ids[0], MetaKey::Longitude->value );
		update_post_meta( $this->post_ids[1], MetaKey::Longitude->value, 30.6012 );
		$sync->flush();

		$this->assertSame( array( 0.0, 50.4501 ), $this->point( $this->post_ids[0] ) );
		$this->assertSame( array( 30.6012, 0.0 ), $this->point( $this->post_ids[1] ) );
		$this->assertSame( array( '0.000000', '50.450100' ), $this->columns( $this->post_ids[0] ) );
	}

	/**
	 * An installation with the table of version 4 gets the table with the point and fills it.
	 *
	 * @return void
	 */
	public function test_version_4_is_rebuilt_with_the_point(): void {
		global $wpdb;

		$this->table->drop( $this->table->name() );
		$wpdb->query( $wpdb->prepare( 'CREATE TABLE %i ( post_id BIGINT UNSIGNED NOT NULL, lat DECIMAL(9,6) NOT NULL DEFAULT 0, lng DECIMAL(9,6) NOT NULL DEFAULT 0, PRIMARY KEY (post_id) ) ENGINE=InnoDB', $this->table->name() ) );
		update_option( IndexSchema::VERSION_OPTION, 4 );

		( new IndexSchema( $this->table, $this->state ) )->maybe_upgrade();

		$this->assertSame( 5, (int) get_option( IndexSchema::VERSION_OPTION ) );
		$this->assertFalse( $this->state->is_complete() );
		$this->assertSame( 0, $this->table->count() );
		$this->assertSame( 'point', $wpdb->get_var( $wpdb->prepare( 'SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s', $this->table->name(), 'location' ) ) );

		$this->rebuild();

		$this->assertSame( array( 30.4789, 50.4621 ), $this->point( $this->post_ids[0] ) );
	}

	/**
	 * The benchmark copies the rows to a second language with their points.
	 *
	 * @return void
	 */
	public function test_benchmark_copies_the_point(): void {
		global $wpdb;

		require_once dirname( __DIR__, 7 ) . '/bin/benchmark/functions.php';

		$this->rebuild();

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The statement of the benchmark, as it runs there.
		$this->assertSame( 2, $wpdb->query( mbre_bench_copy_language_sql( $this->table->name(), 'xx' ) ) );
		$this->assertSame( array( 30.4789, 50.4621 ), $this->point( $this->post_ids[0] + 100000000 ) );
		$this->assertSame( 'xx', $wpdb->get_var( $wpdb->prepare( 'SELECT lang FROM %i WHERE post_id = %d', $this->table->name(), $this->post_ids[1] + 100000000 ) ) );
	}

	/**
	 * Only MySQL from version 8 gets the SRID attribute: MariaDB rejects it, and so does MySQL 5.7.
	 *
	 * @return void
	 */
	public function test_point_type_follows_the_server(): void {
		$this->assertSame( 'POINT NOT NULL', IndexTable::point_type( '10.11.14-MariaDB-ubu2204-log', '10.11.14' ) );
		$this->assertSame( 'POINT NOT NULL', IndexTable::point_type( '5.5.5-10.11.14-MariaDB', '5.5.5' ) );
		$this->assertSame( 'POINT NOT NULL', IndexTable::point_type( '5.7.44-log', '5.7.44' ) );
		$this->assertSame( 'POINT NOT NULL SRID 0', IndexTable::point_type( '8.0.40', '8.0.40' ) );
		$this->assertSame( 'POINT NOT NULL SRID 0', IndexTable::point_type( '8.4.3', '8.4.3' ) );
	}

	/**
	 * Rebuilds the whole index.
	 *
	 * @return void
	 */
	private function rebuild(): void {
		$this->assertTrue( ( new IndexRebuilder( $this->table, $this->state, new RowBuilder() ) )->run()->is_done );
	}

	/**
	 * Returns the stored point of a property.
	 *
	 * @param int $post_id Property ID.
	 * @return array{float, float} X and y.
	 */
	private function point( int $post_id ): array {
		global $wpdb;

		$point = $wpdb->get_row( $wpdb->prepare( 'SELECT ST_X(location) AS x, ST_Y(location) AS y FROM %i WHERE post_id = %d', $this->table->name(), $post_id ) );

		return array( (float) $point->x, (float) $point->y );
	}

	/**
	 * Returns the longitude and the latitude columns of a property.
	 *
	 * @param int $post_id Property ID.
	 * @return array{string, string}
	 */
	private function columns( int $post_id ): array {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT lng, lat FROM %i WHERE post_id = %d', $this->table->name(), $post_id ) );

		return array( $row->lng, $row->lat );
	}
}
