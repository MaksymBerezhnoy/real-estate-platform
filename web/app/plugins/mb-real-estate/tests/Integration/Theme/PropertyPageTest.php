<?php
/**
 * Tests for the property page template of the theme.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Theme;

use MB\RealEstate\Blocks\PropertyBreadcrumbs;
use MB\RealEstate\Grid\CatalogTerms;
use MB\RealEstate\Grid\GridImageSizes;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Feature;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use MB\RealEstate\Tests\Integration\Blocks\SourceBlocks;
use WP_HTML_Tag_Processor;
use WP_UnitTestCase;

/**
 * Property page tests. The page is rendered from the theme's template and the source blocks.
 */
final class PropertyPageTest extends WP_UnitTestCase {

	use SourceBlocks;

	/**
	 * Turns on the theme, the source blocks and the pretty addresses.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->register_source_blocks();

		ProjectTheme::activate();

		$this->set_permalink_structure( '/%postname%/' );

		foreach ( array( new PropertyType(), new Location(), new Agency(), new Feature() ) as $taxonomy ) {
			$taxonomy->register_taxonomy();
		}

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
	 * The template belongs to properties only.
	 *
	 * @return void
	 */
	public function test_template_is_for_properties(): void {
		$this->open( $this->create_property() );
		$this->assertSame( 'mb-real-estate-theme//single-mbre_property', $GLOBALS['_wp_current_template_id'] );

		$this->open( self::factory()->post->create() );
		$this->assertSame( 'mb-real-estate-theme//single', $GLOBALS['_wp_current_template_id'] );
	}

	/**
	 * The styles belong to the page, not to one of its blocks: the site editor can remove any of them.
	 *
	 * @return void
	 */
	public function test_styles(): void {
		$this->assertSame( 10, has_action( 'enqueue_block_assets', 'mbre_add_property_styles' ) );

		foreach ( array( '/', '/properties/' ) as $url ) {
			$this->go_to( home_url( $url ) );
			$this->assertFalse( is_404(), $url );
			mbre_add_property_styles();
			$this->assertFalse( wp_style_is( 'mbre-property' ), $url );
		}

		$this->go_to( (string) get_permalink( $this->create_property() ) );
		mbre_add_property_styles();
		$this->assertTrue( wp_style_is( 'mbre-property' ) );
		$this->assertFileExists( (string) wp_styles()->get_data( 'mbre-property', 'path' ) );
		wp_dequeue_style( 'mbre-property' );
		wp_deregister_style( 'mbre-property' );

		// The site editor shows the template without opening a property.
		$this->go_to( home_url( '/' ) );
		set_current_screen( 'site-editor' );
		mbre_add_property_styles();
		$this->assertTrue( wp_style_is( 'mbre-property' ), 'In the site editor.' );
		wp_dequeue_style( 'mbre-property' );
		wp_deregister_style( 'mbre-property' );
	}

	/**
	 * The page goes from the main things to the details: the price comes right after the address.
	 *
	 * @dataProvider data_order
	 *
	 * @param string $locale Locale of the theme.
	 * @param string $title  Title of the description.
	 * @return void
	 */
	public function test_order( string $locale, string $title ): void {
		ProjectTheme::deactivate();
		ProjectTheme::activate( $locale );
		$html     = $this->open( $this->create_property() );
		$position = 0;

		foreach ( array( 'wp-block-breadcrumbs', 'mbre-property-gallery ', '<h1', 'mbre-property-summary--address', 'mbre-property-summary--price', 'mbre-property-summary--facts', 'About text', 'mbre-property-summary--features', 'id="mortgage"' ) as $part ) {
			$found = strpos( $html, $part );

			$this->assertIsInt( $found, $part );
			$this->assertGreaterThan( $position, $found, $part );
			$position = $found;
		}

		preg_match_all( '/<h([1-6])[^>]*>(.*?)<\/h\1>/s', $html, $headings );
		$this->assertSame( array( '1', '2', '2', '2' ), $headings[1] );
		$this->assertSame( array( 'Flat', $title, 'Features', 'Mortgage calculator' ), array_map( static fn ( string $heading ): string => html_entity_decode( wp_strip_all_tags( $heading ), ENT_QUOTES ), $headings[2] ) );

		// The theme places the panel with the price by its own class, which the block also has in the site editor.
		$this->assertMatchesRegularExpression( '/<div class="(?=[^"]*mbre-property-summary--price)[^"]*mbre-property__price/', $html );

		// The browser tests find the description by this class.
		$this->assertMatchesRegularExpression( '/<div class="[^"]*property_description__js[^"]*">\s*<p[^>]*>About text/', $html );
	}

