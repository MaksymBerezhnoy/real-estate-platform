<?php
/**
 * The project's theme in tests.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Theme;

use Closure;
use WP_Block_Patterns_Registry;
use WP_Hook;
use WP_Locale_Switcher;
use WP_Textdomain_Registry;
use WP_Translation_Controller;

/**
 * Turns the theme on and off: the test library runs with a default theme.
 */
final class ProjectTheme {

	public const SLUG = 'mb-real-estate-theme';

	/**
	 * Hooks of functions.php, which PHP can load only once. WordPress removes them after each test.
	 *
	 * @var array<string, WP_Hook>|null
	 */
	private static ?array $hooks = null;

	/**
	 * Core registry of the test run, its locale and its locale switcher while the theme is translated.
	 *
	 * @var array{WP_Textdomain_Registry, string, WP_Locale_Switcher}|null
	 */
	private static ?array $translations = null;

	/**
	 * Filter that gives the site the locale of the theme.
	 *
	 * @var Closure|null
	 */
	private static ?Closure $locale = null;

	/**
	 * Activates the theme with its functions and patterns.
	 *
	 * @param string $locale Locale of the texts.
	 * @return void
	 */
	public static function activate( string $locale = 'en_US' ): void {
		self::$translations ??= array( $GLOBALS['wp_textdomain_registry'], WP_Translation_Controller::get_instance()->get_locale(), $GLOBALS['wp_locale_switcher'] );
		// A copy: WordPress keeps the folder of the translations there once it reads the templates of the theme.
		$GLOBALS['wp_textdomain_registry'] = clone $GLOBALS['wp_textdomain_registry']; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Restored in deactivate().

		switch_theme( self::SLUG );
		add_theme_support( 'block-templates' );
		self::load_functions();

		if ( 'en_US' !== $locale ) {
			self::translate( $locale );
		}

		_register_theme_block_patterns();
	}

	/**
	 * Removes what the end of a test does not restore.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		$registry = WP_Block_Patterns_Registry::get_instance();

		foreach ( array_column( $registry->get_all_registered(), 'name' ) as $name ) {
			if ( str_starts_with( $name, self::SLUG . '/' ) ) {
				$registry->unregister( $name );
			}
		}

		remove_theme_support( 'block-templates' );

		if ( null !== self::$locale ) {
			remove_filter( 'locale', self::$locale );
			self::$locale = null;
		}

		if ( null !== self::$translations ) {
			unload_textdomain( self::SLUG, true );
			// A reloadable unload keeps the file in the controller, and loading it set the locale.
			WP_Translation_Controller::get_instance()->unload_textdomain( self::SLUG );
			WP_Translation_Controller::get_instance()->set_locale( self::$translations[1] );
			$GLOBALS['wp_textdomain_registry'] = self::$translations[0]; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Restores the core registry.
			$GLOBALS['wp_locale_switcher']     = self::$translations[2]; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Restores the core switcher.
			self::$translations                = null;
		}
	}

	/**
	 * Renders a template part.
	 *
	 * @param string $name File name without the extension.
	 * @return string
	 */
	public static function render_part( string $name ): string {
		return do_blocks( (string) file_get_contents( get_theme_file_path( "parts/$name.html" ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
	}

	/**
	 * Loads functions.php and adds its hooks, also when an earlier test has loaded the file.
	 *
	 * @return void
	 */
	private static function load_functions(): void {
		if ( null === self::$hooks ) {
			$hooks                = $GLOBALS['wp_filter'];
			$GLOBALS['wp_filter'] = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Only the theme's hooks get here.
			require get_theme_file_path( 'functions.php' );
			self::$hooks          = $GLOBALS['wp_filter'];
			$GLOBALS['wp_filter'] = $hooks; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the hooks.
		}

		foreach ( self::$hooks as $name => $hook ) {
			foreach ( $hook->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $callback ) {
					add_filter( $name, $callback['function'], $priority, $callback['accepted_args'] );
				}
			}
		}
	}

	/**
	 * Registers the translations the way WordPress does before functions.php, for another locale.
	 *
	 * The locale is the one of the site, as on a page where Polylang has chosen the language, and the locale
	 * switcher starts from it: WordPress switches to the locale of the site and back while it saves a post.
	 *
	 * @param string $locale Locale.
	 * @return void
	 */
	private static function translate( string $locale ): void {
		$registry = new WP_Textdomain_Registry();
		$registry->init();
		$GLOBALS['wp_textdomain_registry'] = $registry; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- A fresh core registry, restored in deactivate().

		self::$locale = static fn (): string => $locale;
		add_filter( 'locale', self::$locale );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- A fresh core switcher, restored in deactivate().
		$GLOBALS['wp_locale_switcher'] = new WP_Locale_Switcher();
		$GLOBALS['wp_locale_switcher']->init();

		unload_textdomain( self::SLUG, true );
		unset( $GLOBALS['l10n_unloaded'][ self::SLUG ] );
		wp_get_theme()->load_textdomain();
	}
}
