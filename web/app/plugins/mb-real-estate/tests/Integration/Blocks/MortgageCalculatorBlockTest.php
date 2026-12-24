<?php
/**
 * Tests for the mortgage calculator block template.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Blocks;

use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use WP_HTML_Tag_Processor;
use WP_UnitTestCase;

/**
 * Mortgage calculator block tests. They render the source template, so no build is needed.
 */
final class MortgageCalculatorBlockTest extends WP_UnitTestCase {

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
	 * A property gives its price, which cannot be edited, and the figures are there without a script.
	 *
	 * @return void
	 */
	public function test_property_with_a_price(): void {
		$html = $this->render_property();

		$this->assertStringNotContainsString( 'type="number"', $html );
		$this->assertSame( 3, substr_count( $html, 'type="range"' ) );

		foreach ( array( "30% · \$35\u{00A0}400", '15 years', '15%', "\$1\u{00A0}156", "\$82\u{00A0}600" ) as $text ) {
			$this->assertStringContainsString( ">$text</span>", $html );
		}

		$this->assertSame( array( 118_000 ), array_column( $this->contexts( $html ), 'price' ) );
	}

	/**
	 * Each slider has its range, its default value and a spoken text with units.
	 *
	 * @return void
	 */
	public function test_sliders(): void {
		$tags    = new WP_HTML_Tag_Processor( $this->render_property() );
		$sliders = array();

		while ( $tags->next_tag( array( 'tag_name' => 'input' ) ) ) {
			$sliders[ (string) $tags->get_attribute( 'data-mbre-context' ) ] = array_map( array( $tags, 'get_attribute' ), array( 'min', 'max', 'step', 'value', 'aria-valuetext' ) );
		}

		$this->assertSame(
			array(
				'down'  => array( '10', '70', '5', '30', "30% · \$35\u{00A0}400" ),
				'years' => array( '1', '20', '1', '15', '15 years' ),
				'rate'  => array( '5', '25', '0.5', '15', '15%' ),
			),
			$sliders
		);
	}

	/**
	 * Without the script the controls would change nothing, so they wait for it; the figures are there.
	 *
	 * @return void
	 */
	public function test_controls_wait_for_the_script(): void {
		foreach ( array(
			'{"price":118000}'                  => 4,
			'{"price":118000,"headingLevel":3}' => 4,
		) as $attributes => $count ) {
			$html = $this->render( $attributes );
			$tags = new WP_HTML_Tag_Processor( $html );

			while ( $tags->next_tag( array( 'tag_name' => 'input' ) ) ) {
				$this->assertTrue( $tags->get_attribute( 'disabled' ), (string) $tags->get_attribute( 'id' ) );
				--$count;
			}

			$this->assertSame( 0, $count );
			$this->assertFalse( $this->contexts( $html )[0]['isLive'] );
			$this->assertStringContainsString( ">\$1\u{00A0}156</span>", $html );
		}
	}

	/**
	 * The heading names the section.
	 *
	 * @return void
	 */
	public function test_heading_names_the_section(): void {
		$tags = new WP_HTML_Tag_Processor( $this->render() );
		$tags->next_tag( array( 'tag_name' => 'section' ) );
		$name = $tags->get_attribute( 'aria-labelledby' );
		$tags->next_tag( array( 'tag_name' => 'h2' ) );

		$this->assertNotEmpty( $name );
		$this->assertSame( $tags->get_attribute( 'id' ), $name );
	}

	/**
	 * Under a heading with the same meaning the title is only for screen readers.
	 *
	 * @return void
	 */
	public function test_hidden_title(): void {
		$this->assertStringNotContainsString( 'screen-reader-text', $this->render() );
		$this->assertMatchesRegularExpression( '/<h2 class="mbre-mortgage-calculator__title screen-reader-text" id=[^>]+>Mortgage calculator</', $this->render( '{"showTitle":false}' ) );
	}

	/**
	 * The heading has the chosen level, the second one by default and instead of a wrong one.
	 *
	 * @return void
	 */
	public function test_heading_level(): void {
		foreach ( array(
			''                               => 'h2',
			'{"headingLevel":3}'             => 'h3',
			'{"headingLevel":1}'             => 'h2',
			'{"headingLevel":7}'             => 'h2',
			'{"headingLevel":"3"}'           => 'h2',
			'{"headingLevel":"h2 onload=x"}' => 'h2',
		) as $attributes => $tag ) {
			$this->assertMatchesRegularExpression( "/<$tag [^>]+>Mortgage calculator<\/$tag>/", $this->render( $attributes ) );
		}
	}

	/**
	 * Nothing is printed for a property that is not for sale or whose price is unknown or hidden.
	 *
	 * @return void
	 */
	public function test_no_output_without_a_public_price(): void {
		$this->assertNotSame( '', $this->render_property() );

		$this->assertSame( '', $this->render_property( array(), array( MetaKey::Price->value => 0 ) ) );
		$this->assertSame( '', $this->render_property( array(), array( MetaKey::Sold->value => true ) ) );
		$this->assertSame( '', $this->render_property( array( 'post_status' => 'draft' ) ) );
		$this->assertSame( '', $this->render_property( array( 'post_password' => 'secret' ) ) );
	}

