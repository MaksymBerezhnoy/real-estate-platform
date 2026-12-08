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
use MB\RealEstate\Search\IndexSync;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use RuntimeException;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The tests look at the table itself.

/**
 * Index rebuild tests: five published properties, batches of two.
 */
final class IndexRebuilderTest extends WP_UnitTestCase {

	use RealTables;

	/**
	 * Index table.
	 *
	 * @var IndexTable
	 */
	private IndexTable $table;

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

		$this->table     = new IndexTable();
		$this->rebuilder = new IndexRebuilder( $this->table, new RowBuilder(), 2 );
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
		foreach ( array( ...$this->post_ids, $this->draft_id ) as $post_id ) {
			wp_delete_post( $post_id, true );
		}

		delete_option( IndexSchema::VERSION_OPTION );
		delete_option( IndexRebuilder::REBUILT_OPTION );
		( new IndexSchema( $this->table ) )->maybe_upgrade();
		wp_clear_scheduled_hook( IndexRebuilder::CRON_HOOK );
		self::commit_transaction();

		parent::tear_down();
	}

	/**
	 * The search sees the old index until the last batch, then the complete new one.
	 *
	 * @return void
	 */
	public function test_index_is_replaced_after_the_last_batch(): void {
		$stale = 999999;
		$this->table->write( $this->table->name(), array( $this->row( $stale ) ) );

		$progress = $this->rebuilder->start();
		$this->assertSame( array( 0, 5, false ), array( $progress->processed, $progress->total, $progress->is_done ) );

		foreach ( array( 2, 4 ) as $processed ) {
			$progress = $this->rebuilder->step();

			$this->assertSame( $processed, $progress->processed );
			$this->assertFalse( $progress->is_done );
			$this->assertSame( array( $stale ), $this->indexed() );
		}

		$this->assertTrue( $this->rebuilder->step()->is_done );
		$this->assertSame( $this->post_ids, $this->indexed() );
		$this->assertFalse( $this->table->exists( $this->table->build_name() ) );
		$this->assertSame( 1, did_action( 'mbre_index_rebuilt' ) );
		$this->assertEqualsWithDelta( time(), get_option( IndexRebuilder::REBUILT_OPTION ), 5 );
	}

	/**
	 * A property saved or unpublished while the rebuild runs is up to date after the swap.
	 *
	 * @return void
	 */
	public function test_changes_during_a_rebuild_are_kept(): void {
		$sync = new IndexSync( $this->table, new RowBuilder() );
		$sync->register();

		$this->rebuilder->start();
		$this->rebuilder->step();

		update_post_meta( $this->post_ids[0], MetaKey::Price->value, 77000 );
		wp_trash_post( $this->post_ids[1] );
		update_post_meta( $this->post_ids[4], MetaKey::Price->value, 88000 );
		$sync->flush();

		$this->rebuilder->step();
		$this->rebuilder->step();

		global $wpdb;

		$this->assertSame( array( $this->post_ids[0], $this->post_ids[2], $this->post_ids[3], $this->post_ids[4] ), $this->indexed() );
		$this->assertSame( array( '77000', '0', '0', '88000' ), $wpdb->get_col( $wpdb->prepare( 'SELECT price FROM %i ORDER BY post_id', $this->table->name() ) ) );
	}

	/**
	 * A step without a started rebuild fails instead of publishing an empty index.
	 *
	 * @return void
	 */
	public function test_step_needs_a_started_rebuild(): void {
		$this->expectException( RuntimeException::class );

		$this->rebuilder->step();
	}

	/**
	 * A new schema version drops an unfinished rebuild and schedules a background one, which fills the table.
	 *
	 * @return void
	 */
	public function test_schema_change_rebuilds_the_index(): void {
		$this->rebuilder->register();
		$this->rebuilder->start();
		update_option( IndexSchema::VERSION_OPTION, IndexSchema::VERSION + 1 );

		( new IndexSchema( $this->table ) )->maybe_upgrade();

		$this->assertFalse( $this->table->exists( $this->table->build_name() ) );
		$this->assertSame( array(), $this->indexed() );
		$this->assertNotFalse( wp_next_scheduled( IndexRebuilder::CRON_HOOK ) );

		$this->rebuilder->run_in_background();

		$this->assertSame( $this->post_ids, $this->indexed() );
		$this->assertFalse( wp_next_scheduled( IndexRebuilder::CRON_HOOK ) );
	}

	/**
	 * Returns the indexed property IDs.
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
