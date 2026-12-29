<?php
/**
 * Property card markup.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Card;

use MB\RealEstate\PostTypes\Property;
use WP_Block;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the card block of a property outside a page, for a list that a script fills.
 */
final class CardMarkup {

	/**
	 * Width of the photo beside the text, as the stylesheet of the card sets it.
	 */
	private const IMAGE_SIZES = '132px';

	/**
	 * Returns the compact card of a property, empty for one that is not public.
	 *
	 * @param int $post_id Property ID.
	 * @return string
	 */
	public static function render( int $post_id ): string {
		$card    = array(
			'blockName'    => 'mbre/property-card',
			'attrs'        => array(),
			'innerBlocks'  => array(),
			'innerHTML'    => '',
			'innerContent' => array(),
		);
		$context = array(
			'postId'            => $post_id,
			'postType'          => Property::POST_TYPE,
			'mbre/headingLevel' => 2,
			'mbre/imageSizes'   => self::IMAGE_SIZES,
			'mbre/cardLayout'   => 'row',
		);

		return trim( ( new WP_Block( $card, $context ) )->render() );
	}
}
