<?php
/**
 * Tests for the settings of the property grid in the editor.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Editor;

use MB\RealEstate\Editor\GridSettings;
use MB\RealEstate\Grid\GridFilters;
use MB\RealEstate\Grid\PropertyGridQuery;
use MB\RealEstate\Search\SearchSort;
use WP_Scripts;
use WP_UnitTestCase;

/**
 * Grid settings tests. They register an empty editor script, so no build is needed.
 */
final class GridSettingsTest extends WP_UnitTestCase {

	private const BLOCK = __DIR__ . '/../../../blocks/property-grid';

	/**
	 * Scripts of the site, restored after each test.
	 *
	 * @var WP_Scripts|null
	 */
	private ?WP_Scripts $scripts = null;

	/**
	 * Replaces the scripts with the editor script of the grid alone.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->scripts         = $GLOBALS['wp_scripts'] ?? null;
		$GLOBALS['wp_scripts'] = new WP_Scripts(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored in tear_down().
		wp_register_script( 'mbre-property-grid-editor-script', 'https://example.org/index.js', array(), '1', array( 'in_footer' => true ) );
	}

	/**
	 * Puts the scripts back.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$GLOBALS['wp_scripts'] = $this->scripts; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The original value.

		parent::tear_down();
	}

	/**
	 * The editor offers the limit and the sort orders that the server accepts.
	 *
	 * @return void
	 */
	public function test_settings_match_the_server(): void {
		$service = new GridSettings();
		$service->register();
		$this->assertSame( 10, has_action( 'enqueue_block_editor_assets', array( $service, 'print_settings' ) ) );

		$settings = $this->settings();
		$sorts    = array_column( $settings['sortOptions'], 'label', 'value' );

		$this->assertSame( PropertyGridQuery::MAX_COUNT, $settings['maxCount'] );
		$this->assertSame( array_column( SearchSort::cases(), 'value' ), array_keys( $sorts ) );
		$this->assertSame( array_values( ( new GridFilters( array(), SearchSort::Newest ) )->options['sort'] ), array_values( $sorts ) );
	}

	/**
	 * The editor script reads every setting by its name.
	 *
	 * @return void
	 */
	public function test_script_reads_the_settings(): void {
		$script = (string) file_get_contents( self::BLOCK . '/edit.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.

		$this->assertSame( 1, preg_match( '/const \{ ([^}]+) \} = window\.mbreGridSettings\b/', $script, $matches ) );
		$this->assertEqualsCanonicalizing( array_keys( $this->settings() ), explode( ', ', $matches[1] ) );
	}

	/**
	 * The values written in block.json are ones that the server keeps.
	 *
	 * @return void
	 */
	public function test_block_defaults(): void {
		$metadata = wp_json_file_decode( self::BLOCK . '/block.json', array( 'associative' => true ) );
		$counts   = array( $metadata['attributes']['count']['default'], ...array_column( array_column( $metadata['variations'], 'attributes' ), 'count' ) );

		$this->assertNotNull( SearchSort::tryFrom( $metadata['attributes']['sort']['default'] ) );

		foreach ( $counts as $count ) {
			$this->assertSame( $count, PropertyGridQuery::clamp_count( $count ) );
		}
	}

	/**
	 * A translated label cannot break out of the inline script.
	 *
	 * @return void
	 */
	public function test_inline_data_has_no_html(): void {
		add_filter( 'gettext', static fn (): string => '<!--<script></script>' );

		$this->assertStringNotContainsString( '<', $this->inline_script() );
	}

	/**
	 * Returns the printed settings.
	 *
	 * @return array<string, mixed>
	 */
	private function settings(): array {
		$this->assertSame( 1, preg_match( '/^window\.mbreGridSettings = (\{.+\});$/m', $this->inline_script(), $matches ) );

		return json_decode( $matches[1], true );
	}

	/**
	 * Returns the code printed before the editor script.
	 *
	 * @return string
	 */
	private function inline_script(): string {
		( new GridSettings() )->print_settings();

		return $GLOBALS['wp_scripts']->get_inline_script_data( 'mbre-property-grid-editor-script', 'before' );
	}
}
