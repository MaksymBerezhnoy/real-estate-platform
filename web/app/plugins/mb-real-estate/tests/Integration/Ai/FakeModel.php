<?php
/**
 * Language model with a prepared answer.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Ai;

use LogicException;
use MB\RealEstate\Contracts\FilterModel;
use Throwable;

/**
 * Answers every phrase with the same answer or failure and remembers what it was asked.
 */
final class FakeModel implements FilterModel {

	/**
	 * Arguments of every call.
	 *
	 * @var list<array{instructions: string, text: string, schema: array<string, mixed>}>
	 */
	public array $calls = array();

	/**
	 * Constructor.
	 *
	 * @param array<array-key, mixed>|Throwable $answer        Answer to give or failure to throw.
	 * @param bool|null                         $is_configured Whether the model has its key; null makes the check fail.
	 */
	public function __construct( private readonly array|Throwable $answer, private readonly ?bool $is_configured = true ) {
	}

	/**
	 * Checks whether the model can be called.
	 *
	 * @return bool
	 *
	 * @throws LogicException When the check is set to fail.
	 */
	public function is_configured(): bool {
		if ( null === $this->is_configured ) {
			throw new LogicException( 'The configuration cannot be read.' );
		}

		return $this->is_configured;
	}

	/**
	 * Gives the prepared answer.
	 *
	 * @param string               $instructions System prompt.
	 * @param string               $text         Visitor's phrase.
	 * @param array<string, mixed> $schema       JSON Schema of the answer.
	 * @return array<array-key, mixed>
	 *
	 * @throws Throwable The prepared failure.
	 */
	public function complete( string $instructions, string $text, array $schema ): array {
		$this->calls[] = compact( 'instructions', 'text', 'schema' );

		if ( $this->answer instanceof Throwable ) {
			throw $this->answer;
		}

		return $this->answer;
	}
}
