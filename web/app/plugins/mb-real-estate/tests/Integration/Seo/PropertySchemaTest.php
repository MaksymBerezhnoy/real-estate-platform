<?php
/**
 * Tests for the structured data of a property.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Seo;

use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Seo\PropertySchema;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Feature;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use MB\RealEstate\Tests\Integration\Blocks\SourceBlocks;
use MB\RealEstate\Tests\Integration\Theme\ProjectTheme;
use WP_UnitTestCase;

/**
 * Structured data tests. Pages are opened by their address and rendered from the theme's template.
 */
final class PropertySchemaTest extends WP_UnitTestCase {

	use SourceBlocks;

	/**
	 * Location IDs by slug.
	 *
	 * @var array<string, int>
	 */
	private array $locations = array();

	/**
	 * Turns on the theme, the source blocks and the pretty addresses, and creates a city with a district.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->register_source_blocks();
		ProjectTheme::activate();
		$this->use_permalinks( '/%postname%/' );

		$this->locations['kyiv']      = $this->create_term( Location::TAXONOMY, 'Kyiv' );
		$this->locations['podilskyi'] = $this->create_term( Location::TAXONOMY, 'Podil & "Co"', $this->locations['kyiv'] );
	}

	/**
	 * Puts the built blocks, plain permalinks and the theme settings back.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->restore_built_blocks();
		// The head of a property adds it, and the tests of the theme would find it.
		wp_dequeue_style( 'mbre-property' );
		wp_deregister_style( 'mbre-property' );
		ProjectTheme::deactivate();
		$this->set_permalink_structure( '' );
		parent::tear_down();

		// The theme is switched back with the database, so WordPress does not clear its theme.json cache.
		wp_clean_theme_json_cache();
	}

	/**
	 * An apartment with all of its fields.
	 *
	 * @return void
	 */
	public function test_listing(): void {
		$post_id = $this->create_property();

		$this->assertSame(
			array(
				'@type'      => 'RealEstateListing',
				'url'        => get_permalink( $post_id ),
				'name'       => 'Flat “A” & Co',
				'inLanguage' => 'en-US',
				'datePosted' => '2026-12-01T10:00:00+00:00',
				'mainEntity' => array(
					'@type'         => 'Apartment',
					'@id'           => get_permalink( $post_id ) . '#property',
					'name'          => 'Flat “A” & Co',
					'address'       => array(
						'@type'           => 'PostalAddress',
						'streetAddress'   => 'Khoryva St, 1 "A"',
						'addressLocality' => 'Kyiv',
						'addressCountry'  => 'UA',
					),
					'floorSize'     => array(
						'@type'    => 'QuantitativeValue',
						'value'    => 54.5,
						'unitCode' => 'MTK',
					),
					'numberOfRooms' => 2,
				),
				'offers'     => array(
					'@type'         => 'Offer',
					'price'         => 85000,
					'priceCurrency' => 'USD',
					'availability'  => 'https://schema.org/InStock',
					'itemOffered'   => array( '@id' => get_permalink( $post_id ) . '#property' ),
					'seller'        => array(
						'@type' => 'RealEstateAgent',
						'name'  => 'Best & Co',
					),
				),
			),
			$this->open( $post_id )['RealEstateListing']
		);
	}

	/**
	 * The type comes from the term, and a sold property is not in stock.
	 *
	 * @return void
	 */
	public function test_sold_house(): void {
		$post_id = $this->create_property( array( MetaKey::Sold->value => true ) );
		wp_set_object_terms( $post_id, $this->create_term( PropertyType::TAXONOMY, 'House' ), PropertyType::TAXONOMY );
		$listing = $this->open( $post_id )['RealEstateListing'];

		$this->assertSame( 'House', $listing['mainEntity']['@type'] );
		$this->assertSame( 'https://schema.org/SoldOut', $listing['offers']['availability'] );
		$this->assertSame( 85000, $listing['offers']['price'] );

		// A type that the vocabulary has no word for.
		wp_set_object_terms( $post_id, $this->create_term( PropertyType::TAXONOMY, 'Loft' ), PropertyType::TAXONOMY );
		$this->assertSame( 'Accommodation', $this->open( $post_id )['RealEstateListing']['mainEntity']['@type'] );
	}

	/**
	 * Empty fields are left out: a price or a coordinate of 0 would be wrong.
	 *
	 * @return void
	 */
	public function test_empty_fields(): void {
		$post_id = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		$listing = $this->open( $post_id )['RealEstateListing'];

		$this->assertSame( array( '@type', '@id', 'name' ), array_keys( $listing['mainEntity'] ) );
		$this->assertSame(
			array(
				'@type'        => 'Offer',
				'availability' => 'https://schema.org/InStock',
				'itemOffered'  => array( '@id' => get_permalink( $post_id ) . '#property' ),
			),
			$listing['offers']
		);
	}

