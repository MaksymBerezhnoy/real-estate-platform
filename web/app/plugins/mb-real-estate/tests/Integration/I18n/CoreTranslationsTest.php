<?php
/**
 * Tests for the translations of WordPress itself.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\I18n;

use MB\RealEstate\I18n\CoreTranslations;
use RuntimeException;
use WP_Error;
use WP_UnitTestCase;

/**
 * Core translations tests. They never reach the network: api.wordpress.org answers with an error.
 */
final class CoreTranslationsTest extends WP_UnitTestCase {

	/**
	 * Number of requests for the list of translations.
	 *
	 * @var int
	 */
	private int $requests = 0;

	/**
	 * Replaces the answer of api.wordpress.org with an error, as without a network.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		add_filter(
			'translations_api',
			function (): WP_Error {
				++$this->requests;

				return new WP_Error( 'mbre_test', 'No network.' );
			}
		);
	}

	/**
	 * English is built into WordPress.
	 *
	 * @return void
	 */
	public function test_english_needs_no_translation(): void {
		$this->assertSame( array(), ( new CoreTranslations() )->install( array( 'en_US' ) ) );
		$this->assertSame( 0, $this->requests );
	}

	/**
	 * A translation that is on the disk is not downloaded again.
	 *
	 * @return void
	 */
	public function test_installed_translation_is_kept(): void {
		add_filter( 'get_available_languages', static fn ( array $locales ): array => array( ...$locales, 'uk' ) );

		$this->assertSame( array(), ( new CoreTranslations() )->install( array( 'uk', 'en_US' ) ) );
		$this->assertSame( 0, $this->requests );
	}

	/**
	 * Without a network the caller gets an error that names the language.
	 *
	 * @return void
	 */
	public function test_failed_download_is_an_error(): void {
		try {
			( new CoreTranslations() )->install( array( 'uk', 'en_US' ) );
			$this->fail( 'The download has to fail.' );
		} catch ( RuntimeException $exception ) {
			$this->assertStringContainsString( 'WordPress could not download its translations: uk.', $exception->getMessage() );
			$this->assertStringContainsString( WP_LANG_DIR, $exception->getMessage() );
		}

		$this->assertSame( 1, $this->requests );
	}

	/**
	 * A language without a translation does not stop the others, and the error names each that is missing.
	 *
	 * @return void
	 */
	public function test_every_language_is_tried(): void {
		try {
			( new CoreTranslations() )->install( array( 'uk', 'en_US', 'pl_PL' ) );
			$this->fail( 'The download has to fail.' );
		} catch ( RuntimeException $exception ) {
			$this->assertStringContainsString( 'WordPress could not download its translations: uk, pl_PL. Downloaded: none.', $exception->getMessage() );
			$this->assertStringContainsString( 'did not answer', $exception->getMessage() );
			$this->assertStringContainsString( 'has no such translation', $exception->getMessage() );
		}

		$this->assertSame( 2, $this->requests );
	}

	/**
	 * The error also names what was downloaded: the next run would not tell it.
	 *
	 * @return void
	 */
	public function test_partial_download_is_reported(): void {
		// Polish gets on the disk after the failed request for Ukrainian.
		add_filter( 'get_available_languages', fn ( array $locales ): array => $this->requests > 0 ? array( ...$locales, 'pl_PL' ) : $locales );

		try {
			( new CoreTranslations() )->install( array( 'uk', 'pl_PL' ) );
			$this->fail( 'The download has to fail.' );
		} catch ( RuntimeException $exception ) {
			$this->assertStringContainsString( 'WordPress could not download its translations: uk. Downloaded: pl_PL.', $exception->getMessage() );
		}
	}

	/**
	 * WordPress keeps the list of files in the object cache for an hour, also after somebody has deleted them.
	 *
	 * @return void
	 */
	public function test_deleted_translation_is_downloaded_again(): void {
		wp_cache_set( md5( WP_LANG_DIR . '/' ), array( WP_LANG_DIR . '/uk.mo' ), 'translation_files' );
		$this->assertContains( 'uk', get_available_languages() );

		try {
			( new CoreTranslations() )->install( array( 'uk' ) );
			$this->fail( 'The download has to fail.' );
		} catch ( RuntimeException $exception ) {
			$this->assertStringContainsString( 'could not download', $exception->getMessage() );
		}

		$this->assertSame( 1, $this->requests );
	}

	/**
	 * Bedrock forbids file changes in production: the translation is downloaded anyway, and nothing else is allowed.
	 *
	 * @return void
	 */
	public function test_forbidden_file_changes_do_not_stop_the_download(): void {
		// What DISALLOW_FILE_MODS does.
		add_filter( 'file_mod_allowed', '__return_false', 1 );

		$is_plugin_allowed = null;
		add_filter(
			'translations_api',
			static function ( $answer ) use ( &$is_plugin_allowed ) {
				$is_plugin_allowed = wp_is_file_mod_allowed( 'install_plugins' );

				return $answer;
			}
		);

		try {
			( new CoreTranslations() )->install( array( 'uk' ) );
			$this->fail( 'The download has to fail.' );
		} catch ( RuntimeException $exception ) {
			$this->assertStringContainsString( 'could not download', $exception->getMessage() );
		}

		// The request was made, so the ban did not stop the download.
		$this->assertSame( 1, $this->requests );
		$this->assertFalse( $is_plugin_allowed, 'Only translations are allowed, also during the download.' );
		$this->assertFalse( wp_is_file_mod_allowed( 'download_language_pack' ) );
		$this->assertFalse( wp_is_file_mod_allowed( 'can_install_language_pack' ) );
	}

	/**
	 * A directory that PHP cannot write to is another error, and nothing is requested.
	 *
	 * @return void
	 */
	public function test_directory_without_write_access_is_an_error(): void {
		$permissions = fileperms( WP_LANG_DIR ) & 0777;
		// WP-CLI asks for direct access, whoever owns the files.
		add_filter( 'filesystem_method', static fn (): string => 'direct' );
		chmod( WP_LANG_DIR, 0555 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- A directory of the test library.

		try {
			if ( wp_is_writable( WP_LANG_DIR ) ) {
				$this->markTestSkipped( 'This user may write to any directory.' );
			}

			( new CoreTranslations() )->install( array( 'uk' ) );
			$this->fail( 'The download has to fail.' );
		} catch ( RuntimeException $exception ) {
			$this->assertStringContainsString( 'WordPress cannot write its translations to ' . WP_LANG_DIR, $exception->getMessage() );
		} finally {
			chmod( WP_LANG_DIR, $permissions ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- A directory of the test library.
		}

		$this->assertSame( 0, $this->requests );
	}

	/**
	 * Files that WordPress can change only over FTP give the same error.
	 *
	 * @return void
	 */
	public function test_access_over_ftp_is_an_error(): void {
		// WordPress then needs FTP credentials, and there are none.
		add_filter( 'filesystem_method', static fn (): string => 'ftpext' );

		try {
			( new CoreTranslations() )->install( array( 'uk' ) );
			$this->fail( 'The download has to fail.' );
		} catch ( RuntimeException $exception ) {
			$this->assertStringContainsString( 'WordPress cannot write its translations to ' . WP_LANG_DIR, $exception->getMessage() );
		}

		$this->assertSame( 0, $this->requests );
	}
}
