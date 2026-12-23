<?php
/**
 * Tests for the settings of the blocks in the editor.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Editor;

use MB\RealEstate\Editor\BlockSettings;
use MB\RealEstate\Grid\AgencyList;
use MB\RealEstate\Grid\GridFilters;
use MB\RealEstate\Grid\PropertyGridQuery;
use MB\RealEstate\Search\SearchSort;
use WP_Scripts;
use WP_UnitTestCase;

/**
 * Block settings tests. They register empty editor scripts, so no build is needed.
 */
final class BlockSettingsTest extends WP_UnitTestCase {

	private const BLOCKS = __DIR__ . '/../../../blocks/';

	/**
	 * Scripts of the site, restored after each test.
	 *
	 * @var WP_Scripts|null
	 */
	private ?WP_Scripts $scripts = null;

	/**
	 * Replaces the scripts with the editor scripts of the two blocks.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->scripts         = $GLOBALS['wp_scripts'] ?? null;
		$GLOBALS['wp_scripts'] = new WP_Scripts(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored in tear_down().

		foreach ( array( 'property-grid', 'agencies' ) as $block ) {
			wp_register_script( "mbre-$block-editor-script", 'https://example.org/index.js', array(), '1', array( 'in_footer' => true ) );
		}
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
	 * The editor offers the limits and the sort orders that the server accepts.
	 *
	 * @return void
	 */
	public function test_settings_match_the_server(): void {
		$settings = $this->settings( 'property-grid', 'mbreGridSettings' );
		$sorts    = array_column( $settings['sortOptions'], 'label', 'value' );

		$this->assertSame( PropertyGridQuery::MAX_COUNT, $settings['maxCount'] );
		$this->assertSame( array_column( SearchSort::cases(), 'value' ), array_keys( $sorts ) );
		$this->assertSame( array_values( ( new GridFilters( array(), SearchSort::Newest, 'en' ) )->options['sort'] ), array_values( $sorts ) );
		$this->assertSame( array( 'maxCount' => AgencyList::MAX_COUNT ), $this->settings( 'agencies', 'mbreAgenciesSettings' ) );
	}

	/**
	 * The editor script of a block reads every setting by its name.
	 *
	 * @dataProvider data_blocks
	 *
	 * @param string $block    Directory of the block.
	 * @param string $variable Name of the settings in the browser.
	 * @return void
	 */
	public function test_script_reads_the_settings( string $block, string $variable ): void {
		$script = (string) file_get_contents( self::BLOCKS . "$block/edit.js" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.

		$this->assertSame( 1, preg_match( "/const \{([^}]+)\} =\s+window\.$variable \?\? \{\};/", $script, $matches ) );
		$this->assertEqualsCanonicalizing( array_keys( $this->settings( $block, $variable ) ), preg_split( '/[\s,]+/', $matches[1], -1, PREG_SPLIT_NO_EMPTY ) );
	}

	/**
	 * Returns the blocks with settings.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function data_blocks(): array {
		return array(
			'grid'     => array( 'property-grid', 'mbreGridSettings' ),
			'agencies' => array( 'agencies', 'mbreAgenciesSettings' ),
		);
	}

	/**
	 * The values written in block.json are ones that the server keeps.
	 *
	 * @return void
	 */
	public function test_block_defaults(): void {
		$metadata = wp_json_file_decode( self::BLOCKS . 'property-grid/block.json', array( 'associative' => true ) );
		$counts   = array( $metadata['attributes']['count']['default'], ...array_column( array_column( $metadata['variations'], 'attributes' ), 'count' ) );

		$this->assertNotNull( SearchSort::tryFrom( $metadata['attributes']['sort']['default'] ) );

		foreach ( $counts as $count ) {
			$this->assertSame( $count, PropertyGridQuery::clamp_count( $count ) );
		}

		$count = wp_json_file_decode( self::BLOCKS . 'agencies/block.json', array( 'associative' => true ) )['attributes']['count']['default'];

		$this->assertGreaterThanOrEqual( 1, $count );
		$this->assertLessThanOrEqual( AgencyList::MAX_COUNT, $count );
	}

	/**
	 * A translated label cannot break out of the inline script.
	 *
	 * @return void
	 */
	public function test_inline_data_has_no_html(): void {
		add_filter( 'gettext', static fn (): string => '<!--<script></script>' );

		$this->assertStringNotContainsString( '<', $this->inline_script( 'property-grid' ) );
	}

	/**
	 * Returns the printed settings of a block.
	 *
	 * @param string $block    Directory of the block.
	 * @param string $variable Name of the settings in the browser.
	 * @return array<string, mixed>
	 */
	private function settings( string $block, string $variable ): array {
		$this->assertSame( 1, preg_match( "/^window\.$variable = (\{.+\});$/m", $this->inline_script( $block ), $matches ) );

		return json_decode( $matches[1], true );
	}

	/**
	 * Returns the code printed before the editor script of a block.
	 *
	 * @param string $block Directory of the block.
	 * @return string
	 */
	private function inline_script( string $block ): string {
		( new BlockSettings() )->print_settings();

		return $GLOBALS['wp_scripts']->get_inline_script_data( "mbre-$block-editor-script", 'before' );
	}
}