	/**
	 * A price that is not a number is not a price. A direct import may bypass the checks of the editor.
	 *
	 * @return void
	 */
	public function test_wrong_price(): void {
		global $wpdb;

		$post_id = $this->create_property();
		$wpdb->update( $wpdb->postmeta, array( 'meta_value' => 'free' ), array( 'post_id' => $post_id, 'meta_key' => MetaKey::Price->value ) ); // phpcs:ignore -- A test of a value past the WordPress functions.
		wp_cache_flush();
		$this->assertArrayNotHasKey( 'price', $this->open( $post_id )['RealEstateListing']['offers'] );
	}

	/**
	 * The breadcrumbs repeat those of the page.
	 *
	 * @return void
	 */
	public function test_breadcrumbs(): void {
		$this->assertSame(
			array(
				array( 1, 'All Properties', home_url( '/properties/' ) ),
				array( 2, 'Kyiv', home_url( '/properties/' ) ),
				array( 3, 'Podil & "Co"', home_url( "/properties/?mbre_district={$this->locations['podilskyi']}" ) ),
				array( 4, 'Flat “A” & Co', null ),
			),
			array_map(
				static fn ( array $item ): array => array( $item['position'], $item['name'], $item['item'] ?? null ),
				$this->open( $this->create_property() )['BreadcrumbList']['itemListElement']
			)
		);
	}

	/**
	 * Of several blocks the first one that shows something counts.
	 *
	 * @return void
	 */
	public function test_several_breadcrumbs(): void {
		$this->go_to( get_permalink( $this->create_property() ) );
		$schema = new PropertySchema();
		$first  = array( array( 'label' => 'First' ) );

		$this->assertSame( array(), $schema->read_breadcrumbs( array() ) );
		$this->assertSame( $first, $schema->read_breadcrumbs( $first ) );
		$schema->read_breadcrumbs( array( array( 'label' => 'Second' ) ) );

		$this->assertSame( array( 'First' ), array_column( $this->read( get_echo( array( $schema, 'print_schema' ) ) )['BreadcrumbList']['itemListElement'], 'name' ) );
	}

	/**
	 * A page without the breadcrumbs block has no list of them.
	 *
	 * @return void
	 */
	public function test_page_without_breadcrumbs(): void {
		$this->go_to( get_permalink( $this->create_property() ) );

		$this->assertSame( array( 'RealEstateListing' ), array_keys( $this->read( get_echo( array( new PropertySchema(), 'print_schema' ) ) ) ) );
	}

	/**
	 * A title cannot close the script and add its own.
	 *
	 * @return void
	 */
	public function test_script_in_a_title(): void {
		$title = 'Flat </script><script>alert( 1 )</script><script>';
		$html  = '';

		// WordPress keeps such a title as entities, and the text of the data is without them.
		$listing = $this->open( $this->create_property( array(), array( 'post_title' => esc_html( $title ) ) ), $html );

		$this->assertSame( $title, $listing['RealEstateListing']['name'] );
		$this->assertSame( $title, $listing['BreadcrumbList']['itemListElement'][3]['name'] );
		$this->assertStringContainsString( 'Flat \u003C/script\u003E\u003Cscript\u003Ealert', $html );
	}

