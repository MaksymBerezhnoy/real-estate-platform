<?php
/**
 * Search index rebuild.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Support\BatchMemory;
use RuntimeException;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Rebuilds the index in batches: into a second table that replaces the live one at the end.
 *
 * A live table that is empty because it was just created is filled directly. The position is
 * stored in an option, so every batch may run in a separate request.
 *
 * @phpstan-type Run array{token: string, started: float, updated: int, is_background: bool, is_direct: bool, last_id: int, processed: int, total: int, skipped?: array<int, int>}
 */
final class IndexRebuilder {

	public const REBUILT_OPTION = 'mbre_index_rebuilt_at';

	/**
	 * Holds the running rebuild.
	 */
	public const RUN_OPTION = 'mbre_index_rebuild';

	/**
	 * Seconds without a step after which a rebuild counts as abandoned.
	 */
	public const ABANDONED_AFTER = 5 * MINUTE_IN_SECONDS;

	private const LOCK_TIMEOUT = 30;

	/**
	 * Properties that a rebuild may leave out. More of them mean a mistake in code or a broken database.
	 */
	private const MAX_SKIPPED = 10;

	/**
	 * Seconds that the removal of a failed rebuild waits for the lock.
	 */
	private const DISCARD_TIMEOUT = 5;

	/**
	 * Constructor.
	 *
	 * @param IndexTable   $table   Index table.
	 * @param IndexState   $state   Index completeness.
	 * @param RowBuilder   $builder Row builder.
	 * @param positive-int $batch   Properties per batch.
	 */
	public function __construct(
		private readonly IndexTable $table,
		private readonly IndexState $state,
		private readonly RowBuilder $builder,
		private readonly int $batch = 300,
	) {
	}

	/**
	 * Rebuilds the whole index.
	 *
	 * @param callable(int): void|null $tick  Called after each batch with the number of its properties.
	 * @param bool                     $force Whether to take over from a rebuild that is still running.
	 * @return RebuildProgress
	 *
	 * @throws Throwable A RuntimeException when the index cannot be rebuilt, or the failure of the callback.
	 */
	public function run( ?callable $tick = null, bool $force = false ): RebuildProgress {
		$progress = $this->start( $force );

		try {
			while ( ! $progress->is_done ) {
				$previous = $progress->processed;
				$progress = $this->step( $progress->token );

				if ( null !== $tick ) {
					$tick( $progress->processed - $previous );
				}
			}
		} catch ( Throwable $exception ) {
			$this->discard( $progress->token );
			throw $exception;
		}

		return $progress;
	}

	/**
	 * Removes a failed rebuild, so that the next one can start at once.
	 *
	 * @param string $token Token of the rebuild. Another one is left alone.
	 * @return bool False when it may still be there: the tables are locked, or the database has failed.
	 */
	public function discard( string $token ): bool {
		if ( ! $this->table->lock( self::DISCARD_TIMEOUT ) ) {
			return false;
		}

		try {
			$run = $this->load();

			if ( null === $run || $token !== $run['token'] ) {
				return true;
			}

			$this->remove_run();

			return true;
		} catch ( RuntimeException ) {
			return false;
		} finally {
			$this->table->unlock();
		}
	}

	/**
	 * Removes a rebuild that nobody continues, or a table left without one: every save would be written to it too.
	 *
	 * Only for a complete index. Otherwise the background continues its own rebuild, however late, and replaces any other.
	 *
	 * @return void
	 */
	public function discard_abandoned(): void {
		if ( ! $this->has_abandoned() || ! $this->table->lock( 0 ) ) {
			return;
		}

		try {
			// Another process may have started a rebuild before the lock was taken.
			if ( $this->has_abandoned() ) {
				$this->remove_run();
			}
		} catch ( RuntimeException ) {
			return; // The next check tries again.
		} finally {
			$this->table->unlock();
		}
	}

	/**
	 * Checks whether there is an abandoned rebuild or only its table.
	 *
	 * @phpstan-impure Another process may start a rebuild between two calls.
	 *
	 * @return bool False when the database does not answer.
	 */
	private function has_abandoned(): bool {
		try {
			$run = $this->load();
		} catch ( RuntimeException ) {
			return false;
		}

		return null === $run ? true === $this->table->exists( $this->table->build_name() ) : $this->describe( $run )->is_abandoned;
	}

