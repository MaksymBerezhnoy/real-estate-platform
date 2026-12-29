<?php
/**
 * Tests for the search phrase parser endpoint.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Rest;

use MB\RealEstate\Ai\CachedModel;
use MB\RealEstate\Ai\ClaudeModel;
use MB\RealEstate\Ai\FailureLog;
use MB\RealEstate\Ai\ModelFailure;
use MB\RealEstate\Ai\QueryParser;
use MB\RealEstate\Ai\RequestLimits;
use MB\RealEstate\Contracts\FilterModel;
use MB\RealEstate\Rest\ParseController;
use MB\RealEstate\Rest\PropertiesController;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\PropertySearch;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Tests\Integration\Ai\FakeModel;
use MB\RealEstate\Tests\Integration\Search\BreaksQueries;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The options table shows what is really stored.

/**
 * POST /mbre/v1/search/parse tests: no request leaves the machine.
 */
final class ParseControllerTest extends WP_UnitTestCase {

	use BreaksQueries;

	private const KEY = 'test-key-that-must-stay-private';

	private const PHRASE = 'Two rooms in Podil';

	/**
	 * District that the model may choose.
	 *
	 * @var int
	 */
	private int $district;

	/**
	 * Creates a district and gives the request an address.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->district = self::factory()->term->create(
			array(
				'taxonomy' => Location::TAXONOMY,
				'name'     => 'Podilskyi',
				'parent'   => self::factory()->term->create( array( 'taxonomy' => Location::TAXONOMY ) ),
			)
		);

		$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
	}

	/**
	 * Builds the endpoint around a model the way the plugin does.
	 *
	 * @param FilterModel $model Language model.
	 * @return ParseController
	 */
	private static function controller( FilterModel $model ): ParseController {
		$properties = new PropertiesController( new PropertySearch( new IndexTable(), new IndexState() ) );
		$cached     = new CachedModel( $model, new FailureLog( true ) );

		// Ten seconds into a minute, whatever the clock of the machine says.
		return new ParseController( new QueryParser( $cached, $properties ), new RequestLimits( static fn (): int => 20000 * DAY_IN_SECONDS + 10 ), $properties, $cached );
	}

	/**
	 * Builds a request that has passed the validation.
	 *
	 * @param mixed $text Phrase.
	 * @return WP_REST_Request<array<string, mixed>>
	 */
	private static function request( mixed $text = self::PHRASE ): WP_REST_Request {
		$request = new WP_REST_Request( 'POST', '/mbre/v1' . ParseController::ROUTE );
		$request->set_body_params( array( 'text' => $text ) );

		return $request;
	}

	/**
	 * Returns the body of a response as the browser gets it.
	 *
	 * @param WP_REST_Response $response Response.
	 * @return array<string, mixed>
	 */
	private static function body( WP_REST_Response $response ): array {
		return (array) json_decode( (string) wp_json_encode( $response->get_data() ), true );
	}

	/**
	 * Answers a request as the server of the REST API does before it sends the response.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 *
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	private static function serve( WP_REST_Request $request ): WP_REST_Response {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- A hook of WordPress.
		return apply_filters( 'rest_post_dispatch', rest_do_request( $request ), rest_get_server(), $request );
	}

	/**
	 * Counts the options that hold a text in their name or value.
	 *
	 * @param string $text Text to look for.
	 * @return int
	 */
	private static function options_with( string $text ): int {
		global $wpdb;

		$like = '%' . $wpdb->esc_like( $text ) . '%';

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s OR option_value LIKE %s", $like, $like ) );
	}

	/**
	 * Answers the HTTP request of the Claude client.
	 *
	 * @param int                  $status HTTP status.
	 * @param array<string, mixed> $body   Response body.
	 * @return void
	 */
	private static function provider_answers( int $status, array $body ): void {
		remove_all_filters( 'pre_http_request' );
		add_filter(
			'pre_http_request',
			static fn (): array => array(
				'headers'  => array(),
				'body'     => (string) wp_json_encode( $body ),
				'response' => array(
					'code'    => $status,
					'message' => '',
				),
				'cookies'  => array(),
			)
		);
	}

	/**
	 * A parsed phrase is a 200 with the filters.
	 *
	 * @return void
	 */
	public function test_parsed(): void {
		$model = new FakeModel(
			array(
				'district' => $this->district,
				'rooms'    => 2,
				'text'     => '',
			)
		);

		$response = self::controller( $model )->parse( self::request() );
		$expected = array(
			'status'  => 'parsed',
			'reason'  => null,
			'lang'    => $response->get_data()['lang'],
			'filters' => array(
				'district' => $this->district,
				'rooms'    => 2,
			),
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $expected, self::body( $response ) );
		$this->assertSame( self::PHRASE, $model->calls[0]['text'] );
	}

