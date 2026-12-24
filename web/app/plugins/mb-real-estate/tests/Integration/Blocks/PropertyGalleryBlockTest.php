<?php
/**
 * Tests for the property gallery block.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Blocks;

use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use WP_Block;
use WP_HTML_Tag_Processor;
use WP_UnitTestCase;

/**
 * Property gallery block tests. They render the source block, so no build is needed.
 */
final class PropertyGalleryBlockTest extends WP_UnitTestCase {

	use SourceBlocks;

	/**
	 * Registers the source blocks.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->register_source_blocks();
	}

	/**
	 * Puts the built blocks back.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->restore_built_blocks();
		parent::tear_down();
	}

	/**
	 * At most five photos are tiles, and the last tile counts the rest only when there is a rest.
	 *
	 * @dataProvider data_photo_counts
	 *
	 * @param int    $count Number of photos.
	 * @param int    $tiles Expected number of tiles.
	 * @param string $more  Expected text over the last tile, empty for none.
	 * @return void
	 */
	public function test_tiles( int $count, int $tiles, string $more ): void {
		$html = $this->render( $this->create_property( $count ) );

		$this->assertCount( $tiles, $this->tags( $html, 'a' ) );
		$this->assertCount( $tiles, $this->tags( $html, 'img', 'mbre-property-gallery__image' ) );
		$this->assertSame( 0 === $count, str_contains( $html, 'mbre-property-gallery__placeholder' ) );
		$this->assertSame( $count > 0, str_contains( $html, '<dialog' ) );
		$this->assertSame( $count > 1, str_contains( $html, 'actions.showNext' ) );
		$this->assertSame( '' !== $more, str_contains( $html, '__more' ) );
		// A phone shows only the first photo, so that one says how many there are. Its link has a name already.
		$this->assertSame( $count > 1, str_contains( $html, "<span class=\"mbre-property-gallery__count\" aria-hidden=\"true\">$count photos</span>" ) );
		$this->assertStringContainsString( $more, $html );
	}

	/**
	 * Returns numbers of photos with the expected tiles.
	 *
	 * @return array<string, array{int, int, string}>
	 */
	public static function data_photo_counts(): array {
		return array(
			'no photos' => array( 0, 0, '' ),
			'one'       => array( 1, 1, '' ),
			'four'      => array( 4, 4, '' ),
			'five'      => array( 5, 5, '' ),
			'six'       => array( 6, 5, 'All 6 photos' ),
			'fifteen'   => array( 15, 5, 'All 15 photos' ),
		);
	}

	/**
	 * Without a script every tile opens its own full photo.
	 *
	 * @return void
	 */
	public function test_tiles_are_links_to_full_photos(): void {
		$links = $this->tags( $this->render( $this->create_property( 3 ) ), 'a' );

		$this->assertCount( 3, $links );

		foreach ( $links as $index => $link ) {
			$this->assertStringEndsWith( "/photo-$index.jpg", $link['href'] );
			$this->assertSame( (string) $index, $link['data-mbre-index'] );
		}
	}

	/**
	 * The browser loads the big photo first, the other tiles right after it and the photos of the viewer not at all.
	 *
	 * @return void
	 */
	public function test_loading(): void {
		$html   = $this->render( $this->create_property( 8 ) );
		$images = $this->tags( $html, 'img' );
		$big    = array_shift( $images );

		$this->assertSame( 'high', $big['fetchpriority'] );
		$this->assertArrayNotHasKey( 'loading', $big );
		$this->assertStringContainsString( '300w', $big['srcset'] );

		foreach ( array_slice( $images, 0, 4 ) as $small ) {
			// WordPress adds "auto" to the sizes of a lazy image, and then Chrome takes a file too small for the tile.
			$this->assertArrayNotHasKey( 'loading', $small );
			$this->assertStringNotContainsString( 'auto', $small['sizes'] );
			$this->assertArrayNotHasKey( 'fetchpriority', $small );
			$this->assertNotSame( $big['sizes'], $small['sizes'] );
			// A phone hides these tiles, but the browser downloads them: the smallest file is enough.
			$this->assertStringEndsWith( ', 1px', $small['sizes'] );
		}

		// The only other image is the template of the viewer, which has no address yet.
		$this->assertCount( 5, $images );
		$this->assertArrayNotHasKey( 'src', $images[4] );
		$this->assertArrayNotHasKey( 'srcset', $images[4] );
	}

