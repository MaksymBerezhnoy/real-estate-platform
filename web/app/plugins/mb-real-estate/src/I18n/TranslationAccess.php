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

		// The three pages run before Polylang copies, links or changes anything.
		add_action( 'load-post-new.php', array( $this, 'check_new' ), 5 );
		add_action( 'load-post.php', array( $this, 'check_links' ), 5 );
		add_action( 'load-edit.php', array( $this, 'check_bulk_edit' ), 5 );
		// WordPress calls it before the first write, whoever changes the language.
		add_action( 'add_term_relationship', array( $this, 'check_language' ), 10, 3 );
		add_action( 'edited_post_translations', array( $this, 'unlink_replaced' ) );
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
	 * Refuses links to a property that the user cannot edit, and between a property and another type. The same links pass.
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

		if ( $this->has_forbidden( $group, $post_id ) ) {
			$this->refuse();
		}

		// Polylang does not compare the types.
		if ( $this->is_mixed( array( $post_id, ...array_values( $new ) ) ) ) {
			$this->refuse( __( 'The translation of a property can only be another property.', 'mb-real-estate' ) );
		}
	}

	/**
	 * Refuses a bulk change of the language as a whole, before Polylang changes the first property.
	 *
	 * @return void
	 */
	public function check_bulk_edit(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only refuses: Polylang checks the nonce.
		if ( ! isset( $_GET['bulk_edit'], $_GET['inline_lang_choice'], $_REQUEST['post'] ) ) {
			return;
		}

		$language = PLL()->model->get_language( sanitize_key( $_GET['inline_lang_choice'] ) );
		$post_ids = array_map( 'absint', (array) $_REQUEST['post'] );
		// phpcs:enable

		foreach ( $post_ids as $post_id ) {
			// Polylang skips the posts that the user cannot edit.
			if ( $language && pll_get_post_language( $post_id ) !== $language->slug && current_user_can( 'edit_post', $post_id ) ) {
				$this->check_language( $post_id, 0, 'language' );
			}
		}
	}

	/**
	 * Refuses to change the language of a property that has a translation the user cannot edit.
	 *
	 * The property would leave its translations, or join others that are in the way.
	 *
	 * @param int    $post_id  Object ID.
	 * @param int    $tt_id    Term taxonomy ID of the new language. Unused.
	 * @param string $taxonomy Taxonomy.
	 * @return void
	 */
	public function check_language( int $post_id, int $tt_id, string $taxonomy ): void {
		if ( 'language' === $taxonomy && $this->has_forbidden( pll_get_post_translations( $post_id ), $post_id ) ) {
			$this->refuse( __( 'Sorry, you are not allowed to change the language of a property that has a translation you cannot edit.', 'mb-real-estate' ) );
		}
	}

	/**
	 * Takes the posts that are no longer in the list of translations out of their group.
	 *
	 * When Polylang replaces a translation by a property of another group, it removes the old one from the list only. The
	 * old one would still see the others and could join them again, also a post of another type.
	 *
	 * @param int $term_id Term ID of the group.
	 * @return void
	 */
	public function unlink_replaced( int $term_id ): void {
		$members = array_map( 'intval', (array) get_objects_in_term( $term_id, 'post_translations' ) );
		$listed  = PLL()->model->post->get_translations_from_term_id( $term_id );

		// An empty list means that it could not be read: Polylang deletes a group without translations.
		if ( array() === $listed ) {
			return;
		}

		foreach ( array_diff( $members, $listed ) as $post_id ) {
			wp_remove_object_terms( $post_id, $term_id, 'post_translations' );
		}
	}

	/**
	 * Leaves nothing to copy to a closed property that the user cannot edit, or between a property and another type.
	 *
	 * @param string[] $keys    Meta keys or taxonomies.
	 * @param bool     $is_sync Whether an existing translation is updated, not a new one filled.
	 * @param int|null $from    Source post ID.
	 * @param int|null $to      Target post ID.
	 * @return string[]
	 */
	public function keep_closed( array $keys, bool $is_sync, ?int $from, ?int $to ): array {
		if ( $this->is_mixed( array( (int) $from, (int) $to ) ) ) {
			return array();
		}

		$post      = null === $to ? null : get_post( $to );
		$is_closed = $post instanceof WP_Post && ( '' !== $post->post_password || 'private' === $post->post_status );

		return $is_sync && $is_closed && $this->is_forbidden( $post->ID ) ? array() : $keys;
	}

	/**
	 * Checks whether there are both a property and a post of another type. Deleted posts have no type.
	 *
	 * @param int[] $post_ids Post IDs, 0 for none.
	 * @return bool
	 */
	private function is_mixed( array $post_ids ): bool {
		// For 0 WordPress would return the type of the current post.
		$types = array_unique( array_filter( array_map( 'get_post_type', array_filter( $post_ids ) ) ) );

		return count( $types ) > 1 && in_array( Property::POST_TYPE, $types, true );
	}

	/**
	 * Checks whether the user cannot edit one of the properties, the given one aside.
	 *
	 * @param int[] $group   Post IDs.
	 * @param int   $post_id Post ID that is not checked.
	 * @return bool
	 */
	private function has_forbidden( array $group, int $post_id ): bool {
		return array() !== array_filter( array_diff( $group, array( $post_id ) ), array( $this, 'is_forbidden' ) );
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
	 * @param string|null $message Message, null for the one about links.
	 * @return never
	 */
	private function refuse( ?string $message = null ): never {
		$message ??= __( 'Sorry, you are not allowed to translate or link a property that you cannot edit.', 'mb-real-estate' );

		wp_die( esc_html( $message ), '', array( 'response' => 403 ) );
	}
}
