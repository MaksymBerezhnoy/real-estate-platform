<?php
/**
 * Tests for the search phrase parser.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Ai;

use LogicException;
use MB\RealEstate\Ai\ModelFailure;
use MB\RealEstate\Ai\NoModel;
use MB\RealEstate\Ai\ParsedQuery;
use MB\RealEstate\Ai\QueryParser;
use MB\RealEstate\Contracts\FilterModel;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\Meta\TermMetaKey;
use MB\RealEstate\Rest\PropertiesController;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\PropertySearch;
use MB\RealEstate\Search\SearchCriteria;
use MB\RealEstate\Tests\Integration\Search\BreaksQueries;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use Throwable;
use WP_UnitTestCase;

/**
 * Search phrase parser tests with a fake language model.
 */
final class QueryParserTest extends WP_UnitTestCase {

	use BreaksQueries;

	private const PHRASE = 'Двокімнатна на Подолі до 90 000 $';

	/**
	 * Term IDs: a type, a city and its district.
	 *
	 * @var array<string, int>
	 */
	private array $terms = array();

	/**
	 * Creates the terms to choose from.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$city        = self::factory()->term->create( array( 'taxonomy' => Location::TAXONOMY ) );
		$this->terms = array(
			'city'     => $city,
			'type'     => self::factory()->term->create(
				array(
					'taxonomy' => PropertyType::TAXONOMY,
					'name'     => 'Квартира',
				)
			),
			'district' => self::factory()->term->create(
				array(
					'taxonomy' => Location::TAXONOMY,
					'name'     => 'Подільський',
					'parent'   => $city,
				)
			),
		);

		update_term_meta( $this->terms['district'], TermMetaKey::OtherNames->value, 'Поділ' );
	}

	/**
	 * A full answer becomes the arguments of the search, and the model gets the terms to choose from.
	 *
	 * @return void
	 */
	public function test_good_answer(): void {
		$answer = array(
			'type'      => $this->terms['type'],
			'district'  => $this->terms['district'],
			'rooms'     => 2,
			'price_min' => 0,
			'price_max' => 90000,
			'area_min'  => 45.5,
			'area_max'  => 0,
			'floor_min' => 2,
			'floor_max' => 9,
			'text'      => '  Верхній_Вал ',
		);
		$model  = new FakeModel( $answer );
		$result = $this->parser( $model )->parse( '  ' . self::PHRASE . "\n", 'en' );

		$expected = array( 'text' => 'верхній вал' ) + array_filter( $answer );
		$this->assertSame( ParsedQuery::PARSED, $result->status );
		$this->assertNull( $result->reason );
		$this->assertEqualsCanonicalizing( array_keys( $expected ), array_keys( $result->filters ) );
		$this->assertEquals( $expected, $result->filters );
		$this->assertSame( 'en', $result->to_array()['lang'] );
		$this->assertSame( $result->filters, (array) $result->to_array()['filters'] );

		$call = $model->calls[0];
		$this->assertSame( self::PHRASE, $call['text'] );
		$this->assertStringContainsString( 'language "en"', $call['instructions'] );
		$this->assertStringContainsString( "{$this->terms['type']} = Квартира", $call['instructions'] );
		$this->assertStringContainsString( "{$this->terms['district']} = Подільський (Поділ)", $call['instructions'] );
		$this->assertSame( array( 0, $this->terms['district'] ), $call['schema']['properties']['district']['enum'] );
		$this->assertSame( array( 0, 1, 2, 3, 4 ), $call['schema']['properties']['rooms']['enum'] );
		$this->assertSame( array( 'type' => 'number' ), $call['schema']['properties']['area_min'] );
		$this->assertFalse( $call['schema']['additionalProperties'] );
		$this->assertSame( array_keys( $answer ), $call['schema']['required'] );
	}

	/**
	 * A site without Polylang has one language, whatever the request names.
	 *
	 * @return void
	 */
	public function test_unknown_language(): void {
		$model  = new FakeModel( array( 'rooms' => 3 ) );
		$result = $this->parser( $model )->parse( 'Three rooms', array( 'uk' ) );

		$this->assertSame( array( 'rooms' => 3 ), $result->filters );
		$this->assertSame( 'en', $result->language );
	}

	/**
	 * Whole numbers of JSON are integers, also the ID of a term.
	 *
	 * @return void
	 */
	public function test_whole_floats(): void {
		$answer = array(
			'district'  => (float) $this->terms['district'],
			'price_max' => 90000.0,
		);

		$this->assertSame(
			array(
				'district'  => $this->terms['district'],
				'price_max' => 90000,
			),
			$this->parser( new FakeModel( $answer ) )->parse( self::PHRASE, 'en' )->filters
		);
	}