	/**
	 * The badge follows the rules of the card.
	 *
	 * @return void
	 */
	public function test_badge(): void {
		$post_id = $this->create_property( 1 );
		$this->assertStringNotContainsString( '__badge', $this->render( $post_id ) );

		update_post_meta( $post_id, MetaKey::Price->value, 50_000 );
		update_post_meta( $post_id, MetaKey::PreviousPrice->value, 60_000 );
		$this->assertStringContainsString( '__badge--price-reduced">Price reduced<', $this->render( $post_id ) );

		update_post_meta( $post_id, MetaKey::Sold->value, true );
		$this->assertStringContainsString( '__badge--sold">Sold<', $this->render( $post_id ) );
	}

	/**
	 * The viewer knows the size of each file. A photo whose size WordPress does not know has none, not a zero.
	 *
	 * @return void
	 */
	public function test_viewer_gets_the_size_of_the_files(): void {
		$post_id = $this->create_property( 2 );
		wp_update_attachment_metadata( (int) get_post_thumbnail_id( $post_id ), array() );

		$photos = json_decode( $this->tags( $this->render( $post_id ), 'section' )[0]['data-wp-context'], true )['photos'];

		$this->assertSame( array( null, null ), array( $photos[0]['width'], $photos[0]['height'] ) );
		$this->assertSame( array( 1200, 800 ), array( $photos[1]['width'], $photos[1]['height'] ) );
	}

