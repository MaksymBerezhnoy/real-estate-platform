<?php
/**
 * Tests for the pages of the site in two languages.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Polylang;

use MB\RealEstate\Grid\GridFilters;
use MB\RealEstate\I18n\LanguageSetup;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Search\SearchSort;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use MB\RealEstate\Tests\Integration\Theme\ProjectTheme;
use PLL_Admin;
use PLL_Base;
use PLL_Frontend;
use PLL_Model;
use PLL_REST_Request;
use Polylang;
use WP_Block_Type_Registry;
use WP_HTML_Tag_Processor;
use WP_REST_Request;
use WP_Syntex\Polylang\Options\Options;
use WP_UnitTestCase;

/**
 * Tests of the theme and the filters with the real Polylang, as a visitor sees them.
 */
final class SiteLanguagesTest extends WP_UnitTestCase {

	private const SWITCHER = 'polylang/language-switcher';

	/**
	 * Terms by slug and language. Only the Pecherskyi district has no translation.
	 *
	 * @var array<string, array<string, int>>
	 */
	private array $terms = array();

	/**
	 * Creates the languages, terms in both and a property in Ukrainian.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		if ( ! class_exists( Polylang::class ) ) {
			$this->markTestSkipped( 'The suite needs a process of its own: use "composer test:polylang".' );
		}

		$this->set_permalink_structure( '/%postname%/' );
		$this->start_polylang( PLL_Admin::class );
		( new LanguageSetup() )->run();
		$this->start_polylang( PLL_Admin::class );

		foreach ( array( 'kyiv', 'podilskyi', 'pecherskyi' ) as $slug ) {
			$this->create_term( Location::TAXONOMY, $slug, 'pecherskyi' !== $slug );
		}

		$this->create_term( PropertyType::TAXONOMY, 'apartment', true );
		$this->create_property( 'uk' );
	}

	/**
	 * Removes the switcher and the theme.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		if ( WP_Block_Type_Registry::get_instance()->is_registered( self::SWITCHER ) ) {
			unregister_block_type( self::SWITCHER );
		}

		ProjectTheme::deactivate();
		$this->set_permalink_structure( '' );
		parent::tear_down();
		wp_clean_theme_json_cache();
	}

	/**
	 * The links of the theme stay in the language of the page, and a term without a translation has none.
	 *
	 * @return void
	 */
	public function test_links_of_the_theme(): void {
		$this->visit( 'en', '/en/' );

		foreach ( array( 'header', 'footer' ) as $part ) {
			$links = $this->links( ProjectTheme::render_part( $part ) );
			$this->assertNotEmpty( $links );

			foreach ( $links as $link ) {
				$this->assertMatchesRegularExpression( '~^(/en(/|$)|https://github\.com/)~', $link, $part );
			}
		}

		$this->assertContains( '/en/location/kyiv-en/podilskyi-en/', $links );
		$this->assertContains( '/en/property-type/apartment-en/', $links );
		$this->assertStringNotContainsString( 'pecherskyi', implode( ' ', $links ) );

		$this->visit( 'uk', '/' );
		$links = array_column( mbre_term_links( Location::TAXONOMY, array_fill_keys( array( 'podilskyi', 'pecherskyi' ), 'Text' ) ), 1 );

		$this->assertSame( array( home_url( '/location/kyiv/podilskyi/' ), home_url( '/location/kyiv/pecherskyi/' ) ), $links );
	}

	/**
	 * Links to many terms take as many queries as a link to one: the translations are read at once.
	 *
	 * @return void
	 */
	public function test_queries_of_the_links(): void {
		$slugs = array( 'podilskyi', 'obolonskyi', 'holosiivskyi', 'darnytskyi' );

		foreach ( array_slice( $slugs, 1 ) as $slug ) {
			$this->create_term( Location::TAXONOMY, $slug, true );
		}

		$this->visit( 'en', '/en/' );
		$queries = array();

		foreach ( array( 1, 4 ) as $count ) {
			wp_cache_flush();
			PLL()->model->get_languages_list();
			$before = get_num_queries();
			$this->assertCount( $count, mbre_term_links( Location::TAXONOMY, array_fill_keys( array_slice( $slugs, 0, $count ), 'Text' ) ) );
			$queries[ $count ] = get_num_queries() - $before;
		}

		$this->assertSame( $queries[1], $queries[4] );
	}