	/**
	 * A range turned upside down is dropped as a whole, a text without words too; markup stays plain text.
	 *
	 * @return void
	 */
	public function test_contradictions(): void {
		$answer = array(
			'rooms'     => 2,
			'price_min' => 90000,
			'price_max' => 50000,
			'area_min'  => 80.5,
			'area_max'  => 40,
			'floor_min' => 9,
			'floor_max' => 2,
			'text'      => ' - ',
		);

		$this->assertSame( array( 'rooms' => 2 ), $this->parser( new FakeModel( $answer ) )->parse( self::PHRASE, 'en' )->filters );
		$this->assertSame( ParsedQuery::NOTHING_RECOGNISED, $this->parser( new FakeModel( array( 'text' => '?!' ) ) )->parse( self::PHRASE, 'en' )->reason );

		$equal = array(
			'floor_min' => 5,
			'floor_max' => 5,
			'text'      => '<b>Sadova</b>',
		);
		$this->assertSame( array_merge( $equal, array( 'text' => '<b>sadova</b>' ) ), $this->parser( new FakeModel( $equal ) )->parse( self::PHRASE, 'en' )->filters );
	}

	/**
	 * Bytes that are not UTF-8 are removed, and a phrase made of them is not sent.
	 *
	 * @return void
	 */
	public function test_invalid_utf8(): void {
		$model  = new FakeModel( array( 'rooms' => 0 ) );
		$parser = $this->parser( $model );

		$this->assertSame( array( 'text' => 'podil flat' ), $parser->parse( "Podil\xff flat", 'en' )->filters );
		$this->assertSame( 'Podil flat', $model->calls[0]['text'] );
		$this->assertSame( array(), $parser->parse( "\xff\xfe", 'en' )->filters );
		$this->assertCount( 1, $model->calls );
	}

	/**
	 * When the terms or the other names of the districts cannot be read the model is not asked, and the failure is not cached.
	 *
	 * @dataProvider data_term_queries
	 *
	 * @param string $part Part of the query that fails.
	 * @return void
	 */
	public function test_terms_not_read( string $part ): void {
		$model  = new FakeModel( array( 'district' => $this->terms['district'] ) );
		$parser = $this->parser( $model );
		$result = null;

		wp_cache_flush();
		$broken = $this->with_broken_queries(
			$part,
			static function () use ( $parser, &$result ): void {
				$result = $parser->parse( self::PHRASE, 'en' );
			}
		);

		$this->assertGreaterThan( 0, $broken );
		$this->assertSame( ParsedQuery::UNAVAILABLE, $result?->reason );
		$this->assertSame( array( 'text' => mb_strtolower( self::PHRASE, 'UTF-8' ) ), $result->filters );
		$this->assertSame( array(), $model->calls );

		$this->assertSame( array( 'district' => $this->terms['district'] ), $parser->parse( self::PHRASE, 'en' )->filters );
		$this->assertStringContainsString( 'Подільський (Поділ)', implode( '', array_column( $model->calls, 'instructions' ) ) );
	}

	/**
	 * Returns the parts of the queries that read the terms.
	 *
	 * @return array<string, array{string}>
	 */
	public static function data_term_queries(): array {
		return array(
			'terms'       => array( 'term_taxonomy' ),
			'other names' => array( 'termmeta' ),
		);
	}

	/**
	 * A value that a request could not carry is dropped, and the rest of the answer is kept.
	 *
	 * @dataProvider data_dropped_values
	 *
	 * @param string $name  Field.
	 * @param mixed  $value Value; "city" and "district" stand for the IDs of those terms.
	 * @return void
	 */
	public function test_wrong_value_is_dropped( string $name, mixed $value ): void {
		$answer = array(
			'rooms' => 1,
			$name   => is_string( $value ) ? $this->terms[ $value ] ?? $value : $value,
		);

		$this->assertSame( array( 'rooms' => 1 ), $this->parser( new FakeModel( $answer ) )->parse( self::PHRASE, 'en' )->filters );
	}

	/**
	 * Returns values that must not reach the search.
	 *
	 * @return array<string, array{string, mixed}>
	 */
	public static function data_dropped_values(): array {
		return array(
			'unknown key'           => array( 'feature', 'balcony' ),
			'agency'                => array( 'agency', 5 ),
			'page size'             => array( 'per_page', 100 ),
			'number as a string'    => array( 'price_max', '90000' ),
			'boolean'               => array( 'floor_min', true ),
			'null'                  => array( 'floor_max', null ),
			'list'                  => array( 'price_min', array( 1 ) ),
			'number for the text'   => array( 'text', 5 ),
			'negative number'       => array( 'area_min', -5 ),
			'fraction for a floor'  => array( 'floor_min', 2.5 ),
			'price above the limit' => array( 'price_max', (int) MetaKey::Price->range()[1] + 1 ),
			'area above the limit'  => array( 'area_max', 1.0e12 ),
			'floor above the limit' => array( 'floor_max', (int) MetaKey::Floor->range()[1] + 1 ),
			'too long text'         => array( 'text', str_repeat( 'я', SearchCriteria::MAX_TEXT_LENGTH + 1 ) ),
			'unknown district'      => array( 'district', 999999 ),
			'city as a district'    => array( 'district', 'city' ),
			'city as a type'        => array( 'type', 'city' ),
			'district as a type'    => array( 'type', 'district' ),
			// PHP 8.5 raises a warning for the cast of such a float to an integer; older versions quietly give another number.
			'district beyond int'   => array( 'district', 1.0e30 ),
			'list for the text'     => array( 'text', array( 'Sadova' ) ),
		);
	}

