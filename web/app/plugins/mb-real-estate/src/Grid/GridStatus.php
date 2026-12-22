<?php
/**
 * HTTP status of a page with the filter panel.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Grid;

defined( 'ABSPATH' ) || exit;

/**
 * Tells caches and crawlers that a filtered grid has nothing to list.
 */
final class GridStatus {

	/**
	 * Seconds after which the page may be asked for again, as in the search endpoint.
	 */
	private const RETRY_AFTER = 60;

	/**
	 * Sets 503 while the index cannot answer and 404 for a page after the last one.
	 *
	 * @param bool $is_unavailable  Whether the index cannot answer.
	 * @param bool $is_out_of_range Whether the page is after the last one.
	 * @return void
	 */
	public static function send( bool $is_unavailable, bool $is_out_of_range ): void {
		if ( ( ! $is_unavailable && ! $is_out_of_range ) || ! self::is_own_page() ) {
			return;
		}

		nocache_headers();

		if ( $is_unavailable ) {
			status_header( 503 );

			if ( ! headers_sent() ) {
				header( 'Retry-After: ' . self::RETRY_AFTER );
			}

			return;
		}

		status_header( 404 );
	}

	/**
	 * Checks whether the grid belongs to the requested page, not to a post shown inside it.
	 *
	 * A block theme renders the template before any output, so the status can still change.
	 *
	 * @return bool
	 */
	private static function is_own_page(): bool {
		// Not in REST, feeds, WP-CLI or the editor preview.
		if ( ! did_action( 'template_redirect' ) || is_feed() ) {
			return false;
		}

		// On a single page or post the global post is the requested one, except inside a Query Loop.
		if ( is_singular() ) {
			return get_the_ID() === get_queried_object_id();
		}

		// On an archive a grid in the template counts, one in the content of a listed post does not.
		return ! doing_filter( 'the_content' );
	}
}
