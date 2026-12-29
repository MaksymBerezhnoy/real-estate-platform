<?php
/**
 * Language model failure.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Ai;

use RuntimeException;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * The language model gave no usable answer.
 */
final class ModelFailure extends RuntimeException {

	/**
	 * Constructor.
	 *
	 * @param string         $message    Cause without the key and without the visitor's phrase.
	 * @param bool           $is_timeout Whether the time budget ran out.
	 * @param Throwable|null $previous   Earlier exception.
	 */
	public function __construct( string $message, public readonly bool $is_timeout = false, ?Throwable $previous = null ) {
		parent::__construct( $message, 0, $previous );
	}
}
