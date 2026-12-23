<?php
/**
 * Language of the block previews.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\I18n;

use MB\RealEstate\Contracts\Service;
use WP_Block_Type_Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the previews of the blocks in the language of the edited post.
 */
final class PreviewLanguage implements Service {

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'pll_filtered_rest_routes', array( $this, 'add_routes' ) );
	}

	/**
	 * Adds the previews to the routes whose requests get the language from the editor script of Polylang.
	 *
	 * @param array<string, string> $routes Routes by type.
	 * @return array<string, string>
	 */
	public function add_routes( array $routes ): array {
		foreach ( array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() ) as $name ) {
			if ( str_starts_with( $name, 'mbre/' ) ) {
				$routes[ $name ] = 'wp/v2/block-renderer/' . $name;
			}
		}

		return $routes;
	}
}
