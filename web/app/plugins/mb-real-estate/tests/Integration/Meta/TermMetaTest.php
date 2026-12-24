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
		$location = $this->create_term( Location::TAXONOMY );

		update_term_meta( $location, TermMetaKey::OtherNames->value, " <i>Оболонь</i>\n" . str_repeat( 'x', 200 ) );

		$this->assertSame( 'Оболонь ' . str_repeat( 'x', 92 ), get_term_meta( $location, TermMetaKey::OtherNames->value, true ) );
		$this->assertSame( '', TermMetaKey::OtherNames->of( $this->create_term( Location::TAXONOMY ) ) );
	}

	/**
	 * The REST API shows the other names of a district, and only who edits terms may change it.
	 *
	 * @return void
	 */
	public function test_rest_api(): void {
		$district = $this->create_term( Location::TAXONOMY );
		update_term_meta( $district, TermMetaKey::OtherNames->value, 'Оболонь' );

		$this->assertSame( array( TermMetaKey::OtherNames->value => 'Оболонь' ), rest_do_request( "/wp/v2/locations/$district" )->get_data()['meta'] );

		$request = new WP_REST_Request( 'POST', "/wp/v2/locations/$district" );
		$request->set_param( 'meta', array( TermMetaKey::OtherNames->value => 'Мінський масив' ) );
		$this->assertSame( 401, rest_do_request( $request )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$this->assertSame( 'Мінський масив', TermMetaKey::OtherNames->of( $district ) );
	}

	/**
	 * The screens of a term have the field of their taxonomy.
	 *
	 * @return void
	 */
	public function test_fields_on_the_screens(): void {
		$district = $this->create_term( Location::TAXONOMY );
		update_term_meta( $district, TermMetaKey::OtherNames->value, 'Оболонь' );

		$this->assertStringContainsString( 'name="mbre_other_names"', get_echo( 'do_action', array( Location::TAXONOMY . '_add_form_fields', Location::TAXONOMY ) ) );
		$this->assertStringContainsString( 'value="Оболонь"', get_echo( 'do_action', array( Location::TAXONOMY . '_edit_form_fields', get_term( $district ), Location::TAXONOMY ) ) );
		$this->assertSame( '', get_echo( 'do_action', array( PropertyType::TAXONOMY . '_add_form_fields', PropertyType::TAXONOMY ) ) );
	}

	/**
	 * A form is saved with its nonce by a user who may edit the term. An empty field removes the value.
	 *
	 * @return void
	 */
	public function test_form_is_saved(): void {
		$district = $this->create_term( Location::TAXONOMY );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->submit( $district, 'Оболонь' );
		$this->assertSame( 'Оболонь', TermMetaKey::OtherNames->of( $district ) );

		$this->submit( $district, 'Мінський масив', 'wrong' );
		$this->assertSame( 'Оболонь', TermMetaKey::OtherNames->of( $district ) );

		// Quick Edit and the code of other plugins send no field.
		$_POST = array();
		wp_update_term( $district, Location::TAXONOMY, array( 'name' => 'New name' ) );
		$this->assertSame( 'Оболонь', TermMetaKey::OtherNames->of( $district ) );

		$this->submit( $district, '' );
		$this->assertFalse( metadata_exists( 'term', $district, TermMetaKey::OtherNames->value ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->submit( $district, 'Пріорка' );
		$this->assertSame( '', TermMetaKey::OtherNames->of( $district ) );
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
	 * Saves the form of a district.
	 *
	 * @param int         $term_id District.
	 * @param string      $names   Value of the field.
	 * @param string|null $nonce   Nonce, null for the right one.
	 * @return void
	 */
	private function submit( int $term_id, string $names, ?string $nonce = null ): void {
		$_POST = array(
			'mbre_other_names'       => $names,
			'mbre_other_names_nonce' => $nonce ?? wp_create_nonce( 'mbre_other_names' ),
		);
		wp_update_term( $term_id, Location::TAXONOMY, array( 'name' => "District $names" ) );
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
