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
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use WP_UnitTestCase;

/**
 * Property panel loader tests. They use a fixture asset file, so no build is needed.
 */
final class PropertyPanelTest extends WP_UnitTestCase {

	private const FIXTURES = __DIR__ . '/../../fixtures/editor';

	/**
	 * Removes the panel script after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		wp_dequeue_script( PropertyPanel::HANDLE );
		wp_deregister_script( PropertyPanel::HANDLE );

		parent::tear_down();
	}

	/**
	 * Registering the service hooks the script on the block editor assets action.
	 *
	 * @return void
	 */
	public function test_register_hooks_enqueue(): void {
		$panel = new PropertyPanel( self::FIXTURES );

		$panel->register();

		$this->assertSame( 10, has_action( 'enqueue_block_editor_assets', array( $panel, 'enqueue' ) ) );
	}

	/**
	 * The property editor gets the script with its generated dependencies, version and translations.
	 *
	 * @return void
	 */
	public function test_script_is_enqueued_for_properties(): void {
		$this->enqueue_on_screen( Property::POST_TYPE );

		$this->assertTrue( wp_script_is( PropertyPanel::HANDLE ) );

		$script = wp_scripts()->registered[ PropertyPanel::HANDLE ];

		$this->assertStringEndsWith( '/property-panel.js', $script->src );
		$this->assertSame( array( 'wp-editor', 'wp-i18n' ), $script->deps );
		$this->assertSame( 'fixture', $script->ver );
		$this->assertSame( TextDomain::DOMAIN, $script->textdomain );
	}

	/**
	 * Other editors do not get the script.
	 *
	 * @dataProvider data_other_screens
	 *
	 * @param string $screen Screen ID.
	 * @return void
	 */
	public function test_script_is_not_enqueued_elsewhere( string $screen ): void {
		$this->enqueue_on_screen( $screen );

		$this->assertFalse( wp_script_is( PropertyPanel::HANDLE ) );
	}

	/**
	 * Data provider for screens without the panel.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function data_other_screens(): array {
		return array(
			'post editor' => array( 'post' ),
			'page editor' => array( 'page' ),
			'site editor' => array( 'site-editor' ),
		);
	}

	/**
	 * A missing build enqueues nothing and raises no errors.
	 *
	 * @return void
	 */
	public function test_missing_build_is_ignored(): void {
		$this->enqueue_on_screen( Property::POST_TYPE, self::FIXTURES . '/missing' );

		$this->assertFalse( wp_script_is( PropertyPanel::HANDLE ) );
	}

	/**
	 * The script receives the schema of every meta key, and the post type keeps meta in REST.
	 *
	 * @return void
	 */
	public function test_script_data_matches_meta_keys(): void {
		$this->enqueue_on_screen( Property::POST_TYPE );

		$inline = implode( '', array_filter( (array) wp_scripts()->get_data( PropertyPanel::HANDLE, 'before' ) ) );

		$this->assertSame( 1, preg_match( '/^window\.mbrePropertySchemas = (\{.+\});$/', $inline, $matches ) );

		$schemas = json_decode( $matches[1], true );

		$this->assertCount( count( MetaKey::cases() ), $schemas );

		foreach ( MetaKey::cases() as $key ) {
			// Not assertSame(): JSON has no separate type for a whole float such as 90.0.
			$this->assertEquals( $key->schema(), $schemas[ $key->value ], $key->value );
		}

		$this->assertTrue( post_type_supports( Property::POST_TYPE, 'custom-fields' ) );
	}

	/**
	 * Runs the loader on an admin screen.
	 *
	 * @param string $screen     Screen ID.
	 * @param string $build_path Directory of built editor scripts.
	 * @return void
	 */
	private function enqueue_on_screen( string $screen, string $build_path = self::FIXTURES ): void {
		set_current_screen( $screen );

		( new PropertyPanel( $build_path ) )->enqueue();
	}
}
