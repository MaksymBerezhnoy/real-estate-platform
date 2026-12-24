<?php
/**
 * Tests for the property summary block.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Blocks;

use MB\RealEstate\Card\Figures;
use MB\RealEstate\Grid\CatalogTerms;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\Meta\PropertyMeta;
use MB\RealEstate\Meta\TermMetaKey;
use MB\RealEstate\Mortgage\Mortgage;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Feature;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use WP_Block;
use WP_Block_Type_Registry;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Property summary block tests. They render the source block, so no build is needed.
 */
final class PropertySummaryBlockTest extends WP_UnitTestCase {

	use SourceBlocks;

	private const PARTS = array( 'price', 'address', 'facts', 'features' );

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
	 * Every part has a variation, and the block without attributes is the price.
	 *
	 * @return void
	 */
	public function test_variations(): void {
		$block = WP_Block_Type_Registry::get_instance()->get_registered( 'mbre/property-summary' );

		$this->assertSame( self::PARTS, $block->attributes['part']['enum'] );
		$this->assertSame( self::PARTS, array_column( array_column( $block->get_variations(), 'attributes' ), 'part' ) );

		// The editor finds the variation of a block by "part", and offers the price in place of the block itself.
		$this->assertSame( array_fill( 0, count( self::PARTS ), array( 'part' ) ), array_column( $block->get_variations(), 'isActive' ) );
		$this->assertSame( array( 'price' => true ), array_column( $block->get_variations(), 'isDefault', 'name' ) );

		$post_id = $this->create_property();
		$this->assertSame( $this->render( $post_id, 'price' ), trim( ( new WP_Block( array( 'blockName' => 'mbre/property-summary' ), array( 'postId' => $post_id ) ) )->render() ) );
		$this->assertSame( $this->render( $post_id, 'price' ), $this->render( $post_id, 'unknown' ) );
	}

	/**
	 * The price panel has the price, the payment of the calculator and the agency.
	 *
	 * @return void
	 */
	public function test_price(): void {
		$post_id = $this->create_property();
		$agency  = $this->add_term( $post_id, Agency::TAXONOMY, 'Podil Estate' );
		$html    = $this->render( $post_id, 'price' );
		$payment = Figures::money( ( new Mortgage( 118_000 ) )->monthly_payment );

		$this->assertSame( "\$118\u{00A0}000 \$1\u{00A0}903 per m² · from $payment per month PE Podil Estate Real estate agency All properties of the agency", $this->text( $html ) );
		$this->assertStringContainsString( 'href="' . esc_url( (string) CatalogTerms::url( get_term( $agency ) ) ) . '"', $html );
		$this->assertStringContainsString( '__initials" aria-hidden="true">PE</span>', $html );

		// No square for a name without letters and digits.
		wp_update_term( $agency, Agency::TAXONOMY, array( 'name' => '***' ) );
		$this->assertStringNotContainsString( '__initials', $this->render( $post_id, 'price' ) );

		// The calculator link needs an anchor.
		$this->assertSame( 1, substr_count( $html, '<a ' ) );
	}

	/**
	 * A buyer can call the agency, but not about a property that is sold.
	 *
	 * @return void
	 */
	public function test_phone(): void {
		$post_id = $this->create_property();
		$agency  = $this->add_term( $post_id, Agency::TAXONOMY, 'Podil Estate' );
		update_term_meta( $agency, TermMetaKey::Phone->value, '+380 (44) 000-01-01' );
		$html = $this->render( $post_id, 'price' );

		$this->assertMatchesRegularExpression( '/<a [^>]*href="tel:\+380440000101"/', $html );
		$this->assertStringContainsString( 'Call the agency +380 (44) 000-01-01 All properties of the agency', $this->text( $html ) );

		update_post_meta( $post_id, 'mbre_sold', true );
		$this->assertStringNotContainsString( 'tel:', $this->render( $post_id, 'price' ) );
		delete_post_meta( $post_id, 'mbre_sold' );

		// Nothing to dial.
		update_term_meta( $agency, TermMetaKey::Phone->value, '+ ()' );
		$this->assertStringNotContainsString( 'tel:', $this->render( $post_id, 'price' ) );
	}

