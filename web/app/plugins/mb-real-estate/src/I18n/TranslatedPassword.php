<?php
/**
 * Password of the translations.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\I18n;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\PostTypes\Property;
use PLL_Admin_Links;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps one password for all languages of a property: they share its price, address and photos.
 */
final class TranslatedPassword implements Service {

	/**
	 * Passwords before the current save, by property ID.
	 *
	 * @var array<int, string>
	 */
	private array $previous = array();

	/**
	 * Whether this class is saving a translation.
	 *
	 * @var bool
	 */
	private bool $is_saving = false;

	/**
	 * Registers the service's hooks, only next to Polylang.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( ! function_exists( 'PLL' ) ) {
			return;
		}

		add_filter( 'wp_insert_post_data', array( $this, 'protect_new' ), 10, 4 );
		add_action( 'pre_post_update', array( $this, 'remember' ) );
		// After Polylang has copied the meta: saving a translation copies its values back.
		add_action( 'pll_save_post', array( $this, 'share' ), 20, 3 );
	}

	/**
	 * Gives a new translation the password of the original: the editor publishes it before Polylang links the two.
	 *
	 * @param array<string, mixed> $data      Slashed post data.
	 * @param array<string, mixed> $postarr   Arguments of the save. Unused.
	 * @param array<string, mixed> $raw       Arguments before sanitizing. Unused.
	 * @param bool                 $is_update Whether the post exists.
	 * @return array<string, mixed>
	 */
	public function protect_new( array $data, array $postarr, array $raw, bool $is_update ): array {
		$links = PLL()->links;

		if ( ! $is_update && Property::POST_TYPE === $data['post_type'] && $links instanceof PLL_Admin_Links ) {
			// Empty in any request but the "+" of Polylang. Only its stubs, which are older, have the argument.
			$original = $links->get_data_from_new_post_translation_request( Property::POST_TYPE )['from_post'] ?? null;

			if ( $original instanceof WP_Post ) {
				$data['post_password'] = wp_slash( $original->post_password );
			}
		}

		return $data;
	}

	/**
	 * Remembers the password of a property before it is saved.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function remember( int $post_id ): void {
		$post = get_post( $post_id );

		if ( $post instanceof WP_Post && Property::POST_TYPE === $post->post_type ) {
			$this->previous[ $post_id ] = $post->post_password;
		}
	}

	/**
	 * Makes the passwords of a saved property and its translations equal.
	 *
	 * @param int                $post_id      Post ID.
	 * @param WP_Post            $post         Saved post.
	 * @param array<string, int> $translations Post IDs by language, the saved one included.
	 * @return void
	 */
	public function share( int $post_id, WP_Post $post, array $translations ): void {
		$previous = $this->previous[ $post_id ] ?? '';
		unset( $this->previous[ $post_id ] );

		// WordPress removes the password of a private post. That must not open the translations.
		if ( $this->is_saving || Property::POST_TYPE !== $post->post_type || 'private' === $post->post_status ) {
			return;
		}

		$others = array_filter(
			array_map( 'get_post', array_diff( $translations, array( $post_id ) ) ),
			static fn ( ?WP_Post $other ): bool => null !== $other && Property::POST_TYPE === $other->post_type && 'private' !== $other->post_status
		);

		$password = $post->post_password;
		$existing = current( array_diff( array_column( $others, 'post_password' ), array( '' ) ) );

		if ( ! $this->can_edit( $others ) ) {
			// The shared password stays. A password that this property did not have is not given away.
			if ( $previous !== $existing ) {
				return;
			}

			$password = $existing;
			$others   = array( $post );
		} elseif ( '' === $password && '' === $previous && false !== $existing ) {
			// Nobody has removed a password, so the one of the other language protects both.
			$password = $existing;
			$others[] = $post;
		}

		$this->is_saving = true;

		try {
			foreach ( $others as $other ) {
				if ( $other->post_password !== $password ) {
					wp_update_post(
						array(
							'ID'            => $other->ID,
							'post_password' => wp_slash( $password ),
						)
					);
				}
			}
		} finally {
			$this->is_saving = false;
		}
	}

	/**
	 * Checks whether the current user can edit all the posts. WP-CLI and WP-Cron have no user and may edit everything.
	 *
	 * @param WP_Post[] $posts Posts.
	 * @return bool
	 */
	private function can_edit( array $posts ): bool {
		foreach ( $posts as $post ) {
			if ( is_user_logged_in() && ! current_user_can( 'edit_post', $post->ID ) ) {
				return false;
			}
		}

		return true;
	}
}
