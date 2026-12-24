<?php
/**
 * Property grid block.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Grid;

use MB\RealEstate\Card\CardCache;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexLanguage;
use MB\RealEstate\Search\PropertySearch;
use MB\RealEstate\Search\SearchSort;
use WP_Block;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the properties of a grid and passes them to the block template.
 */
final class PropertyGrid {

	private const CARD = 'mbre/property-card';

	/**
	 * Constructor.
	 *
	 * @param PropertySearch    $search   Search in the index, for the filter panel.
	 * @param PropertyGridQuery $query    Properties of a grid without the panel.
	 * @param SimilarProperties $similar  Properties similar to the current one.
	 * @param string            $template Path to the block template.
	 * @param IndexLanguage     $language Language of the page.
	 */
	public function __construct(
		private readonly PropertySearch $search,
		private readonly PropertyGridQuery $query,
		private readonly SimilarProperties $similar,
		private readonly string $template,
		private readonly IndexLanguage $language = new IndexLanguage(),
	) {
	}

	/**
	 * Renders the block.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Inner blocks, which the grid renders itself.
	 * @param WP_Block             $block      Block instance.
	 * @return string
	 */
	public function render( array $attributes, string $content, WP_Block $block ): string {
		// Before the search: a text printed on the way, such as a database error, must not get ahead of the page or its headers.
		ob_start();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only filters in a shareable link: nothing to protect with a nonce.
		$mbre_grid = $this->view( $attributes, $block, wp_unslash( $_GET ) );

		if ( null === $mbre_grid ) {
			return (string) ob_get_clean();
		}

		$print = static function ( string $template ) use ( $mbre_grid ): void {
			require $template;
		};

		$print( $this->template );

		return (string) ob_get_clean();
	}

	/**
	 * Returns the data of the template and sets the HTTP status of a page without an answer.
	 *
	 * @param array<string, mixed>    $attributes Block attributes.
	 * @param WP_Block                $block      Block instance.
	 * @param array<array-key, mixed> $query      Untrusted, unslashed query string parameters.
	 * @return GridView|null Null when there is nothing to print.
	 */
	public function view( array $attributes, WP_Block $block, array $query ): ?GridView {
		$count = PropertyGridQuery::clamp_count( (int) ( $attributes['count'] ?? 0 ) );
		$sort  = SearchSort::from_value( $attributes['sort'] ?? null );
		$level = $attributes['headingLevel'] ?? null;
		$row   = str_contains( (string) ( $attributes['className'] ?? '' ), 'is-style-row' );
		$sizes = GridImageSizes::for_align( (string) ( $attributes['align'] ?? '' ), $row );

		if ( ! empty( $attributes['similar'] ) ) {
			$similar = $this->similar->find( (int) ( $block->context['postId'] ?? 0 ), $count );

			// The heading above the cards must not be the first level: that is the title of the page.
			$level = in_array( $level, array( 3, 4, 5, 6 ), true ) ? $level : 3;
			$items = $this->cards( $similar['ids'] ?? array(), $block, $level, $sizes );

			return null === $similar || array() === $items ? null : new GridView( $items, all_url: $similar['url'], heading_level: $level, is_row: $row );
		}

		if ( ! empty( $attributes['showFilters'] ) ) {
			$language = $this->language->current();
			$panel    = $this->panel( new GridFilters( $query, $sort, $language ), $count, $language );

			GridStatus::send( null === $panel->result, $panel->is_out_of_range() );

			if ( GridStatus::is_own_page() ) {
				/**
				 * Fires when the filtered grid of the requested page has its answer, before the head of the page.
				 *
				 * @param GridPanel $panel Filters of the page and what the index answered.
				 */
				do_action( 'mbre_grid_page_shown', $panel );
			}

			return new GridView( $this->cards( array_values( $panel->result->ids ?? array() ), $block, $level, $sizes ), $panel, is_row: $row );
		}

		return new GridView( $this->cards( $this->query->ids( $count, $sort ), $block, $level, $sizes ), is_row: $row );
	}

	/**
	 * Runs the search of the filter panel.
	 *
	 * @param GridFilters $filters  Filters.
	 * @param int         $per_page Properties per page.
	 * @param string      $language Language of the page.
	 * @return GridPanel
	 */
	private function panel( GridFilters $filters, int $per_page, string $language ): GridPanel {
		$criteria = $filters->criteria( $per_page );

		return new GridPanel( wp_unique_prefixed_id( 'mbre-property-grid-' ), $filters, $criteria, $this->search->search( $criteria, $language ) );
	}

	/**
	 * Renders the cards. The saved card is the template of every item.
	 *
	 * @param int[]    $post_ids Property IDs.
	 * @param WP_Block $block    Block instance.
	 * @param mixed    $level    Heading level from the attributes. The card checks it.
	 * @param string   $sizes    The sizes attribute of the photos.
	 * @return array<int, string>
	 */
	private function cards( array $post_ids, WP_Block $block, mixed $level, string $sizes ): array {
		CardCache::prime( $post_ids );

		$cards = array_filter( $block->parsed_block['innerBlocks'] ?? array(), static fn ( array $inner_block ): bool => self::CARD === $inner_block['blockName'] );
		// A grid without a saved card, such as the editor preview, gets a default one.
		$card    = array_values( $cards )[0] ?? array(
			'blockName'    => self::CARD,
			'attrs'        => array(),
			'innerBlocks'  => array(),
			'innerHTML'    => '',
			'innerContent' => array(),
		);
		$context = array(
			'postType'          => Property::POST_TYPE,
			'mbre/headingLevel' => $level,
			'mbre/imageSizes'   => $sizes,
		);

		// A card is empty when its property was unpublished after the index had been written.
		return array_filter( array_map( static fn ( int $post_id ): string => ( new WP_Block( $card, array( 'postId' => $post_id ) + $context ) )->render(), $post_ids ) );
	}
}
