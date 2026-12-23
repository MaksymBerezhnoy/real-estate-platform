<?php
/**
 * Tests of the index synchronization in a network of sites.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Multisite;

use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexRebuilder;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexSync;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\LocationSync;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Tests\Integration\Search\DetachSync;
use MB\RealEstate\Tests\Integration\Search\RealTables;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The tests look at the table itself.

/**
 * Two sites, each with its own index table.
 */
final class IndexSyncTest extends WP_UnitTestCase {

	use DetachSync;
	use RealTables;

	/**
	 * Index table of the current site.
	 *
	 * @var IndexTable
	 */
	private IndexTable $table;

	/**
	 * Synchronization under test, with batches of two properties.
	 *
	 * @var IndexSync
	 */
	private IndexSync $sync;

	/**
	 * Second site.
	 *
	 * @var int
	 */
	private int $site_id;

	/**
	 * Properties of the main site.
	 *
	 * @var array<int, int>
	 */
	private array $post_ids = array();

	/**
	 * Creates the second site with its index table.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'The suite needs a process of its own: use "composer test:multisite".' );
		}

		$this->use_real_tables();
		$this->detach_sync();

		$this->table   = new IndexTable();
		$this->sync    = new IndexSync( $this->table, new IndexState(), new RowBuilder(), 2 );
		$this->site_id = self::factory()->blog->create();
		$this->sync->register();

		switch_to_blog( $this->site_id );
		$this->table->create( $this->table->name() );
		restore_current_blog();
	}

	/**
	 * Deletes what the table changes have committed.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		if ( ! is_multisite() ) {
			parent::tear_down();
			return;
		}

		while ( ms_is_switched() ) {
			restore_current_blog();
		}

		foreach ( $this->post_ids as $post_id ) {
			wp_delete_post( $post_id, true );
		}

		$this->sync->flush();

		switch_to_blog( $this->site_id );
		$this->table->drop( $this->table->name() );
		restore_current_blog();

		// WordPress deletes the uploads of the site, and the tests share the content directory with the real one.
		add_filter( 'wpmu_delete_blog_upload_dir', static fn (): string => get_temp_dir() . 'mbre-no-uploads-' . wp_generate_uuid4() );
		wp_delete_site( $this->site_id );
		self::commit_transaction();

		parent::tear_down();
	}

	/**
	 * Properties with the same ID on two sites get their rows in the tables of their own sites.
	 *
	 * @return void
	 */
	public function test_every_site_gets_its_own_row(): void {
		$post_id = $this->create_property( 100 );

		switch_to_blog( $this->site_id );
		$this->assertSame( $post_id, $this->create_property( 200, $post_id ) );
		restore_current_blog();

		$this->sync->flush();

		$this->assertFalse( ms_is_switched() );
		$this->assertSame( array( $post_id => 100 ), $this->prices() );

		switch_to_blog( $this->site_id );
		$this->assertSame( array( $post_id => 200 ), $this->prices() );
	}

	/**
	 * A full batch is one of a single site: the other one keeps waiting for the end of the request.
	 *
	 * @return void
	 */
	public function test_full_batch_belongs_to_one_site(): void {
		$this->create_property( 100 );

		switch_to_blog( $this->site_id );
		$this->create_property( 200 );
		$this->create_property( 300 );
		$this->assertSame( array(), $this->prices() );

		$this->create_property( 400 );
		$this->assertSame( array( 200, 300 ), array_values( $this->prices() ) );
		restore_current_blog();
		$this->assertSame( array(), $this->prices() );

		$this->sync->flush();
		$this->assertSame( array( 100 ), array_values( $this->prices() ) );

		switch_to_blog( $this->site_id );
		$this->assertSame( array( 200, 300, 400 ), array_values( $this->prices() ) );
	}

	/**
	 * A failure on one site is reported there, with the ID of the site, and does not stop the others.
	 *
	 * @return void
	 */
	public function test_failure_belongs_to_its_site(): void {
		global $wpdb;

		$state = new IndexState();
		$state->mark_complete( microtime( true ) );

		switch_to_blog( $this->site_id );
		$state->mark_complete( microtime( true ) );
		$failed_id = $this->create_property( 200 );
		$this->table->drop( $this->table->name() );
		restore_current_blog();
		$this->create_property( 100 );

		$file       = wp_tempnam();
		$old_log    = (string) ini_set( 'error_log', $file ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restored below.
		$suppressed = $wpdb->suppress_errors( true );

		try {
			$this->sync->flush();
			$log = implode( '', (array) file( $file ) );
		} finally {
			$wpdb->suppress_errors( $suppressed );
			ini_set( 'error_log', $old_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restores the setting.
			wp_delete_file( $file );
		}

		$this->assertFalse( ms_is_switched() );
		$this->assertStringEndsWith( "site {$this->site_id}, not updated: $failed_id\n", $log );
		$this->assertSame( array( 100 ), array_values( $this->prices() ) );
		$this->assertTrue( $state->is_complete() );

		switch_to_blog( $this->site_id );
		$this->assertStringStartsWith( 'Some changed properties could not be updated.', (string) $state->problem() );
	}

	/**
	 * A location moved on another site changes the rows of that site.
	 *
	 * @return void
	 */
	public function test_moved_location_belongs_to_its_site(): void {
		global $wpdb;

		$locations = new LocationSync( $this->table, new IndexState(), $this->sync, new IndexRebuilder( $this->table, new IndexState(), new RowBuilder() ) );
		$locations->register();

		switch_to_blog( $this->site_id );
		$create   = static fn ( int $parent_id ): int => self::factory()->term->create(
			array(
				'taxonomy' => Location::TAXONOMY,
				'parent'   => $parent_id,
			)
		);
		$city     = $create( 0 );
		$old      = $create( $city );
		$new      = $create( $city );
		$block    = $create( $old );
		$post_id  = $this->create_property( 100 );
		$district = $wpdb->prepare( 'SELECT district_id FROM %i WHERE post_id = %d', $this->table->name(), $post_id );
		wp_set_object_terms( $post_id, $block, Location::TAXONOMY );
		$this->sync->flush();
		$this->assertSame( (string) $old, $wpdb->get_var( $district ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.

		wp_update_term( $block, Location::TAXONOMY, array( 'parent' => $new ) );
		restore_current_blog();
		$locations->flush();
		$this->assertFalse( ms_is_switched() );
		$this->sync->flush();

		switch_to_blog( $this->site_id );
		$this->assertSame( (string) $new, $wpdb->get_var( $district ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
	}

	/**
	 * Creates a property on the current site.
	 *
	 * @param int $price   Price.
	 * @param int $post_id Its ID, 0 for the next free one.
	 * @return int
	 */
	private function create_property( int $price, int $post_id = 0 ): int {
		$post_id = self::factory()->post->create(
			array(
				'import_id'  => $post_id,
				'post_type'  => Property::POST_TYPE,
				'meta_input' => array( MetaKey::Price->value => $price ),
			)
		);

		if ( ! ms_is_switched() ) {
			$this->post_ids[] = $post_id;
		}

		return $post_id;
	}

	/**
	 * Returns the indexed prices of the current site by property ID.
	 *
	 * @phpstan-impure
	 *
	 * @return array<int, int>
	 */
	private function prices(): array {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT post_id, price FROM %i ORDER BY post_id', $this->table->name() ), ARRAY_A );

		return array_map( 'intval', array_column( $rows, 'price', 'post_id' ) );
	}
}
