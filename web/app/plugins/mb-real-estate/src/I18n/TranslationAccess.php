<?php
/**
 * Access to properties through their translations.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\I18n;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\PostTypes\Property;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Lets a person translate and link only the properties that they can edit, whatever the status is.
 *
 * A password set later goes to every translation, so a link to an open property is not harmless. Polylang asks only for
 * the right to read the original.
 */
final class TranslationAccess implements Service {

	/**
	 * Registers the service's hooks, only next to Polylang.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( ! function_exists( 'PLL' ) ) {
			return;
		}

		// Both run before Polylang copies or links anything.
		add_action( 'load-post-new.php', array( $this, 'check_new' ), 5 );
		add_action( 'load-post.php', array( $this, 'check_links' ), 5 );
		// Last: other plugins add their fields here.
		add_filter( 'pll_copy_post_metas', array( $this, 'keep_closed' ), PHP_INT_MAX, 4 );
		add_filter( 'pll_copy_taxonomies', array( $this, 'keep_closed' ), PHP_INT_MAX, 4 );
	}

	/**
	 * Refuses to start a translation of a property that the user cannot edit.
	 *
	 * @return void
	 */
	public function check_new(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only refuses: Polylang checks the nonce.
		$original = absint( $_GET['from_post'] ?? 0 );

		if ( $this->is_forbidden( $original ) ) {
			$this->refuse();
		}
	}

	/**
	 * Refuses to change the links of a group with a property that the user cannot edit. The same links pass.
	 *
	 * @return void
	 */
	public function check_links(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Only refuses: Polylang checks the nonce.
		if ( ! isset( $_POST['post_ID'], $_POST['post_tr_lang'] ) ) {
			return;
		}

		$post_id = absint( $_POST['post_ID'] );
		$new     = array_map( 'absint', (array) $_POST['post_tr_lang'] );
		// phpcs:enable

		// The form has no link of the property to itself, but Polylang accepts another property in its place.
		$new = array_diff( $new, array( 0, $post_id ) );
		$old = array_diff( pll_get_post_translations( $post_id ), array( $post_id ) );

		if ( array() === array_diff_assoc( $new, $old ) && array() === array_diff_assoc( $old, $new ) ) {
			return;
		}

		$group = array_values( $old );

		// Polylang takes an added property away from its present translations.
		foreach ( $new as $translation ) {
			$group = array_merge( $group, array( $translation ), array_values( pll_get_post_translations( $translation ) ) );
		}

		if ( array() !== array_filter( array_diff( $group, array( $post_id ) ), array( $this, 'is_forbidden' ) ) ) {
			$this->refuse();
		}
	}

	/**
	 * Leaves nothing to synchronize when the target has a password or is private, and the user cannot edit it.
	 *
	 * @param string[] $keys    Meta keys or taxonomies.
	 * @param bool     $is_sync Whether an existing translation is updated, not a new one filled.
	 * @param int|null $from    Source post ID. Unused.
	 * @param int|null $to      Target post ID.
	 * @return string[]
	 */
	public function keep_closed( array $keys, bool $is_sync, ?int $from, ?int $to ): array {
		$post      = null === $to ? null : get_post( $to );
		$is_closed = $post instanceof WP_Post && ( '' !== $post->post_password || 'private' === $post->post_status );

		return $is_sync && $is_closed && $this->is_forbidden( $post->ID ) ? array() : $keys;
	}

	/**
	 * Checks whether a post is a property that the current user cannot edit.
	 *
	 * WP-CLI and WP-Cron have no user and may do everything.
	 *
	 * @param int $post_id Post ID, 0 for none.
	 * @return bool
	 */
	private function is_forbidden( int $post_id ): bool {
		// For 0 WordPress would return the current post.
		$post = 0 === $post_id ? null : get_post( $post_id );

		return $post instanceof WP_Post
			&& Property::POST_TYPE === $post->post_type
			&& is_user_logged_in()
			&& ! current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Ends the request.
	 *
	 * @return never
	 */
	private function refuse(): never {
		wp_die( esc_html__( 'Sorry, you are not allowed to translate or link a property that you cannot edit.', 'mb-real-estate' ), '', array( 'response' => 403 ) );
	}
}
