<?php
/**
 * Tests for the catalog addresses of terms.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Grid;

use MB\RealEstate\Grid\CatalogTerms;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Feature;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use MB\RealEstate\Tests\Integration\Theme\ProjectTheme;
use RuntimeException;
use WP_HTML_Tag_Processor;
use WP_UnitTestCase;

/**
 * Catalog terms tests. Addresses are opened through the rewrite rules, and the redirect is caught before it is sent.
 */
final class CatalogTermsTest extends WP_UnitTestCase {

	private const CATALOG = 'http://example.org/properties/';

	/**
	 * Term IDs by slug.
	 *
	 * @var array<string, int>
	 */
	private array $terms = array();

	/**
	 * Creates a term of every kind with two properties, and a district and an agency without any.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->use_permalinks( '/%postname%/' );
		update_option( 'posts_per_page', 1 );

		$this->terms = array(
			'apartment' => $this->create_term( PropertyType::TAXONOMY, 'apartment' ),
			'house'     => $this->create_term( PropertyType::TAXONOMY, 'house' ),
			'kyiv'      => $this->create_term( Location::TAXONOMY, 'kyiv' ),
			'agency'    => $this->create_term( Agency::TAXONOMY, 'agency' ),
			'new'       => $this->create_term( Agency::TAXONOMY, 'new' ),
			'balcony'   => $this->create_term( Feature::TAXONOMY, 'balcony' ),
		);

		foreach ( array( 'podilskyi', 'pecherskyi', 'obolonskyi', 'holosiivskyi' ) as $slug ) {
			$this->terms[ $slug ] = $this->create_term( Location::TAXONOMY, $slug, $this->terms['kyiv'] );
		}

		$this->terms['vynohradar'] = $this->create_term( Location::TAXONOMY, 'vynohradar', $this->terms['podilskyi'] );

		foreach ( self::factory()->post->create_many( 2, array( 'post_type' => Property::POST_TYPE ) ) as $post_id ) {
			wp_set_object_terms( $post_id, $this->terms['apartment'], PropertyType::TAXONOMY );
			wp_set_object_terms( $post_id, $this->terms['vynohradar'], Location::TAXONOMY );
			wp_set_object_terms( $post_id, $this->terms['agency'], Agency::TAXONOMY );
			wp_set_object_terms( $post_id, $this->terms['balcony'], Feature::TAXONOMY );
		}
	}

	/**
	 * Puts plain permalinks back.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		ProjectTheme::deactivate();
		$this->set_permalink_structure( '' );
		parent::tear_down();

		// The theme is switched back with the database, so WordPress does not clear its theme.json cache.
		wp_clean_theme_json_cache();
	}

	/**
	 * The archive of a term leads to the catalog with its filter in one hop, however its address is written.
	 *
	 * @dataProvider data_archives
	 *
	 * @param string $url   Address from the site root.
	 * @param string $name  Query string parameter, empty for the whole catalog.
	 * @param string $value Slug of the term in the parameter.
	 * @return void
	 */
	public function test_redirect( string $url, string $name, string $value ): void {
		$target = '' === $name ? self::CATALOG : self::CATALOG . "?$name={$this->terms[ $value ]}";

		$this->assertSame( array( $target, 302 ), $this->redirect_from( $url ) );
		$this->assertNull( $this->redirect_from( str_replace( home_url(), '', $target ) ), 'The catalog is the last stop.' );
	}

