<?php
/**
 * Translations of WordPress itself.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\I18n;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Downloads the translations of WordPress for the languages of the site: its texts, dates and number formats.
 */
final class CoreTranslations {

	/**
	 * English is built into WordPress.
	 */
	private const BUILT_IN = 'en_US';

	/**
	 * Downloads the translations that are not on the disk yet.
	 *
	 * @param array<int, string> $locales Locales of the site.
	 * @return list<string> Downloaded locales.
	 *
	 * @throws RuntimeException When a translation cannot be written or downloaded.
	 */
	public function install( array $locales ): array {
		$missing = array_values( array_diff( $locales, array( self::BUILT_IN ), get_available_languages() ) );

		if ( array() === $missing ) {
			return array();
		}

		// WordPress loads these files only in the admin.
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/translation-install.php';

		add_filter( 'file_mod_allowed', array( $this, 'allow_translations' ), 10, 2 );

		try {
			foreach ( $missing as $locale ) {
				$this->download( $locale );
			}
		} finally {
			remove_filter( 'file_mod_allowed', array( $this, 'allow_translations' ) );
		}

		return $missing;
	}

	/**
	 * Lets WordPress download a translation where Bedrock forbids file changes (DISALLOW_FILE_MODS).
	 *
	 * @param bool   $is_allowed Whether the change is allowed.
	 * @param string $context    What asks.
	 * @return bool
	 */
	public function allow_translations( bool $is_allowed, string $context ): bool {
		return $is_allowed || in_array( $context, array( 'can_install_language_pack', 'download_language_pack' ), true );
	}

	/**
	 * Downloads one translation.
	 *
	 * @param string $locale Locale.
	 * @return void
	 *
	 * @throws RuntimeException When the directory cannot be written or the download fails.
	 */
	private function download( string $locale ): void {
		if ( ! wp_can_install_language_pack() ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( sprintf( 'WordPress cannot write its translation "%1$s" to %2$s. Make the directory writable for PHP and run the command again.', $locale, WP_LANG_DIR ) );
		}

		if ( false === wp_download_language_pack( $locale ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( sprintf( 'WordPress could not download its translation "%1$s" to %2$s: wordpress.org did not answer or has no such translation. Until it is there, the pages in this language show the English texts and number formats of WordPress. Run the command again when the network is back.', $locale, WP_LANG_DIR ) );
		}
	}
}