	/**
	 * Models and the reason of the fallback each of them ends in.
	 *
	 * @return array<string, array{FakeModel, string, int}>
	 */
	public static function data_fallbacks(): array {
		return array(
			'no key'             => array( new FakeModel( array(), false ), 'not_configured', 0 ),
			'provider error'     => array( new FakeModel( new ModelFailure( 'The provider answered with the status 500 (api_error).' ) ), 'provider_error', 1 ),
			'timeout'            => array( new FakeModel( new ModelFailure( 'The provider did not answer in time.', true ) ), 'timeout', 1 ),
			'invalid answer'     => array( new FakeModel( array( 'bedrooms' => 2 ) ), 'invalid_answer', 1 ),
			'nothing recognised' => array( new FakeModel( array( 'rooms' => 0 ) ), 'nothing_recognised', 1 ),
		);
	}

	/**
	 * A fallback is a 200 with the phrase for the plain search, never an error.
	 *
	 * @dataProvider data_fallbacks
	 *
	 * @param FakeModel $model  Model.
	 * @param string    $reason Expected reason.
	 * @param int       $calls  Expected calls of the model.
	 * @return void
	 */
	public function test_fallback( FakeModel $model, string $reason, int $calls ): void {
		$response = self::controller( $model )->parse( self::request() );
		$body     = self::body( $response );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'fallback', $body['status'] );
		$this->assertSame( $reason, $body['reason'] );
		$this->assertSame( array( 'text' => 'two rooms in podil' ), $body['filters'] );
		// Without a key there is no bill: nothing is counted and nothing is written.
		$this->assertSame( 'not_configured' === $reason ? 0 : 3, self::options_with( RequestLimits::PREFIX ) );
		$this->assertCount( $calls, $model->calls );
		$this->assertSame( in_array( $reason, array( 'provider_error', 'timeout' ), true ), null !== ( new FailureLog( true ) )->last() );
	}

	/**
	 * When the districts cannot be read the model is not asked, and a phrase without words has no filters.
	 *
	 * @return void
	 */
	public function test_fallbacks_without_a_call(): void {
		$model      = new FakeModel( array( 'rooms' => 2 ) );
		$controller = self::controller( $model );
		$body       = array();

		wp_cache_flush();
		$this->with_broken_queries(
			'term_taxonomy',
			static function () use ( $controller, &$body ): void {
				$body = self::body( $controller->parse( self::request() ) );
			}
		);

		$this->assertSame( 'unavailable', $body['reason'] ?? null );

		foreach ( array( ' ', '?!' ) as $text ) {
			$body = self::body( $controller->parse( self::request( $text ) ) );

			$this->assertSame( 'nothing_recognised', $body['reason'] );
			$this->assertSame( array(), $body['filters'] );
		}

		$this->assertSame( array(), $model->calls );
	}

	/**
	 * Requests that the schema of the route refuses.
	 *
	 * @return array<string, array{array<string, mixed>, string}>
	 */
	public static function data_invalid(): array {
		return array(
			'no text'    => array( array(), 'rest_missing_callback_param' ),
			'empty text' => array( array( 'text' => '' ), 'rest_invalid_param' ),
			'long text'  => array( array( 'text' => str_repeat( 'ї', 201 ) ), 'rest_invalid_param' ),
			'list'       => array( array( 'text' => array( 'Podil' ) ), 'rest_invalid_param' ),
			'number'     => array( array( 'text' => 2 ), 'rest_invalid_param' ),
		);
	}

	/**
	 * The route of the plugin refuses a wrong request with 400 that nobody may keep, before any limit is counted.
	 *
	 * @dataProvider data_invalid
	 *
	 * @param array<string, mixed> $params Body of the request.
	 * @param string               $code   Expected error.
	 * @return void
	 */
	public function test_validation( array $params, string $code ): void {
		$request = new WP_REST_Request( 'POST', '/mbre/v1' . ParseController::ROUTE );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $params ) );

		$response = self::serve( $request );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( $code, $response->get_data()['code'] );
		$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] );
		$this->assertSame( 0, self::options_with( RequestLimits::PREFIX ) );
	}

	/**
	 * The plugin registers the route for visitors and POST only. Without a key it answers with a fallback, any number of
	 * times and without a write; no answer of the route may be kept, and other routes are left alone.
	 *
	 * @return void
	 */
	public function test_route_of_the_plugin(): void {
		wp_set_current_user( 0 );

		$request = self::request( str_repeat( 'ї', 200 ) );

		$response = self::serve( $request );

		for ( $call = 0; $call < RequestLimits::PER_ADDRESS; $call++ ) {
			$response = self::serve( $request );
		}

		$body = self::body( $response );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] );
		$this->assertSame( 0, self::options_with( 'mbre_ai_' ) );
		$this->assertArrayNotHasKey( 'Cache-Control', self::serve( new WP_REST_Request( 'GET', '/mbre/v1' ) )->get_headers() );

		$shouted = new WP_REST_Request( 'POST', '/MBRE/V1/Search/Parse' );
		$shouted->set_body_params( array( 'text' => 'Podil' ) );
		$this->assertSame( 200, self::serve( $shouted )->get_status() );
		$this->assertSame( 'no-store', self::serve( $shouted )->get_headers()['Cache-Control'] );
		$this->assertSame( 'not_configured', $body['reason'] );
		$this->assertSame( array( 'text' => str_repeat( 'ї', 200 ) ), $body['filters'] );
		$this->assertSame( 404, rest_do_request( new WP_REST_Request( 'GET', '/mbre/v1' . ParseController::ROUTE ) )->get_status() );
		$this->assertFalse( defined( 'MBRE_AI_API_KEY' ) && '' !== constant( 'MBRE_AI_API_KEY' ) );
	}

	/**
	 * The eleventh request of an address in a minute is a 429 with Retry-After, and the model is not asked.
	 *
	 * @return void
	 */
	public function test_limit_of_an_address(): void {
		$model      = new FakeModel( array( 'rooms' => 2 ) );
		$controller = self::controller( $model );

		// A forwarding header does not make another client.
		for ( $request = 1; $request <= RequestLimits::PER_ADDRESS; $request++ ) {
			$_SERVER['HTTP_X_FORWARDED_FOR'] = "198.51.100.$request";

			$this->assertSame( 200, $controller->parse( self::request( "Podil $request" ) )->get_status() );
		}

		$response = $controller->parse( self::request( 'Podil 11' ) );
		$wait     = (int) ( $response->get_headers()['Retry-After'] ?? 0 );

		unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );

		$this->assertSame( 429, $response->get_status() );
		$this->assertSame( 'mbre_too_many_requests', self::body( $response )['code'] );
		$this->assertSame( 50, $wait );
		$this->assertSame( 'no-store', $controller->forbid_caching( $response, rest_get_server(), self::request() )->get_headers()['Cache-Control'] );
		$this->assertCount( RequestLimits::PER_ADDRESS, $model->calls );

		$_SERVER['REMOTE_ADDR'] = '203.0.113.8';
		$this->assertSame( 200, $controller->parse( self::request( 'Podil 12' ) )->get_status() );
	}

	/**
	 * A repeated phrase does not reach the model; a new district does, and a provider failure is asked again.
	 *
	 * @return void
	 */
	public function test_cache(): void {
		$model      = new FakeModel( array( 'rooms' => 2 ) );
		$controller = self::controller( $model );

		$first  = self::body( $controller->parse( self::request() ) );
		$second = self::body( $controller->parse( self::request( '  two rooms   in PODIL ' ) ) );

		$this->assertSame( 'parsed', $first['status'] );
		$this->assertSame( $first, $second );
		$this->assertCount( 1, $model->calls );

		self::factory()->term->create(
			array(
				'taxonomy' => Location::TAXONOMY,
				'name'     => 'Obolonskyi',
				'parent'   => (int) get_term( $this->district )->parent,
			)
		);
		$controller->parse( self::request() );
		$this->assertCount( 2, $model->calls );

		$failing    = new FakeModel( new ModelFailure( 'The provider answered with the status 529 (overloaded_error).' ) );
		$controller = self::controller( $failing );

		$controller->parse( self::request( 'Obolon' ) );
		$controller->parse( self::request( 'Obolon' ) );
		$this->assertCount( 2, $failing->calls );
	}

	/**
	 * The key is in no response, option, transient or Site Health text, even when the provider quotes it.
	 *
	 * @return void
	 */
	public function test_key_stays_private(): void {
		$controller = self::controller( new ClaudeModel( self::KEY ) );
		$failures   = new FailureLog( true );
		$error      = array(
			'type'  => 'error',
			'error' => array(
				'type'    => 'authentication_error',
				'message' => 'Invalid key ' . self::KEY . ' for the phrase ' . self::PHRASE,
			),
		);

		self::provider_answers( 401, $error );
		$failed = (string) wp_json_encode( $controller->parse( self::request() )->get_data() );
		$health = (string) wp_json_encode( $failures->check() );

		$this->assertStringContainsString( '"reason":"provider_error"', $failed );
		$this->assertStringContainsString( '401', $health );
		$this->assertStringContainsString( 'authentication_error', $health );
		$this->assertSame( 1, self::options_with( FailureLog::OPTION ) );
		$this->assertStringNotContainsString( self::PHRASE, $health );

		$message = array(
			'type'        => 'message',
			'role'        => 'assistant',
			'content'     => array(
				array(
					'type' => 'text',
					'text' => '{"rooms":2,"district":' . $this->district . '}',
				),
			),
			'stop_reason' => 'end_turn',
		);

		self::provider_answers( 200, $message );
		$parsed = (string) wp_json_encode( $controller->parse( self::request() )->get_data() );

		$this->assertStringContainsString( '"status":"parsed"', $parsed );
		$this->assertSame( 1, self::options_with( CachedModel::PREFIX ) - self::options_with( '_transient_timeout_' . CachedModel::PREFIX ) );
		$this->assertSame( 'good', $failures->check()['status'] );

		foreach ( array( $failed, $health, $parsed, (string) wp_json_encode( $failures->check() ) ) as $output ) {
			$this->assertStringNotContainsString( self::KEY, $output );
		}

		$this->assertSame( 0, self::options_with( self::KEY ) );
		$this->assertSame( 0, self::options_with( self::PHRASE ) );
	}
}
