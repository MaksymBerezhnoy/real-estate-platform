<?php
/**
 * Tests for the mark of the catalog in the menu.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Grid;

use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use MB\RealEstate\Tests\Integration\Theme\ProjectTheme;
use WP_HTML_Tag_Processor;
use WP_UnitTestCase;

/**
 * Catalog menu link tests. Core renders the navigation, so they also check that it still marks the link.
 */
final class CatalogMenuLinkTest extends WP_UnitTestCase {

	private const CATALOG = 'http://example.org/properties/';

	/**
	 * Turns on the archive address.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->use_permalinks( '/%postname%/' );
		ProjectTheme::activate();
	}

	/**
	 * Puts plain permalinks back.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		ProjectTheme::deactivate();
		$this->set_permalink_structure( '' );
		parent::tear_down();

		// The theme is switched back with the database, so WordPress does not clear its theme.json cache.
		wp_clean_theme_json_cache();
	}

	/**
	 * The header of the theme marks only the catalog, with or without filters.
	 *
	 * @return void
	 */
	public function test_header_on_the_catalog(): void {
		foreach ( array( '/properties/', '/properties/?mbre_rooms=2&mbre_floor_min=3', '/properties/?mbre_page=2' ) as $url ) {
			$this->go_to( home_url( $url ) );

			$html = ProjectTheme::render_part( 'header' );
			$this->assertSame( array( self::CATALOG ), $this->current_links( $html ), $url );
			$this->assertSame( 1, substr_count( $html, 'current-menu-item' ), $url );
		}
	}

	/**
	 * The footer marks only the link to the whole catalog, not the ones to a type or a district.
	 *
	 * @return void
	 */
	public function test_footer_on_the_catalog(): void {
		foreach ( array( 'apartment', 'house' ) as $slug ) {
			self::factory()->term->create(
				array(
					'taxonomy' => PropertyType::TAXONOMY,
					'slug'     => $slug,
				)
			);
		}
		$city = self::factory()->term->create( array( 'taxonomy' => Location::TAXONOMY ) );
		foreach ( array( 'podilskyi', 'pecherskyi', 'obolonskyi', 'holosiivskyi' ) as $slug ) {
			self::factory()->term->create(
				array(
					'taxonomy' => Location::TAXONOMY,
					'slug'     => $slug,
					'parent'   => $city,
				)
			);
		}

		$this->go_to( home_url( '/properties/' ) );

		$this->assertSame( array( self::CATALOG ), $this->current_links( ProjectTheme::render_part( 'footer' ) ) );
	}

	/**
	 * Other pages mark nothing.
	 *
	 * @return void
	 */
	public function test_header_on_other_pages(): void {
		$post_id = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		$term_id = self::factory()->term->create( array( 'taxonomy' => Agency::TAXONOMY ) );
		wp_set_object_terms( $post_id, $term_id, Agency::TAXONOMY );
		self::factory()->post->create( array( 'post_date' => '2026-01-15 12:00:00' ) );

		foreach ( array( home_url( '/' ), get_permalink( $post_id ), get_term_link( $term_id ), home_url( '/2026/' ) ) as $url ) {
			$this->go_to( $url );
			$this->assertFalse( is_404(), $url );

			$html = ProjectTheme::render_part( 'header' );
			$this->assertSame( array(), $this->current_links( $html ), $url );
			$this->assertStringContainsString( 'href="' . self::CATALOG . '"', $html, $url );
		}
	}

