<?php
/**
 * WP-CLI search index command.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Cli;

use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexRebuilder;
use MB\RealEstate\Search\IndexSchema;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RebuildRunningException;
use RuntimeException;
use Throwable;
use WP_CLI;

use function WP_CLI\Utils\make_progress_bar;

defined( 'ABSPATH' ) || exit;

/**
 * Rebuilds and inspects the property search index.
 */
final class IndexCommand {

	private const LOCK_TIMEOUT = 30;

	/**
	 * Constructor.
	 *
	 * @param IndexRebuilder $rebuilder Rebuild service.
	 * @param IndexTable     $table     Index table.
	 * @param IndexSchema    $schema    Index schema.
	 * @param IndexState     $state     Index completeness.
	 */
	public function __construct(
		private readonly IndexRebuilder $rebuilder,
		private readonly IndexTable $table,
		private readonly IndexSchema $schema,
		private readonly IndexState $state,
	) {
	}

	/**
	 * Rebuilds the index from the published properties without a password. The search works meanwhile.
	 *
	 * ## OPTIONS
	 *
	 * [--force]
	 * : Take over from another rebuild that is still running.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mbre index rebuild
	 *
	 * @param array<int, string>         $args       Positional arguments.
	 * @param array<string, string|bool> $assoc_args Named arguments.
	 * @return void
	 */
	public function rebuild( array $args, array $assoc_args ): void {
		if ( ! $this->schema->ensure( self::LOCK_TIMEOUT ) ) {
			WP_CLI::error( $this->schema->error() ?? 'The table of the index cannot be checked, or another process is changing it.' );
		}

		$progress_bar = make_progress_bar( 'Rebuilding the index', (int) $this->table->expected_count() );

		try {
			$progress = $this->rebuilder->run( array( $progress_bar, 'tick' ), isset( $assoc_args['force'] ) );
		} catch ( Throwable $exception ) {
			$progress_bar->finish();
			$message = $exception->getMessage();

			if ( $exception instanceof RebuildRunningException ) {
				$message .= ' Use --force to take over.';
			} elseif ( ! $exception instanceof RuntimeException ) {
				// An Error in the code, for example of a filter: its message alone does not tell where to look.
				$message .= sprintf( ' (%s in %s:%d)', $exception::class, $exception->getFile(), $exception->getLine() );
			}

			WP_CLI::error( $message );
		}

		$progress_bar->finish();

		WP_CLI::success(
			sprintf(
				'Indexed %d properties in %.1f s, peak memory %d MB.',
				$progress->processed,
				microtime( true ) - $progress->started,
				(int) round( memory_get_peak_usage( true ) / MB_IN_BYTES )
			)
		);
	}

	/**
	 * Shows whether the index is in order.
	 *
	 * After a deployment with a new index schema this command, like any other WP-CLI command,
	 * creates the table again and fills it before the process ends. The status shown is the one
	 * before the filling.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: list
	 * options:
	 *   - list
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp mbre index status --format=json
	 *
	 * @param array<int, string>         $args       Positional arguments.
	 * @param array<string, string|bool> $assoc_args Named arguments.
	 * @return void
	 */
	public function status( array $args, array $assoc_args ): void {
		$status = $this->collect();

		if ( 'json' === ( $assoc_args['format'] ?? '' ) ) {
			WP_CLI::log( (string) wp_json_encode( $status ) );
			return;
		}

		WP_CLI::log( sprintf( 'Schema version: %d, expected %d', $status['schema_version'], $status['expected_schema_version'] ) );
		WP_CLI::log( sprintf( 'Published properties without a password: %s', $status['published'] ?? 'unknown' ) );
		WP_CLI::log( sprintf( 'Index rows: %s', $status['rows'] ?? ( false === $status['has_table'] ? 'the table does not exist' : 'unknown' ) ) );
		WP_CLI::log( sprintf( 'Filled: %s', $status['is_filled'] ? 'yes' : 'no, the search is unavailable' ) );
		WP_CLI::log( sprintf( 'Last rebuild: %s', $status['last_rebuild'] ?? 'never' ) );

		if ( null !== $status['last_problem'] ) {
			WP_CLI::log( sprintf( 'Last problem: %s, %s ago', $status['last_problem'], human_time_diff( (int) $this->state->problem_timestamp() ) ) );
		}

		if ( null !== $status['running'] ) {
			WP_CLI::log( sprintf( '%s rebuild: %d of %d', $status['running']['is_abandoned'] ? 'Abandoned' : 'Running', $status['running']['processed'], $status['running']['total'] ) );
		}

		foreach ( $status['problems'] as $problem ) {
			WP_CLI::warning( $problem );
		}
	}

	/**
	 * Collects the status.
	 *
	 * @return array{schema_version: int, expected_schema_version: int, published: int|null, has_table: bool|null, rows: int|null, is_filled: bool, is_complete: bool, running: array{processed: int, total: int, is_abandoned: bool}|null, last_rebuild: string|null, last_problem: string|null, problems: list<string>}
	 */
	private function collect(): array {
		$rebuilt_timestamp = $this->rebuilder->rebuilt_timestamp();
		$problem_timestamp = $this->state->problem_timestamp();
		$progress          = $this->rebuilder->progress();
		$published         = $this->table->expected_count();
		$has_table         = $this->table->exists( $this->table->name() );
		$rows              = false === $has_table ? null : $this->table->count();
		$is_filled         = false !== $has_table && $this->state->is_filled();
		$problems          = array( $this->schema->error(), $this->state->problem() );

		if ( false !== $has_table && null === $rows ) {
			$problems[] = 'The rows of the index cannot be counted.';
		} elseif ( null === $published ) {
			$problems[] = 'The published properties cannot be counted.';
		} elseif ( $rows !== $published ) {
			$is_running = null !== $progress && ! $progress->is_abandoned;
			$problems[] = 'The index does not match the published properties without a password.' . ( $is_running ? ' A rebuild is running.' : ' Run "wp mbre index rebuild".' );
		}

		return array(
			'schema_version'          => (int) get_option( IndexSchema::VERSION_OPTION ),
			'expected_schema_version' => IndexSchema::VERSION,
			'published'               => $published,
			'has_table'               => $has_table,
			'rows'                    => $rows,
			'is_filled'               => $is_filled,
			'is_complete'             => $is_filled && $this->state->is_complete(),
			'running'                 => null === $progress ? null : array(
				'processed'    => $progress->processed,
				'total'        => $progress->total,
				'is_abandoned' => $progress->is_abandoned,
			),
			'last_rebuild'            => $rebuilt_timestamp > 0 ? gmdate( 'Y-m-d H:i:s', $rebuilt_timestamp ) . ' UTC' : null,
			'last_problem'            => null === $problem_timestamp ? null : gmdate( 'Y-m-d H:i:s', $problem_timestamp ) . ' UTC',
			'problems'                => array_values( array_filter( $problems ) ),
		);
	}
}