	/**
	 * A photo has its own alternative text or a numbered one, and neither can break out of the markup.
	 *
	 * @return void
	 */
	public function test_alternative_texts_are_escaped(): void {
		$post_id = $this->create_property( 2, array( 'post_title' => 'Flat "A" &amp; B' ) );
		$photos  = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_parent' => $post_id,
				'orderby'     => 'menu_order',
				'order'       => 'ASC',
			)
		);
		update_post_meta( $photos[0]->ID, '_wp_attachment_image_alt', 'Kitchen" onload="alert(1)' );

		$html   = $this->render( $post_id );
		$images = $this->tags( $html, 'img' );

		$this->assertSame( 'Photo 1 of 2: Kitchen" onload="alert(1)', $images[0]['alt'] );
		$this->assertArrayNotHasKey( 'onload', $images[0] );
		$this->assertSame( 'Photo 2 of 2: Flat "A" & B', $images[1]['alt'] );

		$context = json_decode( $this->tags( $html, 'section' )[0]['data-wp-context'], true );
		$this->assertSame( 'Photo 1 of 2: Kitchen" onload="alert(1)', $context['photos'][0]['label'] );
		$this->assertSame( 'Photo 2 of 2: Flat "A" & B', $context['photos'][1]['label'] );
	}

	/**
	 * Photos with one text are links with different names: the image is all that names a tile.
	 *
	 * @return void
	 */
	public function test_tiles_with_one_text_have_different_names(): void {
		$post_id = $this->create_property( 6 );

		foreach ( get_children( array( 'post_parent' => $post_id ) ) as $photo ) {
			update_post_meta( $photo->ID, '_wp_attachment_image_alt', 'Bedroom' );
		}

		$tiles = $this->tags( $this->render( $post_id ), 'img', 'mbre-property-gallery__image' );

		// The last tile is named by its text, "All 6 photos".
		$this->assertSame(
			array( 'Photo 1 of 6: Bedroom', 'Photo 2 of 6: Bedroom', 'Photo 3 of 6: Bedroom', 'Photo 4 of 6: Bedroom', '' ),
			array_column( $tiles, 'alt' )
		);
	}

	/**
	 * Nothing is printed for what visitors may not see.
	 *
	 * @return void
	 */
	public function test_hidden_properties(): void {
		$hidden = array(
			$this->create_property( 2, array( 'post_status' => 'draft' ) ),
			$this->create_property( 2, array( 'post_status' => 'private' ) ),
			$this->create_property( 2, array( 'post_password' => 'secret' ) ),
			$this->create_property( 2, array( 'post_type' => 'post' ) ),
			0,
			null,
		);

		// The current post of the loop must not stand in for a missing context.
		$GLOBALS['post'] = get_post( $this->create_property( 2 ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored by the test case.

		foreach ( $hidden as $post_id ) {
			$this->assertSame( '', trim( $this->render( $post_id ) ) );
		}
	}

	/**
	 * The password opens the photos.
	 *
	 * @return void
	 */
	public function test_entered_password(): void {
		$post_id = $this->create_property( 2, array( 'post_password' => 'secret' ) );
		add_filter( 'post_password_required', '__return_false' );

		$this->assertCount( 2, $this->tags( $this->render( $post_id ), 'a' ) );
	}

	/**
	 * The number of queries does not depend on the number of photos.
	 *
	 * @return void
	 */
	public function test_constant_number_of_queries(): void {
		$few  = $this->count_queries( $this->create_property( 5 ) );
		$many = $this->count_queries( $this->create_property( 15 ) );

		$this->assertGreaterThan( 0, $few );
		$this->assertSame( $few, $many );
	}

	/**
	 * Two galleries of one page share no IDs.
	 *
	 * @return void
	 */
	public function test_two_galleries_have_their_own_ids(): void {
		$post_id = $this->create_property( 2 );
		preg_match_all( '/ id="([^"]+)"/', $this->render( $post_id ) . $this->render( $post_id ), $matches );

		$this->assertCount( 2, $matches[1] );
		$this->assertSame( $matches[1], array_unique( $matches[1] ) );
	}

	/**
	 * Counts the queries of a gallery with cold caches.
	 *
	 * @param int $post_id Property ID.
	 * @return int
	 */
	private function count_queries( int $post_id ): int {
		wp_cache_flush();
		$before = get_num_queries();
		$this->assertNotSame( '', $this->render( $post_id ) );

		return get_num_queries() - $before;
	}

	/**
	 * Returns the attributes of every tag, the ones inside template elements included.
	 *
	 * @param string $html       Markup.
	 * @param string $name       Tag name.
	 * @param string $class_name Class the tag must have, empty for any.
	 * @return list<array<string, string>>
	 */
	private function tags( string $html, string $name, string $class_name = '' ): array {
		$processor = new WP_HTML_Tag_Processor( $html );
		$query     = array( 'tag_name' => $name ) + ( '' === $class_name ? array() : compact( 'class_name' ) );
		$tags      = array();

		while ( $processor->next_tag( $query ) ) {
			$attributes = array();

			foreach ( $processor->get_attribute_names_with_prefix( '' ) as $attribute ) {
				$attributes[ $attribute ] = (string) $processor->get_attribute( $attribute );
			}

			$tags[] = $attributes;
		}

		return $tags;
	}

	/**
	 * Creates a property with photos; the files do not exist.
	 *
	 * @param int                   $count Number of photos.
	 * @param array<string, string> $args  Post fields.
	 * @return int
	 */
	private function create_property( int $count, array $args = array() ): int {
		$post_id = self::factory()->post->create(
			$args + array(
				'post_type'  => Property::POST_TYPE,
				'post_title' => 'Flat',
				'post_date'  => '2024-01-15 12:00:00',
			)
		);

		for ( $index = 0; $index < $count; $index++ ) {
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
					'sizes'  => array(
						'medium' => array(
							'file'   => "photo-$index-300x200.jpg",
							'width'  => 300,
							'height' => 200,
						),
					),
				)
			);

			if ( 0 === $index ) {
				update_post_meta( $post_id, '_thumbnail_id', $photo_id );
			}
		}

		return $post_id;
	}

	/**
	 * Renders the block.
	 *
	 * @param int|null $post_id Post in the block context, null for no post.
	 * @return string
	 */
	private function render( ?int $post_id ): string {
		return ( new WP_Block( array( 'blockName' => 'mbre/property-gallery' ), null === $post_id ? array() : array( 'postId' => $post_id ) ) )->render();
	}
}
