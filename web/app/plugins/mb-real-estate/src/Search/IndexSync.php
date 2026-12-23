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
	 * Changed properties by site ID, with the property IDs as keys. switch_to_blog() may change several sites in a request.
	 *
	 * @var array<int, array<int, true>>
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
	 * batch per site at most.
	 *
	 * @param int $post_id Property ID.
	 * @return void
	 */
	public function mark( int $post_id ): void {
		$site_id = get_current_blog_id();
		$changed = $this->changed[ $site_id ] ?? array();

		if ( count( $changed ) >= $this->batch && ! isset( $changed[ $post_id ] ) ) {
			$this->flush_site( $site_id );
		}

		$this->changed[ $site_id ][ $post_id ] = true;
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
		foreach ( array_keys( $this->changed ) as $site_id ) {
			if ( ! is_multisite() || get_current_blog_id() === $site_id ) {
				$this->flush_site( $site_id );
				continue;
			}

			switch_to_blog( $site_id );

			try {
				$this->flush_site( $site_id );
			} finally {
				restore_current_blog();
			}
		}
	}

	/**
	 * Updates the index of the current site.
	 *
	 * @param int $site_id ID of the current site.
	 * @return void
	 */
	private function flush_site( int $site_id ): void {
		$post_ids = array_keys( $this->changed[ $site_id ] );
		unset( $this->changed[ $site_id ] );

		list( $failed, $errors ) = $this->update( $post_ids );

		if ( array() === $failed ) {
			return;
		}

		$message = 'Some changed properties could not be updated. Their IDs are in the PHP error log.';

		if ( array() !== $errors ) {
			$message .= ' Cause: ' . reset( $errors )->getMessage();
		}

		// One mistake may concern every property.
		$causes = array_unique( array_map( array( $this, 'describe' ), $errors ) );

		foreach ( $causes as $cause ) {
			$this->log( $cause );
		}

		sort( $failed );
		$this->log( 'not updated: ' . implode( ', ', array_unique( $failed ) ) );

		try {
			$this->state->mark_incomplete( $message );
		} catch ( Throwable $error ) {
			$this->log( 'not marked as incomplete: ' . $this->describe( $error ) );
		}
	}

	/**
	 * Writes to the PHP error log, the only trace of the failed properties and of a mistake in code.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	private function log( string $message ): void {
		// The IDs of properties repeat between the sites of a network.
		$site = is_multisite() ? 'site ' . get_current_blog_id() . ', ' : '';

		error_log( 'MB Real Estate index, ' . $site . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- See above.
	}

	/**
	 * Describes an error for the log, with the one that came before it.
	 *
	 * @param Throwable $error Error.
	 * @return string
	 */
	private function describe( Throwable $error ): string {
		$previous = $error->getPrevious();

		return sprintf( '%s: %s in %s:%d', $error::class, $error->getMessage(), $error->getFile(), $error->getLine() ) . ( null === $previous ? '' : ', after ' . $this->describe( $previous ) );
	}

	/**
	 * Updates the rows. No error may stop the save, and nobody else would report these properties.
	 *
	 * @param array<int, int> $post_ids Property IDs.
	 * @return array{array<int, int>, array<int, Throwable>} IDs of the properties that could not be updated, and the known causes.
	 */
	private function update( array $post_ids ): array {
		$errors = array();

		try {
			list( $rows, $errors ) = $this->build( $post_ids );

			$not_built = array_keys( $errors );

			try {
				$failed = $this->remove( $not_built );
			} finally {
				$not_written = $this->rewrite( array_values( array_diff( $post_ids, $not_built ) ), $rows );
			}

			array_push( $failed, ...$not_written );

			return array( $failed, array_intersect_key( $errors, array_flip( $failed ) ) );
		} catch ( Throwable $error ) {
			$this->hide( $post_ids );

			return array( $post_ids, array( $error, ...array_values( $errors ) ) );
		}
	}

	/**
	 * Deletes the rows of the properties that are not public any more after an error has stopped the update.
	 *
	 * The search must not find them, whatever happens to the others. An error in the table of a rebuild does not spare the live one.
	 *
	 * @param array<int, int> $post_ids Property IDs.
	 * @return void
	 */
	private function hide( array $post_ids ): void {
		global $wpdb;

		try {
			$this->update_running_rebuild( fn ( string $name ): array => $this->remove_unpublished( $name, $post_ids ) );
		} catch ( Throwable ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- The first error is reported, and a rebuild cleans its table at the end.
		}

		// A query that is not sent leaves the error of an older one.
		$wpdb->flush();

		try {
			$cause = $this->delete_unpublished( $this->table->name(), $post_ids ) ? null : $wpdb->last_error;
		} catch ( Throwable $error ) {
			$cause = $this->describe( $error );
		}

		if ( null !== $cause ) {
			$this->log( 'hidden properties may still be in the search: ' . ( '' === $cause ? 'The database gave no reason.' : $cause ) );
		}
	}

	/**
	 * Builds the rows. After a second failure every property is built alone: the others have to be updated.
	 *
	 * WordPress itself throws an Error when it cannot read a term.
	 *
	 * @param array<int, int> $post_ids Property IDs.
	 * @return array{array<int, array<string, int|float|string>>, array<int, Throwable>} Rows, and the failures by property ID.
	 */
	private function build( array $post_ids ): array {
		try {
			return array( $this->builder->build_many( $post_ids ), array() );
		} catch ( Throwable ) {
			try {
				return array( $this->builder->build_many( $post_ids ), array() );
			} catch ( Throwable $error ) {
				if ( 1 === count( $post_ids ) ) {
					return array( array(), array( $post_ids[0] => $error ) );
				}
			}
		}

		$rows   = array();
		$errors = array();

		foreach ( $post_ids as $post_id ) {
			try {
				array_push( $rows, ...$this->builder->build_many( array( $post_id ) ) );
			} catch ( Throwable $error ) {
				$errors[ $post_id ] = $error;
			}
		}

		return array( $rows, $errors );
	}

	/**
	 * Only deletes the rows of hidden properties: the new rows could not be built.
	 *
	 * @param array<int, int> $post_ids Property IDs.
	 * @return array<int, int> IDs of the properties that could not be updated.
	 */
	private function remove( array $post_ids ): array {
		if ( array() === $post_ids ) {
			return array();
		}

		return $this->update_tables( fn ( string $name ): array => $this->remove_unpublished( $name, $post_ids ) );
	}

	/**
	 * Stores the rows and deletes those of the properties without one.
	 *
	 * @param array<int, int>                             $post_ids Property IDs.
	 * @param array<int, array<string, int|float|string>> $rows     Their rows.
	 * @return array<int, int> IDs of the properties that could not be updated.
	 */
	private function rewrite( array $post_ids, array $rows ): array {
		if ( array() === $post_ids ) {
			return array();
		}

		$removed = array_values( array_diff( $post_ids, array_column( $rows, 'post_id' ) ) );

		return $this->update_tables( fn ( string $name ): array => $this->store( $name, $rows, $removed ) );
	}

	/**
	 * Changes the table of a running rebuild and the live one. An error in the first does not spare the second.
	 *
	 * @param callable $update Changes the table with the given name and returns the failed IDs.
	 * @phpstan-param callable(string): array<int, int> $update
	 * @return array<int, int> IDs of the properties that could not be updated.
	 */
	private function update_tables( callable $update ): array {
		try {
			$failed = $this->update_running_rebuild( $update );
		} finally {
			$failed_live = $update( $this->table->name() );
		}

		return array( ...$failed, ...$failed_live );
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
		if ( ! $this->delete_unpublished( $name, $post_ids ) ) {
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
	 * Deletes the rows of the properties that are not public any more. A failed statement is repeated once.
	 *
	 * @param string          $name     Table name.
	 * @param array<int, int> $post_ids Property IDs.
	 * @return bool Whether none of these rows is left.
	 */
	private function delete_unpublished( string $name, array $post_ids ): bool {
		return $this->table->delete_unpublished( $name, $post_ids ) || $this->table->delete_unpublished( $name, $post_ids );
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

		try {
			$failed = $update( $name );
		} finally {
			$wpdb->suppress_errors( $suppressed );
		}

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
