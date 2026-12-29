<?php
/**
 * Language model contract.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Contracts;

use MB\RealEstate\Ai\ModelFailure;

defined( 'ABSPATH' ) || exit;

/**
 * A language model that answers a visitor's phrase with one JSON object of a given schema.
 *
 * An implementation keeps its key to itself: never in a log, an exception message or a cache key.
 */
interface FilterModel {

	/**
	 * Seconds one call may take in all, the connection included.
	 */
	public const TIMEOUT_SECONDS = 8;

	/**
	 * Checks whether the model can be called. False when there is no key: complete() is then never called.
	 *
	 * @return bool
	 */
	public function is_configured(): bool;

	/**
	 * Asks the model once, without retries, within TIMEOUT_SECONDS.
	 *
	 * @param string               $instructions System prompt, written by the plugin.
	 * @param string               $text         Visitor's phrase, untrusted: the only user message.
	 * @param array<string, mixed> $schema       JSON Schema of the answer: an object of "type", "enum", "properties", "required" and "additionalProperties" only.
	 * @return array<string, mixed> Decoded answer object. The caller checks it again, so it is returned as it came.
	 *
	 * @throws ModelFailure For a failed connection, a timeout, an error status, a refusal or an answer that is not a JSON object. The message has neither the key nor the phrase.
	 */
	public function complete( string $instructions, string $text, array $schema ): array;
}
