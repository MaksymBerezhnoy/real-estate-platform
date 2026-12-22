<?php
/**
 * Tests for the property fields panel loader.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Editor;

use MB\RealEstate\Editor\PropertyPanel;
use MB\RealEstate\I18n\TextDomain;
use MB\RealEstate\Media\PhotosField;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use WP_UnitTestCase;

/**
 * Property panel loader tests. They use a fixture asset file, so no build is needed.
 */
final class PropertyPanelTest extends WP_UnitTestCase {

	private const FIXTURES = __DIR__ . '/../../fixtures/editor';

	/**
	 * Removes the panel script and styles after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		wp_dequeue_script( PropertyPanel::HANDLE );
		wp_deregister_script( PropertyPanel::HANDLE );
		wp_dequeue_style( PropertyPanel::HANDLE );
		wp_deregister_style( PropertyPanel::HANDLE );

		parent::tear_down();
	}

	/**
	 * The property editor gets the script with its dependencies, version, translations, fields and styles.
	 *
	 * @return void
	 */
	public function test_script_is_enqueued_for_properties(): void {
		$panel = new PropertyPanel( self::FIXTURES );
		$panel->register();
		$this->assertSame( 10, has_action( 'enqueue_block_editor_assets', array( $panel, 'enqueue' ) ) );

		set_current_screen( Property::POST_TYPE );
		$panel->enqueue();
		$this->assertTrue( wp_script_is( PropertyPanel::HANDLE ) );

		$script = wp_scripts()->registered[ PropertyPanel::HANDLE ];
		$this->assertStringEndsWith( '/property-panel.js', $script->src );
		$this->assertSame( array( 'wp-editor', 'wp-i18n' ), $script->deps );
		$this->assertSame( 'fixture', $script->ver );
		$this->assertSame( TextDomain::DOMAIN, $script->textdomain );

		$inline = wp_scripts()->get_inline_script_data( PropertyPanel::HANDLE, 'before' );
		$this->assertSame( 1, preg_match( '/^window\.mbrePropertyFields = (\[.+\]);$/m', $inline, $matches ) );

		$this->assertStringContainsString( "\nwindow.mbreMaxPhotos = " . PhotosField::MAX_PHOTOS . ';', $inline );

		$this->assertTrue( wp_style_is( PropertyPanel::HANDLE ) );

		$style = wp_styles()->registered[ PropertyPanel::HANDLE ];
		$this->assertStringEndsWith( '/property-panel.css', $style->src );
		$this->assertSame( array( 'wp-components' ), $style->deps );
		$this->assertSame( 'fixture', $style->ver );
		$this->assertSame( 'replace', $style->extra['rtl'] );

		$fields = array_column( json_decode( $matches[1], true ), null, 'key' );
		$this->assertSame( array_column( MetaKey::cases(), 'value' ), array_keys( $fields ) );
		$this->assertSame(
			array(
				'key'    => 'mbre_price',
				'label'  => 'Price',
				'help'   => 'Asking price in US dollars.',
				'schema' => array(
					'type'    => 'integer',
					'minimum' => 0,
					'maximum' => 1_000_000_000,
				),
			),
			$fields['mbre_price']
		);
	}

	/**
	 * A translated label cannot break out of the inline script.
	 *
	 * @return void
	 */
	public function test_inline_data_has_no_html(): void {
		add_filter( 'gettext', static fn (): string => '<!--<script></script>' );
		set_current_screen( Property::POST_TYPE );
		( new PropertyPanel( self::FIXTURES ) )->enqueue();

		$inline = wp_scripts()->get_inline_script_data( PropertyPanel::HANDLE, 'before' );
		$this->assertStringContainsString( 'mbrePropertyFields', $inline );
		$this->assertStringNotContainsString( '<', $inline );
	}

	/**
	 * Other editors and a missing build do not get the script.
	 *
	 * @dataProvider data_no_script
	 *
	 * @param string|null $screen     Screen ID, null when there is no current screen.
	 * @param string      $build_path Directory of built editor scripts.
	 * @return void
	 */
	public function test_script_is_not_enqueued( ?string $screen, string $build_path ): void {
		if ( null !== $screen ) {
			set_current_screen( $screen );
		}

		( new PropertyPanel( $build_path ) )->enqueue();

		$this->assertFalse( wp_script_is( PropertyPanel::HANDLE ) );
		$this->assertFalse( wp_style_is( PropertyPanel::HANDLE ) );
	}

	/**
	 * Data provider for the cases without the script.
	 *
	 * @return array<string, array{0: string|null, 1: string}>
	 */
	public static function data_no_script(): array {
		return array(
			'no screen'     => array( null, self::FIXTURES ),
			'page editor'   => array( 'page', self::FIXTURES ),
			'site editor'   => array( 'site-editor', self::FIXTURES ),
			'missing build' => array( Property::POST_TYPE, self::FIXTURES . '/missing' ),
		);
	}
}
