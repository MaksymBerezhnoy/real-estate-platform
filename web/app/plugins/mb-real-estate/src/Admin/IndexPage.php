<?php
/**
 * Admin page of the search index.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Admin;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\I18n\TextDomain;

defined( 'ABSPATH' ) || exit;

/**
 * Adds "Tools → Property index". Everything on it comes from the script and the REST API.
 */
final class IndexPage implements Service {

	public const SLUG = 'mbre-property-index';

	public const HANDLE = 'mbre-index-page';

	/**
	 * Constructor.
	 *
	 * @param string $build_path Absolute path to the directory of built admin scripts.
	 */
	public function __construct( private readonly string $build_path ) {
	}

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Adds the page to the Tools menu.
	 *
	 * @return void
	 */
	public function add(): void {
		$title = __( 'Property index', 'mb-real-estate' );

		add_management_page( $title, $title, 'manage_options', self::SLUG, array( $this, 'render' ) );
	}

	/**
	 * Prints the page.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! is_readable( $this->asset_file() ) ) {
			printf(
				'<div class="wrap"><h1>%s</h1><div class="notice notice-error"><p>%s</p></div></div>',
				esc_html__( 'Property index', 'mb-real-estate' ),
				esc_html__( 'The script of this page is not built. Run "npm run build" in the directory of the plugin.', 'mb-real-estate' )
			);

			return;
		}

		printf(
			'<div class="wrap"><h1>%s</h1><div class="index_page__js"></div><noscript><p>%s</p></noscript></div>',
			esc_html__( 'Property index', 'mb-real-estate' ),
			esc_html__( 'This page needs JavaScript. You can also rebuild the index with "wp mbre index rebuild" in WP-CLI.', 'mb-real-estate' )
		);
	}

	/**
	 * Enqueues the script on the page.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( string $hook_suffix ): void {
		$asset_file = $this->asset_file();

		if ( 'tools_page_' . self::SLUG !== $hook_suffix || ! is_readable( $asset_file ) ) {
			return;
		}

		$asset = require $asset_file;

		wp_enqueue_script(
			self::HANDLE,
			plugins_url( 'index-page.js', $asset_file ),
			$asset['dependencies'],
			$asset['version'],
			array( 'in_footer' => true )
		);
		wp_enqueue_style( 'wp-components' );
		wp_set_script_translations( self::HANDLE, TextDomain::DOMAIN, dirname( MBRE_PLUGIN_FILE ) . '/languages' );
	}

	/**
	 * Returns the path of the file that lists the dependencies of the script.
	 *
	 * @return string
	 */
	private function asset_file(): string {
		return $this->build_path . '/index-page.asset.php';
	}
}
