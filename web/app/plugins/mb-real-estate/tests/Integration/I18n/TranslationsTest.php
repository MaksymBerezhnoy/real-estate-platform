<?php
/**
 * Tests for the Ukrainian translation files.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\I18n;

use MB\RealEstate\I18n\TextDomain;
use PO;
use WP_Textdomain_Registry;
use WP_Translation_Controller;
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
	 * Locale of the translation controller before the test.
	 *
	 * @var string
	 */
	private string $controller_locale;

	/**
	 * Loads the plugin's translations for Ukrainian, as in a new request.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->registry          = $GLOBALS['wp_textdomain_registry'];
		$this->controller_locale = WP_Translation_Controller::get_instance()->get_locale();

		$registry = new WP_Textdomain_Registry();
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
		// A reloadable unload keeps the Ukrainian file in the controller, and loading it set the locale.
		WP_Translation_Controller::get_instance()->unload_textdomain( TextDomain::DOMAIN );
		WP_Translation_Controller::get_instance()->set_locale( $this->controller_locale );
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
		$this->assertSame( 'Знайдено об’єктів: %s', __( 'Properties found: %s', TextDomain::DOMAIN ) );
		$this->assertSame( 'від', _x( 'from', 'floor range', TextDomain::DOMAIN ) );
		$this->assertSame(
			array( '%d кімн.', '%d кімн.', '%d кімн.', '%d кімн.' ),
			array_map( static fn ( int $count ): string => _n( '%d room', '%d rooms', $count, TextDomain::DOMAIN ), array( 1, 2, 5, 21 ) )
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
		$this->assertSame( 'Характеристики об’єкта', $this->translate_script( 'build/editor/property-panel.js', self::languages_dir(), 'Property details' ) );
	}

	/**
	 * Every string of the .po file has a translation, in each plural form.
	 *
	 * @dataProvider data_languages
	 *
	 * @param string $file Path to the translation without the extension.
	 * @return void
	 */
	public function test_every_string_is_translated( string $file ): void {
		$entries = $this->po_entries( $file );

		$this->assertNotEmpty( $entries );

		foreach ( $entries as $key => $translation ) {
			$this->assertNotContains( '', explode( "\0", $translation ), "Untranslated: {$key}" );
		}
	}

	/**
	 * The PHP translation file holds exactly the strings of the .po file.
	 *
	 * @dataProvider data_languages
	 *
	 * @param string $file Path to the translation without the extension.
	 * @return void
	 */
	public function test_php_file_matches_po( string $file ): void {
		$data     = require "$file.l10n.php";
		$expected = $this->po_entries( $file );
		$messages = $data['messages'];

		ksort( $expected );
		ksort( $messages );

		$this->assertSame( $expected, $messages );
	}

	/**
	 * Translations of the plugin and of the theme. WordPress names the files of a theme after the locale only.
	 *
	 * @return array<string, array{string}>
	 */
	public static function data_languages(): array {
		return array(
			'plugin' => array( self::languages_dir() . '/mb-real-estate-uk' ),
			'theme'  => array( WP_CONTENT_DIR . '/themes/mb-real-estate-theme/languages/uk' ),
		);
	}

	/**
	 * Each script file is named after its built script and copies the .po translations of its strings.
	 *
	 * @return void
	 */
	public function test_script_files_match_po(): void {
		$entries = $this->po_entries( self::languages_dir() . '/mb-real-estate-uk' );
		$sources = array();

		foreach ( (array) glob( self::languages_dir() . '/*.json' ) as $file ) {
			$data      = json_decode( (string) file_get_contents( (string) $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
			$sources[] = $data['source'];

			$this->assertSame( 'mb-real-estate-uk-' . md5( $data['source'] ) . '.json', basename( (string) $file ) );

			$messages = $data['locale_data']['messages'];
			unset( $messages[''] );
			$this->assertNotEmpty( $messages, $data['source'] );

			foreach ( $messages as $key => $forms ) {
				$this->assertSame( $entries[ $key ] ?? null, implode( "\0", $forms ), "{$data['source']}: {$key}" );
			}
		}

		sort( $sources );
		$this->assertSame( array( 'build/admin/index-page.js', 'build/agencies/index.js', 'build/editor/property-panel.js', 'build/mortgage-calculator/index.js', 'build/property-card/index.js', 'build/property-gallery/index.js', 'build/property-grid/index.js', 'build/property-map/index.js', 'build/property-summary/index.js' ), $sources );
	}

	/**
	 * Returns the .po translations keyed as in the generated files: context, EOT, original.
	 *
	 * @param string $file Path to the translation without the extension.
	 * @return array<string, string> Plural forms are joined with NUL.
	 */
	private function po_entries( string $file ): array {
		require_once ABSPATH . 'wp-includes/pomo/po.php';

		$po = new PO();
		$this->assertTrue( $po->import_from_file( "$file.po" ) );

		$entries = array();
		foreach ( $po->entries as $entry ) {
			// Such a translation is a guess of the tool, and WordPress does not get it.
			$this->assertNotContains( 'fuzzy', $entry->flags, (string) $entry->key() );

			$count = $entry->is_plural ? 3 : 1;
			$forms = array_pad( array_slice( $entry->translations, 0, $count ), $count, '' );

			$entries[ (string) $entry->key() ] = implode( "\0", $forms );
		}

		return $entries;
	}

	/**
	 * Returns the plugin's languages directory.
	 *
	 * @return string
	 */
	private static function languages_dir(): string {
		return dirname( MBRE_PLUGIN_FILE ) . '/languages';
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
