<?php
/**
 * Tests for the property grid block template.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Blocks;

use MB\RealEstate\PostTypes\Property;
use WP_Block;
use WP_Block_Type;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Property grid block tests. They render the source template with a stub card, so no build is needed.
 */
final class PropertyGridBlockTest extends WP_UnitTestCase {

	private const BLOCK_PATH = __DIR__ . '/../../../blocks/property-grid';

	private const BLOCKS = array( 'mbre/property-grid', 'mbre/property-card' );

	/**
	 * Built blocks replaced by the test ones.
	 *
	 * @var list<WP_Block_Type>
	 */
	private array $replaced = array();

	/**
	 * Registers the source grid and a card that prints its context.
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

		$metadata = wp_json_file_decode( self::BLOCK_PATH . '/block.json', array( 'associative' => true ) );
		$template = self::BLOCK_PATH . '/' . remove_block_asset_path_prefix( $metadata['render'] );

		$registry->register(
			'mbre/property-grid',
			array(
				'attributes'        => $metadata['attributes'],
				'skip_inner_blocks' => true,
				// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- The template reads the parameters.
				'render_callback'   => static function ( array $attributes, string $content, WP_Block $block ) use ( $template ): string {
					ob_start();
					require $template;
					return (string) ob_get_clean();
				},
			)
		);
		$registry->register(
			'mbre/property-card',
			array(
				'uses_context'    => array( 'postId', 'postType' ),
				'render_callback' => static fn ( array $attributes, string $content, WP_Block $block ): string => sprintf( '[%s %d]', $block->context['postType'] ?? '', $block->context['postId'] ?? 0 ),
			)
		);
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
	 * The inner template is rendered once per property, with that property in the context.
	 *
	 * @return void
	 */
	public function test_template_is_rendered_for_each_property(): void {
		list( $first, $second ) = $this->create_properties( 2 );

		$html = do_blocks( '<!-- wp:mbre/property-grid --><!-- wp:mbre/property-card /--><!-- wp:paragraph --><p>Note</p><!-- /wp:paragraph --><!-- /wp:mbre/property-grid -->' );

		$this->assertMatchesRegularExpression( '/<ul [^>]*class="[^"]*mbre-property-grid/', $html );
		$this->assertSame( 2, substr_count( $html, '<li' ) );
		$this->assertSame( 2, substr_count( $html, '<p' ) );
		$this->assertMatchesRegularExpression( "/\[mbre_property $second\].*\[mbre_property $first\]/s", $html );
		$this->assertSame( 2, substr_count( $html, '[mbre_property' ) );
	}

	/**
	 * A grid without inner blocks, such as the editor preview, shows cards.
	 *
	 * @return void
	 */
	public function test_default_template_is_a_card(): void {
		list( $post_id ) = $this->create_properties( 1 );

		$this->assertStringContainsString( "[mbre_property $post_id]", do_blocks( '<!-- wp:mbre/property-grid /-->' ) );
	}

	/**
	 * The count attribute limits the grid; unusable values fall back to safe ones.
	 *
	 * @return void
	 */
	public function test_attributes_are_limited(): void {
		$this->create_properties( 10 );

		$this->assertSame( 8, substr_count( do_blocks( '<!-- wp:mbre/property-grid /-->' ), '<li' ) );
		$this->assertSame( 3, substr_count( do_blocks( '<!-- wp:mbre/property-grid {"count":3} /-->' ), '<li' ) );
		$this->assertSame( 1, substr_count( do_blocks( '<!-- wp:mbre/property-grid {"count":-1,"sort":"rand"} /-->' ), '<li' ) );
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
	 * Creates published properties, oldest first.
	 *
	 * @param int $count Number of properties.
	 * @return list<int>
	 */
	private function create_properties( int $count ): array {
		$ids = array();

		for ( $day = 1; $day <= $count; $day++ ) {
			$ids[] = self::factory()->post->create(
				array(
					'post_type' => Property::POST_TYPE,
					'post_date' => sprintf( '2024-01-%02d 12:00:00', $day ),
				)
			);
		}

		return $ids;
	}
}
