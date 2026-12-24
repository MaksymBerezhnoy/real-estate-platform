<?php
/**
 * Tests for the preview of a link in messengers and social networks.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Seo;

use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexLanguage;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use MB\RealEstate\Tests\Integration\Blocks\SourceBlocks;
use MB\RealEstate\Tests\Integration\Theme\ProjectTheme;
use WP_HTML_Tag_Processor;
use WP_UnitTestCase;

/**
 * Social tags tests. Pages are opened by their address and rendered from the theme's templates.
 */
final class SocialTagsTest extends WP_UnitTestCase {

	use SourceBlocks;

	private const CATALOG = 'http://example.org/properties/';

	/**
	 * Turns on the theme, the source blocks and the archive address.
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
		$_GET = array();
		wp_dequeue_style( 'mbre-property' );
		wp_deregister_style( 'mbre-property' );
		ProjectTheme::deactivate();
		$this->set_permalink_structure( '' );
		parent::tear_down();
		wp_clean_theme_json_cache();
	}

	/**
	 * A property shows its cover, title, price and address.
	 *
	 * @return void
	 */
	public function test_property(): void {
		$post_id = $this->create_property();
		$this->go_to( get_permalink( $post_id ) );

		$this->assertSame(
			array(
				'og:site_name'    => get_bloginfo( 'name' ),
				'og:locale'       => 'en_US',
				'og:type'         => 'article',
				// WordPress makes the quotes of a title typographic.
				'og:title'        => 'Flat & “garden”',
				'og:description'  => "For sale: 2 rooms, \$85\u{00A0}000, Khoryva St, 1.",
				'og:url'          => get_permalink( $post_id ),
				'og:image'        => wp_upload_dir()['baseurl'] . '/cover-1536x1024.jpg',
				'og:image:width'  => '1536',
				'og:image:height' => '1024',
				'og:image:alt'    => 'Photo: Flat & “garden”',
				'twitter:card'    => 'summary_large_image',
			),
			$this->read_tags()
		);
	}