	/**
	 * Starts a rebuild. It replaces an abandoned one and one started in the background.
	 *
	 * @param bool $force         Whether to replace any other rebuild too.
	 * @param bool $is_background Whether the rebuild runs in the background.
	 * @return RebuildProgress
	 *
	 * @throws RebuildRunningException When another rebuild is running.
	 * @throws RuntimeException When the table cannot be created, or the state of the rebuild cannot be read or saved.
	 */
	public function start( bool $force = false, bool $is_background = false ): RebuildProgress {
		return $this->with_lock(
			function () use ( $force, $is_background ): RebuildProgress {
				// This process may have read the locations before another one has moved them.
				BatchMemory::release();

				$run     = $this->load();
				$running = null === $run ? null : $this->describe( $run );

				if ( ! $force && null !== $running && ! $running->is_background && ! $running->is_abandoned ) {
					throw new RebuildRunningException( 'Another index rebuild is running.' );
				}

				$this->remove_run();

				// The search does not answer from a table that was never filled: no second table is needed.
				$is_direct = ! $this->state->is_filled() && $this->table->is_empty();

				if ( ! $is_direct && ! $this->table->create( $this->table->build_name() ) ) {
					throw new RuntimeException( 'The table for the new index cannot be created.' );
				}

				try {
					return $this->save(
						array(
							'token'         => wp_generate_uuid4(),
							'started'       => microtime( true ),
							'updated'       => time(),
							'is_background' => $is_background,
							'is_direct'     => $is_direct,
							'last_id'       => 0,
							'processed'     => 0,
							'total'         => (int) $this->table->expected_count(),
						)
					);
				} catch ( RuntimeException $exception ) {
					// Nobody gets the token, so nobody else would remove the table.
					$this->table->drop( $this->table->build_name() );
					throw $exception;
				}
			}
		);
	}

	/**
	 * Processes the next batch; the last one puts the new index in place.
	 *
	 * @param string $token Token of the rebuild from start().
	 * @return RebuildProgress
	 *
	 * @throws RebuildReplacedException When another process has finished, removed or replaced the rebuild.
	 * @throws RuntimeException When a batch cannot be read or written, or the state of the rebuild cannot be read or saved.
	 */
	public function step( string $token ): RebuildProgress {
		$progress = $this->with_lock(
			function () use ( $token ): RebuildProgress {
				$run = $this->load();

				if ( null === $run || $token !== $run['token'] ) {
					throw new RebuildReplacedException( 'This index rebuild is no longer running: it was finished or replaced.' );
				}

				// Every batch would fail until the rebuild is given up.
				if ( ! $run['is_direct'] && false === $this->table->exists( $this->table->build_name() ) ) {
					delete_option( self::RUN_OPTION );
					throw new RuntimeException( 'The table of this index rebuild is lost: the rebuild has to start again.' );
				}

				$post_ids = $this->next_ids( $run['last_id'] );
				$name     = $run['is_direct'] ? $this->table->name() : $this->table->build_name();

				$skipped = $run['skipped'] ?? array();

				$this->builder->forget_cached( $post_ids );

				// Rows that the synchronization has written since the start are newer: they stay.
				// A property unpublished or protected after its row was built is deleted here.
				list( $written, $left_out ) = $this->write_batch( $name, $post_ids, self::MAX_SKIPPED - count( $skipped ) );

				if ( ! $this->table->delete_unpublished( $name, $post_ids ) ) {
					throw new RuntimeException( 'A batch of the new index cannot be written.' );
				}

				BatchMemory::release();

				$run['updated']    = time();
				$run['processed'] += $written;
				$run['skipped']    = array( ...$skipped, ...$left_out );
				$run['last_id']    = (int) end( $post_ids );

				// Properties published since the start may exceed the first estimate.
				$run['total'] = max( $run['total'], $run['processed'] );

				return count( $post_ids ) < $this->batch ? $this->finish( $run ) : $this->save( $run );
			}
		);

		if ( $progress->is_done ) {
			/**
			 * Fires after a rebuilt index is in place.
			 *
			 * @param int   $rows    Number of rows in the index.
			 * @param float $seconds Duration of the rebuild.
			 */
			do_action( 'mbre_index_rebuilt', $this->table->count() ?? $progress->processed, microtime( true ) - $progress->started );
		}

		return $progress;
	}

	/**
	 * Checks whether a rebuild is not finished yet, also an abandoned one.
	 *
	 * @return bool
	 *
	 * @throws RuntimeException When the state cannot be read.
	 */
	public function is_running(): bool {
		return null !== $this->load();
	}

