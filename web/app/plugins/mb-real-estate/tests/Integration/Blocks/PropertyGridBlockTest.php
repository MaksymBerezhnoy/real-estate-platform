<?php
/**
 * Tests for the property grid block template.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Blocks;

use MB\RealEstate\Blocks\BlockFinder;
use MB\RealEstate\Blocks\BlockRegistrar;
use MB\RealEstate\Grid\GridImageSizes;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use WP_Block_Type;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Property grid block tests. They render the source templates of the grid and the card, so no build is needed.
 */
final class PropertyGridBlockTest extends WP_UnitTestCase {

	private const BLOCKS = array( 'mbre/property-grid', 'mbre/property-card' );

	private const CARD = '<!-- wp:mbre/property-card {"className":"custom"} /-->';

	/**
	 * Built blocks replaced by the source ones.
	 *
	 * @var list<WP_Block_Type>
	 */
	private array $replaced = array();

	/**
	 * Registers the source blocks the way the plugin registers the built ones.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$registry = WP_Block_Type_Registry::get_instance();

		foreach ( self::BLOCKS as $name ) {
			if ( $registry->is_registered( $name ) ) {
				$this->replaced[] = $registry->unregister( $name );
			}
		}

		( new BlockRegistrar( new BlockFinder( __DIR__ . '/../../../blocks' ) ) )->register_blocks();
	}

	/**
	 * Puts the built blocks back.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$registry = WP_Block_Type_Registry::get_instance();

		array_map( array( $registry, 'unregister' ), self::BLOCKS );
		array_map( array( $registry, 'register' ), $this->replaced );
		$this->replaced = array();

		parent::tear_down();
	}

	/**
	 * Only the grid renders its inner blocks itself.
	 *
	 * @return void
	 */
	public function test_only_the_grid_skips_inner_blocks(): void {
		$registry = WP_Block_Type_Registry::get_instance();

		$this->assertTrue( get_object_vars( $registry->get_registered( 'mbre/property-grid' ) )['skip_inner_blocks'] );
		$this->assertEmpty( get_object_vars( $registry->get_registered( 'mbre/property-card' ) )['skip_inner_blocks'] ?? null );
	}

	/**
	 * The saved card is repeated for each property inside a list.
	 *
	 * @return void
	 */
	public function test_saved_card_is_rendered_for_each_property(): void {
		$this->create_properties( 2 );

		$html = $this->render( '', self::CARD );

		$this->assertMatchesRegularExpression( '/^<div [^>]*class="[^"]*mbre-property-grid[ "][^>]*>\s*<ul class="mbre-property-grid__list" role="list">/', $html );
		$this->assertSame( 2, substr_count( $html, '<li class="mbre-property-grid__item"><article class="mbre-property-card custom' ) );
		$this->assertMatchesRegularExpression( '/>Property 2<.*>Property 1</s', $html );
	}

	/**
	 * A grid without inner blocks, such as the editor preview, shows default cards.
	 *
	 * @return void
	 */
	public function test_default_card(): void {
		$this->create_properties( 2 );

		$html = $this->render();

		$this->assertSame( 2, substr_count( $html, '<article' ) );
		$this->assertStringNotContainsString( 'custom', $html );
	}

	/**
	 * Inner blocks other than the card are ignored.
	 *
	 * @return void
	 */
	public function test_only_cards_are_rendered(): void {
		$this->create_properties( 2 );
		$note = '<!-- wp:paragraph --><p>Note</p><!-- /wp:paragraph -->';

		foreach ( array( $note, $note . self::CARD ) as $inner_blocks ) {
			$html = $this->render( '', $inner_blocks );

			$this->assertSame( 2, substr_count( $html, '<article' ) );
			$this->assertStringNotContainsString( 'Note', $html );
		}
	}

	/**
	 * The count is eight by default and never below one.
	 *
	 * @return void
	 */
	public function test_count(): void {
		$this->create_properties( 10 );

		$this->assertSame( 8, substr_count( $this->render(), '<article' ) );
		$this->assertSame( 3, substr_count( $this->render( '{"count":3}' ), '<article' ) );
		$this->assertSame( 1, substr_count( $this->render( '{"count":-1}' ), '<article' ) );
	}

	/**
	 * The sort attribute reaches the query; an unknown order means newest first.
	 *
	 * @return void
	 */
	public function test_sort(): void {
		$this->create_properties( 2 );

		$this->assertMatchesRegularExpression( '/>Property 1<.*>Property 2</s', $this->render( '{"sort":"price-asc"}' ) );
		$this->assertMatchesRegularExpression( '/>Property 2<.*>Property 1</s', $this->render( '{"sort":"rand"}' ) );
	}

	/**
	 * The grid sets the heading level and the photo width of its cards.
	 *
	 * @return void
	 */
	public function test_card_context(): void {
		$this->create_properties( 1 );

		$default = $this->render();
		$custom  = $this->render( '{"align":"","headingLevel":2}' );

		$this->assertStringContainsString( '<h3', $default );
		$this->assertStringContainsString( GridImageSizes::for_align( 'wide' ) . '"', $default );
		$this->assertStringContainsString( '<h2', $custom );
		$this->assertStringContainsString( GridImageSizes::for_align( '' ) . '"', $custom );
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
	 * Without properties only the wrapper is printed.
	 *
	 * @return void
	 */
	public function test_wrapper_without_properties(): void {
		$this->assertMatchesRegularExpression( '/^<div [^>]*mbre-property-grid[^>]*>\s*<\/div>$/', $this->render() );
	}

	/**
	 * Renders a grid.
	 *
	 * @param string $attributes   Attributes as JSON.
	 * @param string $inner_blocks Markup of the inner blocks.
	 * @return string
	 */
	private function render( string $attributes = '', string $inner_blocks = '' ): string {
		return trim( do_blocks( "<!-- wp:mbre/property-grid $attributes -->$inner_blocks<!-- /wp:mbre/property-grid -->" ) );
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
		$html   = $this->render( "{\"count\":$count}" );

		$this->assertSame( $count, substr_count( $html, '<img' ) );

		return get_num_queries() - $before;
	}

	/**
	 * Creates published properties with a cover, oldest and cheapest first.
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
					'meta_input' => array( MetaKey::Price->value => $day * 1000 ),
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
