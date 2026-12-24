<?php
/**
 * Gallery composition.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Decides which photos make up the gallery of a property and in what order.
 */
final class GalleryPlanner {

	public const MIN_PHOTOS = 8;
	public const MAX_PHOTOS = 15;

	/**
	 * Facade photo category by property type.
	 */
	public const FACADES = array(
		PropertySampler::APARTMENT => 'apartment-building',
		PropertySampler::HOUSE     => 'house-facade',
	);

	/**
	 * Room photo categories in gallery order with the weight of an extra photo.
	 */
	private const ROOMS = array(
		'living-room' => 3,
		'kitchen'     => 2,
		'bedroom'     => 3,
		'bathroom'    => 2,
	);

	/**
	 * Returns the category of the first photo: a house opens with its facade, an apartment with its living room.
	 *
	 * @param string $type Property type.
	 * @return string
	 */
	public static function opening_category( string $type ): string {
		return PropertySampler::HOUSE === $type ? self::FACADES[ $type ] : 'living-room';
	}

	/**
	 * Plans the gallery of one property: one photo per category, then extra photos by weight.
	 *
	 * @param PropertyDraft      $draft     Sampled parameters.
	 * @param array<string, int> $available Number of photos by category.
	 * @param Dice               $dice      Random stream of the property.
	 * @param int|null           $cover     Photo index in the opening category, null for a random one.
	 * @return array<int, array{0: string, 1: int}> Category and photo index, in gallery order.
	 */
	public function plan( PropertyDraft $draft, array $available, Dice $dice, ?int $cover = null ): array {
		$facade  = self::FACADES[ $draft->type ];
		$weights = array( $facade => 1 ) + self::ROOMS;
		$limits  = array();
		$counts  = array();

		foreach ( $weights as $category => $weight ) {
			$limits[ $category ] = $available[ $category ] ?? 0;
			$counts[ $category ] = min( 1, $limits[ $category ] );
		}

		// A two-room apartment does not show five bedrooms.
		$limits['bedroom'] = min( $limits['bedroom'], $draft->rooms );
		$target            = $dice->integer( self::MIN_PHOTOS, self::MAX_PHOTOS );

		while ( array_sum( $counts ) < $target ) {
			$open = array_filter( $weights, static fn ( string $category ): bool => $counts[ $category ] < $limits[ $category ], ARRAY_FILTER_USE_KEY );

			if ( array() === $open ) {
				break;
			}

			++$counts[ $dice->pick( $open ) ];
		}

		$opening = self::opening_category( $draft->type );
		// The facade is the first photo of a house and the second one of an apartment.
		$order = array_unique( array( $opening, $facade, ...array_keys( self::ROOMS ) ) );
		$plan  = array();

		foreach ( $order as $category ) {
			$indexes = $dice->shuffle( range( 0, max( 0, ( $available[ $category ] ?? 0 ) - 1 ) ) );

			if ( null !== $cover && $category === $opening ) {
				$indexes = array_values( array_unique( array( $cover, ...$indexes ) ) );
			}

			foreach ( array_slice( $indexes, 0, $counts[ $category ] ) as $index ) {
				$plan[] = array( $category, $index );
			}
		}

		return $plan;
	}
}
