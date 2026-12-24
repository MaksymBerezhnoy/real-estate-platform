<?php
/**
 * Tests for the home page template of the theme.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Theme;

use MB\RealEstate\Generator\JsonFile;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use MB\RealEstate\Tests\Integration\Blocks\SourceBlocks;
use WP_HTML_Tag_Processor;
use WP_Term;
use WP_UnitTestCase;

/**
 * Home page tests. The page is rendered from the theme's template, its patterns and the source blocks.
 */
final class HomePageTest extends WP_UnitTestCase {

	use SourceBlocks;

	/**
	 * Turns on the theme with its patterns, the source blocks and the archive address.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->register_source_blocks();

		ProjectTheme::activate();

		$this->set_permalink_structure( '/%postname%/' );
		( new PropertyType() )->register_taxonomy();
		( new Location() )->register_taxonomy();
		( new Agency() )->register_taxonomy();
		( new Property() )->register_post_type();
		flush_rewrite_rules( false );
	}

	/**
	 * Puts the built blocks, plain permalinks and the theme settings back.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->restore_built_blocks();
		ProjectTheme::deactivate();
		$this->set_permalink_structure( '' );

		parent::tear_down();

		// The theme is switched back with the database, so WordPress does not clear its theme.json cache.
		wp_clean_theme_json_cache();
	}

	/**
	 * The page has its sections under one h1, whatever the reading settings are.
	 *
	 * @dataProvider data_sections
	 *
	 * @param string   $locale Locale of the theme.
	 * @param string[] $titles Main heading and the titles of the sections.
	 * @return void
	 */
	public function test_sections( string $locale, array $titles ): void {
		ProjectTheme::deactivate();
		ProjectTheme::activate( $locale );
		$this->create_districts();
		$this->create_property( 'Old', '2026-01-01 10:00:00' );
		$this->create_property( 'New', '2026-01-02 10:00:00', agency: 'Agency' );

		foreach ( array( 'posts', 'page' ) as $show_on_front ) {
			update_option( 'show_on_front', $show_on_front );
			update_option( 'page_on_front', self::factory()->post->create( array( 'post_type' => 'page' ) ) );

			$this->assertSame(
				array(
					array( '1', $titles[0] ),
					array( '2', $titles[1] ),
					array( '3', 'New' ),
					array( '3', 'Old' ),
					array( '2', $titles[2] ),
					array( '2', $titles[3] ),
					array( '3', 'Agency' ),
					array( '2', $titles[4] ),
					array( '3', 'Mortgage calculator' ),
				),
				$this->headings( $this->main( $this->open_home() ) )
			);
		}
	}

	/**
	 * Data for test_sections().
	 *
	 * @return array<string, array{string, string[]}>
	 */
	public static function data_sections(): array {
		return array(
			'English'   => array( 'en_US', array( 'Find your home in Kyiv', 'New properties', 'Districts of Kyiv', 'Agencies in the catalog', 'Calculate your monthly payment' ) ),
			'Ukrainian' => array( 'uk', array( 'Знайдіть свій дім у Києві', 'Нові об’єкти', 'Райони Києва', 'Агентства в каталозі', 'Порахуйте щомісячний платіж' ) ),
		);
	}

	/**
	 * The search form stands in the hero, and the new properties have no filter panel.
	 *
	 * @return void
	 */
	public function test_search_form(): void {
		$html = $this->main( $this->open_home() );

		$this->assertSame( 1, substr_count( $html, '<form' ) );
		$this->assertMatchesRegularExpression( '/<h1.*<form [^>]*action="' . preg_quote( home_url( '/properties/' ), '/' ) . '".*New properties/s', $html );
	}

	/**
	 * The calculator starts with its own price, not with the one of a listed property.
	 *
	 * @return void
	 */
	public function test_calculator_has_a_price_field(): void {
		$this->create_property( 'Expensive', '2026-01-01 10:00:00', 777_000 );

		$html = $this->main( $this->open_home() );
		$from = strpos( $html, 'id="mortgage"' );

		$this->assertIsInt( $from );
		$this->assertStringContainsString( "\$777\u{00A0}000", substr( $html, 0, $from ) );
		$this->assertMatchesRegularExpression( '/<input [^>]*value="100000"[^>]* type="number"/', substr( $html, $from ) );
		$this->assertStringNotContainsString( '777', substr( $html, $from ) );
	}

