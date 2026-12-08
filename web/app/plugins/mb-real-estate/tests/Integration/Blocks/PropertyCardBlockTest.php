<?php
/**
 * Tests for the property card block template.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Blocks;

use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use WP_Block;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Property card block tests. They render the source template, so no build is needed.
 */
final class PropertyCardBlockTest extends WP_UnitTestCase {

	private const BLOCK_PATH = __DIR__ . '/../../../blocks/property-card';

	/**
	 * An apartment card links to the property and shows its photo and parameters.
	 *
	 * @return void
	 */
	public function test_apartment_card(): void {
		$post_id = $this->create_property(
			array(
				MetaKey::Price->value         => 118_000,
				MetaKey::PreviousPrice->value => 125_000,
				MetaKey::Area->value          => 62,
				MetaKey::Rooms->value         => 2,
				MetaKey::Floor->value         => 5,
				MetaKey::FloorsTotal->value   => 9,
				MetaKey::Address->value       => 'Nyzhnii Val Street, 20',
			)
		);
		$this->add_cover( $post_id );

		$html = $this->render( $post_id );

		$this->assertStringContainsString( 'href="' . esc_url( get_permalink( $post_id ) ) . '"', $html );
		$this->assertSame( 1, substr_count( $html, '<a ' ) );
		$this->assertMatchesRegularExpression( '/<img [^>]*cover\.jpg[^>]*alt="Photo: Flat"/', $html );
		$this->assertStringContainsString( 'mbre-property-card__badge--price-reduced">Price reduced<', $html );

		foreach ( array( '1 photo', "\$118\u{00A0}000", "\$1\u{00A0}903 per m²", '2 rooms', '62 m²', '5/9 fl.', 'Nyzhnii Val Street, 20' ) as $text ) {
			$this->assertStringContainsString( $text, $html );
		}
	}

	/**
	 * A house without photos shows its floors and a placeholder, and leaves out what is unknown.
	 *
	 * @return void
	 */
	public function test_house_card_without_photos(): void {
		$html = $this->render( $this->create_property( array( MetaKey::FloorsTotal->value => 2 ) ) );

		$this->assertStringContainsString( '2 floors', $html );
		$this->assertStringContainsString( 'mbre-property-card__placeholder', $html );

		foreach ( array( '<img', '__photos', '__badge', '__price', 'rooms', 'm²' ) as $text ) {
			$this->assertStringNotContainsString( $text, $html );
		}

		$this->assertDoesNotMatchRegularExpression( '/<(span|p|ul)\b[^>]*>\s*<\/\1>/', $html );
		$this->assertDoesNotMatchRegularExpression( '/<(span|p|ul)\b[^>]*>\s*<\/\1>/', $this->render( $this->create_property( array( MetaKey::Price->value => 100 ) ) ) );
	}

	/**
	 * WordPress decides how covers load: the first ones in the main loop are eager, all others lazy.
	 *
	 * @return void
	 */
	public function test_cover_loading_is_left_to_wordpress(): void {
		global $wp_query;

		$post_id = $this->create_property();
		$this->add_cover( $post_id );

		$outside = $this->render( $post_id );

		$this->assertStringContainsString( 'loading="lazy"', $outside );
		$this->assertStringNotContainsString( 'fetchpriority', $outside );

		// Both counters live for the whole request, so earlier tests may have moved them.
		wp_high_priority_element_flag( true );
		wp_increase_content_media_count( -wp_increase_content_media_count( 0 ) );
		$wp_query->in_the_loop = true;

		$first = $this->render( $post_id );

		$this->assertStringContainsString( 'fetchpriority="high"', $first );
		$this->assertStringNotContainsString( 'loading="lazy"', $first );

		wp_increase_content_media_count( wp_omit_loading_attr_threshold() );

		$this->assertStringContainsString( 'loading="lazy"', $this->render( $post_id ) );
	}

	/**
	 * The surrounding block sets the heading level; an unusable level falls back to h3.
	 *
	 * @return void
	 */
	public function test_heading_level_comes_from_the_context(): void {
		$post_id = $this->create_property();

		$this->assertMatchesRegularExpression( '/<h2 class="mbre-property-card__title">.*<\/h2>/s', $this->render( $post_id, array( 'mbre/headingLevel' => 2 ) ) );
		$this->assertStringContainsString( '<h3 class="mbre-property-card__title">', $this->render( $post_id ) );

		foreach ( array( 1, 7, 'script' ) as $level ) {
			$this->assertStringContainsString( '<h3 class="mbre-property-card__title">', $this->render( $post_id, array( 'mbre/headingLevel' => $level ) ) );
		}
	}

