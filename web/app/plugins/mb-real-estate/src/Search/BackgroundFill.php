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

/**
 * Fills the index after its table was created again: in WP-CLI before the process ends, otherwise
 * in WP-Cron, a limited time per run.
 */
final class BackgroundFill implements Service {

	public const HOOK = 'mbre_fill_index';

	/**
	 * Cron runs in a row that may end without a single processed batch.
	 */
	public const MAX_ATTEMPTS = 5;

	/**
	 * Constructor.
	 *
	 * @param IndexRebuilder $rebuilder Rebuild service.
	 * @param IndexTable     $table     Index table.
	 * @param IndexState     $state     Index completeness.
	 * @param bool           $is_cli    Whether this is a WP-CLI process.
	 * @param int            $limit     Seconds that one cron run may take.
	 */
	public function __construct(
		private readonly IndexRebuilder $rebuilder,
		private readonly IndexTable $table,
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

		// The generator on a new site: the synchronization has written every property.
		if ( IndexState::NOT_FILLED === $this->state->problem() && $this->table->count() === (int) wp_count_posts( Property::POST_TYPE )->publish ) {
			$this->state->mark_complete( microtime( true ) );
			$this->cancel();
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

		// Planned before the work, in case this process is killed.
		if ( $attempt < self::MAX_ATTEMPTS ) {
			$this->schedule( $attempt + 1 );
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
				$this->state->mark_incomplete( 'The background filling gave up: ' . $exception->getMessage() );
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
