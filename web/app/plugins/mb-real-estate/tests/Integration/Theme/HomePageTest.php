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
use WP_Block_Patterns_Registry;
use WP_HTML_Tag_Processor;
use WP_UnitTestCase;

/**
 * Home page tests. The page is rendered from the theme's template, its patterns and the source blocks.
 */
final class HomePageTest extends WP_UnitTestCase {

	use SourceBlocks;

	private const PATTERNS = array( 'mb-real-estate-theme/hero', 'mb-real-estate-theme/districts' );

	/**
	 * Turns on the theme with its patterns, the source blocks and the archive address.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->register_source_blocks();

		switch_theme( 'mb-real-estate-theme' );
		add_theme_support( 'block-templates' );
		_register_theme_block_patterns();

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

		foreach ( self::PATTERNS as $pattern ) {
			if ( WP_Block_Patterns_Registry::get_instance()->is_registered( $pattern ) ) {
				unregister_block_pattern( $pattern );
			}
		}

		remove_theme_support( 'block-templates' );
		$this->set_permalink_structure( '' );

		parent::tear_down();

		// The theme is switched back with the database, so WordPress does not clear its theme.json cache.
		wp_clean_theme_json_cache();
	}

	/**
	 * The page has its sections under one h1, whatever the reading settings are.
	 *
	 * @return void
	 */
	public function test_sections(): void {
		$this->create_property( 'Old', '2026-01-01 10:00:00' );
		$this->create_property( 'New', '2026-01-02 10:00:00', agency: 'Agency' );

		foreach ( array( 'posts', 'page' ) as $show_on_front ) {
			update_option( 'show_on_front', $show_on_front );
			update_option( 'page_on_front', self::factory()->post->create( array( 'post_type' => 'page' ) ) );

			$this->assertSame(
				array(
					array( '1', 'Знайдіть свій дім у Києві' ),
					// WordPress prints a typographic apostrophe.
					array( '2', 'Нові об’єкти' ),
					array( '3', 'New' ),
					array( '3', 'Old' ),
					array( '2', 'Райони Києва' ),
					array( '2', 'Агентства в каталозі' ),
					array( '3', 'Agency' ),
					array( '2', 'Порахуйте щомісячний платіж' ),
					array( '2', 'Mortgage calculator' ),
				),
				$this->headings( $this->main( $this->open_home() ) )
			);
		}
	}

	/**
	 * The search form stands in the hero, and the new properties have no filter panel.
	 *
	 * @return void
	 */
	public function test_search_form(): void {
		$html = $this->main( $this->open_home() );

		$this->assertSame( 1, substr_count( $html, '<form' ) );
		$this->assertMatchesRegularExpression( '/<h1.*<form [^>]*action="' . preg_quote( home_url( '/properties/' ), '/' ) . '".*Нові об/s', $html );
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
		// Once for both kinds of photos: WordPress removes the filters of the theme after the test.
		require_once get_theme_file_path( 'functions.php' );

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
	 * A district tile has one link, and the last one leads to the whole catalog.
	 *
	 * @return void
	 */
	public function test_district_tiles(): void {
		$html = $this->main( $this->open_home() );
		$this->assertSame( 4, preg_match_all( '/<div class="[^"]*mbre-tile.*?<\/p>/s', $html, $tiles ) );

		$this->assertSame(
			array( '/location/kyiv/podilskyi/', '/location/kyiv/pecherskyi/', '/location/kyiv/dniprovskyi/', '/properties/' ),
			$this->attributes( implode( '', $tiles[0] ), 'href' )
		);
		$this->assertStringNotContainsString( '<img', $tiles[0][3] );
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
		$links = $this->attributes( $html, 'href' );
		$ids   = $this->attributes( $html, 'id' );

		$this->assertContains( '/properties/', $this->attributes( $this->main( $html ), 'href' ) );
		$this->assertContains( '/#mortgage', $links );
		$this->assertContains( '/#agencies', $links );
		$this->assertCount( 11, preg_grep( '/^\/location\/kyiv\/[a-z]+\/$/', $links ), 'Quick links, tiles and the footer.' );

		foreach ( $links as $link ) {
			list( $url, $anchor ) = explode( '#', str_replace( home_url(), '', $link ) ) + array( 1 => '' );

			// The English version of the site is not there yet.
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