	/**
	 * A wrong number of rooms does not hide the rest.
	 *
	 * @return void
	 */
	public function test_too_many_rooms(): void {
		$answer = array(
			'rooms'     => SearchCriteria::MAX_ROOMS + 1,
			'price_max' => 50000,
		);

		$this->assertSame( array( 'price_max' => 50000 ), $this->parser( new FakeModel( $answer ) )->parse( self::PHRASE, 'en' )->filters );
	}

	/**
	 * An answer that cannot be used sends the phrase to the plain search and says why.
	 *
	 * @dataProvider data_fallbacks
	 *
	 * @param array<array-key, mixed>|Throwable $answer Answer or failure of the model.
	 * @param string                            $reason Expected reason.
	 * @return void
	 */
	public function test_fallback( array|Throwable $answer, string $reason ): void {
		$result = $this->parser( new FakeModel( $answer ) )->parse( ' Садова_вулиця,  5 ', 'en' );

		$this->assertSame(
			array(
				'status'  => ParsedQuery::FALLBACK,
				'reason'  => $reason,
				'lang'    => 'en',
				'filters' => array( 'text' => 'садова вулиця, 5' ),
			),
			array_merge( $result->to_array(), array( 'filters' => (array) $result->to_array()['filters'] ) )
		);
	}

	/**
	 * Returns answers without filters.
	 *
	 * @return array<string, array{array<array-key, mixed>|Throwable, string}>
	 */
	public static function data_fallbacks(): array {
		return array(
			'provider failure'  => array( new ModelFailure( 'Status 529.' ), ParsedQuery::PROVIDER_ERROR ),
			'timeout'           => array( new ModelFailure( 'No answer in time.', true ), ParsedQuery::TIMEOUT ),
			'mistake in client' => array( new LogicException( 'Broken.' ), ParsedQuery::PROVIDER_ERROR ),
			'empty answer'      => array( array(), ParsedQuery::INVALID_ANSWER ),
			'list'              => array( array( 2, 90000 ), ParsedQuery::INVALID_ANSWER ),
			'unknown keys only' => array( array( 'answer' => 'A flat.' ), ParsedQuery::INVALID_ANSWER ),
			'nothing said'      => array(
				array(
					'rooms' => 0,
					'text'  => '',
				),
				ParsedQuery::NOTHING_RECOGNISED,
			),
			'wrong values only' => array( array( 'rooms' => 'two' ), ParsedQuery::NOTHING_RECOGNISED ),
		);
	}

	/**
	 * Without a key the model is not called.
	 *
	 * @return void
	 */
	public function test_not_configured(): void {
		$model = new FakeModel( array( 'rooms' => 2 ), false );

		$this->assertSame( ParsedQuery::NOT_CONFIGURED, $this->parser( $model )->parse( self::PHRASE, 'en' )->reason );
		$this->assertSame( array(), $model->calls );

		// A client that fails already at this check is a failed provider.
		$broken = new FakeModel( array( 'rooms' => 2 ), null );
		$this->assertSame( ParsedQuery::PROVIDER_ERROR, $this->parser( $broken )->parse( self::PHRASE, 'en' )->reason );
		$this->assertSame( array(), $broken->calls );

		$result = $this->parser( new NoModel() )->parse( self::PHRASE, 'en' );
		$this->assertSame( ParsedQuery::NOT_CONFIGURED, $result->reason );
		$this->assertSame( array( 'text' => mb_strtolower( self::PHRASE, 'UTF-8' ) ), $result->filters );
	}

	/**
	 * A long phrase is cut to the length of the plain search, an empty one is not sent.
	 *
	 * @return void
	 */
	public function test_text_limits(): void {
		$model  = new FakeModel( array( 'rooms' => 0 ) );
		$parser = $this->parser( $model );
		$result = $parser->parse( str_repeat( 'Ї', SearchCriteria::MAX_TEXT_LENGTH + 50 ), 'en' );

		$this->assertSame( str_repeat( 'Ї', SearchCriteria::MAX_TEXT_LENGTH ), $model->calls[0]['text'] );
		$this->assertSame( str_repeat( 'ї', SearchCriteria::MAX_TEXT_LENGTH ), $result->filters['text'] );

		$empty = $parser->parse( " \n ", 'en' );
		$this->assertCount( 1, $model->calls );
		$this->assertSame( ParsedQuery::NOTHING_RECOGNISED, $empty->reason );

		// The search finds no words in it either.
		$this->assertSame( array(), $parser->parse( ' ?! - ', 'en' )->filters );
		$this->assertCount( 1, $model->calls );
		$this->assertSame( '{}', wp_json_encode( $empty->to_array()['filters'] ) );
	}

	/**
	 * Returns a parser that checks answers by the real search endpoint.
	 *
	 * @param FilterModel $model Language model.
	 * @return QueryParser
	 */
	private function parser( FilterModel $model ): QueryParser {
		return new QueryParser( $model, new PropertiesController( new PropertySearch( new IndexTable(), new IndexState() ) ) );
	}
}