	/**
	 * Data for test_order().
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function data_order(): array {
		return array(
			'English'   => array( 'en_US', 'About the property' ),
			'Ukrainian' => array( 'uk', 'Про об’єкт' ),
		);
	}

	/**
	 * The monthly payment leads to the calculator, which starts with the same number.
	 *
	 * @return void
	 */
	public function test_payment_leads_to_the_calculator(): void {
		$html = $this->open( $this->create_property() );

		$this->assertSame( 1, preg_match( '/<a [^>]*href="#([^"]+)">from (\$[^ ]+) per month/', $html, $link ) );
		$this->assertSame( 1, preg_match( '/<section [^>]*mbre-mortgage-calculator[^>]* id="([^"]+)".*?__payment"[^>]*>([^<]+)/s', $html, $calculator ) );
		$this->assertSame( array_slice( $link, 1 ), array_slice( $calculator, 1 ) );
	}

	/**
	 * The breadcrumbs go through the city and the district, whatever other terms the property has.
	 *
	 * @return void
	 */
	public function test_breadcrumbs(): void {
		$post_id  = $this->create_property();
		$catalog  = home_url( '/properties/' );
		$district = get_the_terms( $post_id, Location::TAXONOMY )[0];
		$city     = get_term( $district->parent );
		$expected = array(
			'All Properties' => $catalog,
			'Kyiv'           => $catalog,
			'Podil'          => "$catalog?mbre_district={$district->term_id}",
		);

		$html = $this->open( $post_id );
		$this->assertSame( $expected, $this->breadcrumbs( $html ) );
		$this->assertStringContainsString( '<span aria-current="page">Flat</span>', $html );

		// The archives of the terms redirect to the same addresses.
		$this->assertSame( $catalog, CatalogTerms::url( $city ) );
		$this->assertSame( $expected['Podil'], CatalogTerms::url( $district ) );

		// The name of the city may come first in the alphabet.
		wp_set_object_terms( $post_id, array( $city->term_id, $district->term_id ), Location::TAXONOMY );
		$this->assertSame( $expected, $this->breadcrumbs( $this->open( $post_id ) ) );

		wp_set_object_terms( $post_id, $city->term_id, Location::TAXONOMY );
		$this->assertSame( array_slice( $expected, 0, 2 ), $this->breadcrumbs( $this->open( $post_id ) ) );

		// Other post types keep their own settings.
		$this->assertSame( array(), ( new PropertyBreadcrumbs() )->choose_district( array(), 'post', $post_id ) );
	}

	/**
	 * Behind a password are only the title and the form, and the password opens everything but the calculator.
	 *
	 * @return void
	 */
	public function test_password(): void {
		$post_id = $this->create_property( array(), array( 'post_password' => 'secret' ) );
		$html    = $this->open( $post_id );

		$this->assertStringContainsString( 'type="password"', $html );
		$this->assertMatchesRegularExpression( '/<h1[^>]*>Protected: Flat</', $html );
		$this->assertSame( array( 'All Properties' => home_url( '/properties/' ) ), $this->breadcrumbs( $html ) );

		foreach ( array( '118', 'Main Street', 'Podil', 'Kyiv', 'Best Agency', 'Balcony', 'About text', '<img', 'mbre-property-', 'mortgage' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $html );
		}

		$this->assertStringContainsString( '<span aria-current="page">Protected: Flat</span>', $html );

		// The editor can turn the title off and the home page on.
		$blocks = do_blocks( '<!-- wp:breadcrumbs {"showCurrentItem":false} /-->' );
		$this->assertSame(
			array(
				'Home'           => home_url( '/' ),
				'All Properties' => home_url( '/properties/' ),
			),
			$this->breadcrumbs( $blocks )
		);

		add_filter( 'post_password_required', '__return_false' );
		$html = $this->open( $post_id );

		foreach ( array( "118\u{00A0}000", 'Main Street, Podil', 'Best Agency', 'Balcony', 'About text', '<img' ) as $text ) {
			$this->assertStringContainsString( $text, $html );
		}

		$this->assertCount( 3, $this->breadcrumbs( $html ) );
		$this->assertStringNotContainsString( 'mortgage', $html );
	}

	/**
	 * A title is never behind the password, so an address written in it stays visible.
	 *
	 * @return void
	 */
	public function test_password_does_not_hide_the_title(): void {
		// Like the titles of the generator, with the address from the meta.
		$title = '2-room apartment, 5 Main Street';
		$html  = $this->open(
			$this->create_property(
				array(),
				array(
					'post_password' => 'secret',
					'post_title'    => $title,
				)
			)
		);

		$this->assertStringContainsString( $title, wp_get_document_title() );
		$this->assertMatchesRegularExpression( "/<h1[^>]*>Protected: $title</", $html );
		$this->assertStringContainsString( "<span aria-current=\"page\">Protected: $title</span>", $html );
		$this->assertSame( 2, substr_count( $html, 'Main Street' ), 'Only the heading and the breadcrumb show it.' );
	}

