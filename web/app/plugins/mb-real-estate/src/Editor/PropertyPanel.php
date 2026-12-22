<?php
/**
 * Property fields panel in the block editor.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Editor;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\I18n\TextDomain;
use MB\RealEstate\Media\PhotosField;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the script that shows property fields and photos in the editor sidebar.
 */
final class PropertyPanel implements Service {

	public const HANDLE = 'mbre-property-panel';

	/**
	 * Constructor.
	 *
	 * @param string $build_path Absolute path to the directory of built editor scripts.
	 */
	public function __construct( private readonly string $build_path ) {
	}

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue' ) );
	}

	/**
	 * Enqueues the panel script and styles on the property edit screen.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		$asset_file = $this->build_path . '/property-panel.asset.php';

		if ( Property::POST_TYPE !== get_current_screen()?->post_type || ! is_readable( $asset_file ) ) {
			return;
		}

		$asset = require $asset_file;

		wp_enqueue_script(
			self::HANDLE,
			plugins_url( 'property-panel.js', $asset_file ),
			$asset['dependencies'],
			$asset['version'],
			array( 'in_footer' => true )
		);
		wp_add_inline_script(
			self::HANDLE,
			sprintf( 'window.mbrePropertyFields = %s;', wp_json_encode( $this->get_fields(), JSON_HEX_TAG ) ) . "\n"
				. sprintf( 'window.mbreMaxPhotos = %d;', PhotosField::MAX_PHOTOS ),
			'before'
		);
		wp_enqueue_style(
			self::HANDLE,
			plugins_url( 'property-panel.css', $asset_file ),
			array( 'wp-components' ),
			$asset['version']
		);
		wp_style_add_data( self::HANDLE, 'rtl', 'replace' );
		wp_set_script_translations( self::HANDLE, TextDomain::DOMAIN, dirname( MBRE_PLUGIN_FILE ) . '/languages' );
	}

	/**
	 * Returns the fields of the panel, one per property meta key.
	 *
	 * @return list<array{key: string, label: string, help: string, schema: array<string, mixed>}>
	 */
	private function get_fields(): array {
		return array_map(
			static fn ( MetaKey $key ): array => array(
				'key'    => $key->value,
				'label'  => $key->label(),
				'help'   => $key->description(),
				'schema' => $key->schema(),
			),
			MetaKey::cases()
		);
	}
}
