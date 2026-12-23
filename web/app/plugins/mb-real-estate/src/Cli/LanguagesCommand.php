<?php
/**
 * WP-CLI languages command.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Cli;

use MB\RealEstate\I18n\CoreTranslations;
use MB\RealEstate\I18n\LanguageSetup;
use RuntimeException;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Sets up and inspects the languages of the site in Polylang.
 */
final class LanguagesCommand {

	/**
	 * Constructor.
	 *
	 * @param LanguageSetup    $setup        Language setup.
	 * @param CoreTranslations $translations Translations of WordPress itself.
	 */
	public function __construct(
		private readonly LanguageSetup $setup,
		private readonly CoreTranslations $translations,
	) {
	}

	/**
	 * Creates Ukrainian and English, and gives content without a language the default one, Ukrainian.
	 *
	 * Then downloads the translation of WordPress for each language: its texts, dates and number
	 * formats. Repeated runs change only what is missing.
	 *
	 * ## EXAMPLES
	 *
	 *     wp plugin activate polylang && wp mbre languages setup
	 *
	 * @return void
	 */
	public function setup(): void {
		$this->require_polylang();
		$started = microtime( true );

		try {
			$result = $this->setup->run();
		} catch ( RuntimeException $exception ) {
			WP_CLI::error( $exception->getMessage() );
		}

		// Before the download, which may fail: the next run finds nothing to change and could not tell this again.
		WP_CLI::log(
			sprintf(
				'Created languages: %s. Ukrainian assigned to %d posts and %d terms in %.1f s.',
				array() === $result['languages'] ? 'none' : implode( ', ', $result['languages'] ),
				$result['posts'],
				$result['terms'],
				microtime( true ) - $started
			)
		);

		// The rows of these posts, if there are any, were written with the language of the site.
		if ( $result['posts'] > 0 && ! str_starts_with( (string) get_option( 'WPLANG' ), LanguageSetup::DEFAULT_LANGUAGE ) ) {
			WP_CLI::warning( 'The site language is not Ukrainian. If the search index already has properties, the catalog stays empty until "wp mbre index rebuild".' );
		}

		try {
			$downloaded = $this->translations->install( $this->setup->locales() );
		} catch ( RuntimeException $exception ) {
			WP_CLI::error( $exception->getMessage() );
		}

		WP_CLI::success( sprintf( 'Downloaded translations of WordPress: %s.', array() === $downloaded ? 'none' : implode( ', ', $downloaded ) ) );
	}

	/**
	 * Shows the languages and the content without one.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: list
	 * options:
	 *   - list
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp mbre languages status --format=json
	 *
	 * @param array<int, string>         $args       Positional arguments.
	 * @param array<string, string|bool> $assoc_args Named arguments.
	 * @return void
	 */
	public function status( array $args, array $assoc_args ): void {
		$this->require_polylang();
		$languages = $this->setup->languages();
		$missing   = $this->setup->without_language();

		if ( 'json' === ( $assoc_args['format'] ?? '' ) ) {
			WP_CLI::log( (string) wp_json_encode( array( 'languages' => $languages ) + array( 'without_language' => $missing ) ) );
			return;
		}

		foreach ( $languages as $language ) {
			WP_CLI::log( sprintf( '%s (%s)%s: %s, %d published properties', $language['code'], $language['locale'], $language['is_default'] ? ', default' : '', $language['url'], $language['properties'] ) );
		}

		WP_CLI::log( sprintf( 'Without a language: %d posts, %d terms', $missing['posts'], $missing['terms'] ) );
	}

	/**
	 * Stops the command when Polylang is not active.
	 *
	 * @return void
	 */
	private function require_polylang(): void {
		if ( ! $this->setup->is_available() ) {
			WP_CLI::error( 'Polylang is not active: run "wp plugin activate polylang".' );
		}
	}
}