	/**
	 * A link is marked when it leads to the catalog, however its address is written.
	 *
	 * @dataProvider data_addresses
	 *
	 * @param string $permalinks Permalink structure.
	 * @param string $page       Address of the catalog from the site root.
	 * @param string $link       Address of the link.
	 * @param bool   $is_current Whether the link is the current page.
	 * @return void
	 */
	public function test_addresses( string $permalinks, string $page, string $link, bool $is_current ): void {
		$this->use_permalinks( $permalinks );
		$this->go_to( home_url( $page ) );

		$html = do_blocks( '<!-- wp:navigation -->' . $this->link( $link ) . '<!-- /wp:navigation -->' );

		$this->assertTrue( is_post_type_archive( Property::POST_TYPE ) );
		$this->assertSame( $is_current ? array( home_url( $page ) ) : array(), $this->current_links( $html ) );

		if ( ! $is_current ) {
			$this->assertStringContainsString( 'href="' . $link . '"', $html );
		}
	}

	/**
	 * Addresses of links.
	 *
	 * @return array<string, array{string, string, string, bool}>
	 */
	public static function data_addresses(): array {
		$pretty = '/%postname%/';
		$plain  = '/?post_type=' . Property::POST_TYPE;

		return array(
			'relative'            => array( $pretty, '/properties/', '/properties/', true ),
			'absolute'            => array( $pretty, '/properties/', self::CATALOG, true ),
			'no trailing slash'   => array( $pretty, '/properties/', '/properties', true ),
			'plain, relative'     => array( '', $plain, $plain, true ),
			'plain, absolute'     => array( '', $plain, "http://example.org$plain", true ),
			'plain, home'         => array( '', $plain, '/', false ),
			'other site'          => array( $pretty, '/properties/', 'https://example.com/properties/', false ),
			'other site, no http' => array( $pretty, '/properties/', '//example.com/properties/', false ),
			'search in catalog'   => array( $pretty, '/properties/', '/properties/?mbre_rooms=2', false ),
			'feed'                => array( $pretty, '/properties/', '/properties/feed/', false ),
			'section of home'     => array( $pretty, '/properties/', '/#agencies', false ),
			'placeholder'         => array( $pretty, '/properties/', '#', false ),
		);
	}

	/**
	 * A menu saved by the site editor is marked too, inside a submenu as well.
	 *
	 * @return void
	 */
	public function test_saved_menu(): void {
		$menu_id = self::factory()->post->create(
			array(
				'post_type'    => 'wp_navigation',
				'post_content' => $this->link( '/properties/' ) . '<!-- wp:navigation-submenu {"label":"More","url":"#"} -->' . $this->link( '/properties/' ) . $this->link( '/#mortgage' ) . '<!-- /wp:navigation-submenu -->',
			)
		);
		$this->go_to( home_url( '/properties/' ) );

		$this->assertSame( array( self::CATALOG, self::CATALOG ), $this->current_links( do_blocks( "<!-- wp:navigation {\"ref\":$menu_id} /-->" ) ) );
	}

	/**
	 * Sets the permalinks and registers the archive address for them.
	 *
	 * @param string $structure Permalink structure, empty for plain permalinks.
	 * @return void
	 */
	private function use_permalinks( string $structure ): void {
		$this->set_permalink_structure( $structure );
		( new Property() )->register_post_type();
		( new Agency() )->register_taxonomy();
		( new PropertyType() )->register_taxonomy();
		( new Location() )->register_taxonomy();
		flush_rewrite_rules( false );
	}

	/**
	 * Returns the markup of a link block.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private function link( string $url ): string {
		return '<!-- wp:navigation-link ' . wp_json_encode(
			array(
				'label' => 'Link',
				'url'   => $url,
				'kind'  => 'custom',
			)
		) . ' /-->';
	}

	/**
	 * Returns the addresses of the menu links marked as the current page.
	 *
	 * @param string $html Markup.
	 * @return list<string>
	 */
	private function current_links( string $html ): array {
		$tags  = new WP_HTML_Tag_Processor( $html );
		$links = array();

		while ( $tags->next_tag( array( 'class_name' => 'wp-block-navigation-item__content' ) ) ) {
			if ( 'page' === $tags->get_attribute( 'aria-current' ) ) {
				$links[] = (string) $tags->get_attribute( 'href' );
			}
		}

		return $links;
	}
}
