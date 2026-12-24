<?php
/**
 * Tests of the site icon in a network of sites.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Multisite;

use MB\RealEstate\Tests\Integration\Theme\ProjectTheme;
use WP_UnitTestCase;

/**
 * Two sites, one of them with an icon of its own.
 */
final class SiteIconTest extends WP_UnitTestCase {

	/**
	 * Turns on the theme.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'The suite needs a process of its own: use "composer test:multisite".' );
		}

		ProjectTheme::activate();
	}

	/**
	 * Puts the theme settings back.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		ProjectTheme::deactivate();
		parent::tear_down();
		wp_clean_theme_json_cache();
	}

	/**
	 * The icon of the theme does not replace the one of another site, and is there for a site without its own.
	 *
	 * @return void
	 */
	public function test_icon_of_another_site(): void {
		$theme_icon = get_theme_file_uri( 'assets/images/site-icon.png' );
		$site_id    = self::factory()->blog->create();

		switch_to_blog( $site_id );
		$icon_id = self::factory()->attachment->create(
			array(
				'file'           => 'own-icon.png',
				'post_mime_type' => 'image/png',
			)
		);
		update_option( 'site_icon', $icon_id );
		$icon = wp_get_attachment_url( $icon_id );
		restore_current_blog();

		$this->assertSame( $icon, get_site_icon_url( 512, '', $site_id ) );
		$this->assertSame( $theme_icon, get_site_icon_url() );
		$this->assertSame( $theme_icon, get_site_icon_url( 512, '', self::factory()->blog->create() ) );
	}
}
