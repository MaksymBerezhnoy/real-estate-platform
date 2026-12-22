<?php
/**
 * Tests for the terms of a property.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Taxonomies;

use MB\RealEstate\Blocks\PropertyBreadcrumbs;
use MB\RealEstate\Card\PropertyCardFactory;
use MB\RealEstate\Grid\CatalogTerms;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Feature;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyTerms;
use MB\RealEstate\Taxonomies\PropertyType;
use MB\RealEstate\Tests\Integration\Blocks\SourceBlocks;
use WP_Block;
use WP_Error;
use WP_UnitTestCase;

/**
 * Property terms tests. They render the source block, so no build is needed.
 */
final class PropertyTermsTest extends WP_UnitTestCase {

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
		$post_id  = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		$older_id = $this->add_term( $post_id, Agency::TAXONOMY, $older );
		$this->add_term( $post_id, Agency::TAXONOMY, $newer );

		$this->assert_agency( $older_id, $older, $post_id );
		$this->assertStringNotContainsString( $newer, $this->summary( $post_id, 'price' ) );
	}

	/**
	 * Of two types the summary and the index choose the same one, whatever the names are.
	 *
	 * @dataProvider data_names
	 *
	 * @param string $older Name of the type with the lower ID.
	 * @param string $newer Name of the type with the higher ID.
	 * @return void
	 */
	public function test_one_type_everywhere( string $older, string $newer ): void {
		$post_id  = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		$older_id = $this->add_term( $post_id, PropertyType::TAXONOMY, $older );
		$this->add_term( $post_id, PropertyType::TAXONOMY, $newer );

		$this->assertSame( $older_id, ( new RowBuilder() )->build( get_post( $post_id ) )['type_id'] );
		$this->assertStringContainsString( ">$older</dd>", $this->summary( $post_id, 'facts' ) );
		$this->assertStringNotContainsString( $newer, $this->summary( $post_id, 'facts' ) );
	}

	/**
	 * A term that is gone from the database but not from the cache of the property is skipped,
	 * also when another plugin has removed the filter.
	 *
	 * @testWith [true]
	 *           [false]
	 *
	 * @param bool $has_filter Whether the filter of the plugin is on.
	 * @return void
	 */
	public function test_missing_terms_are_skipped( bool $has_filter ): void {
		if ( ! $has_filter ) {
			remove_all_filters( 'get_the_terms' );
		}

		$post_id = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		$city_id = $this->add_term( $post_id, Location::TAXONOMY, 'Kyiv' );

		$this->lose_term( $post_id, $this->add_term( $post_id, Agency::TAXONOMY, 'Arka Homes' ), Agency::TAXONOMY );
		$this->lose_term( $post_id, $this->add_term( $post_id, PropertyType::TAXONOMY, 'Apartment' ), PropertyType::TAXONOMY );
		$this->lose_term( $post_id, $this->add_term( $post_id, Location::TAXONOMY, 'Darnytskyi district', $city_id ), Location::TAXONOMY );
		$this->lose_term( $post_id, $this->add_term( $post_id, Feature::TAXONOMY, 'Balcony' ), Feature::TAXONOMY );

		$card = ( new PropertyCardFactory() )->create( $post_id );
		$this->assertSame( array( '', 'Kyiv' ), array( $card->agency, $card->address ) );
		$this->assertSame( '', $this->summary( $post_id, 'price' ) );
		$this->assertSame( '', $this->summary( $post_id, 'features' ) );
		$this->assertStringNotContainsString( '<dl', $this->summary( $post_id, 'facts' ) );
		$this->assertSame( array( 'taxonomy' => Location::TAXONOMY ), ( new PropertyBreadcrumbs() )->choose_district( array(), Property::POST_TYPE, $post_id ) );
	}

	/**
	 * Next to a missing agency the card, the summary and the index choose the other one.
	 *
	 * @return void
	 */
	public function test_agency_next_to_a_missing_one(): void {
		$post_id   = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		$lost_id   = $this->add_term( $post_id, Agency::TAXONOMY, 'Arka Homes' );
		$agency_id = $this->add_term( $post_id, Agency::TAXONOMY, 'Zoria Estate' );
		$this->lose_term( $post_id, $lost_id, Agency::TAXONOMY );

		$this->assert_agency( $agency_id, 'Zoria Estate', $post_id );
	}

	/**
	 * The breadcrumbs of WordPress and the index row do without a missing district.
	 *
	 * @testWith [""]
	 *           ["Kyiv"]
	 *
	 * @param string $city Name of the city of the property, empty for none.
	 * @return void
	 */
	public function test_missing_district_in_breadcrumbs_and_index( string $city ): void {
		$post_id     = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		$city_id     = '' !== $city ? $this->add_term( $post_id, Location::TAXONOMY, $city ) : 0;
		$district_id = $this->add_term( $post_id, Location::TAXONOMY, 'Podilskyi district', $city_id );

		// Opening a page empties the cache, so the term is lost after that.
		$this->go_to( (string) get_permalink( $post_id ) );
		$this->lose_term( $post_id, $district_id, Location::TAXONOMY );

		$this->assertSame( 0, ( new RowBuilder() )->build( get_post( $post_id ) )['district_id'] );

		$html = do_blocks( '<!-- wp:breadcrumbs /-->' );
		$this->assertStringContainsString( '<nav', $html );
		$this->assertStringNotContainsString( 'Podilskyi', $html );
		$this->assertSame( '' !== $city, str_contains( $html, '>Kyiv</a>' ) );
	}

	/**
	 * Only the lists of the plugin's taxonomies are filtered, and an error stays an error.
	 *
	 * @return void
	 */
	public function test_other_lists_are_not_changed(): void {
		$error = new WP_Error( 'invalid_taxonomy' );

		$this->assertSame( array( null ), ( new PropertyTerms() )->remove_missing( array( null ), 1, 'category' ) );
		$this->assertSame( $error, ( new PropertyTerms() )->remove_missing( $error, 1, Agency::TAXONOMY ) );
	}

	/**
	 * Returns names in both orders: sorted by name, the older term is the first one or the last one.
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
	 * Checks the agency of a property on the card, in the summary with its link and in the index.
	 *
	 * @param int    $agency_id Expected term ID.
	 * @param string $name      Expected name.
	 * @param int    $post_id   Property ID.
	 * @return void
	 */
	private function assert_agency( int $agency_id, string $name, int $post_id ): void {
		$summary = $this->summary( $post_id, 'price' );

		$this->assertSame( $agency_id, ( new RowBuilder() )->build( get_post( $post_id ) )['agency_id'] );
		$this->assertSame( $name, ( new PropertyCardFactory() )->create( $post_id )->agency );
		$this->assertStringContainsString( ">$name</p>", $summary );
		$this->assertStringContainsString( 'href="' . esc_url( (string) CatalogTerms::url( get_term( $agency_id ) ) ) . '"', $summary );
	}

	/**
	 * Renders a part of the summary.
	 *
	 * @param int    $post_id Property ID.
	 * @param string $part    Part of the data.
	 * @return string
	 */
	private function summary( int $post_id, string $part ): string {
		$block = array(
			'blockName' => 'mbre/property-summary',
			'attrs'     => array( 'part' => $part ),
		);

		return trim( ( new WP_Block( $block, array( 'postId' => $post_id ) ) )->render() );
	}

	/**
	 * Adds a new term to a property.
	 *
	 * @param int    $post_id  Property ID.
	 * @param string $taxonomy Taxonomy.
	 * @param string $name     Name.
	 * @param int    $above    Parent term ID.
	 * @return int Term ID.
	 */
	private function add_term( int $post_id, string $taxonomy, string $name, int $above = 0 ): int {
		$term_id = self::factory()->term->create(
			array(
				'taxonomy' => $taxonomy,
				'name'     => $name,
				'parent'   => $above,
			)
		);
		wp_set_object_terms( $post_id, $term_id, $taxonomy, true );

		return $term_id;
	}

	/**
	 * Deletes a term past WordPress, so that the cache of the property still has its ID.
	 *
	 * @param int    $post_id  Property ID.
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy.
	 * @return void
	 */
	private function lose_term( int $post_id, int $term_id, string $taxonomy ): void {
		get_the_terms( $post_id, $taxonomy );
		$GLOBALS['wpdb']->delete( $GLOBALS['wpdb']->term_taxonomy, array( 'term_id' => $term_id ) );
		$GLOBALS['wpdb']->delete( $GLOBALS['wpdb']->terms, array( 'term_id' => $term_id ) );
		wp_cache_delete( (string) $term_id, 'terms' );

		$this->assertContains( null, get_object_term_cache( $post_id, $taxonomy ) );
	}
}
