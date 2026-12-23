<?php
/**
 * Tests for the property card factory.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Card;

use DateTimeImmutable;
use MB\RealEstate\Card\Badge;
use MB\RealEstate\Card\PropertyCard;
use MB\RealEstate\Card\PropertyCardFactory;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Location;
use WP_UnitTestCase;

/**
 * Property card factory tests.
 */
final class PropertyCardFactoryTest extends WP_UnitTestCase {

	/**
	 * An apartment card carries every value the template prints.
	 *
	 * @return void
	 */
	public function test_apartment_card(): void {
		$post_id = $this->create_property(
			array(
				MetaKey::Price->value         => 118_000,
				MetaKey::PreviousPrice->value => 125_000,
				MetaKey::Area->value          => 62.5,
				MetaKey::Rooms->value         => 2,
				MetaKey::Floor->value         => 5,
				MetaKey::FloorsTotal->value   => 9,
				MetaKey::Address->value       => 'Nyzhnii Val Street, 20',
				MetaKey::Sold->value          => true,
			),
			array( 'post_title' => 'Flat & terrace' )
		);

		$city     = self::factory()->term->create(
			array(
				'taxonomy' => Location::TAXONOMY,
				'name'     => 'Kyiv',
			)
		);
		$district = self::factory()->term->create(
			array(
				'taxonomy' => Location::TAXONOMY,
				'name'     => 'Podilskyi district',
				'parent'   => $city,
			)
		);
		wp_set_object_terms( $post_id, array( $city, $district ), Location::TAXONOMY );
		wp_set_object_terms( $post_id, 'Stone & Sons', Agency::TAXONOMY );

		$photos = self::factory()->attachment->create_many(
			3,
			array(
				'file'           => 'photo.jpg',
				'post_parent'    => $post_id,
				'post_mime_type' => 'image/jpeg',
			)
		);
		self::factory()->attachment->create(
			array(
				'file'           => 'plan.pdf',
				'post_parent'    => $post_id,
				'post_mime_type' => 'application/pdf',
			)
		);
		update_post_meta( $post_id, '_thumbnail_id', $photos[0] );

		$this->assertEquals(
			new PropertyCard(
				id: $post_id,
				title: 'Flat & terrace',
				url: get_permalink( $post_id ),
				image_id: $photos[0],
				image_alt: 'Photo: Flat & terrace',
				photo_count: 3,
				badge: Badge::PriceReduced,
				badge_label: 'Price reduced',
				price: "\$118\u{00A0}000",
				price_per_meter: "\$1\u{00A0}888 per m²",
				rooms: '2 rooms',
				area: '62.5 m²',
				floor: '5/9 fl.',
				address: 'Nyzhnii Val Street, 20, Podilskyi district',
				agency: 'Stone & Sons',
				age: '3 days ago',
				is_sold: true,
			),
			$this->card( $post_id )
		);
	}

	/**
	 * A house shows the number of its floors.
	 *
	 * @return void
	 */
	public function test_house_shows_number_of_floors(): void {
		$this->assertSame( '1 floor', $this->card( $this->create_property( array( MetaKey::FloorsTotal->value => 1 ) ) )->floor );
		$this->assertSame( '2 floors', $this->card( $this->create_property( array( MetaKey::FloorsTotal->value => 2 ) ) )->floor );
	}

	/**
	 * A property without data gives an empty card, not an error.
	 *
	 * @return void
	 */
	public function test_missing_values_become_empty(): void {
		$card = $this->card( $this->create_property() );

		$this->assertSame(
			array( '', '', '', '', '', '', '', '', 0, 0, null, false ),
			array( $card->price, $card->price_per_meter, $card->rooms, $card->area, $card->floor, $card->address, $card->agency, $card->badge_label, $card->image_id, $card->photo_count, $card->badge, $card->is_sold )
		);
	}

	/**
	 * The age is spelled out in the largest fitting unit.
	 *
	 * @return void
	 */
	public function test_age_labels(): void {
		$post_id = $this->create_property();
		$labels  = array(
			'2026-12-04' => 'Today',
			'2026-12-05' => 'Yesterday',
			'2026-12-06' => '2 days ago',
			'2026-12-11' => 'A week ago',
			'2026-12-18' => '2 weeks ago',
			'2027-01-03' => 'A month ago',
			'2027-02-02' => '2 months ago',
			'2027-12-04' => 'A year ago',
			'2028-12-04' => '2 years ago',
		);

		foreach ( $labels as $date => $label ) {
			$this->assertSame( $label, $this->card( $post_id, $date )->age );
		}

		$this->assertSame( 'New', $this->card( $post_id, '2026-12-05' )->badge_label );
	}