	/**
	 * The switcher marks the current language and appears only when both languages have content.
	 *
	 * @return void
	 */
	public function test_switcher(): void {
		$this->visit( 'uk', '/' );
		$this->assertStringNotContainsString( 'pll-switcher', ProjectTheme::render_part( 'header' ) );

		$this->create_property( 'en' );
		$this->visit( 'uk', '/' );
		$html = ProjectTheme::render_part( 'header' );

		$this->assertMatchesRegularExpression( '~<a lang="uk" hreflang="uk" href="[^"]+/" aria-current="true"><span[^>]*>Українська<~', $html );
		$this->assertMatchesRegularExpression( '~<a lang="en-US" hreflang="en-US" href="[^"]+/en/"><span[^>]*>English<~', $html );

		$tags = new WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'mbre-languages' ) ) );
		$this->assertTrue( $tags->has_class( 'pll-switcher' ) );
		$this->assertSame( 'Language', $tags->get_attribute( 'aria-label' ) );

		// The router of WordPress updates it together with the catalog. The region needs both attributes on one tag.
		$this->assertSame( 'mbre/languages', $tags->get_attribute( 'data-wp-interactive' ) );
		$this->assertStringStartsWith( 'mbre-languages-', $tags->get_attribute( 'data-wp-router-region' ) );
	}

	/**
	 * In the catalog the switcher keeps the filters and starts from the first page.
	 *
	 * @return void
	 */
	public function test_switcher_in_the_catalog(): void {
		$this->create_property( 'en' );
		$this->visit( 'uk', '/properties/?mbre_rooms=2&mbre_page=3' );
		$this->assertTrue( is_post_type_archive( Property::POST_TYPE ) );

		$this->assertContains( '/en/properties/?mbre_rooms=2', $this->links( ProjectTheme::render_part( 'header' ) ) );

		// Polylang keeps unknown parameters too.
		$this->visit( 'uk', '/properties/?utm_source=x&other="><script>' );
		$html = ProjectTheme::render_part( 'header' );

		$this->assertStringContainsString( '/en/properties/?utm_source=x&#038;other=', $html );
		$this->assertStringNotContainsString( '<script>', $html );
	}

	/**
	 * A district or a type chosen in one language filters by its translation in the other.
	 *
	 * @return void
	 */
	public function test_filters(): void {
		foreach ( array( 'en', 'uk' ) as $language ) {
			$this->visit( $language, '/' );

			foreach ( array( 'uk', 'en' ) as $chosen ) {
				$filters = new GridFilters(
					array(
						'mbre_type'     => (string) $this->terms['apartment'][ $chosen ],
						'mbre_district' => (string) $this->terms['podilskyi'][ $chosen ],
					),
					SearchSort::Newest
				);

				$this->assertSame( (string) $this->terms['apartment'][ $language ], $filters->values['type'] );
				$this->assertSame( (string) $this->terms['podilskyi'][ $language ], $filters->values['district'] );
				$this->assertArrayNotHasKey( $this->terms['podilskyi'][ 'uk' === $language ? 'en' : 'uk' ], $filters->options['district'] );
			}
		}

		// Without a translation the filter stays: ignoring it would show every property.
		$this->visit( 'en', '/en/' );
		$district = (string) $this->terms['pecherskyi']['uk'];
		$filters  = new GridFilters( array( 'mbre_district' => $district ), SearchSort::Newest );

		$this->assertSame( $district, $filters->values['district'] );
	}

	/**
	 * The endpoint answers in the language of the address and understands the terms of both languages.
	 *
	 * @return void
	 */
	public function test_search_endpoint(): void {
		$properties = array();

		foreach ( array( 'uk', 'en' ) as $language ) {
			$properties[ $language ] = $this->create_property( $language );
			wp_set_object_terms( $properties[ $language ], $this->terms['apartment'][ $language ], PropertyType::TAXONOMY );
			wp_set_object_terms( $properties[ $language ], $this->terms['podilskyi'][ $language ], Location::TAXONOMY );
		}

		$table = new IndexTable();
		$table->write( $table->name(), ( new RowBuilder() )->build_many( array_values( $properties ) ) );
		( new IndexState() )->mark_complete( microtime( true ) );

		$this->assertSame( array( $properties['uk'] ), $this->search( array() ) );

		foreach ( $properties as $language => $property ) {
			$this->assertSame( array( $property ), $this->search( array( 'lang' => $language ) ) );

			foreach ( array( 'uk', 'en' ) as $chosen ) {
				foreach ( array(
					'type'     => 'apartment',
					'district' => 'podilskyi',
				) as $field => $slug ) {
					$found = $this->search(
						array(
							'lang' => $language,
							$field => $this->terms[ $slug ][ $chosen ],
						)
					);
					$this->assertSame( array( $property ), $found, "$field of $chosen in $language" );
				}
			}
		}

		// A term without a translation finds nothing instead of everything.
		$this->assertSame(
			array(),
			$this->search(
				array(
					'lang'     => 'en',
					'district' => $this->terms['pecherskyi']['uk'],
				)
			)
		);

		foreach ( array( 'xx', '', 'EN' ) as $unknown ) {
			$this->assertSame( 400, $this->search( array( 'lang' => $unknown ) ), "Language \"$unknown\"" );
		}
	}

	/**
	 * Sends a request to the search endpoint, as a new process of the site would answer it.
	 *
	 * @param array<string, int|string> $arguments Arguments.
	 * @return int[]|int Property IDs, or the status of an error.
	 */
	private function search( array $arguments ): array|int {
		$this->start_polylang( PLL_REST_Request::class );
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- The routes are registered for the languages of this test.

		$request = new WP_REST_Request( 'GET', '/mbre/v1/properties' );
		$request->set_query_params( $arguments );
		$response = rest_do_request( $request );

		return 200 === $response->get_status() ? array_column( $response->get_data(), 'id' ) : $response->get_status();
	}

	/**
	 * Starts Polylang as the site does, opens a page and turns the theme on.
	 *
	 * @param string $language Language of the page.
	 * @param string $path     Address from the home page.
	 * @return void
	 */
	private function visit( string $language, string $path ): void {
		$polylang = $this->start_polylang( PLL_Frontend::class );

		// Polylang finds the language in the address only once per process.
		$polylang->curlang = $polylang->model->get_language( $language );
		$polylang->pll_language_defined();

		// The init hook has already run.
		if ( WP_Block_Type_Registry::get_instance()->is_registered( self::SWITCHER ) ) {
			unregister_block_type( self::SWITCHER );
		}
		call_user_func( array( $GLOBALS['polylang']->switcher_block, 'register' ) );

		// The rules of the languages are only added while pretty permalinks are on.
		( new PropertyType() )->register_taxonomy();
		( new Location() )->register_taxonomy();
		( new Property() )->register_post_type();
		flush_rewrite_rules( false );
		$this->go_to( home_url( $path ) );
		// Polylang changes the address of the home page only after this hook.
		$GLOBALS['wp_actions']['template_redirect'] = 1; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress restores it after the test.

		ProjectTheme::deactivate();
		ProjectTheme::activate();
	}

	/**
	 * Starts Polylang with the stored languages.
	 *
	 * @template T of PLL_Base
	 *
	 * @param string $context Class for a part of the site: the admin or the pages.
	 * @phpstan-param class-string<T> $context
	 * @return PLL_Base
	 * @phpstan-return T
	 */
	private function start_polylang( string $context ): PLL_Base {
		$options = new Options();

		return ( new Polylang() )->init_context( $context, new PLL_Model( $options ) );
	}

	/**
	 * Creates a term, in both languages when it has a translation.
	 *
	 * @param string $taxonomy        Taxonomy.
	 * @param string $slug            Slug in Ukrainian.
	 * @param bool   $has_translation Whether to create it in English too.
	 * @return void
	 */
	private function create_term( string $taxonomy, string $slug, bool $has_translation ): void {
		foreach ( $has_translation ? array( 'uk', 'en' ) : array( 'uk' ) as $language ) {
			$term_id = self::factory()->term->create(
				array(
					'taxonomy' => $taxonomy,
					'slug'     => 'uk' === $language ? $slug : "$slug-en",
					'parent'   => Location::TAXONOMY === $taxonomy ? $this->terms['kyiv'][ $language ] ?? 0 : 0,
				)
			);
			pll_set_term_language( $term_id, $language );
			$this->terms[ $slug ][ $language ] = $term_id;
		}

		pll_save_term_translations( $this->terms[ $slug ] );
	}

	/**
	 * Creates a published property.
	 *
	 * @param string $language Language.
	 * @return int Property ID.
	 */
	private function create_property( string $language ): int {
		$post_id = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		pll_set_post_language( $post_id, $language );
		// The switcher reads the number of posts from the cached list of languages.
		PLL()->model->clean_languages_cache();

		return $post_id;
	}

	/**
	 * Returns the addresses of the links without the address of the site.
	 *
	 * @param string $html Markup.
	 * @return string[]
	 */
	private function links( string $html ): array {
		preg_match_all( '/ href="([^"]+)"/', $html, $matches );

		return array_map( static fn ( string $url ): string => str_replace( 'http://example.org', '', html_entity_decode( $url ) ), $matches[1] );
	}
}
