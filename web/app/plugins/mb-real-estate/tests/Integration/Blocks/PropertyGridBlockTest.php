<?php
/**
 * Tests for the property grid block template.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Blocks;

use MB\RealEstate\Grid\GridImageSizes;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexLanguage;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use WP_Block_Type_Registry;
use WP_HTML_Tag_Processor;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Property grid block tests. They render the source templates of the grid and the card, so no build is needed.
 */
final class PropertyGridBlockTest extends WP_UnitTestCase {

	use SourceBlocks;

	private const CARD = '<!-- wp:mbre/property-card {"className":"custom"} /-->';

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
		$_GET = array();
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
		$this->index( $this->create_properties( 2 ) );

		$html = $this->render( '', self::CARD );

		$this->assertMatchesRegularExpression( '/^<div [^>]*class="[^"]*mbre-property-grid[ "][^>]*>\s*<ul class="mbre-property-grid__list" role="list" data-mbre-cards>/', $html );
		$this->assertSame( 2, substr_count( $html, '<li class="mbre-property-grid__item"><article class="mbre-property-card custom' ) );
		$this->assertMatchesRegularExpression( '/>Property 2<.*>Property 1</s', $html );
	}

	/**
	 * A grid without inner blocks, such as the editor preview, shows default cards.
	 *
	 * @return void
	 */
	public function test_default_card(): void {
		$this->index( $this->create_properties( 2 ) );

		$html = $this->render();

		$this->assertSame( 2, substr_count( $html, '<article' ) );
		$this->assertStringNotContainsString( 'custom', $html );
		// The editor looks for the attribute to tell a grid with cards from an empty one, see has-cards.mjs.
		$this->assertSame( 1, preg_match_all( '/<ul [^>]*\bdata-mbre-cards\b/', $html ) );
	}

	/**
	 * Inner blocks other than the card are ignored.
	 *
	 * @return void
	 */
	public function test_only_cards_are_rendered(): void {
		$this->index( $this->create_properties( 2 ) );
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
		$this->index( $this->create_properties( 10 ) );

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
		$this->index( $this->create_properties( 2 ) );

		$this->assertMatchesRegularExpression( '/>Property 1<.*>Property 2</s', $this->render( '{"sort":"price-asc"}' ) );
		$this->assertMatchesRegularExpression( '/>Property 2<.*>Property 1</s', $this->render( '{"sort":"rand"}' ) );
	}

	/**
	 * The grid sets the heading level and the photo width of its cards.
	 *
	 * @return void
	 */
	public function test_card_context(): void {
		$this->index( $this->create_properties( 1 ) );

		$default = $this->render();
		$custom  = $this->render( '{"align":"","headingLevel":2}' );

		$this->assertStringContainsString( '<h3', $default );
		$this->assertStringContainsString( GridImageSizes::for_align( 'wide' ) . '"', $default );
		$this->assertStringContainsString( '<h2', $custom );
		$this->assertStringContainsString( GridImageSizes::for_align( '' ) . '"', $custom );
	}

	/**
	 * Only a row on a phone follows the focus, and its photos are as narrow as its cards.
	 *
	 * @return void
	 */
	public function test_row_on_a_phone(): void {
		$this->index( $this->create_properties( 1 ) );

		$grid = $this->render();
		$row  = $this->render( '{"className":"is-style-row"}' );

		$this->assertStringNotContainsString( 'data-wp-', $grid );
		$this->assertStringContainsString( 'data-wp-interactive="mbre/property-grid" data-wp-on--focusin="actions.showCard"', $row );
		$this->assertStringContainsString( '(max-width: 599px) min(300px, 84vw), ' . GridImageSizes::for_align( 'wide' ) . '"', $row );
	}

	/**
	 * The number of queries does not grow with the number of cards.
	 *
	 * @return void
	 */
	public function test_queries_do_not_depend_on_the_count(): void {
		$this->index( $this->create_properties( 10 ) );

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
	 * Without the panel the query string changes nothing.
	 *
	 * @return void
	 */
	public function test_query_string_without_the_panel(): void {
		$this->index( $this->create_properties( 2 ) );
		$before = $this->render();
		$_GET   = array(
			'mbre_price_max' => '60000',
			'mbre_page'      => '2',
			'mbre_text'      => 'nothing',
		);

		$this->assertSame( $before, $this->render() );
		$this->assertStringNotContainsString( '<form', $before );
	}

	/**
	 * Without the index the posts answer: the same markup and no error.
	 *
	 * @return void
	 */
	public function test_without_the_index(): void {
		$this->index( $this->create_properties( 2 ) );
		$html  = $this->render( '', self::CARD );
		$state = new IndexState();

		$this->assertSame( array( 'Property 2', 'Property 1' ), $this->titles( $html ) );

		$state->mark_incomplete( 'A failed write.' );
		$outdated = $this->render( '', self::CARD );
		$state->mark_not_filled();

		$this->assertSame( array( $html, $html ), array( $outdated, $this->render( '', self::CARD ) ) );
	}

	/**
	 * With the panel the count is the page size and the sort attribute is the default order.
	 *
	 * @return void
	 */
	public function test_panel_without_a_query_string(): void {
		$this->index( $this->create_properties( 5 ) );

		$html = $this->render_panel( array(), '{"showFilters":true,"count":2,"sort":"price-asc"}' );

		$this->assertSame( array( 'Property 1', 'Property 2' ), $this->titles( $html ) );
		$this->assertStringContainsString( 'Properties found: 5', $html );
		$this->assertMatchesRegularExpression( '/<option value=""\s+selected=\'selected\'>Cheapest first</', $html );
		$this->assertStringContainsString( 'href="?mbre_page=3"', $html );
		$this->assertStringNotContainsString( 'Reset', $html );
	}

	/**
	 * Each parameter changes the list and stays chosen in the panel.
	 *
	 * @return void
	 */
	public function test_panel_filters(): void {
		$ids      = $this->create_properties( 3 );
		$type     = self::factory()->term->create( array( 'taxonomy' => PropertyType::TAXONOMY ) );
		$district = self::factory()->term->create(
			array(
				'taxonomy' => Location::TAXONOMY,
				'parent'   => self::factory()->term->create( array( 'taxonomy' => Location::TAXONOMY ) ),
			)
		);
		wp_set_object_terms( $ids[0], $type, PropertyType::TAXONOMY );
		wp_set_object_terms( $ids[1], $district, Location::TAXONOMY );
		update_post_meta( $ids[0], MetaKey::Rooms->value, 2 );
		update_post_meta( $ids[1], MetaKey::Rooms->value, 5 );
		update_post_meta( $ids[2], MetaKey::Price->value, 90_000 );
		update_post_meta( $ids[0], MetaKey::Area->value, 30 );
		update_post_meta( $ids[1], MetaKey::Area->value, 50 );
		update_post_meta( $ids[2], MetaKey::Area->value, 90 );
		$this->index( $ids );

		foreach ( array(
			array( 'type', $type, array( 'Property 1' ) ),
			array( 'district', $district, array( 'Property 2' ) ),
			array( 'rooms', 2, array( 'Property 1' ) ),
			array( 'rooms', 4, array( 'Property 2' ) ),
			array( 'price_max', 60_000, array( 'Property 2', 'Property 1' ) ),
			array( 'price_min', 60_000, array( 'Property 3' ) ),
			array( 'area_min', 60, array( 'Property 3' ) ),
			array( 'area_max', 40, array( 'Property 1' ) ),
			array( 'sort', 'price-desc', array( 'Property 3', 'Property 2', 'Property 1' ) ),
		) as list( $field, $value, $expected ) ) {
			$html = $this->render_panel( array( "mbre_$field" => (string) $value ) );

			$this->assertSame( $expected, $this->titles( $html ), $field );
			$this->assertMatchesRegularExpression( "/value=\"$value\"\s+(selected|checked)=/", $html );
			$this->assertSame( 'sort' !== $field, str_contains( $html, 'Reset' ) );

			if ( 'rooms' !== $field ) {
				$tags = new WP_HTML_Tag_Processor( $html );
				$tags->next_tag();
				$lists = json_decode( (string) $tags->get_attribute( 'data-wp-context' ), true )['lists'];

				// The script puts these values back into the lists after every navigation.
				foreach ( array( 'type', 'district', 'price_min', 'price_max', 'area_min', 'area_max', 'sort' ) as $list ) {
					$this->assertSame( $list === $field ? (string) $value : '', $lists[ "mbre_$list" ] );
				}
			}
		}
	}

	/**
	 * A floor range leaves out houses, stays in the panel and in the page links.
	 *
	 * @return void
	 */
	public function test_panel_floors(): void {
		$ids = $this->create_properties( 3 );
		update_post_meta( $ids[0], MetaKey::Floor->value, 2 );
		update_post_meta( $ids[1], MetaKey::Floor->value, 7 );
		update_post_meta( $ids[2], MetaKey::Floor->value, 0 );
		$this->index( $ids );

		foreach ( array(
			array( array( 'mbre_floor_min' => '3' ), array( 'Property 2' ) ),
			array( array( 'mbre_floor_max' => '5' ), array( 'Property 1' ) ),
			array( array( 'mbre_floor_min' => '1' ), array( 'Property 2', 'Property 1' ) ),
			array(
				array(
					'mbre_floor_min' => '9',
					'mbre_floor_max' => '2',
				),
				array( 'Property 2', 'Property 1' ),
				// The panel shows the range in order.
				array(
					'mbre_floor_min' => '2',
					'mbre_floor_max' => '9',
				),
			),
		) as $case ) {
			list( $query, $expected ) = $case;
			$shown                    = $case[2] ?? $query;

			$html = $this->render_panel( $query );
			$tags = new WP_HTML_Tag_Processor( $html );
			$tags->next_tag();
			$context = json_decode( (string) $tags->get_attribute( 'data-wp-context' ), true );

			$this->assertSame( $expected, $this->titles( $html ) );
			$this->assertStringContainsString( 'Reset', $html );

			$keys = array(
				'floor_min' => 'floorMin',
				'floor_max' => 'floorMax',
			);

			foreach ( $keys as $field => $key ) {
				$value = $shown[ "mbre_$field" ] ?? '';
				$this->assertSame( $value, $context[ $key ] );
				$this->assertMatchesRegularExpression( "/name=\"mbre_$field\"[^>]* value=\"$value\"/", $html );
			}
		}

		$first = $this->render_panel( array( 'mbre_floor_min' => '1' ), '{"showFilters":true,"count":1}' );
		$this->assertStringContainsString( 'href="?mbre_floor_min=1&#038;mbre_page=2"', $first );
		$this->assertStringContainsString( 'Properties found: 2', $first );
	}

	/**
	 * A floor bound explains why there are no houses, next to the fields that cause it.
	 *
	 * @return void
	 */
	public function test_panel_floor_hint(): void {
		$this->index( $this->create_properties( 1 ) );
		$range = array(
			'mbre_floor_min' => '2',
			'mbre_floor_max' => '9',
		);
		$ids   = array();

		foreach ( array( array( 'mbre_floor_min' => '2' ), array( 'mbre_floor_max' => '9' ), $range ) as $query ) {
			$html = $this->render_panel( $query );

			$this->assertSame( 1, preg_match( '/<p [^>]*id="([^"]+)"[^>]*>Houses are not shown: they have no floor\.</', $html, $matches ) );
			$this->assertSame( 1, substr_count( $html, "id=\"{$matches[1]}\"" ) );
			$this->assertSame( array( 'mbre_floor_min', 'mbre_floor_max' ), $this->described_fields( $html, $matches[1] ) );
			$ids[] = $matches[1];
		}

		// Every grid has its own hint.
		$this->assertSame( $ids, array_unique( $ids ) );

		foreach ( array( array(), array( 'mbre_rooms' => '2' ), array( 'mbre_floor_min' => '0' ), array( 'mbre_floor_max' => 'abc' ) ) as $query ) {
			$html = $this->render_panel( $query );

			$this->assertStringNotContainsString( 'Houses are not shown', $html );
			$this->assertStringNotContainsString( 'floor-hint', $html );
		}
	}

	/**
	 * A floor that the server refuses stays in its field with a message, and does not filter.
	 *
	 * @return void
	 */
	public function test_panel_wrong_floor(): void {
		$this->index( $this->create_properties( 2 ) );

		$right = $this->floor_fields( $this->render_panel( array( 'mbre_floor_max' => '9' ) ) );
		$this->assertSame( array( '', null, 'Houses are not shown: they have no floor.' ), $right['mbre_floor_min'] );
		$this->assertSame( array( '9', null, 'Houses are not shown: they have no floor.' ), $right['mbre_floor_max'] );

		$html   = $this->render_panel( array( 'mbre_floor_min' => '500' ), '{"showFilters":true,"count":1}' );
		$fields = $this->floor_fields( $html );
		$this->assertSame( array( '500', 'true', 'Floor “from”: enter a whole number from 1 to 200.' ), $fields['mbre_floor_min'] );
		$this->assertSame( array( '', null, '' ), $fields['mbre_floor_max'] );
		$this->assertStringContainsString( 'Properties found: 2', $html );
		$this->assertStringContainsString( 'href="?mbre_page=2"', $html );
		$this->assertStringNotContainsString( 'Reset', $html );

		$both = $this->floor_fields(
			$this->render_panel(
				array(
					'mbre_floor_min' => '3',
					'mbre_floor_max' => 'abc',
				)
			)
		);
		$this->assertSame( array( '3', null, 'Houses are not shown: they have no floor.' ), $both['mbre_floor_min'] );
		$this->assertSame( array( '', 'true', 'Houses are not shown: they have no floor. Floor “to”: enter a whole number from 1 to 200.' ), $both['mbre_floor_max'] );
	}

	/**
	 * The button of a phone has the number of the filters behind it: not the text and the agency, which stay in sight.
	 *
	 * @dataProvider data_hidden_filters
	 *
	 * @param array<string, string> $query  Query string parameters. A name in braces stands for the ID of a term.
	 * @param string                $button Expected text of the button.
	 * @param string                $state  Expected state of the panel.
	 * @return void
	 */
	public function test_button_of_the_filters( array $query, string $button, string $state = 'false' ): void {
		$ids    = $this->create_properties( 1 );
		$type   = self::factory()->term->create( array( 'taxonomy' => PropertyType::TAXONOMY ) );
		$agency = self::factory()->term->create( array( 'taxonomy' => Agency::TAXONOMY ) );
		// Its parent is the city.
		$district = self::factory()->term->create(
			array(
				'taxonomy' => Location::TAXONOMY,
				'parent'   => self::factory()->term->create( array( 'taxonomy' => Location::TAXONOMY ) ),
			)
		);
		wp_set_object_terms( $ids[0], $type, PropertyType::TAXONOMY );
		wp_set_object_terms( $ids[0], $agency, Agency::TAXONOMY );
		wp_set_object_terms( $ids[0], $district, Location::TAXONOMY );
		$this->index( $ids );

		$html = $this->render_panel( str_replace( array( '{type}', '{agency}', '{district}' ), array( (string) $type, (string) $agency, (string) $district ), $query ) );

		$this->assertSame( 1, preg_match( '/<button[^>]* aria-expanded="([^"]*)"[^>]* aria-controls="([^"]*)"[^>]*>([^<]*)</', $html, $matches ) );
		$this->assertSame( array( $state, $button ), array( $matches[1], trim( $matches[3] ) ) );
		$this->assertStringContainsString( " id=\"$matches[2]\"", $html );
	}

	/**
	 * Provides query strings.
	 *
	 * @return array<string, array{0: array<string, string>, 1: string, 2?: string}>
	 */
	public static function data_hidden_filters(): array {
		return array(
			'nothing'             => array( array(), 'Filters' ),
			'what stays in sight' => array(
				array(
					'mbre_text'      => 'street',
					'mbre_agency_id' => '{agency}',
					'mbre_sort'      => 'price-asc',
				),
				'Filters',
			),
			'one'                 => array( array( 'mbre_rooms' => '2' ), 'Filters (1)' ),
			'district'            => array( array( 'mbre_district' => '{district}' ), 'Filters (1)' ),
			'both floors are one' => array(
				array(
					'mbre_floor_min' => '2',
					'mbre_floor_max' => '5',
				),
				'Filters (1)',
			),
			'several'             => array(
				array(
					'mbre_type'      => '{type}',
					'mbre_district'  => '{district}',
					'mbre_price_max' => '60000',
					'mbre_rooms'     => '2',
					'mbre_floor_max' => '5',
				),
				'Filters (5)',
			),
			'unknown value'       => array( array( 'mbre_rooms' => '9' ), 'Filters' ),
			// The visitor has to see the error.
			'wrong floor'         => array( array( 'mbre_floor_min' => '500' ), 'Filters', 'true' ),
		);
	}

	/**
	 * What is not a number leaves the field empty with the same message, and is not printed anywhere.
	 *
	 * @return void
	 */
	public function test_panel_floor_is_not_a_number(): void {
		foreach ( array( array( 'zzz' ), '"><script>zzz', '-5', str_repeat( '9', 100 ) ) as $value ) {
			$html = $this->render_panel( array( 'mbre_floor_min' => $value ) );

			$this->assertSame( array( '', 'true', 'Floor “from”: enter a whole number from 1 to 200.' ), $this->floor_fields( $html )['mbre_floor_min'] );
			$this->assertDoesNotMatchRegularExpression( '/<script|zzz|99999/', $html );
		}
	}

	/**
	 * The chosen agency is named in the panel, kept by the form and the pages, and removed by its own link.
	 *
	 * @return void
	 */
	public function test_panel_agency(): void {
		$ids    = $this->create_properties( 4 );
		$agency = self::factory()->term->create(
			array(
				'taxonomy' => Agency::TAXONOMY,
				'name'     => 'Roof & "Sons"',
			)
		);

		foreach ( array_slice( $ids, 1 ) as $post_id ) {
			wp_set_object_terms( $post_id, $agency, Agency::TAXONOMY );
		}

		$this->index( $ids );
		$query = array(
			'mbre_agency_id' => (string) $agency,
			'mbre_price_max' => '60000',
			'mbre_sort'      => 'price-asc',
			'mbre_page'      => '2',
		);
		$html  = $this->render_panel( $query, '{"showFilters":true,"count":2}' );

		$this->assertSame( array( 'Property 4' ), $this->titles( $html ) );
		$this->assertStringContainsString( 'Agency: Roof &amp; &quot;Sons&quot;<', $html );
		$this->assertSame( 1, preg_match( '/<form.*<\/form>/s', $html, $form ) );
		$this->assertStringContainsString( "<input type=\"hidden\" name=\"mbre_agency_id\" value=\"$agency\">", $form[0] );
		$this->assertMatchesRegularExpression( '/href="\?mbre_price_max=60000&#038;mbre_sort=price-asc" data-wp-on--click="actions.reset">Remove the agency filter</', $html );
		$this->assertStringContainsString( "href=\"?mbre_agency_id=$agency&#038;mbre_price_max=60000&#038;mbre_sort=price-asc\"", $html );
		$this->assertStringContainsString( 'href="?mbre_sort=price-asc"', $html );

		foreach ( array( array(), array( 'mbre_agency_id' => array( (string) $agency ) ), array( 'mbre_agency_id' => '0' ) ) as $query ) {
			$html = $this->render_panel( $query );

			$this->assertCount( 4, $this->titles( $html ) );
			$this->assertStringNotContainsString( 'mbre_agency_id', $html );
			$this->assertStringNotContainsString( 'Agency:', $html );
		}
	}

	/**
	 * An agency without properties gives an empty result, not the whole catalog.
	 *
	 * @return void
	 */
	public function test_panel_agency_without_properties(): void {
		$this->index( $this->create_properties( 1 ) );
		$agency = self::factory()->term->create( array( 'taxonomy' => Agency::TAXONOMY ) );

		$html = $this->render_panel( array( 'mbre_agency_id' => (string) $agency ) );

		$this->assertSame( array(), $this->titles( $html ) );
		$this->assertStringContainsString( 'No properties match these filters', $html );
		$this->assertStringContainsString( 'Remove the agency filter', $html );
	}

	/**
	 * Pages keep the filters; a page after the last one leads back to the first.
	 *
	 * @return void
	 */
	public function test_panel_pages(): void {
		$this->index( $this->create_properties( 5 ) );
		$query      = array( 'mbre_price_max' => '60000' );
		$attributes = '{"showFilters":true,"count":2}';

		$last = $this->render_panel( $query + array( 'mbre_page' => '3' ), $attributes );
		$this->assertSame( array( 'Property 1' ), $this->titles( $last ) );
		$this->assertMatchesRegularExpression( '/aria-current="page"[^>]*>\s*3\s*</', $last );
		$this->assertStringContainsString( 'href="?mbre_price_max=60000&#038;mbre_page=2"', $last );
		$this->assertStringNotContainsString( 'Next', $last );
		$this->assertMatchesRegularExpression( '/<a [^>]*data-wp-on--click="actions.changePage" href="\?mbre_price_max=60000&#038;mbre_page=2" aria-label="Previous, page 2">Previous</', $last );

		$second = $this->render_panel( $query + array( 'mbre_page' => '2' ), $attributes );
		// The first page has one address, the one without a number.
		$this->assertStringContainsString( 'href="?mbre_price_max=60000" aria-label="Previous, page 1"', $second );
		$this->assertStringContainsString( 'href="?mbre_price_max=60000&#038;mbre_page=3" aria-label="Next, page 3"', $second );

		$after = $this->render_panel( $query + array( 'mbre_page' => '9' ), $attributes );
		$this->assertSame( array(), $this->titles( $after ) );
		$this->assertStringContainsString( 'This page does not exist', $after );
		$this->assertStringContainsString( 'Properties found: 5', $after );
		$this->assertStringNotContainsString( 'aria-current', $after );
		// From a page after the last one, "Previous" leads to the last one.
		$this->assertStringContainsString( 'mbre_page=3" aria-label="Previous, page 3"', $after );

		$this->assertSame( array( 'Property 5', 'Property 4' ), $this->titles( $this->render_panel( $query + array( 'mbre_page' => 'abc' ), $attributes ) ) );
	}

	/**
	 * Far pages are replaced by an ellipsis, except for the first and the last one.
	 *
	 * @return void
	 */
	public function test_panel_long_pagination(): void {
		$this->index( $this->create_properties( 7 ) );

		foreach ( array(
			1 => '1 2 … 7 Next',
			4 => 'Previous 1 … 3 4 5 … 7 Next',
			7 => 'Previous 1 … 6 7',
		) as $page => $expected ) {
			$html = $this->render_panel( array( 'mbre_page' => (string) $page ), '{"showFilters":true,"count":1}' );

			$this->assertSame( 1, preg_match( '/<nav.*<\/nav>/s', $html, $nav ) );
			$this->assertSame( $expected, trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $nav[0] ) ) ) );
		}
	}

	/**
	 * The text finds a property by its title. FULLTEXT finds committed rows only, so the test cleans up itself.
	 *
	 * @return void
	 */
	public function test_panel_text(): void {
		$ids = array_map(
			static fn ( string $title ): int => self::factory()->post->create(
				array(
					'post_type'  => Property::POST_TYPE,
					'post_title' => $title,
				)
			),
			array( 'Khreshchatyk', 'Obolon' )
		);
		$this->index( $ids );
		self::commit_transaction();

		try {
			$html = $this->render_panel( array( 'mbre_text' => 'khresh' ) );
		} finally {
			$table = new IndexTable();
			$table->delete( $table->name(), $ids );
			array_map( static fn ( int $post_id ) => wp_delete_post( $post_id, true ), $ids );
			self::commit_transaction();
		}

		$this->assertStringContainsString( 'Properties found: 1', $html );
		$this->assertStringContainsString( '>Khreshchatyk<', $html );
		$this->assertStringNotContainsString( 'Obolon', $html );
	}

	/**
	 * Two panels on one page have no equal IDs.
	 *
	 * @return void
	 */
	public function test_two_panels(): void {
		preg_match_all( '/ id="([^"]+)"/', $this->render_panel() . $this->render_panel(), $matches );

		$this->assertNotEmpty( $matches[1] );
		$this->assertSame( array_unique( $matches[1] ), $matches[1] );
	}

	/**
	 * The editor preview shows the panel.
	 *
	 * @return void
	 */
	public function test_panel_in_the_editor_preview(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->index( $this->create_properties( 1 ) );

		$request = new WP_REST_Request( 'GET', '/wp/v2/block-renderer/mbre/property-grid' );
		$request->set_param( 'context', 'edit' );
		$request->set_param( 'attributes', array( 'showFilters' => true ) );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString( '<form', $response->get_data()['rendered'] );
		$this->assertSame( array( 'Property 1' ), $this->titles( $response->get_data()['rendered'] ) );
	}

	/**
	 * A page without an answer is an error for caches and crawlers, but only on the page itself.
	 *
	 * @return void
	 */
	public function test_panel_status(): void {
		global $wp_actions;

		$codes = array();
		add_filter(
			'status_header',
			static function ( string $header, int $code ) use ( &$codes ): string {
				// go_to() sends 200 itself.
				if ( 200 !== $code ) {
					$codes[] = $code;
				}

				return $header;
			},
			10,
			2
		);
		$ids   = $this->create_properties( 2 );
		$after = array( 'mbre_page' => '3' );
		$this->index( $ids );

		unset( $wp_actions['template_redirect'] );
		$this->render_panel( $after );

		$wp_actions['template_redirect'] = 1; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Running the action would redirect.
		$this->render_panel();
		$_GET = $after;
		apply_filters( 'the_content', '<!-- wp:mbre/property-grid {"showFilters":true} /-->' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The core filter of post content.

		// On the page of the first property, the grid in the content of the second one is not its own.
		$this->go_to( get_permalink( $ids[0] ) );
		$GLOBALS['post'] = get_post( $ids[1] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- A Query Loop does the same.
		$this->render_panel( $after );
		$this->assertSame( array(), $codes );

		$GLOBALS['post'] = get_post( $ids[0] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Back to the page itself.
		$this->render_panel( $after );
		$this->assertStringContainsString(
			'This page does not exist',
			$this->render_panel(
				array(
					'mbre_page' => '2',
					'mbre_text' => 'nothing',
				)
			)
		);
		( new IndexState() )->mark_not_filled();
		$this->render_panel();
		// A grid without the panel does not need the index.
		$this->render();

		$this->assertSame( array( 404, 404, 503 ), $codes );
	}

	/**
	 * Nothing found is a message with a reset, and the typed text is escaped.
	 *
	 * @return void
	 */
	public function test_panel_with_nothing_found(): void {
		$this->index( $this->create_properties( 1 ) );

		$html = $this->render_panel( array( 'mbre_text' => wp_slash( '"><script>O\'Neil' ) ) );

		$this->assertSame( array(), $this->titles( $html ) );
		$this->assertStringContainsString( 'No properties match these filters', $html );
		$this->assertStringContainsString( 'Reset', $html );
		$this->assertMatchesRegularExpression( '/value="&quot;&gt;&lt;script&gt;O&(#039|apos);Neil"/', $html );
		$this->assertStringNotContainsString( '<script>', $html );
	}

	/**
	 * The advice for an empty result is about the filters that are chosen.
	 *
	 * @return void
	 */
	public function test_panel_advice_when_nothing_is_found(): void {
		$this->index( $this->create_properties( 1 ) );
		$district = (string) self::factory()->term->create(
			array(
				'taxonomy' => Location::TAXONOMY,
				'parent'   => self::factory()->term->create( array( 'taxonomy' => Location::TAXONOMY ) ),
			)
		);
		$text     = array( 'mbre_text' => 'nothing like this' );

		foreach (
			array(
				array( $text, 'Try other words or fewer filters.' ),
				array( $text + array( 'mbre_sort' => 'price-asc' ), 'Try other words or fewer filters.' ),
				array( $text + array( 'mbre_floor_min' => '200' ), 'Try other words or fewer filters.' ),
				// No words to change.
				array( array( 'mbre_floor_min' => '200' ), 'Try fewer filters.' ),
			) as list( $query, $advice )
		) {
			$html = $this->render_panel( $query );

			$this->assertStringContainsString( "<p>$advice</p>", $html );
			$this->assertStringNotContainsString( 'Try a higher price', $html );
		}

		foreach ( array( array( 'mbre_price_max' => '60000' ), array( 'mbre_district' => $district ) ) as $query ) {
			$html = $this->render_panel( $text + $query );

			$this->assertStringContainsString( '<p>Try a higher price or another district.</p>', $html );
			$this->assertStringNotContainsString( 'fewer filters', $html );
		}
	}

	/**
	 * An index that cannot answer is an error, an incomplete one still shows what it has.
	 *
	 * @return void
	 */
	public function test_panel_with_a_broken_index(): void {
		$this->index( $this->create_properties( 1 ) );
		$state = new IndexState();

		$state->mark_incomplete( 'A failed write.' );
		$this->assertSame( array( 'Property 1' ), $this->titles( $this->render_panel() ) );

		$state->mark_not_filled();
		$html = $this->render_panel();
		$this->assertSame( array(), $this->titles( $html ) );
		$this->assertStringContainsString( 'The search is not available', $html );
		$this->assertStringNotContainsString( 'Properties found', $html );
		$this->assertStringNotContainsString( 'No properties match', $html );
	}

	/**
	 * A property that is still in the index but not published any more leaves no empty item.
	 *
	 * @return void
	 */
	public function test_panel_skips_an_unpublished_property(): void {
		$ids = $this->create_properties( 2 );
		$this->index( $ids );
		wp_update_post(
			array(
				'ID'          => $ids[1],
				'post_status' => 'draft',
			)
		);

		$html = $this->render_panel();

		$this->assertSame( array( 'Property 1' ), $this->titles( $html ) );
		$this->assertSame( 1, substr_count( $html, '<li class="mbre-property-grid__item">' ) );
		$this->assertStringContainsString( 'no longer available', $this->render_panel( array(), '{"showFilters":true,"count":1}' ) );
	}

	/**
	 * A property with a password is neither counted nor shown: the index leaves it out.
	 *
	 * @return void
	 */
	public function test_panel_with_a_protected_property(): void {
		$ids = $this->create_properties( 2 );
		wp_update_post(
			array(
				'ID'            => $ids[1],
				'post_password' => 'secret',
			)
		);
		$this->index( $ids );

		$html = $this->render_panel();

		$this->assertSame( array( 'Property 1' ), $this->titles( $html ) );
		$this->assertStringContainsString( 'Properties found: 1', $html );
	}

	/**
	 * The router region holds the whole panel grid, and its context carries the text as typed.
	 *
	 * @return void
	 */
	public function test_panel_is_interactive(): void {
		$text = "\"><b>O'Neil & ";
		$html = new WP_HTML_Tag_Processor( $this->render_panel( array( 'mbre_text' => wp_slash( $text ) ) ) );

		$this->assertTrue( $html->next_tag() );
		$this->assertSame( 'mbre/property-grid', $html->get_attribute( 'data-wp-interactive' ) );
		$this->assertStringStartsWith( 'mbre-property-grid-', (string) $html->get_attribute( 'data-wp-router-region' ) );
		$this->assertSame( $text, json_decode( (string) $html->get_attribute( 'data-wp-context' ), true )['text'] );
		$this->assertTrue( $html->next_tag( array( 'tag_name' => 'input' ) ) );
		$this->assertSame( $text, $html->get_attribute( 'value' ) );
		$this->assertTrue( $html->next_tag( array( 'tag_name' => 'button' ) ) );
		$this->assertNull( $html->get_attribute( 'hidden' ) );
		$this->assertTrue( $html->next_tag( array( 'class_name' => 'mbre-property-grid__results' ) ) );
		$this->assertSame( 'false', $html->get_attribute( 'aria-busy' ) );
		// The line of the waiting indicator is the first thing in the results, and not for a screen reader.
		$this->assertTrue( $html->next_tag() );
		$this->assertTrue( $html->has_class( 'mbre-waiting-bar' ) );
		$this->assertSame( 'true', $html->get_attribute( 'aria-hidden' ) );
		$this->assertContains( 'mbre-property-grid-view-script-module', wp_script_modules()->get_queue() );
		$this->assertStringNotContainsString( 'data-wp-', $this->render() );
	}

	/**
	 * The panel has a place for what the AI mode of the search form says, empty and hidden until the script fills it.
	 *
	 * @return void
	 */
	public function test_panel_notice(): void {
		$html = new WP_HTML_Tag_Processor( $this->render_panel() );

		$this->assertTrue( $html->next_tag() );
		$this->assertSame( '', json_decode( (string) $html->get_attribute( 'data-wp-context' ), true )['notice'] );
		$this->assertTrue( $html->next_tag( array( 'class_name' => 'mbre-property-grid__notice' ) ) );
		$this->assertTrue( $html->get_attribute( 'hidden' ) );
		$this->assertSame( array( 'parsed', 'unrecognised', 'unavailable', 'plain', 'empty' ), array_keys( wp_interactivity_state( 'mbre/property-grid' )['notices'] ) );
		$this->assertStringNotContainsString( 'mbre-property-grid__notice', $this->render() );
	}

	/**
	 * The panel links to the map search page only when somebody, such as the theme, gives its address.
	 *
	 * @return void
	 */
	public function test_panel_map_link(): void {
		$this->index( $this->create_properties( 1 ) );
		$this->assertStringNotContainsString( 'mbre-property-grid__map', $this->render_panel() );

		$given = array();
		add_filter(
			'mbre_map_url',
			static function ( mixed $url ) use ( &$given ): string {
				$given[] = $url;

				return 'http://example.org/map/?a=1&b=2';
			}
		);
		$html = $this->render_panel( array( 'mbre_rooms' => '2' ) );

		// The link is a part of the form, which the router replaces with the one of the new page.
		$this->assertSame( 1, preg_match_all( '~<form\b.*?<a class="mbre-property-grid__map" href="([^"]+)">\s*<svg [^>]*aria-hidden="true"[^>]*>.*?</svg>\s*Show on the map\s*</a>.*?</form>~s', $html, $matches ) );
		// The filters of the catalog are not carried over to the map.
		$this->assertSame( array( 'http://example.org/map/?a=1&#038;b=2' ), $matches[1] );
		$this->assertSame( array( '' ), $given );
		$this->assertSame( 1, substr_count( $html, 'mbre-property-grid__map"' ) );

		// A grid without the panel has no link.
		$this->assertStringNotContainsString( 'mbre-property-grid__map', $this->render() );
	}

	/**
	 * An address that is not one gives no link and no notice.
	 *
	 * @dataProvider data_wrong_map_addresses
	 *
	 * @param mixed $url What a callback has returned.
	 * @return void
	 */
	public function test_panel_wrong_map_address( mixed $url ): void {
		$this->index( $this->create_properties( 1 ) );
		add_filter( 'mbre_map_url', static fn (): mixed => $url );

		$html = $this->render_panel();

		$this->assertStringContainsString( 'Properties found: 1', $html );
		$this->assertStringNotContainsString( 'mbre-property-grid__map', $html );
	}

	/**
	 * Data for test_panel_wrong_map_address().
	 *
	 * @return array<string, array{mixed}>
	 */
	public static function data_wrong_map_addresses(): array {
		return array(
			'empty'   => array( '' ),
			'null'    => array( null ),
			'false'   => array( false ),
			'list'    => array( array( 'http://example.org/map/' ) ),
			'number'  => array( 5 ),
			'script'  => array( 'javascript:alert(1)' ),
			'another' => array( 'ftp://example.org/map/' ),
			'path'    => array( '/map/' ),
			'query'   => array( '?p=5' ),
			'word'    => array( 'map' ),
			'no host' => array( 'http:///map/' ),
			'scheme'  => array( '//example.org/map/' ),
		);
	}

	/**
	 * Renders a grid with the panel.
	 *
	 * @param array<string, string> $query      Query string parameters.
	 * @param string                $attributes Attributes as JSON.
	 * @return string
	 */
	private function render_panel( array $query = array(), string $attributes = '{"showFilters":true}' ): string {
		$_GET = $query;

		return $this->render( $attributes );
	}

	/**
	 * Returns what a visitor gets from the floor fields: the value, "aria-invalid" and the text of the description.
	 *
	 * @param string $html Grid markup.
	 * @return array<string, array{string, string|null, string}> By field name.
	 */
	private function floor_fields( string $html ): array {
		$tags   = new WP_HTML_Tag_Processor( $html );
		$fields = array();

		while ( $tags->next_tag( array( 'class_name' => 'mbre-property-grid__floor' ) ) ) {
			$texts = array();

			foreach ( explode( ' ', (string) $tags->get_attribute( 'aria-describedby' ) ) as $id ) {
				$this->assertSame( 1, preg_match( '/<p [^>]*id="' . preg_quote( $id, '/' ) . '"[^>]*>([^<]*)</', $html, $matches ), $id );
				$texts[] = html_entity_decode( $matches[1] );
			}

			$fields[ (string) $tags->get_attribute( 'name' ) ] = array(
				(string) $tags->get_attribute( 'value' ),
				$tags->get_attribute( 'aria-invalid' ),
				implode( ' ', array_filter( $texts ) ),
			);
		}

		return $fields;
	}

	/**
	 * Returns the names of the fields described by an element.
	 *
	 * @param string $html Grid markup.
	 * @param string $id   Element ID.
	 * @return list<string>
	 */
	private function described_fields( string $html, string $id ): array {
		$tags  = new WP_HTML_Tag_Processor( $html );
		$names = array();

		while ( $tags->next_tag() ) {
			if ( in_array( $id, explode( ' ', (string) $tags->get_attribute( 'aria-describedby' ) ), true ) ) {
				$names[] = (string) $tags->get_attribute( 'name' );
			}
		}

		return $names;
	}

	/**
	 * Returns the titles of the cards in their order.
	 *
	 * @param string $html Grid markup.
	 * @return list<string>
	 */
	private function titles( string $html ): array {
		preg_match_all( '/>(Property \d+)</', $html, $matches );

		return $matches[1];
	}

	/**
	 * Writes properties to the search index.
	 *
	 * @param int[] $ids Property IDs.
	 * @return void
	 */
	private function index( array $ids ): void {
		$table = new IndexTable();

		$this->assertTrue( $table->write( $table->name(), ( new RowBuilder( new IndexLanguage() ) )->build_many( $ids ) ) );
		( new IndexState() )->mark_complete( microtime( true ) );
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
	 * @return list<int>
	 */
	private function create_properties( int $count ): array {
		$ids = array();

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
			$ids[] = $post_id;
		}

		return $ids;
	}
}
