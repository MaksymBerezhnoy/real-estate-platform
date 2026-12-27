<?php
/**
 * Tests for the Claude API language model.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Ai;

use LogicException;
use MB\RealEstate\Ai\ClaudeModel;
use MB\RealEstate\Ai\ModelFailure;
use MB\RealEstate\Contracts\FilterModel;
use WP_Error;
use WP_UnitTestCase;

/**
 * Claude client tests with a faked HTTP layer: no request leaves the machine.
 */
final class ClaudeModelTest extends WP_UnitTestCase {

	private const KEY = 'test-key-that-must-stay-private';

	private const PHRASE = 'Двокімнатна на Подолі до 90 000 $';

	private const SCHEMA = array(
		'type'                 => 'object',
		'properties'           => array(
			'district' => array(
				'type' => 'integer',
				'enum' => array( 0, 34 ),
			),
			'text'     => array( 'type' => 'string' ),
		),
		'required'             => array( 'district', 'text' ),
		'additionalProperties' => false,
	);

	/**
	 * Requests the client tried to send.
	 *
	 * @var list<array{url: string, args: array<string, mixed>}>
	 */
	private array $requests = array();

	/**
	 * Answers every HTTP request with a prepared response and remembers the request.
	 *
	 * @param array<string, mixed>|WP_Error $response Response of the faked transport.
	 */
	private function answer_with( array|WP_Error $response ): void {
		add_filter(
			'pre_http_request',
			function ( $preempt, array $args, string $url ) use ( $response ) {
				$this->requests[] = array(
					'url'  => $url,
					'args' => $args,
				);

				return $response;
			},
			10,
			3
		);
	}

