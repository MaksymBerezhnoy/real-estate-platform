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
use MB\RealEstate\Generator\Reference;
use MB\RealEstate\Generator\StreetMap;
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
	 * [--skip-photos]
	 * : Create properties without galleries. The photo set is not needed then.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mbre generate --count=1000 --seed=42
	 *
	 * @param array<int, string>         $args       Positional arguments.
	 * @param array<string, string|bool> $assoc_args Named arguments.
	 * @return void
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		$count = (int) $assoc_args['count'];
		$seed  = (int) $assoc_args['seed'];

		if ( $count < 1 || $count > self::MAX_COUNT ) {
			WP_CLI::error( sprintf( 'The count must be between 1 and %d.', self::MAX_COUNT ) );
		}

		$today = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) ( $assoc_args['today'] ?? current_time( 'Y-m-d' ) ) );

		if ( false === $today ) {
			WP_CLI::error( 'The date must have the YYYY-MM-DD format.' );
		}

		// Bedrock keeps wp-content in web/app, two levels below the project root.
		$directory = (string) ( $assoc_args['data-dir'] ?? dirname( WP_CONTENT_DIR, 2 ) . '/data' );
		$progress  = make_progress_bar( 'Generating properties', $count );

		try {
			$generator = new Generator(
				Reference::from_directory( $directory ),
				StreetMap::from_directory( $directory ),
				Descriptions::from_directory( $directory ),
				isset( $assoc_args['skip-photos'] ) ? null : new PhotoLibrary( $directory . '/photos.json', $directory . '/photos' )
			);

			$generator->run( $count, $seed, $today, array( $progress, 'tick' ) );
		} catch ( RuntimeException $exception ) {
			WP_CLI::error( $exception->getMessage() );
		}

		$progress->finish();

		WP_CLI::success( sprintf( 'Created %d properties with seed %d.', $count, $seed ) );
	}
}