	/**
	 * The payment links to the calculator when the page has one.
	 *
	 * @return void
	 */
	public function test_calculator_anchor(): void {
		$post_id = $this->create_property();

		foreach ( array( 'mortgage', '#mortgage', ' mortgage ', ' # mortgage ' ) as $anchor ) {
			$this->assertMatchesRegularExpression( '/<a [^>]*href="#mortgage">from \$[^<]+ per month<\/a>/', $this->render( $post_id, 'price', $anchor ) );
		}

		$this->assertStringNotContainsString( 'onclick="', $this->render( $post_id, 'price', 'x" onclick="alert(1)' ) );

		// Nothing is left of these in a URL.
		foreach ( array( ' ', '#', '<>', 'a:b' ) as $anchor ) {
			$html = $this->render( $post_id, 'price', $anchor );

			$this->assertStringContainsString( 'per month', $html );
			$this->assertStringNotContainsString( '<a ', $html );
		}
	}

	/**
	 * A sold property keeps its price, but nobody can borrow for it.
	 *
	 * @return void
	 */
	public function test_sold(): void {
		$text = $this->text( $this->render( $this->create_property( array( 'mbre_sold' => true ) ), 'price', 'mortgage' ) );

		$this->assertSame( "Sold \$118\u{00A0}000 \$1\u{00A0}903 per m²", $text );
	}

	/**
	 * The label does not depend on the price or the agency.
	 *
	 * @return void
	 */
	public function test_sold_without_price(): void {
		$post_id = $this->create_property(
			array(
				'mbre_sold'  => true,
				'mbre_price' => 0,
			)
		);
		$html    = $this->render( $post_id, 'price', 'mortgage' );
		$this->assertSame( 'Sold', $this->text( $html ) );
		$this->assertSame( 1, substr_count( $html, '<p' ) );

		$this->add_term( $post_id, Agency::TAXONOMY, 'Podil Estate' );
		$this->assertSame( 'Sold PE Podil Estate Real estate agency All properties of the agency', $this->text( $this->render( $post_id, 'price', 'mortgage' ) ) );
	}

	/**
	 * Without a price only the agency is left, and without both there is no panel.
	 *
	 * @return void
	 */
	public function test_missing_price_and_agency(): void {
		$post_id = $this->create_property( array( 'mbre_price' => 0 ) );
		$this->assertSame( '', $this->render( $post_id, 'price', 'mortgage' ) );

		$this->add_term( $post_id, Agency::TAXONOMY, 'Podil Estate' );
		$this->assertSame( 'PE Podil Estate Real estate agency All properties of the agency', $this->text( $this->render( $post_id, 'price', 'mortgage' ) ) );

		$this->assertStringNotContainsString( 'per m²', $this->render( $this->create_property( array( 'mbre_area' => 0 ) ), 'price' ) );
	}

	/**
	 * An apartment has a floor, a house has a number of floors, and unknown values are left out.
	 *
	 * @dataProvider data_facts
	 *
	 * @param array<string, int|float|string> $meta     Meta values.
	 * @param string                          $type     Property type, empty for none.
	 * @param array<string, string>           $expected Values by label.
	 * @return void
	 */
	public function test_facts( array $meta, string $type, array $expected ): void {
		$post_id = $this->create_property( $meta );

		if ( '' !== $type ) {
			$this->add_term( $post_id, PropertyType::TAXONOMY, $type );
		}

		$html = $this->render( $post_id, 'facts' );
		$this->assertSame( array() === $expected, '' === $html );
		preg_match_all( '/<dt[^>]*>(.*?)<\/dt>\s*<dd[^>]*>(.*?)<\/dd>/s', $html, $matches );

		$this->assertSame( $expected, array_combine( array_map( array( $this, 'text' ), $matches[1] ), $matches[2] ) );
		$this->assertSame( array() !== $expected, str_contains( $html, '<dl' ) );
		$this->assertSame( substr_count( $html, '<svg' ), substr_count( $html, 'aria-hidden="true"' ) );
	}

	/**
	 * Returns properties with the expected facts.
	 *
	 * @return array<string, array{array<string, int|float|string>, string, array<string, string>}>
	 */
	public static function data_facts(): array {
		$empty = array_fill_keys( array( 'mbre_rooms', 'mbre_area', 'mbre_floor', 'mbre_floors_total' ), 0 );

		return array(
			'apartment'     => array(
				array(),
				'Apartment',
				array(
					'Rooms'         => '2',
					'Area'          => '62 m²',
					'Floor'         => '5 of 9',
					'Property type' => 'Apartment',
				),
			),
			'house'         => array(
				array(
					'mbre_floor'        => 0,
					'mbre_floors_total' => 2,
				),
				'House',
				array(
					'Rooms'         => '2',
					'Area'          => '62 m²',
					'Floors'        => '2',
					'Property type' => 'House',
				),
			),
			'unknown total' => array( array( 'mbre_floors_total' => 0 ) + array_diff_key( $empty, array( 'mbre_floor' => 0 ) ), '', array( 'Floor' => '5' ) ),
			'nothing'       => array( $empty, '', array() ),
		);
	}

