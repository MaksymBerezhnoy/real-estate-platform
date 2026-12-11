<?php
/**
 * WP-CLI data generator command.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Cli;

use DateTimeImmutable;
use MB\RealEstate\Generator\Descriptions;
use MB\RealEstate\Generator\Generator;
use MB\RealEstate\Generator\PhotoLibrary;
use MB\RealEstate\Generator\Purger;
use MB\RealEstate\Generator\Reference;
use MB\RealEstate\Generator\StreetMap;
use MB\RealEstate\Generator\TableStatistics;
use RuntimeException;
use WP_CLI;

use function WP_CLI\Utils\make_progress_bar;

/**
 * Implements "wp mbre generate".
 */
final class GenerateCommand {

	private const MAX_COUNT = 1_000_000;

	/**
	 * Generates plausible properties with real streets, descriptions and photo galleries.
	 *
	 * ## OPTIONS
	 *
	 * [--count=<number>]
	 * : Number of properties to create.
	 * ---
	 * default: 100
	 * ---
	 *
	 * [--seed=<number>]
	 * : Random seed. The same seed and count produce the same properties.
	 * ---
	 * default: 1
	 * ---
	 *
	 * [--data-dir=<path>]
	 * : Directory with the reference data. Defaults to "data" in the project root.
	 *
	 * [--today=<date>]
	 * : Reference date of the listing history, YYYY-MM-DD. Listings are dated within two years
	 * before it. Defaults to the current date; pass it to repeat a run on another day.
	 *
	 * [--reset]
	 * : Delete every existing property with its gallery first. Asks for confirmation unless
	 * --yes is passed. With --count=0 the command only deletes.
	 *
	 * [--yes]
	 * : Answer yes to the confirmation of --reset.
	 *
	 * [--skip-photos]
	 * : Create properties without galleries. The photo set is not needed then.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mbre generate --count=1000 --seed=42
	 *     wp mbre generate --count=10000 --seed=42 --today=2026-12-01 --reset --yes
	 *
	 * @param array<int, string>         $args       Positional arguments.
	 * @param array<string, string|bool> $assoc_args Named arguments.
	 * @return void
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		$count = (int) $assoc_args['count'];
		$seed  = (int) $assoc_args['seed'];

		$reset = isset( $assoc_args['reset'] );
		$min   = $reset ? 0 : 1;

		if ( $count < $min || $count > self::MAX_COUNT ) {
			WP_CLI::error( sprintf( 'The count must be between %d and %d.', $min, self::MAX_COUNT ) );
		}

		$today = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) ( $assoc_args['today'] ?? current_time( 'Y-m-d' ) ) );

		if ( false === $today ) {
			WP_CLI::error( 'The date must have the YYYY-MM-DD format.' );
		}

		// Bedrock keeps wp-content in web/app, two levels below the project root.
		$directory = (string) ( $assoc_args['data-dir'] ?? dirname( WP_CONTENT_DIR, 2 ) . '/data' );
		$started   = microtime( true );

		$purged = $reset && $this->reset( $assoc_args );

		if ( 0 === $count ) {
			if ( $purged ) {
				$this->refresh_statistics();
			}

			return;
		}

		$progress = make_progress_bar( 'Generating properties', $count );
		$writing  = false;

		try {
			$generator = new Generator(
				Reference::from_directory( $directory ),
				StreetMap::from_directory( $directory ),
				Descriptions::from_directory( $directory ),
				isset( $assoc_args['skip-photos'] ) ? null : new PhotoLibrary( $directory . '/photos.json', $directory . '/photos' )
			);

			$writing = true;
			$generator->run( $count, $seed, $today, array( $progress, 'tick' ) );
		} catch ( RuntimeException $exception ) {
			// WP_CLI::error() exits, so a finally block would not run.
			if ( $purged || $writing ) {
				$this->refresh_statistics();
			}

			WP_CLI::error( $exception->getMessage() );
		}

		$progress->finish();
		$this->refresh_statistics();

		WP_CLI::success(
			sprintf(
				'Created %d properties with seed %d in %d s, peak memory %d MB.',
				$count,
				$seed,
				(int) round( microtime( true ) - $started ),
				(int) round( memory_get_peak_usage( true ) / MB_IN_BYTES )
			)
		);
	}

	/**
	 * Deletes every property after a confirmation.
	 *
	 * @param array<string, string|bool> $assoc_args Named arguments.
	 * @return bool Whether any property was deleted.
	 */
	private function reset( array $assoc_args ): bool {
		$purger   = new Purger();
		$existing = $purger->count();

		if ( 0 === $existing ) {
			return false;
		}

		WP_CLI::confirm( sprintf( 'Delete all %d properties with their galleries?', $existing ), $assoc_args );

		$progress = make_progress_bar( 'Deleting properties', $existing );

		$purger->purge( array( $progress, 'tick' ) );
		$progress->finish();

		return true;
	}

	/**
	 * Refreshes the optimizer statistics after bulk writes; a failure only warns.
	 *
	 * @return void
	 */
	private function refresh_statistics(): void {
		$tables = TableStatistics::tables();
		$errors = TableStatistics::refresh( $tables );

		foreach ( $errors as $table => $error ) {
			WP_CLI::warning( sprintf( 'Could not analyze %s: %s', $table, $error ) );
		}

		WP_CLI::log( sprintf( 'Refreshed table statistics: %d of %d tables.', count( $tables ) - count( $errors ), count( $tables ) ) );
	}
}
