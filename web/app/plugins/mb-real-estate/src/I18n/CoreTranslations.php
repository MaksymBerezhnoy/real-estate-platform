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
	 * @throws RuntimeException When the translations cannot be written, or some of them were not downloaded.
	 */
	public function install( array $locales ): array {
		// WordPress keeps the list of files for an hour, also after somebody has deleted them.
		wp_cache_delete( md5( WP_LANG_DIR . '/' ), 'translation_files' );
		$missing = array_values( array_diff( $locales, array( self::BUILT_IN ), get_available_languages() ) );

		if ( array() === $missing ) {
			return array();
		}

		// WordPress loads these files only in the admin.
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/translation-install.php';

		add_filter( 'file_mod_allowed', array( $this, 'allow_translations' ), 10, 2 );

		try {
			if ( ! $this->is_writable() ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
				throw new RuntimeException( sprintf( 'WordPress cannot write its translations to %s, or file changes are forbidden. Make the directory writable for PHP, or allow the changes, and run the command again.', WP_LANG_DIR ) );
			}

			$failed = array_filter( $missing, static fn ( string $locale ): bool => false === wp_download_language_pack( $locale ) );
		} finally {
			remove_filter( 'file_mod_allowed', array( $this, 'allow_translations' ) );
		}

		if ( array() !== $failed ) {
			$downloaded = array_diff( $missing, $failed );

			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( sprintf( 'WordPress could not download its translations: %1$s. Downloaded: %2$s. If wordpress.org did not answer or the files could not be saved in %3$s, run the command again later. If wordpress.org has no such translation, another run does not help. Until then the pages in these languages show the English texts and number formats of WordPress.', implode( ', ', $failed ), array() === $downloaded ? 'none' : implode( ', ', $downloaded ), WP_LANG_DIR ) );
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
	 * Checks whether the translations can be saved. WP-CLI makes WordPress skip its own check of the directory.
	 *
	 * @return bool
	 */
	private function is_writable(): bool {
		// WordPress creates the directory when it is missing.
		return wp_is_writable( is_dir( WP_LANG_DIR ) ? WP_LANG_DIR : dirname( WP_LANG_DIR ) ) && wp_can_install_language_pack();
	}
}