	/**
	 * Photos are decorative files of the theme: the browser loads the hero first and the districts when they are needed.
	 *
	 * @return void
	 */
	public function test_photos(): void {
		$this->create_districts();
		$html = $this->main( $this->open_home() );
		$tags = new WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $tags->next_tag( array( 'tag_name' => 'img' ) ) );

		$this->assertSame( '', $tags->get_attribute( 'alt' ) );
		$this->assertSame( 'high', $tags->get_attribute( 'fetchpriority' ) );
		$this->assertNull( $tags->get_attribute( 'loading' ) );

		$file = str_replace( get_theme_file_uri(), get_theme_file_path(), (string) $tags->get_attribute( 'src' ) );
		$this->assertFileExists( $file );
		$this->assertLessThan( 200_000, filesize( $file ) );

		foreach ( array( 'podilskyi', 'pecherskyi', 'dniprovskyi' ) as $slug ) {
			do {
				$this->assertTrue( $tags->next_tag( array( 'tag_name' => 'img' ) ) );
				$file = str_replace( get_theme_file_uri(), get_theme_file_path(), (string) $tags->get_attribute( 'src' ) );
			} while ( ! str_ends_with( $file, "district-$slug.webp" ) );

			$this->assertSame( '', $tags->get_attribute( 'alt' ) );
			$this->assertSame( 'lazy', $tags->get_attribute( 'loading' ) );
			$this->assertNull( $tags->get_attribute( 'fetchpriority' ) );
			$this->assertLessThan( 120_000, filesize( $file ) );

			// A wrong size would move the page when the photo arrives.
			$size = (array) wp_getimagesize( $file );
			$this->assertSame( array( (string) $size[0], (string) $size[1] ), array( $tags->get_attribute( 'width' ), $tags->get_attribute( 'height' ) ) );
		}

		$covers = array(
			'mbre-hero other' => 'high',
			'other mbre-hero' => 'high',
			'mbre-hero-small' => null,
			'other'           => null,
		);

