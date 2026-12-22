<?php
/**
 * Tests for the agency of a property.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Taxonomies;

use MB\RealEstate\Card\PropertyCardFactory;
use MB\RealEstate\Grid\CatalogTerms;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Tests\Integration\Blocks\SourceBlocks;
use WP_Block;
use WP_UnitTestCase;

/**
 * Agency tests. They render the source block, so no build is needed.
 */
final class AgencyTest extends WP_UnitTestCase {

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
	 * Of two agencies the card, the summary and the index choose the same one, whatever the names are.
	 *
	 * @dataProvider data_names
	 *
	 * @param string $older Name of the agency with the lower ID.
	 * @param string $newer Name of the agency with the higher ID.
	 * @return void
	 */
	public function test_one_agency_everywhere( string $older, string $newer ): void {
		$older_id = $this->create_agency( $older );
		$newer_id = $this->create_agency( $newer );
		$post_id  = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		wp_set_object_terms( $post_id, array( $newer_id, $older_id ), Agency::TAXONOMY );

		$summary = ( new WP_Block( array( 'blockName' => 'mbre/property-summary' ), array( 'postId' => $post_id ) ) )->render();

		$this->assertSame( $older_id, ( new RowBuilder() )->build( get_post( $post_id ) )['agency_id'] );
		$this->assertSame( $older, ( new PropertyCardFactory() )->create( $post_id )->agency );
		$this->assertStringContainsString( ">$older</p>", $summary );
		$this->assertStringContainsString( 'href="' . esc_url( (string) CatalogTerms::url( get_term( $older_id ) ) ) . '"', $summary );
		$this->assertStringNotContainsString( $newer, $summary );
	}

	/**
	 * Returns names in both orders: sorted by name, the older agency is the first one or the last one.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function data_names(): array {
		return array(
			'older first by name' => array( 'Arka Homes', 'Zoria Estate' ),
			'older last by name'  => array( 'Zoria Estate', 'Arka Homes' ),
		);
	}

	/**
	 * Creates an agency.
	 *
	 * @param string $name Name.
	 * @return int
	 */
	private function create_agency( string $name ): int {
		return self::factory()->term->create(
			array(
				'taxonomy' => Agency::TAXONOMY,
				'name'     => $name,
			)
		);
	}
}