	/**
	 * A password hides the data, also from those who have entered it. So does an unpublished state.
	 *
	 * @return void
	 */
	public function test_hidden_property(): void {
		$post_id = $this->create_property( array(), array( 'post_password' => 'secret' ) );
		$this->assertSame( array(), $this->open( $post_id ) );

		add_filter( 'post_password_required', '__return_false' );
		$this->assertSame( array(), $this->open( $post_id ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$draft_id = $this->create_property( array(), array( 'post_status' => 'draft' ) );
		$this->go_to( home_url( "/?post_type=mbre_property&p=$draft_id&preview=true" ) );
		$this->assertTrue( is_singular( Property::POST_TYPE ) );
		$this->assertSame( array(), $this->read( get_echo( 'wp_head' ) ) );
	}

	/**
	 * Only the page of a property has the data.
	 *
	 * @return void
	 */
	public function test_other_pages(): void {
		$this->create_property();

		foreach ( array( '/', '/properties/', (string) wp_parse_url( get_permalink( self::factory()->post->create() ), PHP_URL_PATH ) ) as $path ) {
			$this->go_to( home_url( $path ) );
			$this->assertSame( array(), $this->read( get_echo( 'wp_head' ) ) );
		}
	}

	/**
	 * The archive of a term or of an author is not a property, even with the same ID.
	 *
	 * @return void
	 */
	public function test_archive_with_the_id_of_a_property(): void {
		( new Feature() )->register_taxonomy();
		flush_rewrite_rules( false );
		$term_id = $this->create_term( Feature::TAXONOMY, 'Balcony' );
		$user_id = self::factory()->user->create();

		foreach ( array(
			(string) get_term_link( $term_id, Feature::TAXONOMY ) => $term_id,
			get_author_posts_url( $user_id ) => $user_id,
		) as $url => $id ) {
			$post_id = $this->create_property( array(), array( 'import_id' => (string) $id ) );
			wp_set_object_terms( $post_id, $term_id, Feature::TAXONOMY );
			$this->assertSame( $id, $post_id );
			$this->go_to( $url );

			$this->assertSame( $post_id, get_queried_object_id() );
			$this->assertSame( array(), $this->read( get_echo( 'wp_head' ) ), $url );
		}
	}

	/**
	 * The data takes no query: the blocks of the page have read the same fields and terms.
	 *
	 * @return void
	 */
	public function test_no_query(): void {
		$post_id = $this->create_property();
		wp_cache_flush();
		$this->go_to( get_permalink( $post_id ) );
		get_single_template();
		get_the_block_template_html();
		$before = get_num_queries();

		$this->assertNotSame( '', get_echo( array( new PropertySchema(), 'print_schema' ) ) );
		$this->assertSame( $before, get_num_queries() );
	}

	/**
	 * Opens the page of a property the way the template loader does.
	 *
	 * @param int    $post_id Property ID.
	 * @param string $head    Set to the head of the page.
	 * @return array<string, array<string, mixed>> Data by type.
	 *
	 * @phpstan-impure
	 */
	private function open( int $post_id, string &$head = '' ): array {
		$this->go_to( (string) get_permalink( $post_id ) );
		$this->assertSame( $post_id, get_queried_object_id() );
		get_single_template();
		get_the_block_template_html();
		$head = get_echo( 'wp_head' );

		return $this->read( $head );
	}

	/**
	 * Reads the structured data the way a browser finds it: to the first closing tag.
	 *
	 * @param string $html Head of a page.
	 * @return array<string, array<string, mixed>> Data by type.
	 */
	private function read( string $html ): array {
		if ( 0 === preg_match_all( '/<script type="application\/ld\+json">(.*?)<\/script/s', $html, $matches ) ) {
			return array();
		}

		$this->assertCount( 1, $matches[1] );
		// WordPress only guards the script tags.
		$this->assertStringNotContainsString( '<', $matches[1][0] );
		$data = json_decode( $matches[1][0], true, 512, JSON_THROW_ON_ERROR );
		$this->assertSame( 'https://schema.org', $data['@context'] );

		return array_column( $data['@graph'], null, '@type' );
	}

	/**
	 * Sets the permalinks and registers the addresses of the plugin again.
	 *
	 * @param string $structure Permalink structure.
	 * @return void
	 */
	private function use_permalinks( string $structure ): void {
		$this->set_permalink_structure( $structure );

		foreach ( array( new PropertyType(), new Location(), new Agency() ) as $taxonomy ) {
			$taxonomy->register_taxonomy();
		}

		( new Property() )->register_post_type();
		flush_rewrite_rules( false );
	}

	/**
	 * Creates a property with all the fields of the data.
	 *
	 * @param array<string, int|bool> $meta Meta values by key.
	 * @param array<string, string>   $args Post fields.
	 * @return int
	 */
	private function create_property( array $meta = array(), array $args = array() ): int {
		$post_id = self::factory()->post->create(
			$args + array(
				'post_type'     => Property::POST_TYPE,
				'post_title'    => 'Flat "A" &amp; Co',
				'post_date'     => '2026-12-01 10:00:00',
				'post_date_gmt' => '2026-12-01 10:00:00',
				'meta_input'    => $meta + array(
					MetaKey::Price->value   => 85000,
					MetaKey::Area->value    => 54.5,
					MetaKey::Rooms->value   => 2,
					MetaKey::Floor->value   => 5,
					MetaKey::Address->value => 'Khoryva St, 1 "A"',
				),
			)
		);

		wp_set_object_terms( $post_id, $this->locations['podilskyi'], Location::TAXONOMY );
		wp_set_object_terms( $post_id, $this->create_term( PropertyType::TAXONOMY, 'Apartment' ), PropertyType::TAXONOMY );
		wp_set_object_terms( $post_id, $this->create_term( Agency::TAXONOMY, 'Best & Co' ), Agency::TAXONOMY );

		return $post_id;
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
		$term = get_term_by( 'slug', sanitize_title( $name ), $taxonomy );

		return $term ? $term->term_id : self::factory()->term->create(
			array(
				'taxonomy' => $taxonomy,
				'name'     => $name,
				'parent'   => $city,
			)
		);
	}
}
