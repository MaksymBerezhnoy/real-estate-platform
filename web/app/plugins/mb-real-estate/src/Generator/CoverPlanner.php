<?php
/**
 * Covers of the galleries.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Chooses the first photo of every property that the catalog shows, so that neighbours in it look different.
 */
final class CoverPlanner {

	/**
	 * Constructor.
	 *
	 * @param PropertySampler $sampler Property parameter sampler.
	 * @param HistorySampler  $history History sampler.
	 */
	public function __construct(
		private readonly PropertySampler $sampler,
		private readonly HistorySampler $history,
	) {}

	/**
	 * Hands out the photos in turn to the properties of each type, from the newest one.
	 *
	 * @param int                $count     Number of properties.
	 * @param int                $seed      Random seed.
	 * @param array<string, int> $available Number of photos by category.
	 * @return array<int, int> Photo index in the opening category by property index.
	 */
	public function plan( int $count, int $seed, array $available ): array {
		$published = array();
		$covers    = array();

		for ( $index = 0; $index < $count; $index++ ) {
			$draft   = $this->sampler->sample( Dice::stream( $seed, $index, 'parameters' ) );
			$listing = $this->history->sample( $draft, Dice::stream( $seed, $index, 'history' ) );

			if ( ! $listing->is_draft && ! $listing->is_sold ) {
				$published[ $draft->type ][ $index ] = $listing->published->getTimestamp();
			}
		}

		foreach ( $published as $type => $timestamps ) {
			$photos = $available[ GalleryPlanner::opening_category( $type ) ] ?? 0;
			arsort( $timestamps );

			foreach ( $photos > 0 ? array_keys( $timestamps ) : array() as $place => $index ) {
				$covers[ $index ] = $place % $photos;
			}
		}

		return $covers;
	}
}