	/**
	 * Without a property the visitor gets a price field with the price from the settings.
	 *
	 * @return void
	 */
	public function test_price_field_without_a_property(): void {
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );

		foreach ( array( null, $page_id ) as $post_id ) {
			$html = $this->render( '{"price":118000}', $post_id );

			$this->assertMatchesRegularExpression( '/<input [^>]*value="118000"[^>]* type="number" min="0" max="1000000000"/', $html );
			$this->assertStringContainsString( ">\$1\u{00A0}156</span>", $html );
		}

		$this->assertStringContainsString( 'value="100000"', $this->render() );
	}

	/**
	 * A price outside the allowed range is corrected before the calculation.
	 *
	 * @return void
	 */
	public function test_price_attribute_is_limited(): void {
		$this->assertSame( 0, $this->contexts( $this->render( '{"price":-5}' ) )[0]['price'] );
		$this->assertSame( 1_000_000_000, $this->contexts( $this->render( '{"price":9000000000000}' ) )[0]['price'] );
	}

	/**
	 * Every control has its own label, also with two calculators on the page.
	 *
	 * @return void
	 */
	public function test_two_calculators(): void {
		$html = $this->render( '{"price":118000}' ) . $this->render( '{"price":50000}' );
		$tags = new WP_HTML_Tag_Processor( $html );
		$ids  = array();
		$for  = array();

		while ( $tags->next_tag() ) {
			if ( 'INPUT' === $tags->get_tag() ) {
				$ids[] = $tags->get_attribute( 'id' );
			} elseif ( 'LABEL' === $tags->get_tag() ) {
				$for[] = $tags->get_attribute( 'for' );
			}
		}

		$this->assertCount( 8, array_unique( $ids ) );
		$this->assertSame( $ids, $for );
		$this->assertSame( array( 118_000, 50_000 ), array_column( $this->contexts( $html ), 'price' ) );
		$this->assertSame( array( "\$1\u{00A0}156", '$490' ), array_column( array_column( $this->contexts( $html ), 'labels' ), 'monthlyPayment' ) );
	}

	/**
	 * A link from another page can lead to the calculator.
	 *
	 * @return void
	 */
	public function test_anchor(): void {
		$html = $this->render( '{"anchor":"mortgage"}' );
		$this->assertMatchesRegularExpression( '/^<section [^>]*id="mortgage"/', $html );
		// A link to the anchor moves the focus here, not only the page.
		$this->assertMatchesRegularExpression( '/^<section [^>]*tabindex="-1"/', $html );
		$this->assertStringNotContainsString( 'tabindex', $this->render() );
	}

	/**
	 * Labels follow the language of the site and cannot leave the context attribute.
	 *
	 * @return void
	 */
	public function test_translated_context_is_escaped(): void {
		$decimal_point = $GLOBALS['wp_locale']->number_format['decimal_point'];
		$translate     = static fn (): string => '%d \'"><script>&';
		add_filter( 'ngettext_mb-real-estate', $translate );
		$GLOBALS['wp_locale']->number_format['decimal_point'] = ',';

		$html    = $this->render();
		$context = $this->contexts( $html )[0];

		$GLOBALS['wp_locale']->number_format['decimal_point'] = $decimal_point;

		$this->assertStringNotContainsString( '<script', $html );
		$this->assertSame( '1 \'"><script>&', $context['yearLabels'][1] );
		$this->assertSame( range( 1, 20 ), array_keys( $context['yearLabels'] ) );
		$this->assertSame( ',', $context['decimalPoint'] );
	}

	/**
	 * Renders the calculator of a new property, by default a published one for $118 000.
	 *
	 * @param array<string, mixed> $args Post fields.
	 * @param array<string, mixed> $meta Meta values by key.
	 * @return string
	 */
	private function render_property( array $args = array(), array $meta = array() ): string {
		return $this->render(
			'',
			self::factory()->post->create(
				$args + array(
					'post_type'  => Property::POST_TYPE,
					'meta_input' => $meta + array( MetaKey::Price->value => 118_000 ),
				)
			)
		);
	}

	/**
	 * Renders the block the way WordPress does, with the context of a post and the directives processed.
	 *
	 * @param string   $attributes Block attributes as JSON.
	 * @param int|null $post_id    Current post, null for none.
	 * @return string
	 */
	private function render( string $attributes = '', ?int $post_id = null ): string {
		$GLOBALS['post'] = null === $post_id ? null : get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The test case restores it.

		return trim( do_blocks( "<!-- wp:mbre/mortgage-calculator $attributes /-->" ) );
	}

	/**
	 * Returns the Interactivity API contexts as the browser reads them.
	 *
	 * @param string $html Rendered blocks.
	 * @return list<array<string, mixed>>
	 */
	private function contexts( string $html ): array {
		$tags     = new WP_HTML_Tag_Processor( $html );
		$contexts = array();

		while ( $tags->next_tag( array( 'tag_name' => 'section' ) ) ) {
			$contexts[] = json_decode( (string) $tags->get_attribute( 'data-wp-context' ), true );
		}

		return $contexts;
	}
}