	/**
	 * A change of the site time zone does not move the moment of publication.
	 *
	 * @return void
	 */
	public function test_age_survives_a_time_zone_change(): void {
		$post_id = $this->create_property( array(), array( 'post_date' => '2026-12-04 23:30:00' ) );

		// 23:30 UTC is already 5 December in Kyiv.
		update_option( 'timezone_string', 'Europe/Kyiv' );

		$this->assertSame( 'Today', $this->card( $post_id, '2026-12-05' )->age );
	}

	/**
	 * Without a given moment the age is counted from the site clock.
	 *
	 * @return void
	 */
	public function test_site_clock_is_the_default(): void {
		$factory = new PropertyCardFactory();
		$recent  = $this->create_property( array(), array( 'post_date' => current_datetime()->modify( '-1 hour' )->format( 'Y-m-d H:i:s' ) ) );
		$old     = $this->create_property( array(), array( 'post_date' => current_datetime()->modify( '-800 days' )->format( 'Y-m-d H:i:s' ) ) );

		$this->assertSame( Badge::Fresh, $factory->create( $recent )->badge );
		$this->assertSame( '2 years ago', $factory->create( $old )->age );
	}

	/**
	 * The area has one decimal at most and no zero decimal.
	 *
	 * @return void
	 */
	public function test_area_is_rounded(): void {
		$this->assertSame( '62 m²', $this->card( $this->create_property( array( MetaKey::Area->value => 62 ) ) )->area );
		$this->assertSame( '63 m²', $this->card( $this->create_property( array( MetaKey::Area->value => 62.96 ) ) )->area );
	}

	/**
	 * An area from 1,000 m² has the space of the Ukrainian WordPress as a character, because the card escapes its text.
	 *
	 * @testWith ["&nbsp;"]
	 *           ["\u00A0"]
	 *
	 * @param string $thousands_separator Separator in the locale: WordPress makes the entity from a usual space.
	 * @return void
	 */
	public function test_large_area_has_no_html_entities( string $thousands_separator ): void {
		$format  = $GLOBALS['wp_locale']->number_format;
		$post_id = $this->create_property( array( MetaKey::Area->value => 1234.5 ) );

		try {
			$GLOBALS['wp_locale']->number_format = array(
				'thousands_sep' => $thousands_separator,
				'decimal_point' => ',',
			);

			$this->assertSame( "1\u{00A0}234,5 m²", $this->card( $post_id )->area );
		} finally {
			$GLOBALS['wp_locale']->number_format = $format;
		}
	}

	/**
	 * Markup added by a title filter does not reach the card.
	 *
	 * @return void
	 */
	public function test_title_has_no_markup(): void {
		$post_id = $this->create_property( array(), array( 'post_title' => 'Flat & terrace' ) );
		add_filter( 'the_title', static fn ( string $title ): string => "<em>$title</em>" );

		$card = $this->card( $post_id );

		$this->assertSame( array( 'Flat & terrace', 'Photo: Flat & terrace' ), array( $card->title, $card->image_alt ) );
	}

	/**
	 * Only a published property has a card, even when another post is the current one.
	 *
	 * @return void
	 */
	public function test_no_card_without_a_published_property(): void {
		$GLOBALS['post'] = get_post( $this->create_property() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- get_post( 0 ) falls back to it.

		$this->assertNull( $this->card( 0 ) );
		$this->assertNull( $this->card( PHP_INT_MAX ) );
		$this->assertNull( $this->card( self::factory()->post->create() ) );
		$this->assertNull( $this->card( $this->create_property( array(), array( 'post_status' => 'draft' ) ) ) );
		$this->assertNull( $this->card( $this->create_property( array(), array( 'post_password' => 'secret' ) ) ) );
	}

	/**
	 * Creates a property published on 4 December 2026.
	 *
	 * @param array<string, mixed> $meta Meta values by key.
	 * @param array<string, mixed> $args Post fields.
	 * @return int
	 */
	private function create_property( array $meta = array(), array $args = array() ): int {
		return self::factory()->post->create(
			$args + array(
				'post_type'  => Property::POST_TYPE,
				'post_date'  => '2026-12-04 18:00:00',
				'meta_input' => $meta,
			)
		);
	}

	/**
	 * Builds the card as it looks at noon of a date.
	 *
	 * @param int    $post_id Property ID.
	 * @param string $date    Date.
	 * @return PropertyCard|null
	 */
	private function card( int $post_id, string $date = '2026-12-07' ): ?PropertyCard {
		return ( new PropertyCardFactory() )->create( $post_id, new DateTimeImmutable( "$date 12:00:00", wp_timezone() ) );
	}
}
