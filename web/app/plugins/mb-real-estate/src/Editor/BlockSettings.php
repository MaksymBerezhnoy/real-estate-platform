<?php
/**
 * Settings of the blocks in the block editor.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Editor;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\Grid\AgencyList;
use MB\RealEstate\Grid\PropertyGridQuery;
use MB\RealEstate\Search\SearchSort;

defined( 'ABSPATH' ) || exit;

/**
 * Passes the limits and the sort orders of the server to the editor scripts of the blocks.
 */
final class BlockSettings implements Service {

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'enqueue_block_editor_assets', array( $this, 'print_settings' ) );
	}

	/**
	 * Adds the settings of every block before its editor script.
	 *
	 * @return void
	 */
	public function print_settings(): void {
		$sort_options = array_map(
			static fn ( SearchSort $sort ): array => array(
				'value' => $sort->value,
				'label' => $sort->label(),
			),
			SearchSort::cases()
		);

		$this->print_before(
			'mbre/property-grid',
			'mbreGridSettings',
			array(
				'maxCount'    => PropertyGridQuery::MAX_COUNT,
				'sortOptions' => $sort_options,
			)
		);
		$this->print_before( 'mbre/agencies', 'mbreAgenciesSettings', array( 'maxCount' => AgencyList::MAX_COUNT ) );
	}

	/**
	 * Adds a global variable before the editor script of a block. Without a build there is no script and nothing is added.
	 *
	 * @param string               $block    Block name.
	 * @param string               $name     Name of the variable.
	 * @param array<string, mixed> $settings Settings.
	 * @return void
	 */
	private function print_before( string $block, string $name, array $settings ): void {
		wp_add_inline_script(
			generate_block_asset_handle( $block, 'editorScript' ),
			sprintf( 'window.%s = %s;', $name, wp_json_encode( $settings, JSON_HEX_TAG ) ),
			'before'
		);
	}
}
