<?php
/**
 * Missing language model.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Ai;

use MB\RealEstate\Contracts\FilterModel;

defined( 'ABSPATH' ) || exit;

/**
 * Stands in for the language model of a site that has none configured.
 */
final class NoModel implements FilterModel {

	/**
	 * Checks whether the model can be called.
	 *
	 * @return bool
	 */
	public function is_configured(): bool {
		return false;
	}

	/**
	 * Refuses to answer.
	 *
	 * @param string               $instructions System prompt.
	 * @param string               $text         Visitor's phrase.
	 * @param array<string, mixed> $schema       JSON Schema of the answer.
	 * @return never -- phpcs:ignore Squiz.Commenting.FunctionComment.InvalidNoReturn -- The sniff does not know the type "never".
	 *
	 * @throws ModelFailure Always.
	 */
	public function complete( string $instructions, string $text, array $schema ): never {
		throw new ModelFailure( 'No language model is configured.' );
	}
}
