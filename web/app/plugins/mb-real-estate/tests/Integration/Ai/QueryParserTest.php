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
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use Throwable;
use WP_UnitTestCase;

/**
 * Search phrase parser tests with a fake language model.
 */
final class QueryParserTest extends WP_UnitTestCase {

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
		$result = $this->parser( $model )->parse( '  ' . self::PHRASE . "\n", 'uk' );

		$expected = array( 'text' => 'верхній вал' ) + array_filter( $answer );
		$this->assertSame( ParsedQuery::PARSED, $result->status );
		$this->assertNull( $result->reason );
		$this->assertEqualsCanonicalizing( array_keys( $expected ), array_keys( $result->filters ) );
		$this->assertEquals( $expected, $result->filters );
		$this->assertSame( 'uk', $result->to_array()['lang'] );
		$this->assertSame( $result->filters, (array) $result->to_array()['filters'] );

		$call = $model->calls[0];
		$this->assertSame( self::PHRASE, $call['text'] );
		$this->assertStringContainsString( 'language "uk"', $call['instructions'] );
		$this->assertStringContainsString( "{$this->terms['type']} = Квартира", $call['instructions'] );
		$this->assertStringContainsString( "{$this->terms['district']} = Подільський (Поділ)", $call['instructions'] );
		$this->assertSame( array( 0, $this->terms['district'] ), $call['schema']['properties']['district']['enum'] );
		$this->assertSame( array( 0, 1, 2, 3, 4 ), $call['schema']['properties']['rooms']['enum'] );
		$this->assertSame( array( 'type' => 'number' ), $call['schema']['properties']['area_min'] );
		$this->assertFalse( $call['schema']['additionalProperties'] );
		$this->assertSame( array_keys( $answer ), $call['schema']['required'] );
	}

	/**
	 * The language of the request reaches the model and the result.
	 *
	 * @return void
	 */
	public function test_english_request(): void {
		$model  = new FakeModel( array( 'rooms' => 3 ) );
		$result = $this->parser( $model )->parse( 'Three rooms', 'en' );

		$this->assertSame( array( 'rooms' => 3 ), $result->filters );
		$this->assertSame( 'en', $result->language );
		$this->assertStringContainsString( 'language "en"', $model->calls[0]['instructions'] );
	}

	/**
	 * A value that a request could not carry is dropped, and the rest of the answer is kept.
	 *
	 * @dataProvider data_dropped_values
	 *
	 * @param string $name  Field.
	 * @param mixed  $value Value; "city" stands for the ID of a term that is not a district.
	 * @return void
	 */
	public function test_wrong_value_is_dropped( string $name, mixed $value ): void {
		$answer = array(
			'rooms' => 1,
			$name   => 'city' === $value ? $this->terms['city'] : $value,
		);

		$this->assertSame( array( 'rooms' => 1 ), $this->parser( new FakeModel( $answer ) )->parse( self::PHRASE, 'uk' )->filters );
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
			'district as a type'    => array( 'type', 'city' ),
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

		$this->assertSame( array( 'price_max' => 50000 ), $this->parser( new FakeModel( $answer ) )->parse( self::PHRASE, 'uk' )->filters );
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
		$result = $this->parser( new FakeModel( $answer ) )->parse( ' Садова_вулиця,  5 ', 'uk' );

		$this->assertSame(
			array(
				'status'  => ParsedQuery::FALLBACK,
				'reason'  => $reason,
				'lang'    => 'uk',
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

		$this->assertSame( ParsedQuery::NOT_CONFIGURED, $this->parser( $model )->parse( self::PHRASE, 'uk' )->reason );
		$this->assertSame( array(), $model->calls );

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
		$result = $parser->parse( str_repeat( 'Ї', SearchCriteria::MAX_TEXT_LENGTH + 50 ), 'uk' );

		$this->assertSame( str_repeat( 'Ї', SearchCriteria::MAX_TEXT_LENGTH ), $model->calls[0]['text'] );
		$this->assertSame( str_repeat( 'ї', SearchCriteria::MAX_TEXT_LENGTH ), $result->filters['text'] );

		$empty = $parser->parse( " \n ", 'uk' );
		$this->assertCount( 1, $model->calls );
		$this->assertSame( ParsedQuery::NOTHING_RECOGNISED, $empty->reason );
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