	/**
	 * Returns the progress of the running rebuild without continuing it.
	 *
	 * @return RebuildProgress|null Null when no rebuild is running or its state cannot be read.
	 */
	public function progress(): ?RebuildProgress {
		try {
			$run = $this->load();
		} catch ( RuntimeException ) {
			return null;
		}

		return null === $run ? null : $this->describe( $run );
	}

	/**
	 * Returns the time of the last finished rebuild, also when another process has finished it.
	 *
	 * @return int 0 when there was none.
	 */
	public function rebuilt_timestamp(): int {
		wp_cache_delete_multiple( array( self::REBUILT_OPTION, 'notoptions' ), 'options' );

		return (int) get_option( self::REBUILT_OPTION );
	}

	/**
	 * Puts the new index in place.
	 *
	 * @param array<string, mixed> $run Rebuild.
	 * @phpstan-param Run $run
	 * @return RebuildProgress
	 *
	 * @throws RuntimeException When the tables cannot be cleaned or swapped, or the new state cannot be saved.
	 */
	private function finish( array $run ): RebuildProgress {
		$skipped = $run['skipped'] ?? array();

		// In a small catalog an error in every property stays below the limit.
		if ( 0 === $run['processed'] && array() !== $skipped ) {
			throw new RuntimeException( 'No property could be indexed. The reasons are in the PHP error log.' );
		}

		// The synchronization may have failed to delete a property hidden after its batch: the search must not get it back.
		if ( ! $this->table->delete_all_unpublished( $run['is_direct'] ? $this->table->name() : $this->table->build_name() ) ) {
			throw new RuntimeException( 'The new index cannot be cleaned of hidden properties.' );
		}

		// Saved before the swap, or a complete index could lack them silently. The old index keeps its own ones if the swap fails.
		if ( ! $this->state->save_skipped( array_values( array_unique( array( ...$this->state->skipped(), ...$skipped ) ) ) ) ) {
			throw new RuntimeException( 'The list of the properties left out cannot be saved.' );
		}

		if ( ! $run['is_direct'] && ! $this->table->swap() ) {
			throw new RuntimeException( 'The new index cannot replace the old one.' );
		}

		delete_option( self::RUN_OPTION );
		update_option( IndexSchema::VERSION_OPTION, IndexSchema::VERSION );
		$this->state->save_skipped( $skipped );

		// The search still refuses: whoever runs the rebuild has to know, and the planned runs have to stay.
		if ( ! $this->state->mark_complete( $run['started'] ) ) {
			throw new RuntimeException( 'The index is rebuilt, but its state cannot be saved.' );
		}

		update_option( self::REBUILT_OPTION, time(), false );

		return $this->describe( $run, true );
	}

	/**
	 * Returns the next published properties in ID order.
	 *
	 * @param int $last_id Last processed property ID.
	 * @return array<int, int>
	 * @throws RuntimeException When the properties cannot be read.
	 */
	private function next_ids( int $last_id ): array {
		global $wpdb;

		// Wider than Property::public_sql(): the batch also deletes old rows of properties that got a password.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WP_Query cannot continue from an ID, and an offset gets slower with every batch.
		$found = $wpdb->query(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND ID > %d ORDER BY ID LIMIT %d",
				Property::POST_TYPE,
				$last_id,
				$this->batch
			)
		);

		// get_col() with a query returns an empty list on a failure too, which looks like the end of the catalog.
		if ( false === $found ) {
			throw new RuntimeException( 'The next properties cannot be read.' );
		}

