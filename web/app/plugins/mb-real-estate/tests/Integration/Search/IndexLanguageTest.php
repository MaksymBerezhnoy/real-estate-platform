<?php
/**
 * Tests for the search index language.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Search;

use MB\RealEstate\Search\IndexLanguage;
use WP_UnitTestCase;

/**
 * Search index language tests without Polylang languages.
 */
final class IndexLanguageTest extends WP_UnitTestCase {

	/**
	 * Forgets the languages.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		unset( $GLOBALS['mbre_test_current_language'], $GLOBALS['mbre_test_default_language'] );
		parent::tear_down();
	}

	/**
	 * The language is the one from the settings, also while the locale is switched.
	 *
	 * @return void
	 */
	public function test_site_language(): void {
		$language = new IndexLanguage();
		$post_id  = self::factory()->post->create();

		add_filter( 'locale', static fn (): string => 'de_DE' );
		$this->assertSame( 'de_DE', get_locale() );
		$this->assertSame( array( 'en', 'en' ), array( $language->current(), $language->of_property( $post_id ) ) );

		add_filter( 'pre_option_WPLANG', static fn (): string => 'uk' );
		$this->assertSame( array( 'uk', 'uk' ), array( $language->current(), $language->of_property( $post_id ) ) );
	}

	/**
	 * The language of a page is the current one of Polylang, then its default one.
	 *
	 * @return void
	 */
	public function test_language_of_polylang(): void {
		require_once dirname( __DIR__, 2 ) . '/fixtures/polylang.php';

		$language = new IndexLanguage();

		$GLOBALS['mbre_test_default_language'] = 'uk';
		$this->assertSame( 'uk', $language->current() );

		$GLOBALS['mbre_test_current_language'] = 'en';
		$this->assertSame( 'en', $language->current() );
	}
}
