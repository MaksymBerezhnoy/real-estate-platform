<?php
/**
 * Cache of language model answers.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Ai;

use MB\RealEstate\Contracts\FilterModel;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the answers of a language model and reports its failures.
 */
final class CachedModel implements FilterModel {

	/**
	 * Seconds for which an answer is reused.
	 */
	public const LIFETIME = DAY_IN_SECONDS;

	public const PREFIX = 'mbre_ai_answer_';

	/**
	 * Constructor.
	 *
	 * @param FilterModel $model    Language model.
	 * @param FailureLog  $failures Record of the last failure.
	 */
	public function __construct( private readonly FilterModel $model, private readonly FailureLog $failures ) {
	}

	/**
	 * Checks whether the model can be called.
	 *
	 * @return bool
	 */
	public function is_configured(): bool {
		return $this->model->is_configured();
	}

	/**
	 * Returns the kept answer or asks the model. A failure is recorded and not kept.
	 *
	 * @param string               $instructions System prompt.
	 * @param string               $text         Visitor's phrase.
	 * @param array<string, mixed> $schema       JSON Schema of the answer.
	 * @return array<array-key, mixed>
	 *
	 * @throws Throwable The failure of the model.
	 */
	public function complete( string $instructions, string $text, array $schema ): array {
		// Everything the answer depends on: the instructions name the language and the terms, the schema their IDs.
		$parts  = array( ClaudeModel::model(), $instructions, mb_strtolower( $text, 'UTF-8' ), (string) wp_json_encode( $schema ) );
		$key    = self::PREFIX . md5( implode( "\0", $parts ) );
		$cached = get_transient( $key );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		try {
			$answer = $this->model->complete( $instructions, $text, $schema );
		} catch ( Throwable $failure ) {
			// Only a ModelFailure promises a message without the key and the phrase.
			$this->failures->record( $failure instanceof ModelFailure ? $failure->getMessage() : 'Unexpected ' . $failure::class . '.' );

			throw $failure;
		}

		$this->failures->clear();
		set_transient( $key, $answer, self::LIFETIME );

		return $answer;
	}
}
