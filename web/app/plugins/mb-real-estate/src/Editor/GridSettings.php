<?php
/**
 * Settings of the property grid in the block editor.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Editor;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\Grid\PropertyGridQuery;
use MB\RealEstate\Search\SearchSort;

/**
 * Passes the limits and the sort orders of the server to the editor script of the grid.
 */
final class GridSettings implements Service {

	private const BLOCK = 'mbre/property-grid';

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'enqueue_block_editor_assets', array( $this, 'print_settings' ) );
	}

	/**
	 * Adds the settings before the editor script. Without a build there is no script and nothing is added.
	 *
	 * @return void
	 */
	public function print_settings(): void {
		$settings = array(
			'maxCount'    => PropertyGridQuery::MAX_COUNT,
			'sortOptions' => array_map(
				static fn ( SearchSort $sort ): array => array(
					'value' => $sort->value,
					'label' => $sort->label(),
				),
				SearchSort::cases()
			),
		);

		wp_add_inline_script(
			generate_block_asset_handle( self::BLOCK, 'editorScript' ),
			sprintf( 'window.mbreGridSettings = %s;', wp_json_encode( $settings, JSON_HEX_TAG ) ),
			'before'
		);
	}
}
