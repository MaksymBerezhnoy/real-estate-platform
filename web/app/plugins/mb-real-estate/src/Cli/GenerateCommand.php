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
use MB\RealEstate\Generator\EnglishVersions;
use MB\RealEstate\Generator\Generator;
use MB\RealEstate\Generator\PhotoLibrary;
use MB\RealEstate\Generator\Purger;
use MB\RealEstate\Generator\Reference;
use MB\RealEstate\Generator\StreetMap;
use MB\RealEstate\Generator\TableStatistics;
use MB\RealEstate\I18n\LanguageSetup;
use RuntimeException;
use WP_CLI;

use function WP_CLI\Utils\make_progress_bar;

defined( 'ABSPATH' ) || exit;

/**
 * Implements "wp mbre generate".
 */
final class GenerateCommand {

	private const MAX_COUNT = 1_000_000;

	/**
	 * Generates plausible properties with real streets, descriptions and photo galleries.
	 *
	 * When the site has Ukrainian, the default language, and English in Polylang, every property also gets an English version, so there
	 * are twice as many posts.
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
	 * before it. It cannot be in the future. Defaults to the current date; pass it to repeat a run
	 * on another day.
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
	 * @param array<int, string>             $args       Positional arguments.
	 * @param array<string, int|string|bool> $assoc_args Named arguments.
	 * @return void
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		$count = $this->integer( $assoc_args, 'count' );
		$seed  = $this->integer( $assoc_args, 'seed' );

		$reset       = $this->flag( $assoc_args, 'reset' );
		$skip_photos = $this->flag( $assoc_args, 'skip-photos' );

		// WP_CLI::confirm() would take --yes=no for a yes.
		$this->flag( $assoc_args, 'yes' );

		$min = $reset ? 0 : 1;

		if ( $count < $min || $count > self::MAX_COUNT ) {
			WP_CLI::error( sprintf( 'The count must be between %d and %d.', $min, self::MAX_COUNT ) );
		}

		$current = current_time( 'Y-m-d' );
		$date    = (string) ( $assoc_args['today'] ?? $current );
		$today   = DateTimeImmutable::createFromFormat( '!Y-m-d', $date );

		// PHP turns 2026-02-31 into March 3.
		if ( false === $today || $today->format( 'Y-m-d' ) !== $date ) {
			WP_CLI::error( 'The date must exist and have the YYYY-MM-DD format.' );
		}

		// WordPress would schedule the later listings instead of publishing them.
		if ( $date > $current ) {
			WP_CLI::error( 'The date must not be in the future.' );
		}

		$started = microtime( true );

		// Wrong reference data or a missing photo must stop the command before a reset deletes anything.
		$generator = $count > 0 ? $this->generator( $assoc_args, $skip_photos ) : null;
		$purged    = $reset && $this->reset( $assoc_args );

		if ( null === $generator ) {
			if ( $purged ) {
				$this->refresh_statistics();
			}

			return;
		}

		$progress = make_progress_bar( 'Generating properties', $count );
		$created  = 0;
		$tick     = static function () use ( $progress, &$created ): void {
			++$created;
			$progress->tick();
		};

		try {
			$generator->run( $count, $seed, $today, $tick );
		} catch ( RuntimeException $exception ) {
			// WP_CLI::error() exits, so a finally block would not run.
			$this->refresh_statistics();

			$warning = sprintf( ' The reset has already deleted the old properties; complete new ones: %d of %d.', $created, $count );

			WP_CLI::error( $exception->getMessage() . ( $purged ? $warning : '' ) );
		}

		$progress->finish();
		$this->refresh_statistics();

		WP_CLI::success(
			sprintf(
				'Created %d properties%s with seed %d in %d s, peak memory %d MB.',
				$count,
				EnglishVersions::are_possible() ? ', each in Ukrainian and English,' : '',
				$seed,
				(int) round( microtime( true ) - $started ),
				(int) round( memory_get_peak_usage( true ) / MB_IN_BYTES )
			)
		);
	}

	/**
	 * Reads a whole number; anything else stops the command instead of becoming 0.
	 *
	 * @param array<string, int|string|bool> $assoc_args Named arguments.
	 * @param string                         $name       Argument name.
	 * @return int
	 */
	private function integer( array $assoc_args, string $name ): int {
		// WP-CLI removes an argument given without a value.
		$value  = $assoc_args[ $name ] ?? false;
		$number = is_bool( $value ) ? false : filter_var( $value, FILTER_VALIDATE_INT );

		if ( false === $number ) {
			WP_CLI::error( sprintf( 'The %s must be a whole number.', $name ) );
		}

		return $number;
	}

	/**
	 * Reads a flag; a value (--reset=no) stops the command instead of turning the flag on.
	 *
	 * @param array<string, int|string|bool> $assoc_args Named arguments.
	 * @param string                         $name       Flag name.
	 * @return bool
	 */
	private function flag( array $assoc_args, string $name ): bool {
		// WP-CLI passes --no-reset as false.
		$value = $assoc_args[ $name ] ?? false;

		if ( ! is_bool( $value ) ) {
			WP_CLI::error( sprintf( 'The --%s flag takes no value.', $name ) );
		}

		return $value;
	}

	/**
	 * Builds the generator from the reference data and checks the photo set.
	 *
	 * @param array<string, int|string|bool> $assoc_args  Named arguments.
	 * @param bool                           $skip_photos Whether to create no galleries.
	 * @return Generator
	 */
	private function generator( array $assoc_args, bool $skip_photos ): Generator {
		// Bedrock keeps wp-content in web/app, two levels below the project root.
		$directory = (string) ( $assoc_args['data-dir'] ?? dirname( WP_CONTENT_DIR, 2 ) . '/data' );

		$has_english = EnglishVersions::are_possible();
		$languages   = array( LanguageSetup::DEFAULT_LANGUAGE, ...( $has_english ? array( EnglishVersions::LANGUAGE ) : array() ) );

		try {
			$photos    = $skip_photos ? null : new PhotoLibrary( $directory . '/photos.json', $directory . '/photos', $languages );
			$generator = new Generator(
				Reference::from_directory( $directory ),
				StreetMap::from_directory( $directory ),
				Descriptions::from_directory( $directory ),
				$photos,
				$has_english ? Reference::from_directory( $directory, EnglishVersions::LANGUAGE ) : null
			);

			$photos?->check();

			return $generator;
		} catch ( RuntimeException $exception ) {
			WP_CLI::error( $exception->getMessage() );
		}
	}

	/**
	 * Deletes every property after a confirmation.
	 *
	 * @param array<string, int|string|bool> $assoc_args Named arguments.
	 * @return bool Whether any property was deleted.
	 */
	private function reset( array $assoc_args ): bool {
		$purger   = new Purger();
		$existing = $purger->count();

		if ( 0 === $existing ) {
			return false;
		}

		$languages = EnglishVersions::are_possible() ? ' in all languages' : '';
		WP_CLI::confirm( sprintf( 'Delete all %d properties%s with their galleries?', $existing, $languages ), $assoc_args );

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
