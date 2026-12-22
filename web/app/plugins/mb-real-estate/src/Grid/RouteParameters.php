<?php
/**
 * Route parameters of the current page.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Grid;

use WP;

defined( 'ABSPATH' ) || exit;

/**
 * Query string parameters that lead to the current page when permalinks are plain, such as ?post_type=mbre_property.
 */
final class RouteParameters {

	/**
	 * Query vars that say how to show a page, not which one: a link of the grid must not repeat them.
	 */
	private const NOT_ROUTE = array( 'paged', 'page', 'cpage', 'preview', 'preview_id', 'preview_nonce', 'feed', 'embed', 'tb', 'replytocom', 'error', 's' );

	/**
	 * Returns the parameters that WordPress has taken from the address to find the page.
	 *
	 * @return array<string, string> Unslashed values by name: escape them. Empty when the path is the route.
	 */
	public static function all(): array {
		global $wp;

		// The address of a REST request is that of the endpoint, not of the page in its response.
		if ( ! $wp instanceof WP || '' !== (string) $wp->matched_rule || ! empty( $wp->query_vars['rest_route'] ) ) {
			return array();
		}

		$route = array();

		foreach ( array_diff( $wp->public_query_vars, self::NOT_ROUTE ) as $name ) {
			$value = wp_unslash( $_GET[ $name ] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- A public read-only address, no nonce applies. The value goes back into a link as it came, escaped by the template.
			$used  = wp_unslash( $wp->query_vars[ $name ] ?? '' );

			// WordPress turns the spaces of a term back into "+", which PHP has read as spaces.
			if ( is_string( $value ) && '' !== $value && is_string( $used ) && str_replace( ' ', '+', $value ) === str_replace( ' ', '+', $used ) ) {
				$route[ $name ] = $value;
			}
		}

		return $route;
	}
}