	/**
	 * The title has the same quotes, apostrophes and spelling as in the tab of the browser.
	 *
	 * @return void
	 */
	public function test_typography_of_the_title(): void {
		$post_id = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Page',
			)
		);
		add_filter( 'document_title_parts', static fn ( array $parts ): array => array( 'title' => 'Solom\'ianskyi: "garden" & Wordpress' ) + $parts );
		$this->go_to( get_permalink( $post_id ) );
		$title = $this->read_tags()['og:title'];

		$this->assertSame( 'Solom’ianskyi: “garden” & WordPress', $title );
		$this->assertSame( $title . ' – ' . get_bloginfo( 'name' ), html_entity_decode( wp_get_document_title(), ENT_QUOTES | ENT_HTML5 ) );
	}

	/**
	 * A small cover has no large size, so it goes as it is.
	 *
	 * @return void
	 */
	public function test_small_cover(): void {
		$post_id = $this->create_property();
		wp_update_attachment_metadata(
			(int) get_post_thumbnail_id( $post_id ),
			array(
				'file'   => 'cover.jpg',
				'width'  => 900,
				'height' => 600,
			)
		);
		$this->go_to( get_permalink( $post_id ) );

		$this->assertSame( array( wp_upload_dir()['baseurl'] . '/cover.jpg', '900', '600' ), $this->image() );
	}

	/**
	 * Not every messenger shows WebP, so a cover with WebP sizes goes as the JPEG file of the photo.
	 *
	 * @return void
	 */
	public function test_cover_with_webp_sizes(): void {
		$post_id  = $this->create_property();
		$photo_id = (int) get_post_thumbnail_id( $post_id );
		$metadata = wp_get_attachment_metadata( $photo_id );

		$metadata['sizes']['1536x1536'] = array(
			'file'      => 'cover-1536x1024.webp',
			'width'     => 1536,
			'height'    => 1024,
			'mime-type' => 'image/webp',
		);
		wp_update_attachment_metadata( $photo_id, $metadata );
		$this->go_to( get_permalink( $post_id ) );

		$this->assertSame( array( wp_upload_dir()['baseurl'] . '/cover.jpg', '1920', '1280' ), $this->image() );
	}

	/**
	 * A property without a cover, and one with a password, gets the photo of the theme. The password hides the fields too.
	 *
	 * @return void
	 */
	public function test_property_that_shows_no_cover(): void {
		$post_id = $this->create_property();
		wp_update_post(
			array(
				'ID'            => $post_id,
				'post_password' => 'secret',
			)
		);
		$this->go_to( get_permalink( $post_id ) );
		$this->assertSame( $this->theme_image(), $this->image() );
		$this->assertArrayNotHasKey( 'og:description', $this->read_tags() );

		$this->go_to( get_permalink( self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) ) ) );
		$this->assertSame( $this->theme_image(), $this->image() );
	}

	/**
	 * The catalog repeats its title, description and canonical address. A filtered page has no address, so a shared link keeps its filters.
	 *
	 * @return void
	 */
	public function test_catalog(): void {
		$district = $this->create_catalog();

		$this->open_catalog( self::CATALOG . "?mbre_page=1&mbre_district=$district" );
		$tags = $this->read_tags();
		$this->assertSame( 'website', $tags['og:type'] );
		$this->assertSame( 'Real estate for sale in Kyiv: Podilskyi', $tags['og:title'] );
		$this->assertSame( 'Podilskyi, Kyiv: 21 properties for sale. Apartments and houses with prices and photos.', $tags['og:description'] );
		$this->assertSame( self::CATALOG . "?mbre_district=$district", $tags['og:url'] );
		$this->assertSame( $this->theme_image(), $this->image() );

		$this->open_catalog( self::CATALOG . '?mbre_page=2' );
		$this->assertSame( 'Real estate for sale in Kyiv – Page 2', $this->read_tags()['og:title'] );

		$this->open_catalog( self::CATALOG . '?mbre_rooms=2' );
		$tags = $this->read_tags();
		$this->assertSame( 'Real estate for sale in Kyiv', $tags['og:title'] );
		$this->assertArrayNotHasKey( 'og:url', $tags );
		$this->assertArrayNotHasKey( 'og:description', $tags );
	}

	/**
	 * The home page and a usual page have the same description and address as for search engines.
	 *
	 * @return void
	 */
	public function test_other_pages(): void {
		update_option( 'blogdescription', 'Flats in Kyiv' );
		$this->go_to( home_url( '/' ) );
		$tags = $this->read_tags();
		$this->assertSame( array( 'website', home_url( '/' ) ), array( $tags['og:type'], $tags['og:url'] ) );
		$this->assertSame( get_bloginfo( 'name' ) . ' – Flats in Kyiv', $tags['og:title'] );
		$this->assertStringStartsWith( 'Apartments and houses for sale in Kyiv from', $tags['og:description'] );
		$this->assertSame( $this->theme_image(), $this->image() );
		// The photo of the theme says nothing about the page.
		$this->assertArrayNotHasKey( 'og:image:alt', $tags );

		$page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'About',
				'post_excerpt' => 'About us',
			)
		);
		$this->go_to( get_permalink( $page_id ) );
		$tags = $this->read_tags();
		$this->assertSame( array( 'article', 'About', 'About us', get_permalink( $page_id ) ), array( $tags['og:type'], $tags['og:title'], $tags['og:description'], $tags['og:url'] ) );
	}

	/**
	 * A page that does not exist has no preview.
	 *
	 * @return void
	 */
	public function test_missing_page(): void {
		$this->go_to( home_url( '/no-such-page/' ) );
		$this->assertTrue( is_404() );
		$this->assertSame( array(), $this->read_tags() );
	}

	/**
	 * Another theme may have no photo for the preview.
	 *
	 * @return void
	 */
	public function test_theme_without_a_photo(): void {
		remove_all_filters( 'mbre_social_image' );
		$this->go_to( home_url( '/' ) );
		$tags = $this->read_tags();

		$this->assertSame( 'summary', $tags['twitter:card'] );
		$this->assertArrayNotHasKey( 'og:image', $tags );
	}

	/**
	 * The blocks of the page have read the property and its cover, so the head takes no query.
	 *
	 * @return void
	 */
	public function test_property_tags_take_no_query(): void {
		$post_id = $this->create_property();
		$this->go_to( get_permalink( $post_id ) );
		// The first head saves options of WordPress. Then only the property and its cover are forgotten.
		$this->read_tags();
		clean_post_cache( (int) get_post_thumbnail_id( $post_id ) );
		clean_post_cache( $post_id );
		$this->go_to( get_permalink( $post_id ) );
		get_single_template();
		get_the_block_template_html();

		// Not to the end of the head: WordPress looks there for an option of its own.
		$counts = array();
		$count  = static function () use ( &$counts ): void {
			$counts[] = get_num_queries();
		};
		add_action( 'wp_head', $count, 0 );
		add_action( 'wp_head', $count, 3 );

		$this->assertSame( wp_upload_dir()['baseurl'] . '/cover-1536x1024.jpg', $this->read_tags()['og:image'] );
		$this->assertCount( 2, $counts );
		$this->assertSame( $counts[0], $counts[1] );
	}

	/**
	 * The size of the photo of the theme is the one of its file.
	 *
	 * @return void
	 */
	public function test_photo_of_the_theme(): void {
		list( $url, $width, $height ) = $this->theme_image();
		$size                         = getimagesize( get_theme_file_path( 'assets/images/' . basename( $url ) ) );

		$this->assertIsArray( $size );
		$this->assertSame( array( $width, $height, 'image/jpeg' ), array( (string) $size[0], (string) $size[1], $size['mime'] ) );
	}

	/**
	 * Returns the photo that the theme gives for the preview.
	 *
	 * @return string[] Address, width and height.
	 */
	private function theme_image(): array {
		return array( get_theme_file_uri( 'assets/images/social-kyiv-podil.jpg' ), '1200', '630' );
	}

	/**
	 * Returns the image of the preview.
	 *
	 * @return array<string|null> Address, width and height.
	 */
	private function image(): array {
		$tags = $this->read_tags();

		return array( $tags['og:image'] ?? null, $tags['og:image:width'] ?? null, $tags['og:image:height'] ?? null );
	}

	/**
	 * Prints the head and reads the tags of the preview. None of them may come twice.
	 *
	 * @return array<string, string> Values by name.
	 */
	private function read_tags(): array {
		$tags  = new WP_HTML_Tag_Processor( get_echo( 'wp_head' ) );
		$found = array();

		while ( $tags->next_tag( array( 'tag_name' => 'meta' ) ) ) {
			$name = (string) ( $tags->get_attribute( 'property' ) ?? $tags->get_attribute( 'name' ) );

			if ( str_starts_with( $name, 'og:' ) || str_starts_with( $name, 'twitter:' ) ) {
				$this->assertArrayNotHasKey( $name, $found );
				$found[ $name ] = (string) $tags->get_attribute( 'content' );
			}
		}

		return $found;
	}

	/**
	 * Opens a page of the catalog the way the template loader does.
	 *
	 * @param string $url Address.
	 * @return void
	 */
	private function open_catalog( string $url ): void {
		$this->go_to( $url );
		$GLOBALS['wp_actions']['template_redirect'] = 1; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Running the action would redirect.
		get_post_type_archive_template();
		get_the_block_template_html();
	}

	/**
	 * Creates 21 properties of one district, a page and one more, and fills the search index.
	 *
	 * @return int District ID.
	 */
	private function create_catalog(): int {
		$city     = self::factory()->term->create( array( 'taxonomy' => Location::TAXONOMY ) );
		$district = self::factory()->term->create(
			array(
				'taxonomy' => Location::TAXONOMY,
				'name'     => 'Podilskyi',
				'parent'   => $city,
			)
		);
		$ids      = self::factory()->post->create_many( 21, array( 'post_type' => Property::POST_TYPE ) );

		foreach ( $ids as $post_id ) {
			wp_set_object_terms( $post_id, $district, Location::TAXONOMY );
		}

		$table = new IndexTable();
		$this->assertTrue( $table->write( $table->name(), ( new RowBuilder( new IndexLanguage() ) )->build_many( $ids ) ) );
		( new IndexState() )->mark_complete( microtime( true ) );

		return $district;
	}

	/**
	 * Creates a property with a cover.
	 *
	 * @return int
	 */
	private function create_property(): int {
		$post_id  = self::factory()->post->create(
			array(
				'post_type'  => Property::POST_TYPE,
				'post_title' => 'Flat & "garden"',
				'meta_input' => array(
					MetaKey::Price->value   => 85000,
					MetaKey::Rooms->value   => 2,
					MetaKey::Address->value => 'Khoryva St, 1',
				),
			)
		);
		$photo_id = self::factory()->attachment->create(
			array(
				'file'           => 'cover.jpg',
				'post_parent'    => $post_id,
				'post_mime_type' => 'image/jpeg',
			)
		);
		wp_update_attachment_metadata(
			$photo_id,
			array(
				'file'   => 'cover.jpg',
				'width'  => 1920,
				'height' => 1280,
				'sizes'  => array(
					'1536x1536' => array(
						'file'      => 'cover-1536x1024.jpg',
						'width'     => 1536,
						'height'    => 1024,
						'mime-type' => 'image/jpeg',
					),
				),
			)
		);
		set_post_thumbnail( $post_id, $photo_id );

		return $post_id;
	}
}
