<?php
/**
 * Tests for the search phrase parser on a site with two languages.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Polylang;

use MB\RealEstate\Ai\CachedModel;
use MB\RealEstate\Ai\FailureLog;
use MB\RealEstate\Ai\ParsedQuery;
use MB\RealEstate\Ai\QueryParser;
use MB\RealEstate\I18n\LanguageSetup;
use MB\RealEstate\Rest\PropertiesController;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\PropertySearch;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Tests\Integration\Ai\FakeModel;
use MB\RealEstate\Tests\Integration\Search\BreaksQueries;
use PLL_Admin;
use PLL_Model;
use Polylang;
use WP_REST_Request;
use WP_Syntex\Polylang\Options\Options;
use WP_UnitTestCase;

/**
 * Search phrase parser tests with the real Polylang.
 */
final class QueryParserTest extends WP_UnitTestCase {

	use BreaksQueries;

	/**
	 * Creates the languages and starts Polylang as the next request would.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		if ( ! class_exists( Polylang::class ) ) {
			$this->markTestSkipped( 'The suite needs a process of its own: use "composer test:polylang".' );
		}

		$this->start_polylang();
		( new LanguageSetup() )->run();
		$this->start_polylang();
	}

	/**
	 * Starts Polylang with the stored languages.
	 *
	 * @return void
	 */
	private function start_polylang(): void {
		$options = new Options();
		( new Polylang() )->init_context( PLL_Admin::class, new PLL_Model( $options ) );
	}

	/**
	 * The model chooses among the districts of the language of the request, of the default one when it is unknown.
	 *
	 * @return void
	 */
	public function test_districts_of_the_language(): void {
		$districts = array(
			'uk' => $this->create_district( 'Подільський', 'uk' ),
			'en' => $this->create_district( 'Podilskyi', 'en' ),
		);
		$default   = pll_default_language();

		foreach ( array( 'uk', 'en', 'de' ) as $requested ) {
			$language = isset( $districts[ $requested ] ) ? $requested : $default;
			$model    = new FakeModel( array_map( static fn ( int $term_id ): array => array( 'district' => $term_id ), $districts )[ $language ] );
			$parser   = new QueryParser( $model, new PropertiesController( new PropertySearch( new IndexTable(), new IndexState() ) ) );
			$result   = $parser->parse( 'Podil', $requested );

			$this->assertSame( $language, $result->language );
			$this->assertSame( array( 'district' => $districts[ $language ] ), $result->filters );
			$this->assertSame( array( 0, $districts[ $language ] ), $model->calls[0]['schema']['properties']['district']['enum'] );
			$this->assertStringContainsString( "language \"$language\"", $model->calls[0]['instructions'] );
		}

		// The district of the other language is not among the offered ones.
		$model  = new FakeModel( array( 'district' => $districts['uk'] ) );
		$parser = new QueryParser( $model, new PropertiesController( new PropertySearch( new IndexTable(), new IndexState() ) ) );
		$this->assertSame( array( 'text' => 'podil' ), $parser->parse( 'Podil', 'en' )->filters );
	}

	/**
	 * A kept answer belongs to its language: the same phrase in the other one is asked again.
	 *
	 * @return void
	 */
	public function test_cache_by_language(): void {
		$this->create_district( 'Подільський', 'uk' );
		$this->create_district( 'Podilskyi', 'en' );

		$model  = new FakeModel( array( 'rooms' => 2 ) );
		$parser = new QueryParser( new CachedModel( $model, new FailureLog( true ) ), new PropertiesController( new PropertySearch( new IndexTable(), new IndexState() ) ) );

		foreach ( array( 'uk', 'en', 'uk', 'en' ) as $language ) {
			$this->assertSame( $language, $parser->parse( 'Podil', $language )->language );
		}

		$this->assertCount( 2, $model->calls );

		// The route takes the languages of the site, like the search.
		$statuses = array(
			'en' => 200,
			'xx' => 400,
		);

		foreach ( $statuses as $language => $status ) {
			$request = new WP_REST_Request( 'POST', '/mbre/v1/search/parse' );
			$request->set_body_params(
				array(
					'text' => 'Podil',
					'lang' => $language,
				)
			);
			$response = rest_do_request( $request );

			$this->assertSame( $status, $response->get_status() );
			$this->assertSame( 200 === $status ? 'en' : 'rest_invalid_param', $response->get_data()[ 200 === $status ? 'lang' : 'code' ] );
		}
	}

	/**
	 * When Polylang cannot read its languages every term looks untranslated: the model is not asked.
	 *
	 * @return void
	 */
	public function test_lost_languages(): void {
		$this->create_district( 'Podilskyi', 'en' );
		PLL()->model->clean_languages_cache();
		wp_cache_flush();
		wp_load_alloptions();

		$options  = new Options();
		$polylang = new PLL_Model( $options );
		$polylang->set_languages_ready();
		// The model keeps the empty list until the end of the process.
		$this->with_broken_queries( "'term_language'", static fn (): array => $polylang->get_languages_list() );
		( new Polylang() )->init_context( PLL_Admin::class, $polylang );

		$model  = new FakeModel( array( 'rooms' => 2 ) );
		$result = ( new QueryParser( $model, new PropertiesController( new PropertySearch( new IndexTable(), new IndexState() ) ) ) )->parse( 'Podil', 'en' );

		$this->assertSame( ParsedQuery::UNAVAILABLE, $result->reason );
		$this->assertSame( array( 'text' => 'podil' ), $result->filters );
		$this->assertSame( array(), $model->calls );
	}

	/**
	 * Creates a city with one district.
	 *
	 * @param string $name     Name of the district.
	 * @param string $language Language.
	 * @return int District ID.
	 */
	private function create_district( string $name, string $language ): int {
		$city     = self::factory()->term->create( array( 'taxonomy' => Location::TAXONOMY ) );
		$district = self::factory()->term->create(
			array(
				'taxonomy' => Location::TAXONOMY,
				'name'     => $name,
				'parent'   => $city,
			)
		);

		pll_set_term_language( $city, $language );
		pll_set_term_language( $district, $language );

		return $district;
	}
}
