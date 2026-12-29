<?php
/**
 * WP-CLI pages command.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Cli;

use MB\RealEstate\Pages\ThemePage;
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
	 * @param string $file JSON file with the pages.
	 */
	public function __construct( private readonly string $file ) {
	}

	/**
	 * Creates the pages about the project, of agencies, of the map search and of the mortgage, in Ukrainian and, when Polylang has the language, in English.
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
		$is_changed = false;

		try {
			$pages = ThemePage::all( $this->file );

			// Every page before the first change: a problem found here leaves the site as it was. A page or a link that
			// is not saved below does not, and the next run creates what is missing.
			foreach ( $pages as $page ) {
				$page->check();
			}

			foreach ( $pages as $name => $page ) {
				$created = $page->create();

				foreach ( $page->warnings() as $warning ) {
					WP_CLI::warning( $warning );
				}

				if ( null !== $created ) {
					$is_changed = true;
					WP_CLI::success( array() === $created ? "Linked the two pages \"$name\"." : 'Created ' . implode( ' and ', array_map( 'get_permalink', $created ) ) );
				}
			}
		} catch ( RuntimeException $exception ) {
			WP_CLI::error( $exception->getMessage() );
		}

		if ( ! $is_changed ) {
			WP_CLI::success( 'Nothing to create.' );
		}
	}
}
