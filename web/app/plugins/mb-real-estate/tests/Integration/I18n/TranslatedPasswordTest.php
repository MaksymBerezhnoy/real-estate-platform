<?php
/**
 * Tests for the password of the translations on a site without Polylang.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\I18n;

use MB\RealEstate\I18n\TranslatedPassword;
use MB\RealEstate\I18n\TranslationAccess;
use WP_UnitTestCase;

/**
 * Translated password tests. The polylang suite tests the rest with the real plugin.
 */
final class TranslatedPasswordTest extends WP_UnitTestCase {

	/**
	 * Without Polylang nothing is registered.
	 *
	 * @return void
	 */
	public function test_nothing_without_polylang(): void {
		$password = new TranslatedPassword();
		$password->register();

		$this->assertFalse( has_filter( 'wp_insert_post_data', array( $password, 'protect_new' ) ) );
		$this->assertFalse( has_action( 'pre_post_update', array( $password, 'remember' ) ) );
		$this->assertFalse( has_action( 'pll_save_post', array( $password, 'share' ) ) );

		$access = new TranslationAccess();
		$access->register();

		$this->assertFalse( has_action( 'load-post-new.php', array( $access, 'check_new' ) ) );
		$this->assertFalse( has_action( 'load-post.php', array( $access, 'check_links' ) ) );
	}
}
