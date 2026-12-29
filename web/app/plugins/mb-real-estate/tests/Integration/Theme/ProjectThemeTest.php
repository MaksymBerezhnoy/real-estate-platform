<?php
/**
 * Tests for the theme in another locale in tests.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Theme;

use WP_UnitTestCase;

/**
 * Tests that the translated theme behaves like a page of the site in that language.
 */
final class ProjectThemeTest extends WP_UnitTestCase {

	/**
	 * Puts the default theme and its locale back.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		ProjectTheme::deactivate();

		parent::tear_down();

		// The theme is switched back with the database, so WordPress does not clear its theme.json cache.
		wp_clean_theme_json_cache();
	}

	/**
	 * The site and the request have the same locale, as on a page where Polylang has chosen the language.
	 *
	 * @return void
	 */
	public function test_locale(): void {
		ProjectTheme::activate( 'uk' );

		$this->assertSame( 'uk', get_locale() );
		$this->assertSame( 'uk', determine_locale() );
		$this->assertSame( 'Про об’єкт', __( 'About the property', 'mb-real-estate-theme' ) );

		ProjectTheme::deactivate();

		$this->assertSame( 'en_US', get_locale() );
		$this->assertSame( 'en_US', determine_locale() );
		$this->assertSame( 'About the property', __( 'About the property', 'mb-real-estate-theme' ) );
	}

	/**
	 * Saving a post keeps the translation: WordPress 7.2 switches to the locale of the site and back there.
	 *
	 * @return void
	 */
	public function test_translation_after_saving_a_post(): void {
		ProjectTheme::activate( 'uk' );
		$this->set_permalink_structure( '/%postname%/' );

		self::factory()->post->create();

		$this->assertSame( 'Про об’єкт', __( 'About the property', 'mb-real-estate-theme' ) );
	}

	/**
	 * A switch to another locale and back returns to the locale of the theme, not to the one of the test run.
	 *
	 * @return void
	 */
	public function test_translation_after_switching_the_locale(): void {
		ProjectTheme::activate( 'uk' );

		$this->assertTrue( switch_to_locale( 'en_US' ) );
		$this->assertSame( 'About the property', __( 'About the property', 'mb-real-estate-theme' ) );
		$this->assertSame( 'uk', restore_previous_locale() );

		$this->assertSame( 'Про об’єкт', __( 'About the property', 'mb-real-estate-theme' ) );
	}
}
