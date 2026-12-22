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
use Throwable;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Remembers the properties changed during a request and rewrites their rows at its end.
 *
 * The block editor saves meta and terms after save_post, so a row built in a hook could be stale.
 */
final class IndexSync implements Service {

	private const META_PREFIX = 'mbre_';

	private const TAXONOMIES = array( PropertyType::TAXONOMY, Location::TAXONOMY, Agency::TAXONOMY, IndexLanguage::TAXONOMY );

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
	 * @param IndexState   $state   Index completeness.
	 * @param RowBuilder   $builder Row builder.
	 * @param positive-int $batch   Changed properties that are written before the end of the request.
	 */
	public function __construct(
		private readonly IndexTable $table,
		private readonly IndexState $state,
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
		add_action( 'deleted_term_relationships', array( $this, 'mark_removed_terms' ), 10, 3 );
		add_action( 'transition_post_status', array( $this, 'mark_transition' ), 10, 3 );
		add_action( 'deleted_post', array( $this, 'mark_deleted' ), 10, 2 );
		add_action( 'shutdown', array( $this, 'flush' ), PHP_INT_MAX );
	}

	/**
	 * Marks a property as changed.
	 *
	 * A bulk operation writes a full batch before the next property, so a killed process loses one
	 * batch at most.
	 *
	 * @param int $post_id Property ID.
	 * @return void
	 */
	public function mark( int $post_id ): void {
		if ( count( $this->changed ) >= $this->batch && ! isset( $this->changed[ $post_id ] ) ) {
			$this->flush();
		}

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
		if ( str_starts_with( $meta_key, self::META_PREFIX ) && $this->is_property( $post_id ) ) {
			$this->mark( $post_id );
		}
	}

	/**
	 * Marks a property after a change of its type, location, agency or language.
	 *
	 * @param int               $post_id  Object ID.
	 * @param array<int, mixed> $terms    Terms. Unused.
	 * @param array<int, mixed> $tt_ids   Term taxonomy IDs. Unused.
	 * @param string            $taxonomy Taxonomy name.
	 * @return void
	 */
	public function mark_terms( int $post_id, array $terms, array $tt_ids, string $taxonomy ): void {
		if ( in_array( $taxonomy, self::TAXONOMIES, true ) && $this->is_property( $post_id ) ) {
			$this->mark( $post_id );
		}
	}

	/**
	 * Marks a property after a term was removed from it, also by wp_delete_term().
	 *
	 * @param int               $post_id  Object ID.
	 * @param array<int, mixed> $tt_ids   Term taxonomy IDs. Unused.
	 * @param string            $taxonomy Taxonomy name.
	 * @return void
	 */
	public function mark_removed_terms( int $post_id, array $tt_ids, string $taxonomy ): void {
		$this->mark_terms( $post_id, array(), $tt_ids, $taxonomy );
	}

