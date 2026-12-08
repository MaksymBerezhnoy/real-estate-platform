<?php
/**
 * Tests for the property grid block template.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Blocks;

use MB\RealEstate\Grid\GridImageSizes;
use MB\RealEstate\PostTypes\Property;
use WP_Block;
use WP_Block_Type;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Property grid block tests. They render the source templates of the grid and the card, so no build is needed.
 */
final class PropertyGridBlockTest extends WP_UnitTestCase {

	private const BLOCKS = array( 'property-grid', 'property-card' );

	/**
	 * Built blocks replaced by the source ones.
	 *
	 * @var list<WP_Block_Type>
	 */
	private array $replaced = array();

	/**
	 * Registers the source blocks.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$registry = WP_Block_Type_Registry::get_instance();

		foreach ( self::BLOCKS as $directory ) {
			$path     = __DIR__ . "/../../../blocks/$directory";
			$metadata = wp_json_file_decode( "$path/block.json", array( 'associative' => true ) );

			if ( $registry->is_registered( $metadata['name'] ) ) {
				$this->replaced[] = $registry->unregister( $metadata['name'] );
			}

			$registry->register(
				$metadata['name'],
				array(
					'attributes'        => $metadata['attributes'] ?? array(),
					'uses_context'      => $metadata['usesContext'] ?? array(),
					'skip_inner_blocks' => 'property-grid' === $directory,
					// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- The template reads the parameters.
					'render_callback'   => static function ( array $attributes, string $content, WP_Block $block ) use ( $path ): string {
						ob_start();
						require "$path/render.php";
						return (string) ob_get_clean();
					},
				)
			);
		}
	}

	/**
	 * Puts the built blocks back.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$registry = WP_Block_Type_Registry::get_instance();

		foreach ( self::BLOCKS as $directory ) {
			$registry->unregister( "mbre/$directory" );
		}

		array_map( array( $registry, 'register' ), $this->replaced );
		$this->replaced = array();

		parent::tear_down();
	}

	/**
	 * The saved template is repeated for each property, with or without inner blocks in the post.
	 *
	 * @return void
	 */
	public function test_card_is_rendered_for_each_property(): void {
		$this->create_properties( 2 );

		$saved = do_blocks( '<!-- wp:mbre/property-grid --><!-- wp:mbre/property-card {"className":"custom"} /--><!-- /wp:mbre/property-grid -->' );
		$empty = do_blocks( '<!-- wp:mbre/property-grid /-->' );

		foreach ( array( $saved, $empty ) as $html ) {
			$this->assertMatchesRegularExpression( '/^\s*<ul [^>]*class="[^"]*mbre-property-grid/', $html );
			$this->assertSame( 2, substr_count( $html, '<li class="mbre-property-grid__item"><article' ) );
			$this->assertMatchesRegularExpression( '/>Property 2<.*>Property 1</s', $html );
		}

		$this->assertSame( array( 2, 0 ), array( substr_count( $saved, 'custom' ), substr_count( $empty, 'custom' ) ) );
	}

	/**
	 * Attributes choose the number, the heading level and the photo width; unusable values fall back to safe ones.
	 *
	 * @return void
	 */
	public function test_attributes(): void {
		$this->create_properties( 10 );

		$default = do_blocks( '<!-- wp:mbre/property-grid /-->' );
		$custom  = do_blocks( '<!-- wp:mbre/property-grid {"align":"","count":3,"headingLevel":2} /-->' );

		$this->assertSame( array( 8, 8 ), array( substr_count( $default, '<article' ), substr_count( $default, '<h3' ) ) );
		$this->assertSame( array( 3, 3 ), array( substr_count( $custom, '<article' ), substr_count( $custom, '<h2' ) ) );
		$this->assertStringContainsString( GridImageSizes::for_align( 'wide' ) . '"', $default );
		$this->assertStringContainsString( GridImageSizes::for_align( '' ) . '"', $custom );
		$this->assertSame( 1, substr_count( do_blocks( '<!-- wp:mbre/property-grid {"count":-1,"sort":"rand"} /-->' ), '<article' ) );
	}

	/**
	 * The number of queries does not grow with the number of cards.
	 *
	 * @return void
	 */
	public function test_queries_do_not_depend_on_the_count(): void {
		$this->create_properties( 10 );

		$this->assertSame( $this->count_queries( 2 ), $this->count_queries( 10 ) );
	}

	/**
	 * Nothing is printed without properties.
	 *
	 * @return void
	 */
	public function test_no_output_without_properties(): void {
		$this->assertSame( '', trim( do_blocks( '<!-- wp:mbre/property-grid /-->' ) ) );
	}

	/**
	 * Counts the queries of a grid with a cold cache.
	 *
	 * @param int $count Number of properties.
	 * @return int
	 */
	private function count_queries( int $count ): int {
		wp_cache_flush();
		$before = get_num_queries();
		$html   = do_blocks( "<!-- wp:mbre/property-grid {\"count\":$count} /-->" );

		$this->assertSame( $count, substr_count( $html, '<img' ) );

		return get_num_queries() - $before;
	}

	/**
	 * Creates published properties with a cover, oldest first.
	 *
	 * @param int $count Number of properties.
	 * @return void
	 */
	private function create_properties( int $count ): void {
		for ( $day = 1; $day <= $count; $day++ ) {
			$post_id  = self::factory()->post->create(
				array(
					'post_type'  => Property::POST_TYPE,
					'post_title' => "Property $day",
					'post_date'  => sprintf( '2024-01-%02d 12:00:00', $day ),
				)
			);
			$photo_id = self::factory()->attachment->create(
				array(
					'file'           => 'cover.jpg',
					'post_parent'    => $post_id,
					'post_mime_type' => 'image/jpeg',
				)
			);
			update_post_meta( $post_id, '_thumbnail_id', $photo_id );
		}
	}
}