	/**
	 * Addresses of term archives.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function data_archives(): array {
		return array(
			'type'                     => array( '/property-type/apartment/', 'mbre_type', 'apartment' ),
			'type, no slash'           => array( '/property-type/apartment', 'mbre_type', 'apartment' ),
			'type, second page'        => array( '/property-type/apartment/page/2/', 'mbre_type', 'apartment' ),
			'type, query var'          => array( '/properties/?mbre_property_type=apartment', 'mbre_type', 'apartment' ),
			'type without properties'  => array( '/property-type/house/', 'mbre_type', 'house' ),
			'district'                 => array( '/location/kyiv/podilskyi/', 'mbre_district', 'podilskyi' ),
			'district, no slash'       => array( '/location/kyiv/podilskyi', 'mbre_district', 'podilskyi' ),
			'district, second page'    => array( '/location/kyiv/podilskyi/page/2/', 'mbre_district', 'podilskyi' ),
			'district, query var'      => array( '/properties/?mbre_location=podilskyi', 'mbre_district', 'podilskyi' ),
			'district, no city'        => array( '/location/podilskyi/', 'mbre_district', 'podilskyi' ),
			'part of a district'       => array( '/location/kyiv/podilskyi/vynohradar/', 'mbre_district', 'podilskyi' ),
			'city'                     => array( '/location/kyiv/', '', '' ),
			'city, no slash'           => array( '/location/kyiv', '', '' ),
			'city, second page'        => array( '/location/kyiv/page/2/', '', '' ),
			'agency'                   => array( '/agency/agency/', 'mbre_agency_id', 'agency' ),
			'agency, no slash'         => array( '/agency/agency', 'mbre_agency_id', 'agency' ),
			'agency, second page'      => array( '/agency/agency/page/2/', 'mbre_agency_id', 'agency' ),
			'agency, query var'        => array( '/properties/?mbre_agency=agency', 'mbre_agency_id', 'agency' ),
			'agency, home page'        => array( '/?mbre_agency=agency', 'mbre_agency_id', 'agency' ),
			'agency, other parameters' => array( '/agency/agency/?redirect_to=https://example.com&mbre_agency_id=1', 'mbre_agency_id', 'agency' ),
			'agency, no properties'    => array( '/agency/new/', 'mbre_agency_id', 'new' ),
		);
	}

	/**
	 * Feeds, searches, missing pages and everything that is not one of the three taxonomies stay where they are.
	 *
	 * @return void
	 */
	public function test_no_redirect(): void {
		foreach ( array(
			'/',
			'/properties/',
			'/properties/?s=agency',
			'/properties/?mbre_agency_id=1',
			'/properties/feed/',
			'/agency/agency/feed/',
			'/location/kyiv/podilskyi/feed/',
			'/properties/?mbre_agency=agency&feed=rss2',
			'/agency/agency/?s=agency',
			'/agency/missing/',
			'/agency/agency/page/9/',
			'/properties/?mbre_agency=missing',
			'/feature/balcony/',
		) as $url ) {
			$this->assertNull( $this->redirect_from( $url ), $url );
		}
	}

