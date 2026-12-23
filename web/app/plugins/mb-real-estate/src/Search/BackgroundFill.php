<?php
/**
 * Filling and repair of the search index.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

use MB\RealEstate\Contracts\Service;
use Throwable;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Fills the index after its table was created again: in WP-CLI before the process ends, otherwise
 * in WP-Cron, a limited time per run. An index with outdated rows is rebuilt in WP-Cron too.
 */
final class BackgroundFill implements Service {

	public const HOOK = 'mbre_fill_index';

	/**
	 * Failed cron runs until the rebuild is given up. An hour later it starts again with as many attempts.
	 */
	public const MAX_ATTEMPTS = 5;

	/**
	 * Seconds from the last rebuild to the next repair: saves that keep failing must not rebuild the index without end.
	 */
	private const REPAIR_INTERVAL = HOUR_IN_SECONDS;

	/**
	 * Constructor.
	 *
	 * @param IndexRebuilder $rebuilder Rebuild service.
	 * @param IndexState     $state     Index completeness.
	 * @param bool           $is_cli    Whether this is a WP-CLI process.
	 * @param int            $limit     Seconds that one cron run may take.
	 */
	public function __construct(
		private readonly IndexRebuilder $rebuilder,
		private readonly IndexState $state,
		private readonly bool $is_cli,
		private readonly int $limit = 20,
	) {
	}

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'mbre_index_recreated', array( $this, 'start' ) );
		add_action( 'mbre_index_needs_rebuild', array( $this, 'resume' ) );
		add_action( 'mbre_index_is_complete', array( $this->rebuilder, 'discard_abandoned' ) );
		add_action( 'mbre_index_rebuilt', array( $this, 'cancel' ), 10, 0 );
		add_action( self::HOOK, array( $this, 'run' ) );
	}

	/**
	 * Plans the filling of a table that was just created.
	 *
	 * @return void
	 */
	public function start(): void {
		$this->schedule( 1, 0 );

		// At the end, so that "wp mbre index rebuild" itself does not rebuild the index twice.
		if ( $this->is_cli ) {
			add_action( 'shutdown', array( $this, 'fill_now' ), PHP_INT_MAX );
		}
	}

	/**
	 * Plans a rebuild when the index is not complete, no run is planned and nobody is rebuilding it.
	 *
	 * @return void
	 */
	public function resume(): void {
		for ( $attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++ ) {
			if ( false !== wp_next_scheduled( self::HOOK, array( $attempt ) ) ) {
				return;
			}
		}

		// The search does not answer until the index is filled: only a repair may wait.
		if ( $this->state->is_filled() && time() - $this->rebuilder->rebuilt_timestamp() < self::REPAIR_INTERVAL ) {
			return;
		}

		$progress = $this->rebuilder->progress();

		if ( null === $progress || $progress->is_background || $progress->is_abandoned ) {
			$this->schedule( 1, 0 );
		}
	}

	/**
	 * Cancels the planned runs: the index was rebuilt.
	 *
	 * @return void
	 */
	public function cancel(): void {
		wp_unschedule_hook( self::HOOK );
	}

	/**
	 * Fills the index completely, unless this process has already done it.
	 *
	 * @return void
	 */
	public function fill_now(): void {
		if ( $this->state->is_complete() ) {
			return;
		}

		try {
			$this->rebuilder->run();
		} catch ( Throwable $exception ) {
			// The cron runs are still planned.
			$this->log( $exception );
			WP_CLI::warning( 'The property index is not filled: ' . $exception->getMessage() . ' Run "wp mbre index rebuild".' );
		}
	}

	/**
	 * Continues the rebuild for a limited time.
	 *
	 * @param int $attempt Number of this attempt, from 1. A run that has not failed does not use it up.
	 * @return void
	 */
	public function run( int $attempt ): void {
		if ( $this->state->is_complete() ) {
			return;
		}

		$deadline = microtime( true ) + $this->limit;
		$progress = $this->rebuilder->progress();

		// Somebody is rebuilding the index right now: look again later.
		if ( null !== $progress && ! $progress->is_background && ! $progress->is_abandoned ) {
			$this->schedule( $attempt );
			return;
		}

		if ( null !== $progress && ! $progress->is_background ) {
			// Abandoned, so the start replaces it. Until then it is not ours: it may still be alive.
			$progress = null;
		}

		// Planned before the work, in case this process is killed.
		$this->schedule_after_failure( $attempt );

		try {
			$progress ??= $this->rebuilder->start( false, true );
			$progress   = $this->rebuilder->step( $progress->token );

			if ( ! $progress->is_done ) {
				$this->schedule( $attempt );
			}

			while ( ! $progress->is_done && microtime( true ) < $deadline ) {
				$progress = $this->rebuilder->step( $progress->token );
			}
		} catch ( RebuildRunningException ) {
			$this->schedule( $attempt );
		} catch ( RebuildReplacedException ) {
			if ( null !== $this->rebuilder->progress() ) {
				// Another rebuild has replaced this one: look again later.
				$this->schedule( $attempt );
				return;
			}

			// Another process has finished or removed it. If a write has failed since, that is work for the next repair.
			$this->cancel();

			if ( ! $this->is_surely_complete() ) {
				$this->resume();
			}
		} catch ( Throwable $exception ) { // WordPress throws an Error when it cannot read a term.
			$this->log( $exception );

			if ( $this->is_surely_complete() ) {
				$this->cancel();
				return;
			}

			$this->schedule_after_failure( $attempt );

			if ( $attempt >= self::MAX_ATTEMPTS ) {
				// The next run starts from the beginning: writes of the synchronization may have failed meanwhile too.
				if ( null !== $progress ) {
					$this->rebuilder->discard( $progress->token );
				}

				if ( $this->rebuilder->progress()->is_background ?? true ) {
					$this->state->mark_incomplete( IndexState::GAVE_UP . $exception->getMessage() );
				} else {
					// A rebuild of somebody else, however silent, may still end well, and it would not remove a problem newer
					// than its start. If its process is dead, the next attempt replaces it.
					$this->schedule( 1, IndexRebuilder::ABANDONED_AFTER );
				}
			}
		}
	}

	/**
	 * Checks whether the index is complete. When the options cannot be read, it only looks so.
	 *
	 * @return bool
	 */
	private function is_surely_complete(): bool {
		global $wpdb;

		// Removes the error of the failure that is being handled.
		$wpdb->flush();

		return $this->state->is_complete() && '' === $wpdb->last_error;
	}

	/**
	 * Plans the next attempt. After the last one the database may need a repair: the attempts start again in an hour.
	 *
	 * @param int $attempt Number of the attempt that fails.
	 * @return void
	 */
	private function schedule_after_failure( int $attempt ): void {
		if ( $attempt < self::MAX_ATTEMPTS ) {
			$this->schedule( $attempt + 1 );
		} else {
			$this->schedule( 1, HOUR_IN_SECONDS );
		}
	}

	/**
	 * Plans the next run instead of any other.
	 *
	 * @param int $attempt Number of the attempt.
	 * @param int $delay   Seconds to wait.
	 * @return void
	 */
	private function schedule( int $attempt, int $delay = MINUTE_IN_SECONDS ): void {
		$this->cancel();
		wp_schedule_single_event( time() + $delay, self::HOOK, array( $attempt ) );
	}

	/**
	 * Logs a failure: nobody sees the output of cron.
	 *
	 * @param Throwable $exception Failure.
	 * @return void
	 */
	private function log( Throwable $exception ): void {
		error_log( sprintf( 'MB Real Estate index, not rebuilt: %s (%s in %s:%d)', $exception->getMessage(), $exception::class, $exception->getFile(), $exception->getLine() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- See above.
	}
}