		return array_map( 'intval', wp_list_pluck( $wpdb->last_result, 'ID' ) );
	}

	/**
	 * Returns the running rebuild as other processes left it.
	 *
	 * @return Run|null
	 *
	 * @throws RuntimeException When it cannot be read.
	 */
	private function load(): ?array {
		global $wpdb;

		wp_cache_delete_multiple( array( self::RUN_OPTION, 'notoptions' ), 'options' );

		// Removes the error of an earlier query: get_option() hides its own, and the rebuild would look finished.
		$wpdb->flush();
		$run = get_option( self::RUN_OPTION );

		if ( '' !== $wpdb->last_error ) {
			throw new RuntimeException( 'The state of the index rebuild cannot be read.' );
		}

		return is_array( $run ) ? $run : null;
	}

	/**
	 * Removes the running rebuild, if there is one, and its table.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When it cannot be removed. Then its table stays too.
	 */
	private function remove_run(): void {
		// Before the table: a rebuild without one would count as running, although it cannot go on.
		delete_option( self::RUN_OPTION );

		if ( null !== $this->load() ) {
			throw new RuntimeException( 'The old index rebuild cannot be removed.' );
		}

		$this->table->drop( $this->table->build_name() );
	}

	/**
	 * Saves the running rebuild.
	 *
	 * @param array<string, mixed> $run Rebuild.
	 * @phpstan-param Run $run
	 * @return RebuildProgress
	 *
	 * @throws RuntimeException When it cannot be saved.
	 */
	private function save( array $run ): RebuildProgress {
		// The value always differs from the stored one: a new token or a higher ID. So false is a failure.
		if ( ! update_option( self::RUN_OPTION, $run, false ) ) {
			throw new RuntimeException( 'The position of the index rebuild cannot be saved.' );
		}

		return $this->describe( $run );
	}

	/**
	 * Describes a rebuild to the caller.
	 *
	 * @param array<string, mixed> $run Rebuild.
	 * @param bool                 $is_done Whether the new index is in place.
	 * @phpstan-param Run $run
	 * @return RebuildProgress
	 */
	private function describe( array $run, bool $is_done = false ): RebuildProgress {
		return new RebuildProgress(
			$run['token'],
			$run['started'],
			$run['processed'],
			$run['total'],
			$run['is_background'],
			time() - $run['updated'] > self::ABANDONED_AFTER,
			$is_done,
			$run['skipped'] ?? array()
		);
	}

	/**
	 * Writes the rows of a batch. After a failure every property is tried alone, so that a broken one does not stop the others.
	 *
	 * @param string          $name     Table name.
	 * @param array<int, int> $post_ids Property IDs.
	 * @param int             $limit    Properties that may be left out.
	 * @return array{int, array<int, int>} Number of rows, and the IDs of the properties left out.
	 *
	 * @throws Throwable When the properties are not to blame.
	 */
	private function write_batch( string $name, array $post_ids, int $limit ): array {
		global $wpdb;

		try {
			$rows = $this->builder->build_many( $post_ids );

			if ( $this->table->write( $name, $rows, true ) ) {
				return array( count( $rows ), array() );
			}

			$failure = new RuntimeException( 'A batch of the new index cannot be written.' );
		} catch ( Throwable $failure ) {
			$this->check_blame( $failure );
		}

		$written     = 0;
		$left_out    = array();
		$is_rejected = false;
		$is_working  = false;

		foreach ( $post_ids as $post_id ) {
			try {
				$rows = $this->builder->build_many( array( $post_id ) );

				if ( $this->table->write( $name, $rows, true ) ) {
					$written += count( $rows );
					// A row that the synchronization has written earlier stays as it is, also in a full table.
					$is_working = $is_working || ( array() !== $rows && $wpdb->rows_affected > 0 );
					continue;
				}

				$is_rejected = true;
				$cause       = '' === $wpdb->last_error ? 'The database gave no reason.' : $wpdb->last_error;
			} catch ( Throwable $error ) {
				$this->check_blame( $error );
				$cause = sprintf( '%s: %s in %s:%d', $error::class, $error->getMessage(), $error->getFile(), $error->getLine() );
			}

			$left_out[] = $post_id;
			error_log( "MB Real Estate index, property $post_id could not be indexed: $cause" ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- The only trace of the cause, also when the rebuild fails.

			if ( count( $left_out ) > $limit ) {
				throw $failure;
			}
		}

		// Another new row of the batch proves that the database works, and that the rejected data is wrong.
		if ( $is_rejected && ! $is_working ) {
			throw $failure;
		}

		return array( $written, $left_out );
	}

	/**
	 * Passes on an error that does not come from the property itself: its data could not be read.
	 *
	 * @param Throwable $error Error of the row builder.
	 * @return void
	 *
	 * @throws Throwable The same error.
	 */
	private function check_blame( Throwable $error ): void {
		global $wpdb;

		if ( '' !== $wpdb->last_error || $error instanceof LanguagesLostException ) {
			throw $error;
		}
	}

	/**
	 * Runs a part of the rebuild while no other process changes the tables.
	 *
	 * @param callable(): RebuildProgress $callback Part of the rebuild.
	 * @return RebuildProgress
	 *
	 * @throws RuntimeException When another process holds the lock for too long.
	 */
	private function with_lock( callable $callback ): RebuildProgress {
		if ( ! $this->table->lock( self::LOCK_TIMEOUT ) ) {
			throw new RuntimeException( 'Another process is changing the index.' );
		}

		try {
			return $callback();
		} finally {
			$this->table->unlock();
		}
	}
}
