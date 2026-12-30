<?php
/**
 * Tests for the card field of the property search endpoint.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Rest;

use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Rest\PropertiesController;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Tests\Integration\Blocks\SourceBlocks;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * Tests of "card_html": the card block of each found property, only for a request that names it.
 */
final class PropertiesCardFieldTest extends WP_UnitTestCase {

	use SourceBlocks;

	/**
	 * Properties, the cheapest first.
	 *
	 * @var array<int, int>
	 */
	private array $post_ids = array();

	/**
	 * How many cards were rendered.
	 *
	 * @var int
	 */
	private int $rendered = 0;

	/**
	 * Creates three properties with their index rows and counts the cards that are rendered.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->register_source_blocks();

		foreach ( array( 1, 2, 3 ) as $number ) {
			$this->post_ids[] = self::factory()->post->create(
				array(
					'post_type'  => Property::POST_TYPE,
					'post_title' => "Home $number",
					'post_date'  => "2026-01-0$number 00:00:00",
					'meta_input' => array(
						MetaKey::Price->value   => 1000 * $number,
						MetaKey::Rooms->value   => $number,
						MetaKey::Address->value => "Sadova, $number",
					),
				)
			);
		}

		// What a card reads besides the post: a cover among several photos, a district under a city and an agency.
		$city     = self::factory()->term->create( array( 'taxonomy' => Location::TAXONOMY ) );
		$district = self::factory()->term->create(
			array(
				'taxonomy' => Location::TAXONOMY,
				'parent'   => $city,
			)
		);
		$agency   = self::factory()->term->create( array( 'taxonomy' => Agency::TAXONOMY ) );

		foreach ( $this->post_ids as $post_id ) {
			wp_set_object_terms( $post_id, $district, Location::TAXONOMY );
			wp_set_object_terms( $post_id, $agency, Agency::TAXONOMY );

			foreach ( array( 'cover', 'kitchen' ) as $name ) {
				$photo_id = self::factory()->attachment->create(
					array(
						'file'           => "$name-$post_id.jpg",
						'post_parent'    => $post_id,
						'post_mime_type' => 'image/jpeg',
					)
				);
				wp_update_attachment_metadata(
					$photo_id,
					array(
						'file'   => "$name-$post_id.jpg",
						'width'  => 768,
						'height' => 512,
						'sizes'  => array(
							'medium' => array(
								'file'   => "$name-$post_id-300x200.jpg",
								'width'  => 300,
								'height' => 200,
							),
						),
					)
				);

				if ( 'cover' === $name ) {
					update_post_meta( $post_id, '_thumbnail_id', $photo_id );
				}
			}
		}

		$table = new IndexTable();
		$table->write( $table->name(), ( new RowBuilder() )->build_many( $this->post_ids ) );
		( new IndexState() )->mark_complete( microtime( true ) );

		add_filter(
			'render_block_mbre/property-card',
			function ( string $html ): string {
				++$this->rendered;

				return $html;
			}
		);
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
	 * A request that names the field gets the compact card of each property, in the order of the answer.
	 *
	 * @return void
	 */
	public function test_card_of_each_property(): void {
		$response = $this->request(
			array(
				'_fields' => 'id,card_html',
				'sort'    => 'price-asc',
			)
		);
		$items    = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $this->post_ids, array_column( $items, 'id' ) );
		$this->assertSame( 3, $this->rendered );

		foreach ( $items as $index => $item ) {
			$number = $index + 1;
			$html   = $item['card_html'];

			$this->assertSame( array( 'id', 'card_html' ), array_keys( $item ) );
			$this->assertIsString( $html );
			$this->assertStringStartsWith( '<article class="mbre-property-card mbre-property-card--row wp-block-mbre-property-card"', $html );
			$this->assertStringEndsWith( '</article>', $html );
			$this->assertStringContainsString( '<h2 class="mbre-property-card__title">', $html, 'The list has no heading of its own under the title of the page.' );
			$this->assertSame( 1, substr_count( $html, '<a ' ), 'The whole card is one link.' );
			$this->assertStringContainsString( 'href="' . esc_url( get_permalink( $item['id'] ) ) . '"', $html );
			$this->assertStringContainsString( ">Home $number</span>", $html );
			$this->assertStringContainsString( "Sadova, $number", $html );
			$this->assertMatchesRegularExpression( '/<img [^>]*cover-' . $item['id'] . '\.jpg[^>]* sizes="[^"]*132px"/', $html, 'The cover, for the width it has beside the text.' );
			$this->assertStringContainsString( '2 photos', $html );
		}

