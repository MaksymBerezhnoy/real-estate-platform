<?php
/**
 * PHPUnit bootstrap: loads the autoloaders and, unless only the unit suite runs, WordPress.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests;

// The file is inside the web root, and the test library reinstalls the tables of the test database.
if ( PHP_SAPI !== 'cli' ) {
	exit;
}

// Repository root: tests -> mb-real-estate -> plugins -> app -> web -> root.
require_once dirname( __DIR__, 5 ) . '/vendor/autoload.php';
require_once dirname( __DIR__ ) . '/vendor/autoload.php';

/**
 * Checks whether the command line limits the run to one suite.
 *
 * @param string             $suite     Suite name.
 * @param array<int, string> $arguments Command line arguments.
 * @return bool
 */
function is_only_suite( string $suite, array $arguments ): bool {
	foreach ( $arguments as $index => $argument ) {
		if ( '--testsuite=' . $suite === $argument ) {
			return true;
		}

		if ( '--testsuite' === $argument && ( $arguments[ $index + 1 ] ?? '' ) === $suite ) {
			return true;
		}
	}

	return false;
}

if ( is_only_suite( 'unit', $GLOBALS['argv'] ?? array() ) ) {
	// The files of the services end the run without it, as they do when somebody opens them by their address.
	define( 'ABSPATH', dirname( __DIR__, 4 ) . '/wp/' );

	return;
}

/**
 * Loads the plugin before regular plugins, the way an activated plugin is loaded.
 *
 * @return void
 */
function load_plugin(): void {
	require dirname( __DIR__ ) . '/mb-real-estate.php';
}

/**
 * Loads Polylang the way WP-CLI and the admin see it.
 *
 * @return void
 */
function load_polylang(): void {
	define( 'PLL_ADMIN', true );
	require dirname( __DIR__, 2 ) . '/polylang/polylang.php';
}

$mbre_tests_library = getenv( 'WP_PHPUNIT__DIR' );

if ( false === $mbre_tests_library ) {
	echo 'The WordPress test library is missing: run "composer install".' . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output.
	exit( 1 );
}

define( 'WP_TESTS_CONFIG_FILE_PATH', __DIR__ . '/wp-tests-config.php' );

require_once $mbre_tests_library . '/includes/functions.php';

tests_add_filter( 'muplugins_loaded', __NAMESPACE__ . '\\load_plugin' );

// Only for its own suite: the integration suite tests the plugin without Polylang.
if ( is_only_suite( 'polylang', $GLOBALS['argv'] ?? array() ) ) {
	// Skipped tests would look like a success.
	if ( ! is_file( dirname( __DIR__, 2 ) . '/polylang/polylang.php' ) ) {
		echo 'Polylang is missing in the plugins directory: run "composer install".' . PHP_EOL;
		exit( 1 );
	}

	tests_add_filter( 'muplugins_loaded', __NAMESPACE__ . '\\load_polylang' );
}

if ( is_only_suite( 'multisite', $GLOBALS['argv'] ?? array() ) ) {
	define( 'WP_TESTS_MULTISITE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The constant of the test library.
}

require $mbre_tests_library . '/includes/bootstrap.php';
