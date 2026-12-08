<?php
/**
 * Search index synchronization.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use WP_Post;

/**
 * Remembers the properties changed during a request and rewrites their rows at its end.
 *
 * The block editor saves meta and terms after save_post, so a row built in a hook could be stale.
 */
final class IndexSync implements Service {

	private const META_PREFIX = 'mbre_';

	private const TAXONOMIES = array( PropertyType::TAXONOMY, Location::TAXONOMY, Agency::TAXONOMY );

	/**
	 * Changed properties, with the IDs as keys.
	 *
	 * @var array<int, true>
	 */
	private array $changed = array();

	/**
	 * Constructor.
	 *
	 * @param IndexTable   $table   Index table.
	 * @param RowBuilder   $builder Row builder.
	 * @param positive-int $batch   Rows written with one statement.
	 */
	public function __construct(
		private readonly IndexTable $table,
		private readonly RowBuilder $builder,
		private readonly int $batch = 300,
	) {
	}

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'save_post_' . Property::POST_TYPE, array( $this, 'mark' ) );
		add_action( 'rest_after_insert_' . Property::POST_TYPE, array( $this, 'mark_post' ) );
		add_action( 'added_post_meta', array( $this, 'mark_meta' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'mark_meta' ), 10, 3 );
		add_action( 'deleted_post_meta', array( $this, 'mark_meta' ), 10, 3 );
		add_action( 'set_object_terms', array( $this, 'mark_terms' ), 10, 4 );
		add_action( 'transition_post_status', array( $this, 'mark_transition' ), 10, 3 );
		add_action( 'deleted_post', array( $this, 'mark_deleted' ), 10, 2 );
		add_action( 'shutdown', array( $this, 'flush' ), PHP_INT_MAX );
	}

	/**
	 * Marks a property as changed.
	 *
	 * @param int $post_id Property ID.
	 * @return void
	 */
	public function mark( int $post_id ): void {
		$this->changed[ $post_id ] = true;
	}

	/**
	 * Marks a post if it is a property.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public function mark_post( WP_Post $post ): void {
		if ( Property::POST_TYPE === $post->post_type ) {
			$this->mark( $post->ID );
		}
	}

	/**
	 * Marks a property after a change of its meta.
	 *
	 * @param int|array<int, string> $meta_id  Meta ID or IDs. Unused.
	 * @param int                    $post_id  Post ID.
	 * @param string                 $meta_key Meta key.
	 * @return void
	 */
	public function mark_meta( int|array $meta_id, int $post_id, string $meta_key ): void {
		if ( str_starts_with( $meta_key, self::META_PREFIX ) && Property::POST_TYPE === get_post_type( $post_id ) ) {
			$this->mark( $post_id );
		}
	}

	/**
	 * Marks a property after a change of its type, location or agency.
	 *
	 * @param int               $post_id  Object ID.
	 * @param array<int, mixed> $terms    Terms. Unused.
	 * @param array<int, mixed> $tt_ids   Term taxonomy IDs. Unused.
	 * @param string            $taxonomy Taxonomy name.
	 * @return void
	 */
	public function mark_terms( int $post_id, array $terms, array $tt_ids, string $taxonomy ): void {
		if ( in_array( $taxonomy, self::TAXONOMIES, true ) && Property::POST_TYPE === get_post_type( $post_id ) ) {
			$this->mark( $post_id );
		}
	}

	/**
	 * Marks a property after a status change.
	 *
	 * @param string  $new_status New status. Unused.
	 * @param string  $old_status Old status. Unused.
	 * @param WP_Post $post       Post.
	 * @return void
	 */
	public function mark_transition( string $new_status, string $old_status, WP_Post $post ): void {
		$this->mark_post( $post );
	}

	/**
	 * Marks a deleted property.
	 *
	 * @param int     $post_id Post ID. Unused.
	 * @param WP_Post $post    Deleted post.
	 * @return void
	 */
	public function mark_deleted( int $post_id, WP_Post $post ): void {
		$this->mark_post( $post );
	}

	/**
	 * Rewrites the rows of the changed properties and deletes the rows of unpublished ones.
	 *
	 * @return void
	 */
	public function flush(): void {
		$batches       = array_chunk( array_keys( $this->changed ), $this->batch );
		$this->changed = array();

		foreach ( $batches as $post_ids ) {
			$rows    = $this->builder->build_many( $post_ids );
			$removed = array_values( array_diff( $post_ids, array_column( $rows, 'post_id' ) ) );

			$this->update_running_rebuild( $rows, $removed );
			$this->table->write( $this->table->name(), $rows );
			$this->table->delete( $this->table->name(), $removed );

			if ( count( $batches ) > 1 ) {
				RowBuilder::release_memory();
			}
		}
	}

	/**
	 * Repeats the changes in the table that a running rebuild fills: it may have passed these properties.
	 *
	 * @param array<int, array<string, int|float|string>> $rows    Changed rows.
	 * @param array<int, int>                             $removed IDs of properties without a row.
	 * @return void
	 */
	private function update_running_rebuild( array $rows, array $removed ): void {
		global $wpdb;

		$name = $this->table->build_name();

		if ( ! $this->table->exists( $name ) ) {
			return;
		}

		// The rebuild may finish right now and rename the table. The live table is written after this one.
		$suppressed = $wpdb->suppress_errors( true );

		$this->table->write( $name, $rows );
		$this->table->delete( $name, $removed );

		$wpdb->suppress_errors( $suppressed );
	}
}