	/**
	 * A sold property has neither the calculator nor its place.
	 *
	 * @return void
	 */
	public function test_sold(): void {
		$html = $this->open( $this->create_property( array( 'mbre_sold' => true ) ) );

		$this->assertStringContainsString( '__sold">Sold<', $html );
		$this->assertStringNotContainsString( 'mortgage', $html );
		$this->assertDoesNotMatchRegularExpression( '/<div[^>]*>\s*<\/div>/', $html );
	}

	/**
	 * A property with nothing but a title still has a page, and so does the preview of a draft.
	 *
	 * @return void
	 */
	public function test_missing_data(): void {
		$bare = self::factory()->post->create(
			array(
				'post_type'    => Property::POST_TYPE,
				'post_title'   => 'Bare',
				'post_content' => '',
			)
		);
		$html = $this->open( $bare );

		$this->assertMatchesRegularExpression( '/<h1[^>]*>Bare</', $html );
		$this->assertStringNotContainsString( 'mbre-property-summary', $html );
		$this->assertCount( 1, $this->breadcrumbs( $html ) );
		// The styles of the theme hide the heading of the description by this: nothing else is next to it.
		$this->assertMatchesRegularExpression( '/<div class="[^"]*mbre-property__description[^"]*">\s*<h2[^>]*>[^<]*<\/h2>\s*<\/div>/', $html );

		$draft = $this->create_property( array(), array( 'post_status' => 'draft' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$html = $this->open( $draft, (string) get_preview_post_link( $draft ) );

		$this->assertMatchesRegularExpression( '/<h1[^>]*>Flat</', $html );
		$this->assertStringContainsString( 'About text', $html );
		$this->assertStringNotContainsString( 'mbre-property-summary', $html );
	}

	/**
	 * The similar properties end the page, also the page of a sold property.
	 *
	 * @dataProvider sold_and_not
	 *
	 * @param bool $is_sold Whether the current property is sold.
	 * @return void
	 */
	public function test_similar_properties( bool $is_sold ): void {
		$html = $this->open( $this->create_with_similar( 4, array( 'mbre_sold' => $is_sold ) ) );
		$last = $is_sold ? 'mbre-property-summary--features' : 'id="mortgage"';
		$this->assertSame( 1, preg_match( '/' . $last . '.*(<div [^>]*mbre-property-grid .*<\/ul>\s*<\/div>)\s*<\/main>$/s', $html, $section ) );

		preg_match_all( '/<h([1-6])[^>]*>(.*?)<\/h\1>/s', $section[1], $headings );
		$this->assertSame( array( '2', '3', '3', '3', '3' ), $headings[1] );

		// The current property is called "Flat".
		$titles = array_map( 'wp_strip_all_tags', $headings[2] );
		$this->assertSame( 'Similar properties', array_shift( $titles ) );
		$this->assertEqualsCanonicalizing( array( 'Similar 1', 'Similar 2', 'Similar 3', 'Similar 4' ), $titles );

		$this->assertMatchesRegularExpression( '/^<div [^>]*alignwide/', $section[1] );
		$this->assertStringContainsString( 'sizes="auto, ' . esc_attr( GridImageSizes::for_align( 'wide' ) ), $section[1] );
	}

	/**
	 * Data for test_similar_properties().
	 *
	 * @return array<string, array{bool}>
	 */
	public function sold_and_not(): array {
		return array(
			'for sale' => array( false ),
			'sold'     => array( true ),
		);
	}

	/**
	 * Without similar properties and behind a password the section leaves nothing.
	 *
	 * @return void
	 */
	public function test_no_similar_properties(): void {
		$alone     = $this->open( $this->create_with_similar( 0 ) );
		$protected = $this->open( $this->create_with_similar( 1, array(), array( 'post_password' => 'secret' ) ) );

		foreach ( array( $alone, $protected ) as $html ) {
			$this->assertStringNotContainsString( 'Similar properties', $html );
			$this->assertStringNotContainsString( 'mbre-property-grid', $html );
			$this->assertDoesNotMatchRegularExpression( '/<div[^>]*>\s*<\/div>\s*<\/main>/', $html );
		}
	}

	/**
	 * Only the first photo of the gallery has a high priority, even with more photos below it.
	 *
	 * @return void
	 */
	public function test_one_image_has_a_high_priority(): void {
		$post_id = $this->create_with_similar( 1 );
		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => '<!-- wp:image --><figure class="wp-block-image"><img src="/big.jpg" width="1600" height="1200" alt=""/></figure><!-- /wp:image -->',
			)
		);

		$tags   = new WP_HTML_Tag_Processor( $this->open( $post_id ) );
		$images = array();

		while ( $tags->next_tag( array( 'tag_name' => 'img' ) ) ) {
			$src = $tags->get_attribute( 'src' );

			// The image of the viewer gets its address from the script.
			if ( null !== $src ) {
				$images[] = array( basename( (string) $src ), $tags->get_attribute( 'fetchpriority' ) );
			}
		}

		// Two photos of the gallery, one of the description and one of the similar property.
		$this->assertSame( array( array( 'photo-0.jpg', 'high' ), array( 'photo-1.jpg', null ), array( 'big.jpg', null ), array( 'photo-0.jpg', null ) ), $images );
	}

