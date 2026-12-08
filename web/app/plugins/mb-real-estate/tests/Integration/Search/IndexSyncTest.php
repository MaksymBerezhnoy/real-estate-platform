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
use MB\RealEstate\Search\IndexSync;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Taxonomies\PropertyType;
use WP_REST_Request;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The tests look at the table itself.

/**
 * Index synchronization tests. Calling flush() stands for the end of a request.
 */
final class IndexSyncTest extends WP_UnitTestCase {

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

		$this->sync = new IndexSync( new IndexTable(), new RowBuilder(), 2 );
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
	 * Changes made outside the editor reach the index: meta, its deletion, terms, the title.
	 *
	 * @return void
	 */
	public function test_single_changes_are_synchronized(): void {
		$post_id = $this->create_indexed();
		$type    = self::factory()->term->create( array( 'taxonomy' => PropertyType::TAXONOMY ) );

		update_post_meta( $post_id, MetaKey::Price->value, 70000 );
		$this->sync->flush();
		$this->assertSame( '70000', $this->row( $post_id )->price );

		delete_post_meta( $post_id, MetaKey::Price->value );
		$this->sync->flush();
		$this->assertSame( '0', $this->row( $post_id )->price );

		wp_set_object_terms( $post_id, $type, PropertyType::TAXONOMY );
		$this->sync->flush();
		$this->assertSame( (string) $type, $this->row( $post_id )->type_id );

		wp_update_post(
			array(
				'ID'         => $post_id,
				'post_title' => 'Будинок',
			)
		);
		$this->sync->flush();
		$this->assertSame( 'будинок', $this->row( $post_id )->search_text );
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

		$this->assertSame( 0, $this->count_writes( array( $this->sync, 'flush' ) ) );
	}

	/**
	 * Many changed properties are written in batches, not one by one.
	 *
	 * @return void
	 */
	public function test_bulk_changes_are_written_in_batches(): void {
		$post_ids = self::factory()->post->create_many( 5, array( 'post_type' => Property::POST_TYPE ) );

		$this->assertSame( 3, $this->count_writes( array( $this->sync, 'flush' ) ) );

		foreach ( $post_ids as $post_id ) {
			$this->assertNotNull( $this->row( $post_id ) );
		}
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
	 * Returns the index row of a property.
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
