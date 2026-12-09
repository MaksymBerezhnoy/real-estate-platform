<?php
/**
 * Tests for the Ukrainian translation files.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\I18n;

use MB\RealEstate\I18n\TextDomain;
use WP_Textdomain_Registry;
use WP_UnitTestCase;

/**
 * Ukrainian translations tests. The site stays in English: only the locale of the request changes.
 */
final class TranslationsTest extends WP_UnitTestCase {

	/**
	 * Registry of the test run, with the paths found by earlier tests.
	 *
	 * @var WP_Textdomain_Registry
	 */
	private WP_Textdomain_Registry $registry;

	/**
	 * Loads the plugin's translations for Ukrainian, as in a new request.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->registry = $GLOBALS['wp_textdomain_registry'];
		$registry       = new WP_Textdomain_Registry();
		$registry->init();
		$GLOBALS['wp_textdomain_registry'] = $registry; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- A fresh core registry, restored in tear_down().

		add_filter( 'determine_locale', static fn (): string => 'uk' );
		unload_textdomain( TextDomain::DOMAIN, true );
		// An earlier unload without reloading turns off loading on demand for the domain.
		unset( $GLOBALS['l10n_unloaded'][ TextDomain::DOMAIN ] );
		( new TextDomain( dirname( plugin_basename( MBRE_PLUGIN_FILE ) ) . '/languages' ) )->load();
	}

	/**
	 * Restores the plugin's translations for the site language.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		wp_deregister_script( 'mbre-test-script' );
		unload_textdomain( TextDomain::DOMAIN, true );
		$GLOBALS['wp_textdomain_registry'] = $this->registry; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Restores the core registry.
		parent::tear_down();
		( new TextDomain( dirname( plugin_basename( MBRE_PLUGIN_FILE ) ) . '/languages' ) )->load();
	}

	/**
	 * PHP strings use the translation file, plural forms and contexts included.
	 *
	 * @return void
	 */
	public function test_php_strings(): void {
		// phpcs:disable WordPress.WP.I18n.NonSingularStringLiteralDomain, WordPress.WP.I18n.MissingTranslatorsComment -- The plugin's own domain constant; the strings are looked up, not shown.
		$this->assertSame( 'Знайдено об\'єктів: %s', __( 'Properties found: %s', TextDomain::DOMAIN ) );
		$this->assertSame( 'від', _x( 'from', 'floor range', TextDomain::DOMAIN ) );
		$this->assertSame(
			array( '%d кімната', '%d кімнати', '%d кімнат', '%d кімната' ),
			array_map( static fn ( int $count ): string => _n( '%d room', '%d rooms', $count, TextDomain::DOMAIN ), array( 1, 3, 5, 21 ) )
		);
		// phpcs:enable
	}

	/**
	 * A block editor script finds its file the way core registers it from block.json: without a path.
	 *
	 * @return void
	 */
	public function test_block_editor_script(): void {
		$this->assertSame( 'Показувати фільтри', $this->translate_script( 'build/property-grid/index.js', '', 'Show filters' ) );
	}

	/**
	 * The property panel finds its file with the path it is given.
	 *
	 * @return void
	 */
	public function test_property_panel_script(): void {
		$this->assertSame( 'Параметри об\'єкта', $this->translate_script( 'build/editor/property-panel.js', dirname( MBRE_PLUGIN_FILE ) . '/languages', 'Property details' ) );
	}

	/**
	 * Each script translation file is named after the built script it belongs to.
	 *
	 * @return void
	 */
	public function test_script_files_match_their_scripts(): void {
		$files = glob( dirname( MBRE_PLUGIN_FILE ) . '/languages/*.json' );

		$this->assertNotEmpty( $files );

		foreach ( (array) $files as $file ) {
			$data = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.

			$this->assertSame( 'mb-real-estate-uk-' . md5( $data['source'] ) . '.json', basename( $file ) );
			$this->assertStringStartsWith( 'build/', $data['source'] );
		}
	}

	/**
	 * Returns a string translated for a built script, as the editor would get it.
	 *
	 * @param string $source Script path in the plugin.
	 * @param string $path   Languages directory, empty for the default one.
	 * @param string $text   String to translate.
	 * @return string
	 */
	private function translate_script( string $source, string $path, string $text ): string {
		wp_register_script( 'mbre-test-script', plugins_url( $source, MBRE_PLUGIN_FILE ), array( 'wp-i18n' ), '1', true );
		wp_set_script_translations( 'mbre-test-script', TextDomain::DOMAIN, $path );

		$json = load_script_textdomain( 'mbre-test-script', TextDomain::DOMAIN, $path );
		$data = json_decode( (string) $json, true );

		return $data['locale_data']['messages'][ $text ][0] ?? '';
	}
}
