<?php
/**
 * Filling of a new search index.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\PostTypes\Property;
use RuntimeException;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Fills the index after its table was created again: in WP-CLI before the process ends, otherwise
 * in WP-Cron, a limited time per run.
 */
final class BackgroundFill implements Service {

	public const HOOK = 'mbre_fill_index';

	/**
	 * Cron runs in a row that may end without a single processed batch. Then one run per hour goes on.
	 */
	public const MAX_ATTEMPTS = 5;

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
		add_action( 'mbre_index_unfilled', array( $this, 'resume' ) );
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
	 * Plans the filling again when the planned run was lost and nobody is rebuilding the index.
	 *
	 * @return void
	 */
	public function resume(): void {
		for ( $attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++ ) {
			if ( false !== wp_next_scheduled( self::HOOK, array( $attempt ) ) ) {
				return;
			}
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
		} catch ( RuntimeException $exception ) {
			// The cron runs are still planned.
			$this->log( $exception );
			WP_CLI::warning( 'The property index is not filled: ' . $exception->getMessage() . ' Run "wp mbre index rebuild".' );
		}
	}

	/**
	 * Continues the filling for a limited time.
	 *
	 * @param int $attempt Number of this run among those without progress, from 1.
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

		// Planned before the work, in case this process is killed. After the last attempt the database may need a repair.
		if ( $attempt < self::MAX_ATTEMPTS ) {
			$this->schedule( $attempt + 1 );
		} else {
			$this->schedule( self::MAX_ATTEMPTS, HOUR_IN_SECONDS );
		}

		try {
			if ( null === $progress || ! $progress->is_background ) {
				$progress = $this->rebuilder->start( false, true );
			}

			$progress = $this->rebuilder->step( $progress->token );

			if ( ! $progress->is_done ) {
				// There is progress: the attempts count from the beginning.
				$this->schedule( 1 );
			}

			while ( ! $progress->is_done && microtime( true ) < $deadline ) {
				$progress = $this->rebuilder->step( $progress->token );
			}
		} catch ( RuntimeException $exception ) {
			$this->log( $exception );

			if ( $attempt >= self::MAX_ATTEMPTS ) {
				// The next run starts from the beginning: writes of the synchronization may have failed meanwhile too.
				if ( null !== $progress ) {
					$this->rebuilder->discard( $progress->token );
				}

				$this->state->mark_incomplete( IndexState::GAVE_UP . $exception->getMessage() );
			}
		}
	}

	/**
	 * Plans the next run instead of any other.
	 *
	 * @param int $attempt Number of the run among those without progress.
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
	 * @param RuntimeException $exception Failure.
	 * @return void
	 */
	private function log( RuntimeException $exception ): void {
		error_log( 'MB Real Estate index, not filled: ' . $exception->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- See above.
	}
}