	/**
	 * Opens a page the way the template loader does.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $url     Address, the permalink by default.
	 * @return string Main element.
	 */
	private function open( int $post_id, string $url = '' ): string {
		$this->go_to( '' !== $url ? $url : (string) get_permalink( $post_id ) );
		$this->assertSame( $post_id, get_queried_object_id() );
		get_single_template();

		$this->assertSame( 1, preg_match( '/<main.*<\/main>/s', get_the_block_template_html(), $matches ) );

		return $matches[0];
	}

	/**
	 * Returns the links of the breadcrumbs.
	 *
	 * @param string $html Markup.
	 * @return array<string, string> Addresses by text.
	 */
	private function breadcrumbs( string $html ): array {
		$this->assertSame( 1, preg_match( '/<nav [^>]*wp-block-breadcrumbs.*?<\/nav>/s', $html, $nav ) );
		preg_match_all( '/<a href="([^"]+)">([^<]+)</', $nav[0], $links );

		return array_combine( $links[2], $links[1] );
	}

	/**
	 * Creates a property with everything the page shows.
	 *
	 * @param array<string, int|bool> $meta Meta values by key.
	 * @param array<string, string>   $args Post fields.
	 * @return int
	 */
	private function create_property( array $meta = array(), array $args = array() ): int {
		$post_id  = self::factory()->post->create(
			$args + array(
				'post_type'    => Property::POST_TYPE,
				'post_title'   => 'Flat',
				'post_content' => '<!-- wp:paragraph --><p>About text</p><!-- /wp:paragraph -->',
				'meta_input'   => $meta + array(
					'mbre_price'   => 118_000,
					'mbre_area'    => 62,
					'mbre_rooms'   => 2,
					'mbre_address' => '5 Main Street',
				),
			)
		);
		$city     = $this->create_term( Location::TAXONOMY, 'Kyiv' );
		$district = $this->create_term( Location::TAXONOMY, 'Podil', $city );

		wp_set_object_terms( $post_id, $district, Location::TAXONOMY );
		wp_set_object_terms( $post_id, 'Best Agency', Agency::TAXONOMY );
		wp_set_object_terms( $post_id, 'Apartment', PropertyType::TAXONOMY );
		wp_set_object_terms( $post_id, 'Balcony', Feature::TAXONOMY );

		foreach ( array( 0, 1 ) as $index ) {
			$photo_id = self::factory()->attachment->create(
				array(
					'file'           => "photo-$index.jpg",
					'post_parent'    => $post_id,
					'menu_order'     => $index,
					'post_mime_type' => 'image/jpeg',
				)
			);
			wp_update_attachment_metadata(
				$photo_id,
				array(
					'file'   => "photo-$index.jpg",
					'width'  => 1200,
					'height' => 800,
				)
			);

			if ( 0 === $index ) {
				set_post_thumbnail( $post_id, $photo_id );
			}
		}

		return $post_id;
	}

	/**
	 * Creates a property and others like it, and writes all of them to the search index.
	 *
	 * @param int                     $count Number of similar properties.
	 * @param array<string, int|bool> $meta  Meta values by key.
	 * @param array<string, string>   $args  Post fields.
	 * @return int
	 */
	private function create_with_similar( int $count, array $meta = array(), array $args = array() ): int {
		$post_ids = array( $this->create_property( $meta, $args ) );

		for ( $number = 1; $number <= $count; $number++ ) {
			$post_ids[] = $this->create_property( array(), array( 'post_title' => "Similar $number" ) );
		}

		$table = new IndexTable();
		$this->assertTrue( $table->write( $table->name(), ( new RowBuilder() )->build_many( $post_ids ) ) );
		( new IndexState() )->mark_complete( microtime( true ) );

		return $post_ids[0];
	}

	/**
	 * Returns a term, which is created once.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $name     Name.
	 * @param int    $city     Parent term ID.
	 * @return int
	 */
	private function create_term( string $taxonomy, string $name, int $city = 0 ): int {
		$term = term_exists( $name, $taxonomy, $city );

		return is_array( $term ) ? (int) $term['term_id'] : self::factory()->term->create(
			array(
				'taxonomy' => $taxonomy,
				'name'     => $name,
				'parent'   => $city,
			)
		);
	}
}
