<?php
/**
 * Term meta registration.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Meta;

use MB\RealEstate\Contracts\Service;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the meta of the terms and its fields on their admin screens.
 */
final class TermMeta implements Service {

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_meta' ) );

		foreach ( TermMetaKey::cases() as $key ) {
			$taxonomy = $key->taxonomy();

			add_action( "{$taxonomy}_add_form_fields", fn () => $this->print_new_field( $key ) );
			add_action( "{$taxonomy}_edit_form_fields", fn ( WP_Term $term ) => $this->print_field( $key, $term ) );
			add_action( "created_{$taxonomy}", fn ( int $term_id ) => $this->save( $key, $term_id ) );
			add_action( "edited_{$taxonomy}", fn ( int $term_id ) => $this->save( $key, $term_id ) );
		}
	}

	/**
	 * Registers every meta key.
	 *
	 * @return void
	 */
	public function register_meta(): void {
		foreach ( TermMetaKey::cases() as $key ) {
			register_term_meta(
				$key->taxonomy(),
				$key->value,
				array(
					'type'              => 'string',
					'description'       => $key->description(),
					'single'            => true,
					'default'           => '',
					'sanitize_callback' => array( $key, 'sanitize' ),
					'auth_callback'     => static fn ( bool $allowed, string $meta_key, int $term_id ): bool => current_user_can( 'edit_term', $term_id ),
					'show_in_rest'      => true,
				)
			);
		}
	}

	/**
	 * Prints a field of the form that adds a term.
	 *
	 * @param TermMetaKey $key Meta key.
	 * @return void
	 */
	private function print_new_field( TermMetaKey $key ): void {
		?>
		<div class="form-field">
			<label for="<?php echo esc_attr( $key->value ); ?>"><?php echo esc_html( $key->label() ); ?></label>
			<?php $this->print_input( $key, '' ); ?>
		</div>
		<?php
	}

	/**
	 * Prints a field of the form that edits a term.
	 *
	 * @param TermMetaKey $key  Meta key.
	 * @param WP_Term     $term Term.
	 * @return void
	 */
	private function print_field( TermMetaKey $key, WP_Term $term ): void {
		?>
		<tr class="form-field">
			<th scope="row"><label for="<?php echo esc_attr( $key->value ); ?>"><?php echo esc_html( $key->label() ); ?></label></th>
			<td><?php $this->print_input( $key, $key->of( $term->term_id ) ); ?></td>
		</tr>
		<?php
	}

	/**
	 * Prints the input with its nonce and description.
	 *
	 * @param TermMetaKey $key   Meta key.
	 * @param string      $value Value.
	 * @return void
	 */
	private function print_input( TermMetaKey $key, string $value ): void {
		wp_nonce_field( $key->value, "{$key->value}_nonce", false );
		printf(
			'<input type="text" id="%1$s" name="%1$s" value="%2$s" aria-describedby="%1$s-description"><p class="description" id="%1$s-description">%3$s</p>',
			esc_attr( $key->value ),
			esc_attr( $value ),
			esc_html( $key->description() )
		);
	}

	/**
	 * Saves the field of a submitted form. Code that saves a term without the form changes nothing.
	 *
	 * @param TermMetaKey $key     Meta key.
	 * @param int         $term_id Term ID.
	 * @return void
	 */
	private function save( TermMetaKey $key, int $term_id ): void {
		$nonce = sanitize_key( wp_unslash( $_POST[ "{$key->value}_nonce" ] ?? '' ) );

		if ( ! isset( $_POST[ $key->value ] ) || false === wp_verify_nonce( $nonce, $key->value ) || ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}

		$value = $key->sanitize( wp_unslash( $_POST[ $key->value ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by the key.

		if ( '' === $value ) {
			delete_term_meta( $term_id, $key->value );
		} else {
			update_term_meta( $term_id, $key->value, $value );
		}
	}
}