	/**
	 * Checks whether an ID belongs to a property. For 0 WordPress would return the current post.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private function is_property( int $post_id ): bool {
		return $post_id > 0 && Property::POST_TYPE === get_post_type( $post_id );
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
	 * Rewrites the rows of the changed properties and deletes those that do not belong in the index.
	 *
	 * @return void
	 */
	public function flush(): void {
		if ( array() === $this->changed ) {
			return;
		}

		$post_ids      = array_keys( $this->changed );
		$this->changed = array();

		$rows   = $this->build( $post_ids );
		$failed = $rows instanceof Throwable ? $this->remove( $post_ids ) : $this->rewrite( $post_ids, $rows );

		if ( array() !== $failed ) {
			$message = 'Some changed properties could not be updated. Their IDs are in the PHP error log.';

			if ( $rows instanceof Throwable ) {
				$message .= ' Cause: ' . $rows->getMessage();
				error_log( sprintf( 'MB Real Estate index, %s: %s in %s:%d', $rows::class, $rows->getMessage(), $rows->getFile(), $rows->getLine() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- The only trace of a mistake in code.
			}

			$this->state->mark_incomplete( $message );
			error_log( 'MB Real Estate index, not updated: ' . implode( ', ', array_unique( $failed ) ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- The only trace of the IDs.
		}
	}

	/**
	 * Builds the rows. A failed read is repeated once.
	 *
	 * WordPress itself throws an Error when it cannot read a term, and no error may stop the save.
	 *
	 * @param array<int, int> $post_ids Property IDs.
	 * @return array<int, array<string, int|float|string>>|Throwable Rows, or the second failure.
	 */
	private function build( array $post_ids ): array|Throwable {
		try {
			return $this->builder->build_many( $post_ids );
		} catch ( Throwable ) {
			try {
				return $this->builder->build_many( $post_ids );
			} catch ( Throwable $failure ) {
				return $failure;
			}
		}
	}

	/**
	 * Only deletes the rows of hidden properties: the new rows could not be built.
	 *
	 * @param array<int, int> $post_ids Property IDs.
	 * @return array<int, int> IDs of the properties that could not be updated.
	 */
	private function remove( array $post_ids ): array {
		$update = fn ( string $name ): array => $this->remove_unpublished( $name, $post_ids );

		return array( ...$this->update_running_rebuild( $update ), ...$update( $this->table->name() ) );
	}

	/**
	 * Stores the rows and deletes those of the properties without one.
	 *
	 * @param array<int, int>                             $post_ids Property IDs.
	 * @param array<int, array<string, int|float|string>> $rows     Their rows.
	 * @return array<int, int> IDs of the properties that could not be updated.
	 */
	private function rewrite( array $post_ids, array $rows ): array {
		$removed = array_values( array_diff( $post_ids, array_column( $rows, 'post_id' ) ) );
		$update  = fn ( string $name ): array => $this->store( $name, $rows, $removed );

		return array( ...$this->update_running_rebuild( $update ), ...$update( $this->table->name() ) );
	}

	/**
	 * Deletes the rows of the properties that are not public any more: that needs no meta. The other rows stay.
	 *
	 * @param string          $name     Table name.
	 * @param array<int, int> $post_ids Property IDs.
	 * @return array<int, int> IDs of the properties that could not be updated.
	 */
	private function remove_unpublished( string $name, array $post_ids ): array {
		// The statement reads the posts itself: when it cannot, it deletes nothing.
		if ( ! $this->table->delete_unpublished( $name, $post_ids ) && ! $this->table->delete_unpublished( $name, $post_ids ) ) {
			return $post_ids;
		}

		return array_values(
			array_filter(
				$post_ids,
				static function ( int $post_id ): bool {
					$post = get_post( $post_id );

					// A missing post counts as failed, although its row is deleted: it may be one that cannot be read.
					return ! $post instanceof WP_Post || Property::is_public( $post );
				}
			)
		);
	}

	/**
	 * Repeats the changes in the table that a running rebuild fills: it may have passed these properties.
	 *
	 * @param callable $update Changes the table with the given name and returns the failed IDs.
	 * @phpstan-param callable(string): array<int, int> $update
	 * @return array<int, int> IDs of the properties that could not be updated.
	 */
	private function update_running_rebuild( callable $update ): array {
		global $wpdb;

		$name = $this->table->build_name();

		if ( false === $this->table->exists( $name ) ) {
			return array();
		}

		// The rebuild may rename the table right now. That is no failure: the live table is written next.
		$suppressed = $wpdb->suppress_errors( true );
		$failed     = $update( $name );
		$wpdb->suppress_errors( $suppressed );

		return array() !== $failed && false !== $this->table->exists( $name ) ? $failed : array();
	}

	/**
	 * Writes and deletes rows. A failed statement is repeated once, a failed batch row by row.
	 *
	 * @param string                                      $name    Table name.
	 * @param array<int, array<string, int|float|string>> $rows    Rows to write.
	 * @param array<int, int>                             $removed IDs of the rows to delete.
	 * @return array<int, int> IDs of the properties that could not be updated.
	 */
	private function store( string $name, array $rows, array $removed ): array {
		$failed = array();

		if ( ! $this->table->write( $name, $rows ) ) {
			foreach ( $rows as $row ) {
				if ( ! $this->table->write( $name, array( $row ) ) ) {
					$failed[] = (int) $row['post_id'];
				}
			}
		}

		if ( ! $this->table->delete( $name, $removed ) && ! $this->table->delete( $name, $removed ) ) {
			array_push( $failed, ...$removed );
		}

		return $failed;
	}
}
