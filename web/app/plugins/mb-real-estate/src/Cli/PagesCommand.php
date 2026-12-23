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
	 * Repeated runs create only what is missing. A page with the same address and a text of its own stays.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mbre pages setup
	 *
	 * @return void
	 */
	public function setup(): void {
		try {
			$created = $this->about->create();
		} catch ( RuntimeException $exception ) {
			WP_CLI::error( $exception->getMessage() );
		}

		WP_CLI::success( array() === $created ? 'Nothing to create.' : 'Created ' . implode( ' and ', array_map( 'get_permalink', $created ) ) );
	}
}
