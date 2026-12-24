<?php
/**
 * Tests for the icon of the site and the color of the browser.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Theme;

use WP_HTML_Tag_Processor;
use WP_UnitTestCase;

/**
 * Tests of what the theme adds to the head of every page.
 */
final class SiteIconTest extends WP_UnitTestCase {

	/**
	 * Turns on the theme.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		ProjectTheme::activate();
		$this->go_to( home_url( '/' ) );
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
	 * A new site has the sign of the theme for the tab and for the home screen of a phone.
	 *
	 * @return void
	 */
	public function test_icon_of_the_theme(): void {
		$url  = get_theme_file_uri( 'assets/images/site-icon.png' );
		$size = getimagesize( get_theme_file_path( 'assets/images/site-icon.png' ) );

		$this->assertSame( array( $url, $url, $url ), $this->icons() );
		$this->assertIsArray( $size );
		$this->assertSame( array( 512, 512, 'image/png' ), array( $size[0], $size[1], $size['mime'] ) );
	}

	/**
	 * The icon that an administrator has chosen wins.
	 *
	 * @return void
	 */
	public function test_icon_of_the_site(): void {
		$icon_id = self::factory()->attachment->create(
			array(
				'file'           => 'own-icon.png',
				'post_mime_type' => 'image/png',
			)
		);
		wp_update_attachment_metadata(
			$icon_id,
			array(
				'file'   => 'own-icon.png',
				'width'  => 512,
				'height' => 512,
			)
		);
		update_option( 'site_icon', $icon_id );
		$url = wp_get_attachment_url( $icon_id );

		$this->assertSame( array( $url, $url, $url ), $this->icons() );
	}

	/**
	 * The browser takes the brand color of the palette.
	 *
	 * @return void
	 */
	public function test_theme_color(): void {
		$theme   = wp_json_file_decode( get_theme_file_path( 'theme.json' ), array( 'associative' => true ) );
		$palette = array_column( $theme['settings']['color']['palette'], 'color', 'slug' );
		$tags    = new WP_HTML_Tag_Processor( get_echo( 'wp_head' ) );
		$colors  = array();

		while ( $tags->next_tag( array( 'tag_name' => 'meta' ) ) ) {
			if ( 'theme-color' === $tags->get_attribute( 'name' ) ) {
				$colors[] = $tags->get_attribute( 'content' );
			}
		}

		$this->assertSame( array( $palette['primary'] ), $colors );
	}

	/**
	 * Returns the addresses of the icons in the head.
	 *
	 * @return array<string|true|null>
	 */
	private function icons(): array {
		$tags  = new WP_HTML_Tag_Processor( get_echo( 'wp_head' ) );
		$icons = array();

		while ( $tags->next_tag( array( 'tag_name' => 'link' ) ) ) {
			if ( in_array( $tags->get_attribute( 'rel' ), array( 'icon', 'apple-touch-icon' ), true ) ) {
				$icons[] = $tags->get_attribute( 'href' );
			}
		}

		return $icons;
	}
}
