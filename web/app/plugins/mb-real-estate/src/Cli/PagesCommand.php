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
			$own_text = $this->about->with_own_text();
		} catch ( RuntimeException $exception ) {
			WP_CLI::error( $exception->getMessage() );
		}

		foreach ( $own_text as $page_id ) {
			WP_CLI::warning( sprintf( 'The post %d has a text of its own and is left as it is.', $page_id ) );
		}

		WP_CLI::success( array() === $created ? 'Nothing to create.' : 'Created ' . implode( ' and ', array_map( 'get_permalink', $created ) ) );
	}
}