	/**
	 * The redirect is ahead of the one that only adds a slash.
	 *
	 * @return void
	 */
	public function test_redirect_is_ahead_of_the_canonical_one(): void {
		$this->go_to( home_url( '/agency/agency' ) );
		$this->assertSame( home_url( '/agency/agency/' ), redirect_canonical( null, false ) );

		$expected  = CatalogTerms::url( get_term( $this->terms['agency'] ) );
		$addresses = array();
		add_filter(
			'wp_redirect',
			static function ( string $address ) use ( &$addresses, $expected ): string {
				$addresses[] = $address;

				// The canonical redirect ends the script even when a filter has cancelled it.
				if ( $address !== $expected ) {
					throw new RuntimeException( 'Canonical redirect' );
				}

				return '';
			}
		);

		try {
			do_action( 'template_redirect' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The whole core action, to check the order.
		} catch ( RuntimeException $exception ) {
			$this->assertSame( 'Canonical redirect', $exception->getMessage() );
		}

		$this->assertSame( $expected, $addresses[0] ?? '' );
	}

	/**
	 * The address works with plain permalinks, and a term of another taxonomy has none.
	 *
	 * @return void
	 */
	public function test_address(): void {
		$this->assertNull( CatalogTerms::url( get_term( $this->terms['balcony'] ) ) );

		$this->use_permalinks( '' );
		$this->assertSame( home_url( '/?post_type=mbre_property&mbre_agency_id=' . $this->terms['agency'] ), CatalogTerms::url( get_term( $this->terms['agency'] ) ) );
	}

	/**
	 * The links of the footer lead to the filters they are named after, those of the districts without a redirect.
	 *
	 * @return void
	 */
	public function test_footer_links(): void {
		ProjectTheme::activate();
		$tags  = new WP_HTML_Tag_Processor( ProjectTheme::render_part( 'footer' ) );
		$links = array();

		while ( $tags->next_tag( array( 'class_name' => 'wp-block-navigation-item__content' ) ) ) {
			$url = str_replace( home_url(), '', (string) $tags->get_attribute( 'href' ) );

			while ( $tags->next_token() && '#text' !== $tags->get_token_name() ) {
				continue;
			}

			if ( str_starts_with( $url, '/' ) ) {
				$links[ $tags->get_modifiable_text() ] = $this->redirect_from( $url )[0] ?? $url;
			}
		}

		$this->assertSame(
			array(
				'Apartments'     => self::CATALOG . "?mbre_type={$this->terms['apartment']}",
				'Houses'         => self::CATALOG . "?mbre_type={$this->terms['house']}",
				'All properties' => '/properties/',
				'Podilskyi'      => "/properties/?mbre_district={$this->terms['podilskyi']}",
				'Pecherskyi'     => "/properties/?mbre_district={$this->terms['pecherskyi']}",
				'Obolonskyi'     => "/properties/?mbre_district={$this->terms['obolonskyi']}",
				'Holosiivskyi'   => "/properties/?mbre_district={$this->terms['holosiivskyi']}",
				'For agencies'   => '/#agencies',
			),
			$links
		);
	}

	/**
	 * The sitemap leaves out the archives that redirect and keeps the others.
	 *
	 * @return void
	 */
	public function test_sitemap(): void {
		$names = array_keys( wp_get_sitemap_providers()['taxonomies']->get_object_subtypes() );

		$this->assertSame( array(), array_intersect( array( PropertyType::TAXONOMY, Location::TAXONOMY, Agency::TAXONOMY ), $names ) );
		$this->assertContains( Feature::TAXONOMY, $names );
		$this->assertContains( 'category', $names );
	}

	/**
	 * Opens an address and returns where the service sends the visitor.
	 *
	 * @param string $url Address from the site root.
	 * @return array{string, int}|null Address and status, null when the page stays.
	 */
	private function redirect_from( string $url ): ?array {
		$redirect = null;
		// Without an address WordPress sends nothing, and the script goes on.
		$catch = static function ( string $address, int $status ) use ( &$redirect ): string {
			$redirect = array( $address, $status );

			return '';
		};
		$this->go_to( home_url( $url ) );
		add_filter( 'wp_redirect', $catch, 10, 2 );
		( new CatalogTerms() )->redirect();
		remove_filter( 'wp_redirect', $catch );

		return $redirect;
	}

	/**
	 * Creates a term.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $slug     Slug.
	 * @param int    $above    Parent term ID.
	 * @return int
	 */
	private function create_term( string $taxonomy, string $slug, int $above = 0 ): int {
		return self::factory()->term->create(
			array(
				'taxonomy' => $taxonomy,
				'slug'     => $slug,
				'parent'   => $above,
			)
		);
	}

	/**
	 * Sets the permalinks and registers the archive addresses for them.
	 *
	 * @param string $structure Permalink structure, empty for plain permalinks.
	 * @return void
	 */
	private function use_permalinks( string $structure ): void {
		$this->set_permalink_structure( $structure );

		foreach ( array( new PropertyType(), new Location(), new Agency(), new Feature() ) as $taxonomy ) {
			$taxonomy->register_taxonomy();
		}

		( new Property() )->register_post_type();
		flush_rewrite_rules( false );
	}
}
