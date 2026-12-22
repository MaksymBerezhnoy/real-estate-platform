<?php
/**
 * Link to the catalog in the menu.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Grid;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\PostTypes\Property;
use WP_Block;
use WP_Block_List;
use WP_Http;

defined( 'ABSPATH' ) || exit;

/**
 * Lets WordPress mark the catalog as the current page: it compares full addresses, and a menu of the site editor may have a relative one.
 */
final class CatalogMenuLink implements Service {

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		// Unlike render_block_data, it also runs for a menu that the site editor has saved as a post.
		add_filter( 'block_core_navigation_render_inner_blocks', array( $this, 'complete_links' ) );
	}

	/**
	 * Gives the links to the catalog its full address while the catalog is open.
	 *
	 * @param WP_Block_List $blocks Blocks of the menu.
	 * @return WP_Block_List
	 */
	public function complete_links( WP_Block_List $blocks ): WP_Block_List {
		$catalog = is_post_type_archive( Property::POST_TYPE ) ? get_post_type_archive_link( Property::POST_TYPE ) : false;

		if ( is_string( $catalog ) ) {
			$this->replace_addresses( $blocks, $catalog );
		}

		return $blocks;
	}

	/**
	 * Replaces the addresses that lead to the catalog, submenus included.
	 *
	 * @param WP_Block_List|array<int, WP_Block> $blocks  Blocks, an empty array in a block without inner ones.
	 * @param string                             $catalog Full address of the catalog.
	 * @return void
	 */
	private function replace_addresses( WP_Block_List|array $blocks, string $catalog ): void {
		foreach ( $blocks as $block ) {
			$attributes = $block->attributes;
			$url        = WP_Http::make_absolute_url( $attributes['url'] ?? '', home_url( '/' ) );

			if ( 'core/navigation-link' === $block->name && untrailingslashit( $url ) === untrailingslashit( $catalog ) ) {
				$attributes['url'] = $catalog;
				$block->attributes = $attributes;
			}

			$this->replace_addresses( $block->inner_blocks, $catalog );
		}
	}
}
