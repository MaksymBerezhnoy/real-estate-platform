<?php
/**
 * Access to closed properties through translations.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\I18n;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\PostTypes\Property;
use WP_Post;

/**
 * Stops translations from reading or changing a closed property that the user cannot edit.
 *
 * Polylang asks only for the right to read the original, which everybody has for a published post, even with a password.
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
		add_filter( 'pll_copy_post_metas', array( $this, 'keep_closed' ), 20, 4 );
		add_filter( 'pll_copy_taxonomies', array( $this, 'keep_closed' ), 20, 4 );
	}

	/**
	 * Refuses to start a translation of a closed property.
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
	 * Refuses to link a property to a closed one or to remove such a link. A form that keeps the links passes.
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

		$old     = pll_get_post_translations( $post_id );
		$changed = array_merge( array_values( array_diff_assoc( $new, $old ) ), array_values( array_diff_assoc( $old, $new ) ) );

		// The form has no link of the property to itself.
		if ( array() !== array_filter( array_diff( $changed, array( $post_id ) ), array( $this, 'is_forbidden' ) ) ) {
			$this->refuse();
		}
	}

	/**
	 * Leaves nothing to synchronize when the target is a closed property.
	 *
	 * @param string[] $keys    Meta keys or taxonomies.
	 * @param bool     $is_sync Whether an existing translation is updated, not a new one filled.
	 * @param int|null $from    Source post ID. Unused.
	 * @param int|null $to      Target post ID.
	 * @return string[]
	 */
	public function keep_closed( array $keys, bool $is_sync, ?int $from, ?int $to ): array {
		return $is_sync && $this->is_forbidden( (int) $to ) ? array() : $keys;
	}

	/**
	 * Checks whether a post is a property with a password or a private one, and the current user cannot edit it.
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
			&& ( '' !== $post->post_password || 'private' === $post->post_status )
			&& is_user_logged_in()
			&& ! current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Ends the request.
	 *
	 * @return never
	 */
	private function refuse(): never {
		wp_die( esc_html__( 'Sorry, you are not allowed to translate a closed property that you cannot edit.', 'mb-real-estate' ), '', array( 'response' => 403 ) );
	}
}