		foreach ( $covers as $classes => $priority ) {
			$tags = new WP_HTML_Tag_Processor( $this->cover( $classes ) );
			$this->assertTrue( $tags->next_tag( array( 'tag_name' => 'img' ) ) );
			$this->assertSame( $priority, $tags->get_attribute( 'fetchpriority' ), $classes );
		}
	}

	/**
	 * A district tile has one link, and the last one leads to the whole catalog. The quick links and the footer have
	 * the same districts.
	 *
	 * @return void
	 */
	public function test_district_tiles(): void {
		$this->create_districts();
		$page = $this->open_home();
		$html = $this->main( $page );
		$this->assertSame( 4, preg_match_all( '/<div class="[^"]*mbre-tile.*?<\/p>/s', $html, $tiles ) );

		$districts = array( $this->district_url( 'podilskyi' ), $this->district_url( 'pecherskyi' ), $this->district_url( 'dniprovskyi' ) );
		$this->assertSame( array( ...$districts, home_url( '/properties/' ) ), $this->attributes( implode( '', $tiles[0] ), 'href' ) );

		foreach ( array( strstr( $html, 'New properties', true ), strstr( $page, '<footer' ) ) as $part ) {
			$this->assertSame( $districts, array_values( preg_grep( '/mbre_district=/', $this->attributes( (string) $part, 'href' ) ) ) );
		}

		$this->assertStringNotContainsString( '<img', $tiles[0][3] );
	}

	/**
	 * The hero follows the language of the request and links to the terms of the site.
	 *
	 * @dataProvider data_hero
	 *
	 * @param string $locale   Locale.
	 * @param string $title    Main heading.
	 * @param string $district Name of the first district.
	 * @return void
	 */
	public function test_hero( string $locale, string $title, string $district ): void {
		$this->create_districts();
		ProjectTheme::deactivate();
		ProjectTheme::activate( $locale );

		$html = do_blocks( '<!-- wp:pattern {"slug":"mb-real-estate-theme/hero"} /-->' );

		$this->assertSame( array( array( '1', $title ) ), $this->headings( $html ) );
		$this->assertMatchesRegularExpression( '/<a [^>]*href="' . preg_quote( $this->district_url( 'podilskyi' ), '/' ) . "\"[^>]*>$district<\/a>/", $html );
	}

	/**
	 * Data for test_hero().
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function data_hero(): array {
		return array(
			'English'   => array( 'en_US', 'Find your home in Kyiv', 'Podilskyi' ),
			'Ukrainian' => array( 'uk', 'Знайдіть свій дім у Києві', 'Подільський' ),
		);
	}

	/**
	 * A district that does not exist has no link, and without districts there are no titles above empty lists.
	 *
	 * @return void
	 */
	public function test_missing_districts(): void {
		$this->create_terms( Location::TAXONOMY, array( 'pecherskyi' ) );
		$html = $this->main( $this->open_home() );

		$this->assertSame( 2, substr_count( $html, 'mbre-tile' ), 'The district and the whole catalog.' );
		$this->assertStringContainsString( '>Districts:<', $html );
		$this->assertStringNotContainsString( 'odilskyi', $html );

		wp_delete_term( get_term_by( 'slug', 'pecherskyi', Location::TAXONOMY )->term_id, Location::TAXONOMY );
		ProjectTheme::deactivate();
		ProjectTheme::activate();

		$this->assertStringNotContainsString( 'Districts of Kyiv', $this->main( $this->open_home() ) );
	}

	/**
	 * The home page shows a part of the agencies and leads to the page with all of them, when there is one.
	 *
	 * @return void
	 */
	public function test_link_to_all_agencies(): void {
		foreach ( range( 1, 5 ) as $number ) {
			$this->create_property( "Property $number", '2026-01-01 10:00:00', agency: "Agency $number" );
		}

		$html = $this->main( $this->open_home() );
		$this->assertSame( 4, substr_count( $html, '<h3 class="mbre-agencies__name">' ) );
		$this->assertStringNotContainsString( 'All agencies', $html );

		self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_name'  => 'agencies',
				'post_title' => 'Agencies',
			)
		);

		// A pattern runs once in a request.
		ProjectTheme::deactivate();
		ProjectTheme::activate();
		$this->assertStringContainsString( '<a href="' . home_url( '/agencies/' ) . '">All agencies</a>', $this->main( $this->open_home() ) );
	}

	/**
	 * Every internal link of the page leads to something that exists.
	 *
	 * @return void
	 */
	public function test_links(): void {
		$market = JsonFile::read( dirname( __DIR__, 7 ) . '/data/market.json' );

		$this->create_property( 'Property', '2026-01-01 10:00:00', agency: 'Agency' );
		$this->create_terms( PropertyType::TAXONOMY, array( 'apartment', 'house' ) );
		$this->create_terms( Location::TAXONOMY, array_column( $market['districts'], 'slug' ), $this->create_terms( Location::TAXONOMY, array( 'kyiv' ) )[0] );

		$html  = $this->open_home();
		$links = str_replace( home_url(), '', $this->attributes( $html, 'href' ) );
		$ids   = $this->attributes( $html, 'id' );

		$this->assertContains( home_url( '/properties/' ), $this->attributes( $this->main( $html ), 'href' ) );
		$this->assertContains( '/#mortgage', $links );
		$this->assertContains( '/#agencies', $links );
		$this->assertCount( 9, preg_grep( '/^\/properties\/\?mbre_district=\d+$/', $links ), 'Quick links, tiles and the footer.' );

		foreach ( $links as $link ) {
			list( $url, $anchor ) = explode( '#', $link ) + array( 1 => '' );

			// A link to another site.
			if ( ! str_starts_with( $url, '/' ) ) {
				continue;
			}

			$this->go_to( home_url( $url ) );
			$this->assertFalse( is_404(), $link );

			if ( '' !== $anchor ) {
				$this->assertContains( $anchor, $ids );
			}
		}
	}

	/**
	 * A site without properties still has a home page.
	 *
	 * @return void
	 */
	public function test_without_properties(): void {
		$html = $this->main( $this->open_home() );

		$this->assertStringNotContainsString( '<article', $html );
		$this->assertStringContainsString( 'id="mortgage"', $html );
	}

	/**
	 * Opens the home page the way the template loader does.
	 *
	 * @return string
	 */
	private function open_home(): string {
		$this->go_to( home_url( '/' ) );
		$this->assertTrue( is_front_page() );
		get_front_page_template();

		return get_the_block_template_html();
	}

	/**
	 * Renders a cover block with a photo.
	 *
	 * @param string $classes Additional classes of the block.
	 * @return string
	 */
	private function cover( string $classes ): string {
		return do_blocks(
			sprintf(
				'<!-- wp:cover {"url":"/photo.webp","className":"%1$s"} --><div class="wp-block-cover %1$s"><img class="wp-block-cover__image-background" alt="" src="/photo.webp"/></div><!-- /wp:cover -->',
				$classes
			)
		);
	}

	/**
	 * Returns the main element, without the header and the footer.
	 *
	 * @param string $html Page.
	 * @return string
	 */
	private function main( string $html ): string {
		$this->assertSame( 1, preg_match( '/<main.*<\/main>/s', $html, $matches ) );

		return $matches[0];
	}

	/**
	 * Returns the headings in the order of the page.
	 *
	 * @param string $html Markup.
	 * @return list<array{string, string}> Levels and texts.
	 */
	private function headings( string $html ): array {
		preg_match_all( '/<h([1-6])[^>]*>(.*?)<\/h\1>/s', $html, $matches, PREG_SET_ORDER );

		return array_map( static fn ( array $heading ): array => array( $heading[1], html_entity_decode( trim( wp_strip_all_tags( $heading[2] ) ), ENT_QUOTES ) ), $matches );
	}

	/**
	 * Returns the values of an attribute.
	 *
	 * @param string $html Markup.
	 * @param string $name Attribute.
	 * @return list<string>
	 */
	private function attributes( string $html, string $name ): array {
		$tags   = new WP_HTML_Tag_Processor( $html );
		$values = array();

		while ( $tags->next_tag() ) {
			$value = $tags->get_attribute( $name );

			if ( is_string( $value ) ) {
				$values[] = $value;
			}
		}

		return $values;
	}

	/**
	 * Creates the districts that the page links to.
	 *
	 * @return void
	 */
	private function create_districts(): void {
		$city = $this->create_terms( Location::TAXONOMY, array( 'kyiv' ) )[0];
		$this->create_terms( Location::TAXONOMY, array( 'podilskyi', 'pecherskyi', 'obolonskyi', 'holosiivskyi', 'dniprovskyi' ), $city );
	}

	/**
	 * Returns the address of a district that search engines keep, without a redirect.
	 *
	 * @param string $slug Slug.
	 * @return string
	 */
	private function district_url( string $slug ): string {
		$term = get_term_by( 'slug', $slug, Location::TAXONOMY );
		$this->assertInstanceOf( WP_Term::class, $term );

		return home_url( "/properties/?mbre_district={$term->term_id}" );
	}

	/**
	 * Creates terms.
	 *
	 * @param string   $taxonomy Taxonomy.
	 * @param string[] $slugs    Slugs.
	 * @param int      $city     Parent term ID.
	 * @return int[]
	 */
	private function create_terms( string $taxonomy, array $slugs, int $city = 0 ): array {
		return array_map(
			static fn ( string $slug ): int => self::factory()->term->create(
				array(
					'taxonomy' => $taxonomy,
					'slug'     => $slug,
					'parent'   => $city,
				)
			),
			$slugs
		);
	}

	/**
	 * Creates a published property and writes it to the search index.
	 *
	 * @param string $title  Title.
	 * @param string $date   Publication date.
	 * @param int    $price  Price.
	 * @param string $agency Agency name, empty for none.
	 * @return void
	 */
	private function create_property( string $title, string $date, int $price = 50_000, string $agency = '' ): void {
		$post_id = self::factory()->post->create(
			array(
				'post_type'  => Property::POST_TYPE,
				'post_title' => $title,
				'post_date'  => $date,
				'meta_input' => array( MetaKey::Price->value => $price ),
			)
		);

		if ( '' !== $agency ) {
			wp_set_object_terms( $post_id, $agency, Agency::TAXONOMY );
		}

		$table = new IndexTable();
		$this->assertTrue( $table->write( $table->name(), ( new RowBuilder() )->build_many( array( $post_id ) ) ) );
		( new IndexState() )->mark_complete( microtime( true ) );
	}
}
