<?php
/**
 * Seeded random number source.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Generator;

use Random\Engine\Mt19937;
use Random\Randomizer;

defined( 'ABSPATH' ) || exit;

/**
 * Draws reproducible random values from a seeded stream.
 */
final class Dice {

	/**
	 * Constructor.
	 *
	 * @param Randomizer $randomizer Seeded randomizer.
	 */
	private function __construct( private readonly Randomizer $randomizer ) {}

	/**
	 * Creates the stream of one aspect of one property.
	 *
	 * @param int    $seed   Generator seed.
	 * @param int    $index  Zero-based property index.
	 * @param string $aspect Aspect name, e.g. "parameters".
	 * @return self
	 */
	public static function stream( int $seed, int $index, string $aspect ): self {
		return new self( new Randomizer( new Mt19937( crc32( "{$seed}:{$index}:{$aspect}" ) ) ) );
	}

	/**
	 * Returns a uniform integer from the inclusive range.
	 *
	 * @param int $min Lower bound.
	 * @param int $max Upper bound.
	 * @return int
	 */
	public function integer( int $min, int $max ): int {
		return $this->randomizer->getInt( $min, $max );
	}

	/**
	 * Returns a uniform float from the range.
	 *
	 * @param float $min Lower bound.
	 * @param float $max Upper bound.
	 * @return float
	 */
	public function uniform( float $min, float $max ): float {
		return $this->randomizer->getFloat( $min, $max );
	}

	/**
	 * Returns a float from the range, values near the middle are more likely.
	 *
	 * @param float $min Lower bound.
	 * @param float $max Upper bound.
	 * @return float
	 */
	public function centered( float $min, float $max ): float {
		return ( $this->randomizer->getFloat( $min, $max ) + $this->randomizer->getFloat( $min, $max ) ) / 2;
	}

	/**
	 * Returns the values in a random order.
	 *
	 * @param array<int, int> $values Values.
	 * @return array<int, int>
	 */
	public function shuffle( array $values ): array {
		return $this->randomizer->shuffleArray( $values );
	}

	/**
	 * Picks a key with a probability proportional to its weight.
	 *
	 * @param array<int|string, int> $weights Weights by key.
	 * @return int|string
	 */
	public function pick( array $weights ): int|string {
		$roll = $this->randomizer->getInt( 1, array_sum( $weights ) );

		foreach ( $weights as $key => $weight ) {
			$roll -= $weight;

			if ( $roll <= 0 ) {
				return $key;
			}
		}

		return array_key_last( $weights );
	}
}
