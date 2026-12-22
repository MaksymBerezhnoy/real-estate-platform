<?php
/**
 * Tests for the header and the footer of the theme.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Theme;

use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use WP_UnitTestCase;

/**
 * Header and footer tests: texts in both languages and addresses built by WordPress.
 */
final class HeaderAndFooterTest extends WP_UnitTestCase {

	/**
	 * Registers the addresses of the catalog.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->set_permalink_structure( '/%postname%/' );
		( new PropertyType() )->register_taxonomy();
		( new Location() )->register_taxonomy();
		( new Property() )->register_post_type();
	}

	/**
	 * Turns the theme off and puts plain permalinks back.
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
	 * The texts follow the language of the request.
	 *
	 * @dataProvider data_texts
	 *
	 * @param string   $locale Locale.
	 * @param string   $menu   Name of the main menu.
	 * @param string[] $header Links of the header.
	 * @param string[] $footer Some texts of the footer.
	 * @return void
	 */
	public function test_texts( string $locale, string $menu, array $header, array $footer ): void {
		ProjectTheme::activate( $locale );

		$html = ProjectTheme::render_part( 'header' );
		preg_match_all( '/navigation-item__label">([^<]+)/', $html, $matches );
		$this->assertSame( $header, $matches[1] );
		// WordPress numbers the menus with the same name, and other tests have the same menu.
		$this->assertStringContainsString( "<nav aria-label=\"$menu", preg_replace( '/<nav [^>]*(?=aria-label)/', '<nav ', $html ) );
		$this->assertStringNotContainsString( 'wp-block-button', $html, 'There is no language switcher without languages.' );

		$html = ProjectTheme::render_part( 'footer' );
		foreach ( $footer as $text ) {
			$this->assertStringContainsString( $text, $html );
		}
	}

	/**
	 * Data for test_texts().
	 *
	 * @return array<string, array{string, string, string[], string[]}>
	 */
	public static function data_texts(): array {
		return array(
			'English'   => array(
				'en_US',
				'Main navigation',
				array( 'Buy', 'Agencies', 'Mortgage' ),
				array( '>Districts</h2>', 'aria-label="Districts"', '>All properties<', '>Podilskyi<', 'The property data is generated.' ),
			),
			'Ukrainian' => array(
				'uk',
				'Головна навігація',
				array( 'Купити', 'Агентства', 'Іпотека' ),
				array( '>Райони</h2>', 'aria-label="Райони"', '>Усі об’єкти<', '>Подільський<', 'Дані об’єктів згенеровані.' ),
			),
		);
	}

	/**
	 * Every link starts with the address of the site, also in a subdirectory.
	 *
	 * @return void
	 */
	public function test_addresses(): void {
		update_option( 'home', 'http://example.org/kyiv-homes' );
		$city = $this->create_term( Location::TAXONOMY, 'kyiv' );

		foreach ( array( 'podilskyi', 'pecherskyi', 'obolonskyi', 'holosiivskyi' ) as $slug ) {
			$this->create_term( Location::TAXONOMY, $slug, $city );
		}

		$this->create_term( PropertyType::TAXONOMY, 'apartment' );
		$this->create_term( PropertyType::TAXONOMY, 'house' );
		ProjectTheme::activate();

		$this->assertSame( array( '', '/properties/', '/#agencies', '/#mortgage' ), $this->paths( 'header' ) );
		$this->assertSame(
			array(
				'/property-type/apartment/',
				'/property-type/house/',
				'/properties/',
				'/location/kyiv/podilskyi/',
				'/location/kyiv/pecherskyi/',
				'/location/kyiv/obolonskyi/',
				'/location/kyiv/holosiivskyi/',
				'https://github.com/MaksymBerezhnoy/real-estate-platform',
				'/#agencies',
			),
			$this->paths( 'footer' )
		);
	}

	/**
	 * A link to a missing term leads to the catalog, and without the plugin to the home page.
	 *
	 * @return void
	 */
	public function test_missing_content(): void {
		ProjectTheme::activate();

		$this->assertSame( home_url( '/properties/' ), mbre_term_url( Location::TAXONOMY, 'podilskyi' ) );
		$this->assertSame( home_url( '/properties/' ), mbre_term_url( 'missing_taxonomy', 'podilskyi' ) );

		add_filter( 'post_type_archive_link', '__return_false' );
		$this->assertSame( home_url( '/' ), mbre_catalog_url() );
		$this->assertSame( home_url( '/' ), mbre_term_url( Location::TAXONOMY, 'podilskyi' ) );
	}

	/**
	 * Returns the links of a template part without the address of the site.
	 *
	 * @param string $part Template part.
	 * @return string[]
	 */
	private function paths( string $part ): array {
		preg_match_all( '/ href="([^"]+)"/', ProjectTheme::render_part( $part ), $matches );

		return array_map( static fn ( string $url ): string => str_replace( 'http://example.org/kyiv-homes', '', $url ), $matches[1] );
	}

	/**
	 * Creates a term.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $slug     Slug.
	 * @param int    $city     Parent term ID.
	 * @return int
	 */
	private function create_term( string $taxonomy, string $slug, int $city = 0 ): int {
		return self::factory()->term->create(
			array(
				'taxonomy' => $taxonomy,
				'slug'     => $slug,
				'parent'   => $city,
			)
		);
	}
}