		$this->assertTrue( rest_validate_value_from_schema( $items[0], $this->schema() ) );
	}

	/**
	 * The ordinary answer has no card and renders none: it is as heavy and as fast as before.
	 *
	 * @return void
	 */
	public function test_only_when_named(): void {
		$schema = $this->schema();
		$this->assertSame( 'string', $schema['properties']['card_html']['type'] );
		$this->assertStringContainsString( '_fields', $schema['properties']['card_html']['description'] );

		$queries = array();

		foreach ( array( array(), array( '_fields' => 'id,title,price' ), array( '_fields' => 'id,card_html_more' ), array( '_fields' => 'card_html' ) ) as $arguments ) {
			wp_cache_flush();
			get_option( 'permalink_structure' );
			( new IndexState() )->problem();
			$before = get_num_queries();
			$items  = $this->request( $arguments )->get_data();

			$queries[] = get_num_queries() - $before;
			$this->assertCount( 3, $items );
			// WordPress adds the ID to every list of fields.
			$this->assertSame( array( 'id', 'card_html' ) === array_keys( $items[0] ), isset( $items[0]['card_html'] ) );
		}

		$this->assertSame( 3, $this->rendered, 'Only the last request rendered cards.' );
		$this->assertSame( $queries[0], $queries[1] );
		$this->assertSame( $queries[0], $queries[2] );

		// The whole default answer names every field of the schema but the card.
		$this->assertSame( array_diff( array_keys( $schema['properties'] ), array( PropertiesController::CARD_FIELD ) ), array_keys( $this->request( array() )->get_data()[0] ) );
	}

	/**
	 * The cards of a page take a fixed number of queries, whatever the number of properties.
	 *
	 * @return void
	 */
	public function test_no_query_per_card(): void {
		$count = function ( string $per_page ): int {
			wp_cache_flush();
			get_option( 'permalink_structure' );
			( new IndexState() )->problem();
			$before = get_num_queries();
			$this->request(
				array(
					'_fields'  => 'card_html',
					'per_page' => $per_page,
				)
			);

			return get_num_queries() - $before;
		};

		$this->assertSame( $count( '1' ), $count( '3' ), 'The photos, the districts and the agency of three cards are read as those of one.' );
	}

	/**
	 * The card escapes what it prints: markup in a title or an address reaches the list as text.
	 *
	 * @return void
	 */
	public function test_card_is_escaped(): void {
		update_post_meta( $this->post_ids[0], MetaKey::Address->value, 'Sadova <img src=x onerror=alert(1)> "1"' );
		add_filter( 'the_title', static fn (): string => '<b onmouseover="alert(1)">Loft</b> & <script>alert(2)</script>' );

		$html = $this->request(
			array(
				'_fields' => 'card_html',
				'rooms'   => 1,
			)
		)->get_data()[0]['card_html'];

		$this->assertStringContainsString( '>Loft &amp;</span>', $html );
		$this->assertStringContainsString( '>Sadova &quot;1&quot;, ', $html );

		foreach ( array( '<script', '<b', '<img src=x', 'onmouseover="', 'onerror=alert(1)>' ) as $markup ) {
			$this->assertStringNotContainsString( $markup, $html );
		}

		$this->assertSame( 1, preg_match_all( '/<a\b/', $html ) );
		$this->assertSame( 0, preg_match( '/\son[a-z]+\s*=/i', (string) preg_replace( '/>[^<]*</', '><', $html ) ), 'No tag has a handler as an attribute.' );
	}

	/**
	 * A property that is not public any more has no card, as it has no item.
	 *
	 * @return void
	 */
	public function test_protected_property(): void {
		wp_update_post(
			array(
				'ID'            => $this->post_ids[0],
				'post_password' => 'secret',
			)
		);

		$items = $this->request( array( '_fields' => 'id,card_html' ) )->get_data();

		$this->assertNotContains( $this->post_ids[0], array_column( $items, 'id' ) );
		$this->assertNotContains( '', array_column( $items, 'card_html' ) );
	}

	/**
	 * Returns the schema of an item.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(): array {
		return rest_handle_options_request( null, rest_get_server(), new WP_REST_Request( 'OPTIONS', '/mbre/v1/properties' ) )->get_data()['schema'];
	}

	/**
	 * Sends a request.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @return WP_REST_Response
	 */
	private function request( array $arguments ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', '/mbre/v1/properties' );
		$request->set_query_params( $arguments );

		return rest_do_request( $request );
	}
}
