<?php
/**
 * WP-CLI pages command.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Cli;

use MB\RealEstate\Pages\AboutPage;
use RuntimeException;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Creates the pages of the site.
 */
final class PagesCommand {

	/**
	 * Constructor.
	 *
	 * @param AboutPage $about Page about the project.
	 */
	public function __construct( private readonly AboutPage $about ) {
	}

	/**
	 * Creates the page about the project, in Ukrainian and, when Polylang has the language, in English.
	 *
	 * Repeated runs create only what is missing. A page with a text of its own stays as it is.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mbre pages setup
	 *
	 * @return void
	 */
	public function setup(): void {
		try {
			$created  = $this->about->create();
			$warnings = $this->about->warnings();
		} catch ( RuntimeException $exception ) {
			WP_CLI::error( $exception->getMessage() );
		}

		foreach ( $warnings as $warning ) {
			WP_CLI::warning( $warning );
		}

		WP_CLI::success(
			match ( $created ) {
				null    => 'Nothing to create.',
				array() => 'Linked the two pages.',
				default => 'Created ' . implode( ' and ', array_map( 'get_permalink', $created ) ),
			}
		);
	}
}
