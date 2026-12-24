<?php
/**
 * Tests for the term meta.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Meta;

use MB\RealEstate\Meta\TermMeta;
use MB\RealEstate\Meta\TermMetaKey;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Term meta tests.
 */
final class TermMetaTest extends WP_UnitTestCase {

	/**
	 * Registers the meta again: the test library unregisters all meta keys after every test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		( new TermMeta() )->register_meta();
	}

	/**
	 * Forgets the submitted form.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$_POST = array();

		parent::tear_down();
	}

	/**
	 * Values are cleaned when they are saved, and a term without a value has an empty text.
	 *
	 * @return void
	 */
	public function test_values_are_sanitized(): void {
		$agency   = $this->create_term( Agency::TAXONOMY );
		$location = $this->create_term( Location::TAXONOMY );

		update_term_meta( $agency, TermMetaKey::Phone->value, ' +380 (44) 000-01-01 <b>call</b>' );
		update_term_meta( $location, TermMetaKey::OtherNames->value, " <i>Оболонь</i>\n" . str_repeat( 'x', 200 ) );

		$this->assertSame( '+380 (44) 000-01-01', get_term_meta( $agency, TermMetaKey::Phone->value, true ) );
		$this->assertSame( 'Оболонь ' . str_repeat( 'x', 92 ), get_term_meta( $location, TermMetaKey::OtherNames->value, true ) );
		$this->assertSame( '+380 (44) 000-01-01', TermMetaKey::Phone->of( $agency ) );
		$this->assertSame( '', TermMetaKey::Phone->of( $this->create_term( Agency::TAXONOMY ) ) );
	}

	/**
	 * The REST API shows the phone of an agency, and only who edits terms may change it.
	 *
	 * @return void
	 */
	public function test_rest_api(): void {
		$agency = $this->create_term( Agency::TAXONOMY );
		update_term_meta( $agency, TermMetaKey::Phone->value, '+380 44 000-01-01' );

		$this->assertSame( array( TermMetaKey::Phone->value => '+380 44 000-01-01' ), rest_do_request( "/wp/v2/agencies/$agency" )->get_data()['meta'] );

		$request = new WP_REST_Request( 'POST', "/wp/v2/agencies/$agency" );
		$request->set_param( 'meta', array( TermMetaKey::Phone->value => '+380 44 000-02-02' ) );
		$this->assertSame( 401, rest_do_request( $request )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$this->assertSame( '+380 44 000-02-02', TermMetaKey::Phone->of( $agency ) );
	}

	/**
	 * The screens of a term have the field of their taxonomy.
	 *
	 * @return void
	 */
	public function test_fields_on_the_screens(): void {
		$agency = $this->create_term( Agency::TAXONOMY );
		update_term_meta( $agency, TermMetaKey::Phone->value, '+380 44 000-01-01' );

		$this->assertStringContainsString( 'name="mbre_phone"', get_echo( 'do_action', array( Agency::TAXONOMY . '_add_form_fields', Agency::TAXONOMY ) ) );
		$this->assertStringContainsString( 'value="+380 44 000-01-01"', get_echo( 'do_action', array( Agency::TAXONOMY . '_edit_form_fields', get_term( $agency ), Agency::TAXONOMY ) ) );
		$this->assertStringContainsString( 'name="mbre_other_names"', get_echo( 'do_action', array( Location::TAXONOMY . '_add_form_fields', Location::TAXONOMY ) ) );
		$this->assertSame( '', get_echo( 'do_action', array( PropertyType::TAXONOMY . '_add_form_fields', PropertyType::TAXONOMY ) ) );
	}

	/**
	 * A form is saved with its nonce by a user who may edit the term. An empty field removes the value.
	 *
	 * @return void
	 */
	public function test_form_is_saved(): void {
		$agency = $this->create_term( Agency::TAXONOMY );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->submit( $agency, '+380 44 000-01-01' );
		$this->assertSame( '+380 44 000-01-01', TermMetaKey::Phone->of( $agency ) );

		$this->submit( $agency, '+380 44 000-02-02', 'wrong' );
		$this->assertSame( '+380 44 000-01-01', TermMetaKey::Phone->of( $agency ) );

		// Quick Edit and the code of other plugins send no field.
		$_POST = array();
		wp_update_term( $agency, Agency::TAXONOMY, array( 'name' => 'New name' ) );
		$this->assertSame( '+380 44 000-01-01', TermMetaKey::Phone->of( $agency ) );

		$this->submit( $agency, '' );
		$this->assertFalse( metadata_exists( 'term', $agency, TermMetaKey::Phone->value ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->submit( $agency, '+380 44 000-03-03' );
		$this->assertSame( '', TermMetaKey::Phone->of( $agency ) );
	}

	/**
	 * A new term gets the value of its form.
	 *
	 * @return void
	 */
	public function test_new_term_is_saved(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_POST = array(
			'mbre_other_names'       => 'Оболонь',
			'mbre_other_names_nonce' => wp_create_nonce( 'mbre_other_names' ),
		);

		$this->assertSame( 'Оболонь', TermMetaKey::OtherNames->of( $this->create_term( Location::TAXONOMY ) ) );
	}

	/**
	 * Saves the form of an agency.
	 *
	 * @param int         $term_id Agency.
	 * @param string      $phone   Value of the field.
	 * @param string|null $nonce   Nonce, null for the right one.
	 * @return void
	 */
	private function submit( int $term_id, string $phone, ?string $nonce = null ): void {
		$_POST = array(
			'mbre_phone'       => $phone,
			'mbre_phone_nonce' => $nonce ?? wp_create_nonce( 'mbre_phone' ),
		);
		wp_update_term( $term_id, Agency::TAXONOMY, array( 'name' => "Agency $phone" ) );
	}

	/**
	 * Creates a term.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @return int
	 */
	private function create_term( string $taxonomy ): int {
		return self::factory()->term->create( array( 'taxonomy' => $taxonomy ) );
	}
}
