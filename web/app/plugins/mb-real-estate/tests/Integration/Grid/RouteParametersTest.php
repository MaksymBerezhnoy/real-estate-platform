<?php
/**
 * Tests for the grid with plain permalinks.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Grid;

use MB\RealEstate\Grid\RouteParameters;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexLanguage;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Taxonomies\Feature;
use MB\RealEstate\Tests\Integration\Blocks\SourceBlocks;
use WP_HTML_Tag_Processor;
use WP_UnitTestCase;

/**
 * Route parameters tests. The test suite runs with plain permalinks.
 */
final class RouteParametersTest extends WP_UnitTestCase {

	use SourceBlocks;

	private const GRID = '<!-- wp:mbre/property-grid {"showFilters":true,"count":2} /-->';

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
	 * Puts the built blocks and plain permalinks back.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->restore_built_blocks();
		$this->set_permalink_structure( '' );
		$_GET = array();
		parent::tear_down();
	}

	/**
	 * Only the parameters that WordPress has used to find the page are kept, as they are in the address.
	 *
	 * @dataProvider data_addresses
	 *
	 * @param string                $query    Query string.
	 * @param array<string, string> $expected Route parameters.
	 * @return void
	 */
	public function test_route_of_an_address( string $query, array $expected ): void {
		$this->go_to( home_url( "/?$query" ) );

		$this->assertSame( $expected, RouteParameters::all() );
	}

	/**
	 * Returns addresses with their route parameters.
	 *
	 * @return array<string, array{string, array<string, string>}>
	 */
	public static function data_addresses(): array {
		return array(
			'home page'               => array( '', array() ),
			'filters only'            => array( 'mbre_rooms=2&mbre_page=3', array() ),
			'archive'                 => array( 'post_type=mbre_property&mbre_rooms=2&utm_source=x', array( 'post_type' => 'mbre_property' ) ),
			'refused floor'           => array( 'post_type=mbre_property&mbre_floor_min=999', array( 'post_type' => 'mbre_property' ) ),
			'empty value'             => array( 'mbre_feature=', array() ),
			'page number and preview' => array( 'page_id=7&paged=3&preview=true', array( 'page_id' => '7' ) ),
			'either of two terms'     => array( 'mbre_feature=balcony,parking', array( 'mbre_feature' => 'balcony,parking' ) ),
			// PHP reads "+" as a space, WordPress turns it back in its own variables only.
			'both terms'              => array( 'mbre_feature=balcony+parking', array( 'mbre_feature' => 'balcony parking' ) ),
			'list of post types'      => array( 'post_type[]=mbre_property', array() ),
			'list of pages'           => array( 'page_id[]=7', array() ),
		);
	}

	/**
	 * A parameter that does not choose the page is left out even though WordPress knows it.
	 *
	 * @return void
	 */
	public function test_parameters_of_other_features_are_left_out(): void {
		global $wp;

		$this->go_to( home_url( '/?post_type=mbre_property' ) );

		foreach ( array( 'paged', 'page', 'cpage', 'preview', 'preview_id', 'preview_nonce', 'feed', 'embed', 'tb', 'replytocom', 'error', 's' ) as $name ) {
			$_GET[ $name ]           = '1';
			$wp->query_vars[ $name ] = '1';
			$wp->add_query_var( $name );
		}

		$this->assertSame( array( 'post_type' => 'mbre_property' ), RouteParameters::all() );
	}

	/**
	 * A query var that is not in the address, or has another value there, is not a part of the link.
	 *
	 * @return void
	 */
	public function test_query_vars_from_a_filter_are_left_out(): void {
		add_filter(
			'request',
			static fn ( array $vars ): array => array(
				'author'       => '5',
				'mbre_feature' => 'other',
			) + $vars
		);
		$this->go_to( home_url( '/?post_type=mbre_property&mbre_feature=balcony' ) );

		$this->assertSame( '5', $GLOBALS['wp']->query_vars['author'] );
		$this->assertSame( array( 'post_type' => 'mbre_property' ), RouteParameters::all() );
	}

	/**
	 * WordPress adds slashes to a real request, which go_to() does not do.
	 *
	 * @return void
	 */
	public function test_slashes_are_removed(): void {
		$this->go_to( home_url( '/?mbre_feature=balcony' ) );
		$_GET['mbre_feature']                      = 'a\\"b';
		$GLOBALS['wp']->query_vars['mbre_feature'] = 'a\\"b';

		$this->assertSame( array( 'mbre_feature' => 'a"b' ), RouteParameters::all() );
	}

	/**
	 * In a REST response the address is that of the endpoint: its parameters do not lead to a page.
	 *
	 * @return void
	 */
	public function test_no_parameters_in_a_rest_response(): void {
		$this->go_to( home_url( '/?orderby=title&order=asc' ) );
		$this->assertSame( array( 'order', 'orderby' ), array_keys( RouteParameters::all() ) );

		$_GET['rest_route']                      = '/wp/v2/pages';
		$GLOBALS['wp']->query_vars['rest_route'] = '/wp/v2/pages';

		$this->assertSame( array(), RouteParameters::all() );
	}

	/**
	 * With pretty permalinks the path is the route.
	 *
	 * @return void
	 */
	public function test_no_parameters_with_pretty_permalinks(): void {
		$this->set_permalink_structure( '/%postname%/' );
		( new Property() )->register_post_type();
		flush_rewrite_rules( false );

		$this->go_to( home_url( '/properties/?post_type=mbre_property&mbre_rooms=2' ) );

		$this->assertTrue( is_post_type_archive( Property::POST_TYPE ) );
		$this->assertSame( array(), RouteParameters::all() );

		$html = do_blocks( self::GRID );

		$this->assertStringContainsString( 'href="?"', $html );
		$this->assertStringNotContainsString( 'type="hidden"', $html );
		$this->assertStringNotContainsString( 'post_type=', $html );
	}

	/**
	 * Every link of the grid and its form lead to the page they are on.
	 *
	 * @dataProvider data_pages
	 *
	 * @param string $name Name of the route parameter.
	 * @return void
	 */
	public function test_links_and_form_stay_on_the_page( string $name ): void {
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$term_id = self::factory()->term->create(
			array(
				'taxonomy' => Feature::TAXONOMY,
				'slug'     => 'balcony',
			)
		);
		$this->create_properties( 6, $term_id );

		list( $value, $is_there ) = array(
			'post_type'    => array( 'mbre_property', static fn (): bool => is_post_type_archive( Property::POST_TYPE ) ),
			'page_id'      => array( (string) $page_id, static fn (): bool => is_page( $page_id ) ),
			'mbre_feature' => array( 'balcony', static fn (): bool => is_tax( Feature::TAXONOMY, $term_id ) ),
		)[ $name ];

		$html  = $this->open( "$name=$value&mbre_rooms=2&mbre_sort=price-asc&mbre_page=2&paged=1" );
		$links = $this->links( $html );
		$form  = $this->form( $html );

		$this->assertTrue( $is_there() );
		// Reset, "Previous", three numbers and "Next".
		$this->assertCount( 6, $links );
		$this->assertSame( 1, substr_count( $html, '<input type="hidden"' ) );
		$this->assertSame(
			array(
				$name        => $value,
				'mbre_rooms' => '2',
				'mbre_sort'  => 'price-asc',
			),
			$form
		);

		// The sort order is a field of the form.
		$addresses = array( ...$links, '?' . http_build_query( array( 'mbre_sort' => 'price-desc' ) + $form ) );

		foreach ( $addresses as $address ) {
			$this->assertSame( 1, substr_count( $address, "$name=" ), $address );
			$this->assertStringNotContainsString( 'paged', $address );
			$this->go_to( home_url( "/$address" ) );
			$this->assertTrue( $is_there(), $address );
		}
	}

	/**
	 * Returns the route parameters of the pages that may have a grid.
	 *
	 * @return array<string, array{string}>
	 */
	public static function data_pages(): array {
		return array(
			'archive of the post type' => array( 'post_type' ),
			'page'                     => array( 'page_id' ),
			'archive of a term'        => array( 'mbre_feature' ),
		);
	}

	/**
	 * A value from the address cannot break out of the markup and is the same in the form and in the links.
	 *
	 * @return void
	 */
	public function test_value_is_escaped(): void {
		// The entities are text here: a browser must not turn them into characters.
		$value = '"><script>&amp;&lt;';
		$html  = $this->open( 'mbre_rooms=2&mbre_feature=' . rawurlencode( $value ) );

		$this->assertStringNotContainsString( '<script', $html );
		$this->assertSame( $value, $this->form( $html )['mbre_feature'] ?? null );

		foreach ( $this->links( $html ) as $link ) {
			wp_parse_str( ltrim( $link, '?' ), $query );
			$this->assertSame( $value, $query['mbre_feature'] ?? null );
		}
	}

	/**
	 * Opens an address and renders a grid with the filter panel on it.
	 *
	 * @param string $query Query string.
	 * @return string
	 */
	private function open( string $query ): string {
		$this->go_to( home_url( "/?$query" ) );

		return do_blocks( self::GRID );
	}

	/**
	 * Returns the links of a grid that are not links of the cards.
	 *
	 * @param string $html Grid markup.
	 * @return list<string>
	 */
	private function links( string $html ): array {
		$links = array();
		$tags  = new WP_HTML_Tag_Processor( $html );

		while ( $tags->next_tag( array( 'tag_name' => 'a' ) ) ) {
			if ( null !== $tags->get_attribute( 'data-wp-on--click' ) ) {
				$links[] = (string) $tags->get_attribute( 'href' );
			}
		}

		return $links;
	}

	/**
	 * Returns the filled fields that a browser would send with the form.
	 *
	 * @param string $html Grid markup.
	 * @return array<string, string>
	 */
	private function form( string $html ): array {
		$fields = array();
		$select = '';
		$tags   = new WP_HTML_Tag_Processor( $html );

		while ( $tags->next_tag() ) {
			$name  = (string) $tags->get_attribute( 'name' );
			$value = (string) $tags->get_attribute( 'value' );

			if ( 'SELECT' === $tags->get_tag() ) {
				$select = $name;
			} elseif ( 'OPTION' === $tags->get_tag() && null !== $tags->get_attribute( 'selected' ) ) {
				$fields[ $select ] = $value;
			} elseif ( 'INPUT' === $tags->get_tag() && ( 'radio' !== $tags->get_attribute( 'type' ) || null !== $tags->get_attribute( 'checked' ) ) ) {
				$fields[ $name ] = $value;
			}
		}

		return array_filter( $fields, static fn ( string $value ): bool => '' !== $value );
	}

	/**
	 * Creates indexed properties with two rooms.
	 *
	 * @param int $count   Number of properties.
	 * @param int $term_id Feature of every property.
	 * @return void
	 */
	private function create_properties( int $count, int $term_id ): void {
		$ids = self::factory()->post->create_many( $count, array( 'post_type' => Property::POST_TYPE ) );

		foreach ( $ids as $id ) {
			update_post_meta( $id, MetaKey::Rooms->value, 2 );
			wp_set_object_terms( $id, $term_id, Feature::TAXONOMY );
		}

		$table = new IndexTable();
		$this->assertTrue( $table->write( $table->name(), ( new RowBuilder( new IndexLanguage() ) )->build_many( $ids ) ) );
		( new IndexState() )->mark_complete( microtime( true ) );
	}
}
