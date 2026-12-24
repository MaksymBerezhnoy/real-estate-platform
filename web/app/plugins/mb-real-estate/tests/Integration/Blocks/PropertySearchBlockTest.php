<?php
/**
 * Tests for the property search block template.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Blocks;

use MB\RealEstate\Grid\GridFilters;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\SearchSort;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use WP_HTML_Tag_Processor;
use WP_Term;
use WP_UnitTestCase;

/**
 * Property search block tests. They render the source template, so no build is needed.
 */
final class PropertySearchBlockTest extends WP_UnitTestCase {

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
	 * Puts the built blocks and plain permalinks back.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->restore_built_blocks();
		$_GET = array();
		$this->set_permalink_structure( '' );
		parent::tear_down();
	}

	/**
	 * The form opens the catalog with the chosen filters, with pretty and with plain permalinks.
	 *
	 * @return void
	 */
	public function test_submitted_form_opens_the_filtered_catalog(): void {
		$type     = (string) $this->create_type();
		$district = (string) $this->create_district();

		foreach ( array(
			'/%postname%/' => '/properties/',
			''             => '/',
		) as $structure => $path ) {
			$this->set_permalink_structure( $structure );
			( new Property() )->register_post_type();
			flush_rewrite_rules( false );

			$filters = $this->submit(
				array(
					'mbre_text'      => "Сім'ї & <b>",
					'mbre_type'      => $type,
					'mbre_district'  => $district,
					'mbre_rooms'     => '4',
					'mbre_price_max' => '100000',
				),
				$path
			);

			$this->assertSame(
				array(
					'text'      => "Сім'ї & <b>",
					'type'      => $type,
					'district'  => $district,
					'price_max' => '100000',
					'rooms'     => '4',
				),
				array_filter( $filters->values )
			);

			$this->assertFalse( $this->submit( array(), $path )->is_active(), 'An empty form filters nothing.' );
		}
	}

	/**
	 * The lists hold exactly the values the catalog accepts.
	 *
	 * @return void
	 */
	public function test_options_are_those_of_the_catalog(): void {
		$this->create_type();
		$this->create_type();
		$this->create_district();
		$this->create_district();

		$catalog = ( new GridFilters( array(), SearchSort::Newest, 'en' ) )->options;
		$offered = $this->offered_values( $this->render() );

		$this->assertSame( array( 'mbre_district', 'mbre_type', 'mbre_rooms', 'mbre_price_max' ), array_keys( $offered ) );

		foreach ( $offered as $name => $values ) {
			$field = substr( $name, strlen( GridFilters::PREFIX ) );

			$this->assertGreaterThan( 2, count( $values ) );
			$this->assertSame( array_map( 'strval', array_keys( $catalog[ $field ] ) ), $values );

			foreach ( $values as $value ) {
				$this->assertSame( $value, ( new GridFilters( array( $name => $value ), SearchSort::Newest, 'en' ) )->values[ $field ] );
			}
		}
	}

	/**
	 * The form reads the property types and the districts, two queries for each: the IDs and the terms.
	 *
	 * @return void
	 */
	public function test_queries(): void {
		$this->create_type();
		$this->create_district();
		$this->create_district();
		wp_cache_flush();

		$queries = array();
		add_filter(
			'query',
			static function ( string $query ) use ( &$queries ): string {
				if ( str_contains( $query, $GLOBALS['wpdb']->term_taxonomy ) ) {
					$queries[] = $query;
				}

				return $query;
			}
		);
		$this->render();

		// The list of districts adds one for their cities, however many there are.
		$this->assertLessThanOrEqual( 5, count( $queries ), implode( "\n", $queries ) );
	}

	/**
	 * The lists have no visible label, so their first option says what it is about.
	 *
	 * @return void
	 */
	public function test_first_options_explain_themselves(): void {
		$html = $this->render();

		$this->assertMatchesRegularExpression( '/<option value="">All types</', $html );
		$this->assertMatchesRegularExpression( '/<option value="">All districts</', $html );
		$this->assertMatchesRegularExpression( '/<option value="">Rooms: all</', $html );
		$this->assertMatchesRegularExpression( '/<option value="">Price to</', $html );
	}

	/**
	 * Without a catalog page there is nothing to open.
	 *
	 * @return void
	 */
	public function test_no_output_without_an_archive(): void {
		$this->assertNotSame( '', $this->render() );

		add_filter( 'post_type_archive_link', '__return_false' );

		$this->assertSame( '', $this->render() );
	}

	/**
	 * Every control has its own label and each form its own title, also with two forms on the page.
	 *
	 * @return void
	 */
	public function test_two_forms(): void {
		$html = $this->render() . $this->render();
		$tags = new WP_HTML_Tag_Processor( $html );
		$ids  = array();
		$used = array();

		while ( $tags->next_tag() ) {
			$ids[]  = $tags->get_attribute( 'id' );
			$used[] = $tags->get_attribute( 'for' ) ?? $tags->get_attribute( 'aria-labelledby' );
		}

		$ids  = array_filter( $ids );
		$used = array_filter( $used );

		$this->assertCount( 12, $ids );
		$this->assertSame( $ids, array_unique( $ids ) );
		$this->assertEqualsCanonicalizing( $ids, $used );
		$this->assertSame( 2, preg_match_all( '/<form [^>]*aria-labelledby="([^"]+)"[^>]*>\s*<p [^>]*id="\1"[^>]*>Search by parameters</', $html ) );
	}

	/**
	 * A term name with HTML stays text.
	 *
	 * @return void
	 */
	public function test_term_name_is_escaped(): void {
		// WordPress cleans a name when it is saved: an import straight into the database would not.
		remove_all_filters( 'pre_term_name' );
		$this->create_type( 'R&D </select><script>"x"</script>' );

		$this->assertStringContainsString( '>R&amp;D &lt;/select&gt;&lt;script&gt;&quot;x&quot;&lt;/script&gt;</option>', $this->render() );
	}

	/**
	 * Markup that a filter adds to the catalog link stays text, in the address and in the hidden input.
	 *
	 * @return void
	 */
	public function test_archive_link_is_escaped(): void {
		add_filter( 'post_type_archive_link', static fn (): string => home_url( '/?a"><i>=b"><u>' ) );

		$html = $this->render();
		$tags = new WP_HTML_Tag_Processor( $html );

		// esc_url() drops the characters that are not allowed in an address.
		$this->assertTrue( $tags->next_tag( array( 'tag_name' => 'form' ) ) );
		$this->assertSame( home_url( '/?ai=bu' ), $tags->get_attribute( 'action' ) );
		$this->assertEqualsCanonicalizing( array( 'class', 'aria-labelledby', 'role', 'method', 'action' ), $tags->get_attribute_names_with_prefix( '' ) );

		$this->assertTrue( $tags->next_tag( array( 'tag_name' => 'input' ) ) );
		$this->assertSame( array( 'hidden', 'a"><i>', 'b"><u>' ), array_map( array( $tags, 'get_attribute' ), array( 'type', 'name', 'value' ) ) );
		$this->assertEqualsCanonicalizing( array( 'type', 'name', 'value' ), $tags->get_attribute_names_with_prefix( '' ) );

		$this->assertDoesNotMatchRegularExpression( '/<[iu]>/', $html );
	}

	/**
	 * A link from another page can lead to the form.
	 *
	 * @return void
	 */
	public function test_anchor(): void {
		$this->assertMatchesRegularExpression( '/^<form [^>]*id="search"/', $this->render( '{"anchor":"search"}' ) );
	}

	/**
	 * Submits the form the way a browser does, with the script off, and checks that the catalog opens.
	 *
	 * @param array<string, string> $values Filled in fields by name, the others stay as printed.
	 * @param string                $path   Expected path of the address.
	 * @return GridFilters Filters the catalog reads from the address.
	 */
	private function submit( array $values, string $path ): GridFilters {
		$tags   = new WP_HTML_Tag_Processor( $this->render() );
		$action = '';
		$fields = array();

		while ( $tags->next_tag() ) {
			$name = $tags->get_attribute( 'name' );

			if ( 'FORM' === $tags->get_tag() ) {
				$this->assertSame( 'get', $tags->get_attribute( 'method' ) );
				$action = (string) $tags->get_attribute( 'action' );
			} elseif ( is_string( $name ) ) {
				$fields[ $name ] = (string) $tags->get_attribute( 'value' );
			}
		}

		$this->assertSame( array(), array_diff_key( $values, $fields ) );

		// A GET form replaces the query string of its address.
		$url = strtok( $action, '?' );
		$this->assertSame( home_url( $path ), $url );
		$this->go_to( $url . '?' . http_build_query( $values + $fields ) );

		$this->assertTrue( is_post_type_archive( Property::POST_TYPE ) );

		return new GridFilters( wp_unslash( $_GET ), SearchSort::Newest, 'en' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Set by go_to().
	}

	/**
	 * Returns the values of the lists.
	 *
	 * @param string $html Rendered block.
	 * @return array<string, list<string>> By field name.
	 */
	private function offered_values( string $html ): array {
		$tags   = new WP_HTML_Tag_Processor( $html );
		$values = array();
		$name   = '';

		while ( $tags->next_tag() ) {
			if ( 'SELECT' === $tags->get_tag() ) {
				$name = (string) $tags->get_attribute( 'name' );
			} elseif ( 'OPTION' === $tags->get_tag() ) {
				$values[ $name ][] = (string) $tags->get_attribute( 'value' );
			}
		}

		return $values;
	}

	/**
	 * Creates a property type in use.
	 *
	 * @param string|null $name Name, null for a generated one.
	 * @return int
	 */
	private function create_type( ?string $name = null ): int {
		$args = array( 'taxonomy' => PropertyType::TAXONOMY );
		$type = self::factory()->term->create( null === $name ? $args : $args + array( 'name' => $name ) );
		wp_set_object_terms( self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) ), $type, PropertyType::TAXONOMY );

		return $type;
	}

	/**
	 * Creates a district with a property.
	 *
	 * @return int
	 */
	private function create_district(): int {
		$city     = get_term_by( 'slug', 'kyiv', Location::TAXONOMY );
		$city_id  = $city instanceof WP_Term ? $city->term_id : wp_insert_term( 'Kyiv', Location::TAXONOMY )['term_id'];
		$district = self::factory()->term->create(
			array(
				'taxonomy' => Location::TAXONOMY,
				'parent'   => $city_id,
			)
		);
		wp_set_object_terms( self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) ), $district, Location::TAXONOMY );

		return $district;
	}

	/**
	 * Renders the block.
	 *
	 * @param string $attributes Block attributes as JSON.
	 * @return string
	 */
	private function render( string $attributes = '' ): string {
		return trim( do_blocks( "<!-- wp:mbre/property-search $attributes /-->" ) );
	}
}
