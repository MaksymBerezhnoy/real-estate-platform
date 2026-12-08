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
use MB\RealEstate\Search\IndexTable;
use RuntimeException;
use WP_CLI;

use function WP_CLI\Utils\make_progress_bar;

/**
 * Rebuilds and inspects the property search index.
 */
final class IndexCommand {

	/**
	 * Constructor.
	 *
	 * @param IndexRebuilder $rebuilder Rebuild service.
	 * @param IndexTable     $table     Index table.
	 */
	public function __construct(
		private readonly IndexRebuilder $rebuilder,
		private readonly IndexTable $table,
	) {
	}

	/**
	 * Rebuilds the index from the published properties. The search works meanwhile.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mbre index rebuild
	 *
	 * @return void
	 */
	public function rebuild(): void {
		$started  = microtime( true );
		$progress = make_progress_bar( 'Rebuilding the index', $this->published() );

		try {
			$processed = $this->rebuilder->run( array( $progress, 'tick' ) );
		} catch ( RuntimeException $exception ) {
			WP_CLI::error( $exception->getMessage() );
		}

		$progress->finish();

		WP_CLI::success(
			sprintf(
				'Indexed %d properties in %.1f s, peak memory %d MB.',
				$processed,
				microtime( true ) - $started,
				(int) round( memory_get_peak_usage( true ) / MB_IN_BYTES )
			)
		);
	}

	/**
	 * Shows the number of properties and index rows and the time of the last rebuild.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mbre index status
	 *
	 * @return void
	 */
	public function status(): void {
		$rebuilt_timestamp = (int) get_option( IndexRebuilder::REBUILT_OPTION );

		WP_CLI::log( sprintf( 'Published properties: %d', $this->published() ) );
		WP_CLI::log( sprintf( 'Index rows: %d', $this->table->count() ) );
		WP_CLI::log( sprintf( 'Last rebuild: %s', $rebuilt_timestamp > 0 ? gmdate( 'Y-m-d H:i:s', $rebuilt_timestamp ) . ' UTC' : 'never' ) );
	}

	/**
	 * Returns the number of published properties.
	 *
	 * @return int
	 */
	private function published(): int {
		return (int) wp_count_posts( Property::POST_TYPE )->publish;
	}
}
