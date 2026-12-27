<?php
/**
 * Claude API language model.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Ai;

use LogicException;
use MB\RealEstate\Contracts\FilterModel;
use SensitiveParameter;
use stdClass;

defined( 'ABSPATH' ) || exit;

/**
 * Asks the Claude Messages API for an answer constrained to a JSON Schema.
 */
final class ClaudeModel implements FilterModel {

	public const ENDPOINT = 'https://api.anthropic.com/v1/messages';

	public const API_VERSION = '2026-10-21';

	/**
	 * Default model, changed with the filter "mbre_ai_model" to another one with structured outputs.
	 */
	public const MODEL = 'claude-haiku-5-5';

	/**
	 * Room for ten short fields, about twice what a full answer takes.
	 */
	public const MAX_TOKENS = 1024;

	/**
	 * Room for a model of the filter, which thinks before it answers.
	 */
	public const MAX_TOKENS_WITH_THINKING = 4096;

	/**
	 * API key.
	 *
	 * @var string
	 */
	private readonly string $key;

	/**
	 * Constructor.
	 *
	 * @param string $key API key, empty when the site has none.
	 */
	public function __construct( #[SensitiveParameter] string $key ) {
		$this->key = trim( $key );
	}

	/**
	 * Hides the key from var_dump() and print_r().
	 *
	 * @return array<string, string>
	 */
	public function __debugInfo(): array {
		return array( 'key' => $this->is_configured() ? '(hidden)' : '(none)' );
	}

	/**
	 * Refuses to be serialized: the key would be in the result.
	 *
	 * @return never -- phpcs:ignore Squiz.Commenting.FunctionComment.InvalidNoReturn -- The sniff does not know the type "never".
	 *
	 * @throws LogicException Always.
	 */
	public function __serialize(): never {
		throw new LogicException( 'A language model client cannot be serialized.' );
	}

	/**
	 * Checks whether the model can be called.
	 *
	 * @return bool
	 */
	public function is_configured(): bool {
		return '' !== $this->key;
	}

	/**
	 * Asks the model once, without retries.
	 *
	 * @param string               $instructions System prompt.
	 * @param string               $text         Visitor's phrase.
	 * @param array<string, mixed> $schema       JSON Schema of the answer.
	 * @return array<string, mixed>
	 *
	 * @throws ModelFailure When the model gave no JSON object.
	 */
	public function complete( string $instructions, string $text, array $schema ): array {
		if ( ! $this->is_configured() ) {
			throw new ModelFailure( 'No language model is configured.' );
		}

		$model   = self::model();
		$request = array(
			'model'         => $model,
			'max_tokens'    => self::MAX_TOKENS_WITH_THINKING,
			'system'        => $instructions,
			'messages'      => array(
				array(
					'role'    => 'user',
					'content' => $text,
				),
			),
			'output_config' => array(
				'format' => array(
					'type'   => 'json_schema',
					'schema' => $schema,
				),
			),
		);

		// Only the default model is known to accept these: several larger models answer "disabled" with 400.
		if ( self::MODEL === $model ) {
			$request['max_tokens']              = self::MAX_TOKENS;
			$request['thinking']                = array( 'type' => 'disabled' );
			$request['output_config']['effort'] = 'low';
		}

		$body = wp_json_encode( $request );

		if ( false === $body ) {
			throw new ModelFailure( 'The request to the language model could not be encoded.' );
		}

		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout'     => self::TIMEOUT_SECONDS,
				'redirection' => 0,
				'user-agent'  => 'mb-real-estate/' . MBRE_VERSION,
				'headers'     => array(
					'Authorization'     => 'Bearer ' . $this->key,
					'anthropic-version' => self::API_VERSION,
					'content-type'      => 'application/json',
				),
				'body'        => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			// The transport's own message may quote the request, so only its kind is kept.
			$is_timeout = 1 === preg_match( '/cURL error 28\b|timed out/i', $response->get_error_message() );

			if ( $is_timeout ) {
				throw new ModelFailure( 'The language model did not answer in time.', true );
			}

			throw new ModelFailure( 'The language model could not be reached.' );
		}

		$status  = (int) wp_remote_retrieve_response_code( $response );
		$message = json_decode( wp_remote_retrieve_body( $response ) );

		if ( 200 !== $status ) {
			throw new ModelFailure( esc_html( sprintf( 'The language model answered with status %d (%s).', $status, self::error_type( $message ) ) ) );
		}

		if ( ! $message instanceof stdClass ) {
			throw new ModelFailure( 'The answer of the language model is not JSON.' );
		}

		$stop_reason = self::label( $message->stop_reason ?? null );

		if ( 'end_turn' !== $stop_reason ) {
			throw new ModelFailure( esc_html( sprintf( 'The language model stopped early (%s).', $stop_reason ) ) );
		}

		$json = self::text_of( $message );

		if ( ! json_decode( $json ) instanceof stdClass ) {
			throw new ModelFailure( 'The answer of the language model is not a JSON object.' );
		}

		return (array) json_decode( $json, true );
	}

	/**
	 * Returns the model ID.
	 *
	 * @return string
	 */
	private static function model(): string {
		/**
		 * Filters the ID of the Claude model that reads search phrases.
		 *
		 * @param mixed $model Model ID.
		 */
		$model = apply_filters( 'mbre_ai_model', self::MODEL );
		$model = is_string( $model ) ? trim( $model ) : '';

		return '' !== $model ? $model : self::MODEL;
	}

	/**
	 * Returns the text of the first text block: thinking blocks may come before it.
	 *
	 * @param stdClass $message Decoded response.
	 * @return string
	 */
	private static function text_of( stdClass $message ): string {
		$blocks = $message->content ?? null;

		foreach ( is_array( $blocks ) ? $blocks : array() as $block ) {
			if ( $block instanceof stdClass && 'text' === ( $block->type ?? null ) && is_string( $block->text ?? null ) ) {
				return $block->text;
			}
		}

		return '';
	}

	/**
	 * Returns the type of an error response.
	 *
	 * @param mixed $message Decoded response.
	 * @return string
	 */
	private static function error_type( mixed $message ): string {
		$error = $message instanceof stdClass ? ( $message->error ?? null ) : null;

		return self::label( $error instanceof stdClass ? ( $error->type ?? null ) : null );
	}

	/**
	 * Reduces a value of the provider to a short identifier that is safe in a message.
	 *
	 * @param mixed $value Value of the response.
	 * @return string
	 */
	private static function label( mixed $value ): string {
		$label = is_string( $value ) ? (string) preg_replace( '/[^a-z0-9_]/', '', strtolower( $value ) ) : '';

		return '' === $label ? 'unknown' : substr( $label, 0, 40 );
	}
}