	/**
	 * The address has the district. It is a part of its own, because the price stands between it and the facts.
	 *
	 * @return void
	 */
	public function test_address(): void {
		$post_id = $this->create_property();
		$city    = self::factory()->term->create( array( 'taxonomy' => Location::TAXONOMY ) );
		$this->add_term( $post_id, Location::TAXONOMY, 'Podil', $city );
		$this->assertSame( '5 Main Street, Podil', $this->text( $this->render( $post_id, 'address' ) ) );
		$this->assertStringNotContainsString( 'Main Street', $this->render( $post_id, 'facts' ) );

		$this->assertSame( '', $this->render( $this->create_property( array( 'mbre_address' => '' ) ), 'address' ) );
	}

	/**
	 * Features are plain texts under a heading, and no features mean no heading.
	 *
	 * @return void
	 */
	public function test_features(): void {
		$post_id = $this->create_property();
		$this->assertSame( '', $this->render( $post_id, 'features' ) );

		$this->add_term( $post_id, Feature::TAXONOMY, 'Parking' );
		$this->add_term( $post_id, Feature::TAXONOMY, 'Balcony' );
		$html = $this->render( $post_id, 'features' );

		$this->assertSame( 'Features Balcony Parking', $this->text( $html ) );
		$this->assertSame( 2, substr_count( $html, '<li' ) );
		// Safari takes the list semantics away together with the markers.
		$this->assertStringContainsString( 'role="list"', $html );
		$this->assertStringNotContainsString( '<a ', $html );
		$this->assertSame( 1, preg_match( '/aria-labelledby="([^"]+)".*<h2[^>]* id="\1"/s', $html ) );
	}

	/**
	 * HTML in a term name or an address is shown as text.
	 *
	 * @return void
	 */
	public function test_output_is_escaped(): void {
		// Past the sanitizing of WordPress, as a direct import would do.
		foreach ( array( 'pre_term_name', 'sanitize_post_meta_mbre_address_for_mbre_property' ) as $hook ) {
			remove_all_filters( $hook );
		}

		$name    = 'A & "B" <img src=x onerror=alert(1)>';
		$post_id = $this->create_property( array( 'mbre_address' => $name ) );
		$this->assertSame( $name, get_post_meta( $post_id, MetaKey::Address->value, true ) );

		foreach ( array( Agency::TAXONOMY, PropertyType::TAXONOMY, Feature::TAXONOMY ) as $taxonomy ) {
			$this->assertSame( $name, get_term( $this->add_term( $post_id, $taxonomy, $name ) )->name );
		}

		foreach ( self::PARTS as $part ) {
			$html = $this->render( $post_id, $part );

			$this->assertStringContainsString( 'A &amp; &quot;B&quot; &lt;img', $html );
			$this->assertStringNotContainsString( '<img', $html );
		}
	}