	/**
	 * Builds an HTTP response.
	 *
	 * @param int    $status HTTP status.
	 * @param string $body   Response body.
	 * @return array<string, mixed>
	 */
	private static function http( int $status, string $body ): array {
		return array(
			'headers'  => array(),
			'body'     => $body,
			'response' => array(
				'code'    => $status,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Builds a Messages API response.
	 *
	 * @param string                           $stop_reason Stop reason.
	 * @param list<array<string, string>>|null $content     Content blocks.
	 * @return array<string, mixed>
	 */
	private static function message( string $stop_reason, ?array $content = null ): array {
		return self::http(
			200,
			(string) wp_json_encode(
				array(
					'type'        => 'message',
					'role'        => 'assistant',
					'content'     => $content ?? array(
						array(
							'type' => 'text',
							'text' => '{"district":34,"text":""}',
						),
					),
					'stop_reason' => $stop_reason,
				)
			)
		);
	}

	/**
	 * Calls the client and returns its failure.
	 *
	 * @return ModelFailure
	 */
	private function failure(): ModelFailure {
		try {
			( new ClaudeModel( self::KEY ) )->complete( 'Instructions.', self::PHRASE, self::SCHEMA );
		} catch ( ModelFailure $failure ) {
			$this->assertStringNotContainsString( self::KEY, $failure->getMessage() );
			$this->assertStringNotContainsString( 'Подолі', $failure->getMessage() );

			return $failure;
		}

		$this->fail( 'The client returned an answer.' );
	}

	/**
	 * Checks that a client without a key is not configured and sends nothing.
	 */
	public function test_is_not_configured_without_a_key(): void {
		$this->answer_with( self::message( 'end_turn' ) );

		$this->assertFalse( ( new ClaudeModel( '' ) )->is_configured() );
		$this->assertFalse( ( new ClaudeModel( "  \n" ) )->is_configured() );
		$this->assertTrue( ( new ClaudeModel( self::KEY ) )->is_configured() );

		try {
			( new ClaudeModel( '' ) )->complete( 'Instructions.', self::PHRASE, self::SCHEMA );
			$this->fail( 'A client without a key answered.' );
		} catch ( ModelFailure $failure ) {
			$this->assertFalse( $failure->is_timeout );
		}

		$this->assertSame( array(), $this->requests );
	}

	/**
	 * Checks the exact request and the decoded answer.
	 */
	public function test_sends_one_request_constrained_to_the_schema(): void {
		$this->answer_with( self::message( 'end_turn' ) );

		$answer = ( new ClaudeModel( ' ' . self::KEY . "\n" ) )->complete( 'Instructions.', self::PHRASE, self::SCHEMA );

		$this->assertSame(
			array(
				'district' => 34,
				'text'     => '',
			),
			$answer
		);
		$this->assertCount( 1, $this->requests );

		$args = $this->requests[0]['args'];

		$this->assertSame( 'https://api.anthropic.com/v1/messages', $this->requests[0]['url'] );
		$this->assertSame( 'POST', $args['method'] );
		$this->assertSame( FilterModel::TIMEOUT_SECONDS, $args['timeout'] );
		$this->assertSame( 0, $args['redirection'] );
		$this->assertSame( 'mb-real-estate/' . MBRE_VERSION, $args['user-agent'] );
		$this->assertSame(
			array(
				'Authorization'     => 'Bearer ' . self::KEY,
				'anthropic-version' => '2026-10-21',
				'content-type'      => 'application/json',
			),
			$args['headers']
		);
		$this->assertStringNotContainsString( self::KEY, $args['body'] );
		$this->assertSame(
			array(
				'model'         => 'claude-haiku-5-5',
				'max_tokens'    => 1024,
				'system'        => 'Instructions.',
				'messages'      => array(
					array(
						'role'    => 'user',
						'content' => self::PHRASE,
					),
				),
				'output_config' => array(
					'format' => array(
						'type'   => 'json_schema',
						'schema' => self::SCHEMA,
					),
					'effort' => 'low',
				),
				'thinking'      => array( 'type' => 'disabled' ),
			),
			json_decode( $args['body'], true )
		);
	}

	/**
	 * Checks that another model gets no field that only the default model is known to accept.
	 */
	public function test_another_model_gets_only_the_common_fields(): void {
		$this->answer_with( self::message( 'end_turn' ) );
		add_filter( 'mbre_ai_model', static fn (): string => ' claude-sonnet-5-6 ' );

		( new ClaudeModel( self::KEY ) )->complete( 'Instructions.', self::PHRASE, self::SCHEMA );

		$this->assertSame(
			array(
				'model'         => 'claude-sonnet-5-6',
				'max_tokens'    => 4096,
				'system'        => 'Instructions.',
				'messages'      => array(
					array(
						'role'    => 'user',
						'content' => self::PHRASE,
					),
				),
				'output_config' => array(
					'format' => array(
						'type'   => 'json_schema',
						'schema' => self::SCHEMA,
					),
				),
			),
			json_decode( $this->requests[0]['args']['body'], true )
		);
	}

	/**
	 * Checks that a filter value that is no model ID leaves the default request.
	 *
	 * @dataProvider data_unusable_model_ids
	 *
	 * @param mixed $value Value returned by the filter.
	 */
	public function test_an_unusable_filter_value_keeps_the_default_model( mixed $value ): void {
		$this->answer_with( self::message( 'end_turn' ) );
		add_filter( 'mbre_ai_model', static fn (): mixed => $value );

		( new ClaudeModel( self::KEY ) )->complete( 'Instructions.', self::PHRASE, self::SCHEMA );

		$request = json_decode( $this->requests[0]['args']['body'], true );

		$this->assertSame( ClaudeModel::MODEL, $request['model'] );
		$this->assertSame( array( 'type' => 'disabled' ), $request['thinking'] );
	}

	/**
	 * Returns filter values that are no model ID.
	 *
	 * @return array<string, array{mixed}>
	 */
	public static function data_unusable_model_ids(): array {
		return array(
			'blank string' => array( ' ' ),
			'null'         => array( null ),
			'array'        => array( array( 'claude-sonnet-5-6' ) ),
			'number'       => array( 5 ),
			'false'        => array( false ),
		);
	}

	/**
	 * Checks that the key is in no dump of the object and that the object is not serialized.
	 */
	public function test_the_key_stays_out_of_dumps_and_serialization(): void {
		$model = new ClaudeModel( self::KEY );

		ob_start();
		var_dump( $model ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_dump -- The dump is what is tested.
		$dump = (string) ob_get_clean();

		$this->assertStringNotContainsString( self::KEY, $dump );
		$this->assertStringNotContainsString( self::KEY, print_r( $model, true ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- The dump is what is tested.
		$this->assertStringContainsString( '(hidden)', $dump );

		$this->expectException( LogicException::class );

		serialize( $model ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- The refusal is what is tested.
	}

	/**
	 * Checks that content blocks are read by type.
	 */
	public function test_reads_the_text_block_after_a_thinking_block(): void {
		$this->answer_with(
			self::message(
				'end_turn',
				array(
					array(
						'type'      => 'thinking',
						'thinking'  => '',
						'signature' => 'abc',
					),
					array(
						'type' => 'text',
						'text' => '{"district":0,"text":"sadova"}',
					),
				)
			)
		);

		$answer = ( new ClaudeModel( self::KEY ) )->complete( 'Instructions.', self::PHRASE, self::SCHEMA );

		$this->assertSame( 'sadova', $answer['text'] );
	}

	/**
	 * Checks that a response without a usable answer is a failure that is not a timeout.
	 *
	 * @dataProvider data_unusable_responses
	 *
	 * @param array<string, mixed> $response Response of the faked transport.
	 * @param string               $expected Part of the failure message.
	 */
	public function test_an_unusable_response_is_a_failure( array $response, string $expected ): void {
		$this->answer_with( $response );

		$failure = $this->failure();

		$this->assertFalse( $failure->is_timeout );
		$this->assertStringContainsString( $expected, $failure->getMessage() );
		$this->assertCount( 1, $this->requests, 'A failed call is not repeated.' );
	}

	/**
	 * Returns responses that carry no answer.
	 *
	 * @return array<string, array{array<string, mixed>, string}>
	 */
	public static function data_unusable_responses(): array {
		$error = static fn ( int $status, string $type ): array => self::http(
			$status,
			(string) wp_json_encode(
				array(
					'type'  => 'error',
					'error' => array(
						'type'    => $type,
						'message' => 'invalid x-api-key ' . self::KEY . ' for Подолі',
					),
				)
			)
		);
		$text  = static fn ( string $text ): array => self::message(
			'end_turn',
			array(
				array(
					'type' => 'text',
					'text' => $text,
				),
			)
		);

		return array(
			'refusal'                    => array( self::message( 'refusal' ), '(refusal)' ),
			'truncated answer'           => array( self::message( 'max_tokens' ), '(max_tokens)' ),
			'schema not enforced'        => array( self::message( 'schema_enforcement_failed', array() ), '(schema_enforcement_failed)' ),
			'no stop reason'             => array( self::http( 200, '{"content":[]}' ), '(unknown)' ),
			'status 401'                 => array( $error( 401, 'authentication_error' ), 'status 401 (authentication_error)' ),
			'status 429'                 => array( $error( 429, 'rate_limit_error' ), 'status 429 (rate_limit_error)' ),
			'status 500'                 => array( $error( 500, 'api_error' ), 'status 500 (api_error)' ),
			'status 529'                 => array( $error( 529, 'overloaded_error' ), 'status 529 (overloaded_error)' ),
			'error page that is no JSON' => array( self::http( 502, '<html>Bad Gateway</html>' ), 'status 502 (unknown)' ),
			'body that is no JSON'       => array( self::http( 200, '{"content":[' ), 'is not JSON' ),
			'body that is a list'        => array( self::http( 200, '[]' ), 'is not JSON' ),
			'no text block'              => array( self::message( 'end_turn', array() ), 'not a JSON object' ),
			'malformed JSON answer'      => array( $text( '{"district":34,' ), 'not a JSON object' ),
			'answer that is a list'      => array( $text( '[34]' ), 'not a JSON object' ),
			'answer that is a number'    => array( $text( '34' ), 'not a JSON object' ),
			'answer that is prose'       => array( $text( 'Sorry, I cannot help.' ), 'not a JSON object' ),
		);
	}

	/**
	 * Checks that a timeout of the transport is reported as one.
	 */
	public function test_a_timeout_of_the_transport_is_a_timeout(): void {
		$this->answer_with( new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 8001 milliseconds with 0 bytes received' ) );

		$this->assertTrue( $this->failure()->is_timeout );
		$this->assertCount( 1, $this->requests );
	}

	/**
	 * Checks that a failed connection is a failure of another kind.
	 */
	public function test_a_failed_connection_is_not_a_timeout(): void {
		$this->answer_with( new WP_Error( 'http_request_failed', 'cURL error 6: Could not resolve host: api.anthropic.com ' . self::KEY ) );

		$this->assertFalse( $this->failure()->is_timeout );
	}

	/**
	 * Checks that an empty JSON object is returned as an empty array.
	 */
	public function test_an_empty_object_is_an_answer(): void {
		$this->answer_with(
			self::message(
				'end_turn',
				array(
					array(
						'type' => 'text',
						'text' => '{}',
					),
				)
			)
		);

		$this->assertSame( array(), ( new ClaudeModel( self::KEY ) )->complete( 'Instructions.', self::PHRASE, self::SCHEMA ) );
	}
}