	/**
	 * The surrounding block tells the browser how wide the cover is; WordPress decides otherwise.
	 *
	 * @return void
	 */
	public function test_cover_sizes_come_from_the_context(): void {
		$post_id = $this->create_property();
		$this->add_cover( $post_id );

		$this->assertMatchesRegularExpression( '/ sizes="(auto, )?50vw"/', $this->render( $post_id, array( 'mbre/imageSizes' => '50vw' ) ) );

		foreach ( array( null, '', array( '50vw' ) ) as $unusable ) {
			$this->assertMatchesRegularExpression( '/ sizes="(auto, )?\(max-width: 768px\) 100vw, 768px"/', $this->render( $post_id, array( 'mbre/imageSizes' => $unusable ) ) );
		}
	}

	/**
	 * Special characters in stored values are escaped.
	 *
	 * @return void
	 */
	public function test_output_is_escaped(): void {
		$post_id = $this->create_property( array(), array( 'post_title' => 'Flat &lt;script&gt; & &quot;terrace&quot;' ) );

		// Saved past the sanitize callback, the way a direct database write would.
		remove_all_filters( 'sanitize_post_meta_' . MetaKey::Address->value . '_for_' . Property::POST_TYPE );
		update_post_meta( $post_id, MetaKey::Address->value, '<script>alert(1)</script>' );

		$this->add_cover( $post_id );

		$html = $this->render( $post_id );

		$this->assertStringNotContainsString( '<script', $html );
		$this->assertMatchesRegularExpression( '/ alt="Photo: Flat &lt;script&gt; &amp; [^"<>]*terrace[^"<>]*"/', $html );
		$this->assertStringContainsString( 'Flat &lt;script&gt; &amp; ', $html );
		$this->assertStringContainsString( '&lt;script&gt;alert(1)&lt;/script&gt;', $html );
	}

	/**
	 * A sold property shows the sold badge instead of any other.
	 *
	 * @return void
	 */
	public function test_sold_card(): void {
		$html = $this->render(
			$this->create_property(
				array(
					MetaKey::Price->value         => 100,
					MetaKey::PreviousPrice->value => 120,
					MetaKey::Sold->value          => true,
				)
			)
		);

		$this->assertMatchesRegularExpression( '/<article class="[^"]*mbre-property-card--sold/', $html );
		$this->assertStringContainsString( 'mbre-property-card__badge--sold">Sold<', $html );
		$this->assertStringNotContainsString( 'Price reduced', $html );
	}

	/**
	 * Nothing is printed without a published property.
	 *
	 * @return void
	 */
	public function test_no_output_without_a_published_property(): void {
		$this->assertSame( '', $this->render( null ) );
		$this->assertSame( '', $this->render( self::factory()->post->create() ) );
		$this->assertSame( '', $this->render( $this->create_property( array(), array( 'post_status' => 'draft' ) ) ) );
	}

	/**
	 * Creates a property published long ago.
	 *
	 * @param array<string, mixed> $meta Meta values by key.
	 * @param array<string, mixed> $args Post fields.
	 * @return int
	 */
	private function create_property( array $meta = array(), array $args = array() ): int {
		return self::factory()->post->create(
			$args + array(
				'post_type'  => Property::POST_TYPE,
				'post_title' => 'Flat',
				'post_date'  => '2024-01-15 12:00:00',
				'meta_input' => $meta,
			)
		);
	}

	/**
	 * Gives a property a cover photo large enough to be a priority image.
	 *
	 * @param int $post_id Property ID.
	 * @return void
	 */
	private function add_cover( int $post_id ): void {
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
				'width'  => 768,
				'height' => 512,
				'sizes'  => array(
					'medium' => array(
						'file'   => 'cover-300x200.jpg',
						'width'  => 300,
						'height' => 200,
					),
				),
			)
		);
		update_post_meta( $post_id, '_thumbnail_id', $photo_id );
	}

	/**
	 * Renders the source template with the context that block.json asks for.
	 *
	 * @param int|null             $post_id Post in the block context, null for no post.
	 * @param array<string, mixed> $context Other context values.
	 * @return string
	 */
	private function render( ?int $post_id, array $context = array() ): string {
		$metadata = wp_json_file_decode( self::BLOCK_PATH . '/block.json', array( 'associative' => true ) );
		$template = self::BLOCK_PATH . '/' . remove_block_asset_path_prefix( $metadata['render'] );
		$registry = new WP_Block_Type_Registry();

		$registry->register(
			$metadata['name'],
			array(
				'uses_context'    => $metadata['usesContext'],
				// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- The template reads the parameters.
				'render_callback' => static function ( array $attributes, string $content, WP_Block $block ) use ( $template ): string {
					ob_start();
					require $template;
					return (string) ob_get_clean();
				},
			)
		);

		$block = new WP_Block( array( 'blockName' => $metadata['name'] ), null === $post_id ? $context : array( 'postId' => $post_id ) + $context, $registry );

		return $block->render();
	}
}