	/**
	 * Nothing is printed for what visitors may not see.
	 *
	 * @return void
	 */
	public function test_hidden_properties(): void {
		$hidden = array(
			$this->create_property( array(), array( 'post_status' => 'draft' ) ),
			$this->create_property( array(), array( 'post_status' => 'private' ) ),
			$this->create_property( array(), array( 'post_password' => 'secret' ) ),
			$this->create_property( array(), array( 'post_type' => 'post' ) ),
			0,
			null,
		);

		foreach ( array_filter( $hidden ) as $index => $post_id ) {
			$this->add_term( $post_id, Feature::TAXONOMY, "Feature $index" );
		}

		// The current post of the loop must not stand in for a missing context.
		$GLOBALS['post'] = get_post( $this->create_property() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored by the test case.

		foreach ( $hidden as $post_id ) {
			foreach ( self::PARTS as $part ) {
				$this->assertSame( '', $this->render( $post_id, $part ) );
			}
		}
	}

	/**
	 * The password opens the data, but the calculator stays hidden, so nothing links to it.
	 *
	 * @return void
	 */
	public function test_entered_password(): void {
		$post_id = $this->create_property( array(), array( 'post_password' => 'secret' ) );
		add_filter( 'post_password_required', '__return_false' );

		$html = $this->render( $post_id, 'price', 'mortgage' );
		$this->assertStringContainsString( 'per month', $html );
		$this->assertStringNotContainsString( '#mortgage', $html );
		$this->assertStringContainsString( '5 Main Street', $this->render( $post_id, 'address' ) );
		$this->assertStringContainsString( '62', $this->render( $post_id, 'facts' ) );
	}

	/**
	 * Saving only the meta changes the date that the editor adds to the preview request, and the renderer ignores it.
	 *
	 * @return void
	 */
	public function test_editor_preview_after_saving(): void {
		// The test library unregisters all meta keys after every test.
		( new PropertyMeta() )->register_meta();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$post_id = $this->create_property( array(), array( 'post_date' => '2024-01-15 12:00:00' ) );

		$save = new WP_REST_Request( 'POST', "/wp/v2/properties/$post_id" );
		$save->set_param( 'meta', array( MetaKey::Price->value => 87_654 ) );
		$saved = rest_do_request( $save );

		$this->assertSame( 200, $saved->get_status() );
		$this->assertNotSame( '2024-01-15T12:00:00', $saved->get_data()['modified'] );

		$preview = new WP_REST_Request( 'GET', '/wp/v2/block-renderer/mbre/property-summary' );
		$preview->set_query_params(
			array(
				'context'       => 'edit',
				'attributes'    => array( 'part' => 'price' ),
				'post_id'       => $post_id,
				'mbre_modified' => $saved->get_data()['modified'],
			)
		);
		$response = rest_do_request( $preview );

		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString( Figures::money( 87_654 ), $response->get_data()['rendered'] );
	}

	/**
	 * On its page the parts read the phone of the agency and count the photos, once, and not even that after the gallery.
	 *
	 * @dataProvider data_queries
	 *
	 * @param int  $features    Number of features.
	 * @param bool $has_gallery Whether the gallery is above the parts.
	 * @param int  $expected    Expected number of queries.
	 * @return void
	 */
	public function test_number_of_queries( int $features, bool $has_gallery, int $expected ): void {
		$post_id = $this->create_property();

		foreach ( array( Agency::TAXONOMY, PropertyType::TAXONOMY, Location::TAXONOMY ) as $taxonomy ) {
			$this->add_term( $post_id, $taxonomy, 'Term' );
		}

		for ( $number = 0; $number < $features; $number++ ) {
			$this->add_term( $post_id, Feature::TAXONOMY, "Feature $number" );
		}

		wp_cache_flush();
		$this->go_to( (string) get_permalink( $post_id ) );
		// The test database has no such option, while a real site loads it with the others.
		get_option( 'permalink_structure' );

		if ( $has_gallery ) {
			( new WP_Block( array( 'blockName' => 'mbre/property-gallery' ), array( 'postId' => $post_id ) ) )->render();
		}

		$before = get_num_queries();

		foreach ( self::PARTS as $part ) {
			$this->assertNotSame( '', $this->render( $post_id, $part ) );
		}

		$this->assertSame( $expected, get_num_queries() - $before );
	}

	/**
	 * Returns pages with the expected number of queries.
	 *
	 * @return array<string, array{int, bool, int}>
	 */
	public static function data_queries(): array {
		return array(
			'one feature'       => array( 1, false, 2 ),
			'twelve features'   => array( 12, false, 2 ),
			'after the gallery' => array( 12, true, 1 ),
		);
	}

	/**
	 * Returns the visible text with single spaces.
	 *
	 * @param string $html Markup.
	 * @return string
	 */
	private function text( string $html ): string {
		return trim( (string) preg_replace( '/[ \t\r\n]+/', ' ', (string) preg_replace( '/<[^>]+>/', ' ', $html ) ) );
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
	 * Creates a property, an apartment by default.
	 *
	 * @param array<string, int|float|string|bool> $meta Meta values by key.
	 * @param array<string, string>                $args Post fields.
	 * @return int
	 */
	private function create_property( array $meta = array(), array $args = array() ): int {
		return self::factory()->post->create(
			$args + array(
				'post_type'  => Property::POST_TYPE,
				'meta_input' => $meta + array(
					'mbre_price'        => 118_000,
					'mbre_area'         => 62,
					'mbre_rooms'        => 2,
					'mbre_floor'        => 5,
					'mbre_floors_total' => 9,
					'mbre_address'      => '5 Main Street',
				),
			)
		);
	}

	/**
	 * Renders the block.
	 *
	 * @param int|null $post_id Post in the block context, null for no post.
	 * @param string   $part    Part of the data.
	 * @param string   $anchor  Anchor of the calculator.
	 * @return string
	 */
	private function render( ?int $post_id, string $part, string $anchor = '' ): string {
		$block = array(
			'blockName' => 'mbre/property-summary',
			'attrs'     => array(
				'part'             => $part,
				'calculatorAnchor' => $anchor,
			),
		);

		return trim( ( new WP_Block( $block, null === $post_id ? array() : array( 'postId' => $post_id ) ) )->render() );
	}
}
