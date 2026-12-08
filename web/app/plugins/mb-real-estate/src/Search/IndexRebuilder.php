<?php
/**
 * Search index rebuild.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\PostTypes\Property;
use RuntimeException;

/**
 * Rebuilds the index in batches: into a second table that replaces the live one at the end.
 *
 * The position is stored in an option, so every batch may run in a separate request.
 */
final class IndexRebuilder implements Service {

	public const REBUILT_OPTION = 'mbre_index_rebuilt_at';

	public const CRON_HOOK = 'mbre_rebuild_index';

	private const STATE_OPTION = 'mbre_index_rebuild';

	private const LOCK_TIMEOUT = 30;

	/**
	 * Seconds that one background run may take.
	 */
	private const BACKGROUND_LIMIT = 20;

	/**
	 * Constructor.
	 *
	 * @param IndexTable   $table   Index table.
	 * @param RowBuilder   $builder Row builder.
	 * @param positive-int $batch   Properties per batch.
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
		add_action( 'mbre_index_recreated', array( $this, 'schedule' ) );
		add_action( self::CRON_HOOK, array( $this, 'run_in_background' ) );
	}

	/**
	 * Schedules a background rebuild from the first property.
	 *
	 * @return void
	 */
	public function schedule(): void {
		delete_option( self::STATE_OPTION );
		wp_schedule_single_event( time(), self::CRON_HOOK );
	}

	/**
	 * Rebuilds the index for a limited time and leaves the rest to the next cron run.
	 *
	 * @return void
	 */
	public function run_in_background(): void {
		$deadline = time() + self::BACKGROUND_LIMIT;

		// Scheduled first: the rebuild goes on even if this process is killed.
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON_HOOK );

		if ( false === $this->state() ) {
			$this->start();
		}

		do {
			$progress = $this->step();
		} while ( ! $progress->is_done && time() < $deadline );

		if ( $progress->is_done ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
	}

	/**
	 * Rebuilds the whole index.
	 *
	 * @param callable(int): void|null $tick Called after each batch with the number of its properties.
	 * @return int Number of processed properties.
	 */
	public function run( ?callable $tick = null ): int {
		$progress = $this->start();

		while ( ! $progress->is_done ) {
			$previous = $progress->processed;
			$progress = $this->step();

			if ( null !== $tick ) {
				$tick( $progress->processed - $previous );
			}
		}

		return $progress->processed;
	}

	/**
	 * Starts a rebuild. An unfinished one is discarded.
	 *
	 * @return RebuildProgress
	 */
	public function start(): RebuildProgress {
		return $this->with_lock(
			function (): RebuildProgress {
				$this->table->drop( $this->table->build_name() );

				if ( ! $this->table->create( $this->table->build_name() ) ) {
					throw new RuntimeException( 'The table for the new index cannot be created.' );
				}

				return $this->save( 0, 0, (int) wp_count_posts( Property::POST_TYPE )->publish );
			}
		);
	}

	/**
	 * Processes the next batch; the last one puts the new index in place.
	 *
	 * @return RebuildProgress
	 */
	public function step(): RebuildProgress {
		return $this->with_lock(
			function (): RebuildProgress {
				$state = $this->state();

				if ( false === $state ) {
					throw new RuntimeException( 'No index rebuild is running.' );
				}

				$post_ids = $this->next_ids( $state['last_id'] );

				// Rows that the synchronization has written since the start are newer: they stay.
				if ( ! $this->table->write( $this->table->build_name(), $this->builder->build_many( $post_ids ), true ) ) {
					throw new RuntimeException( 'A batch of the new index cannot be written.' );
				}

				RowBuilder::release_memory();

				$processed = $state['processed'] + count( $post_ids );

				return count( $post_ids ) < $this->batch
					? $this->finish( $processed, $state['total'] )
					: $this->save( (int) end( $post_ids ), $processed, $state['total'] );
			}
		);
	}

	/**
	 * Puts the new index in place.
	 *
	 * @param int $processed Processed properties.
	 * @param int $total     Published properties when the rebuild started.
	 * @return RebuildProgress
	 *
	 * @throws RuntimeException When the tables cannot be swapped.
	 */
	private function finish( int $processed, int $total ): RebuildProgress {
		if ( ! $this->table->swap() ) {
			throw new RuntimeException( 'The new index cannot replace the old one.' );
		}

		delete_option( self::STATE_OPTION );
		update_option( self::REBUILT_OPTION, time(), false );

		/**
		 * Fires after a rebuilt index has replaced the old one.
		 *
		 * @param int $processed Number of processed properties.
		 */
		do_action( 'mbre_index_rebuilt', $processed );

		return new RebuildProgress( $processed, $total, true );
	}

	/**
	 * Returns the next published properties in ID order.
	 *
	 * @param int $last_id Last processed property ID.
	 * @return array<int, int>
	 */
	private function next_ids( int $last_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WP_Query cannot continue from an ID, and an offset gets slower with every batch.
		$post_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND ID > %d ORDER BY ID LIMIT %d",
				Property::POST_TYPE,
				$last_id,
				$this->batch
			)
		);

		return array_map( 'intval', $post_ids );
	}

	/**
	 * Returns the position of the running rebuild as other processes left it.
	 *
	 * @return array{last_id: int, processed: int, total: int}|false
	 */
	private function state(): array|false {
		wp_cache_delete( self::STATE_OPTION, 'options' );

		return get_option( self::STATE_OPTION );
	}

	/**
	 * Saves the position of the running rebuild.
	 *
	 * @param int $last_id   Last processed property ID.
	 * @param int $processed Processed properties.
	 * @param int $total     Published properties when the rebuild started.
	 * @return RebuildProgress
	 */
	private function save( int $last_id, int $processed, int $total ): RebuildProgress {
		update_option( self::STATE_OPTION, compact( 'last_id', 'processed', 'total' ), false );

		return new RebuildProgress( $processed, $total );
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
