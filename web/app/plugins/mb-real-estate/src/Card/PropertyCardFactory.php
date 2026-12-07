<?php
/**
 * Property card factory.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Card;

use DateTimeImmutable;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Location;
use WP_Post;
use WP_Term;

/**
 * Builds the card of a property from its post, meta, terms and photos.
 */
final class PropertyCardFactory {

	/**
	 * Returns the card of a published property without a password, null for anything else.
	 *
	 * @param int                    $post_id Property ID.
	 * @param DateTimeImmutable|null $now     Current date and time, the site clock by default.
	 * @return PropertyCard|null
	 */
	public function create( int $post_id, ?DateTimeImmutable $now = null ): ?PropertyCard {
		// get_post( 0 ) would return the current post of the loop.
		$post = $post_id > 0 ? get_post( $post_id ) : null;

		if ( ! $post instanceof WP_Post || Property::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}

		// The card would reveal the price and the address that the password hides.
		if ( '' !== $post->post_password ) {
			return null;
		}

		$price           = (int) $this->meta( $post_id, MetaKey::Price );
		$area            = (float) $this->meta( $post_id, MetaKey::Area );
		$rooms           = (int) $this->meta( $post_id, MetaKey::Rooms );
		$price_per_meter = Figures::price_per_meter( $price, $area );
		$published       = get_post_datetime( $post, 'date', 'gmt' );
		$age             = $published ? ListingAge::between( $published, $now ?? current_datetime() ) : null;
		$badge           = Badge::choose( $price, (int) $this->meta( $post_id, MetaKey::PreviousPrice ), $age?->days );
		$title           = $this->plain_text( wp_strip_all_tags( get_the_title( $post ) ) );
		$address         = array( (string) $this->meta( $post_id, MetaKey::Address ), $this->district( $post_id ) );

		return new PropertyCard(
			id: $post_id,
			title: $title,
			url: (string) get_permalink( $post ),
			image_id: (int) get_post_thumbnail_id( $post ),
			/* translators: %s: property title. */
			image_alt: sprintf( __( 'Photo: %s', 'mb-real-estate' ), $title ),
			photo_count: $this->photo_count( $post_id ),
			badge: $badge,
			badge_label: $this->badge_label( $badge ),
			price: $price > 0 ? Figures::money( $price ) : '',
			/* translators: %s: price of a square meter. */
			price_per_meter: $price_per_meter > 0 ? sprintf( __( '%s per m²', 'mb-real-estate' ), Figures::money( $price_per_meter ) ) : '',
			/* translators: %d: number of rooms. */
			rooms: $rooms > 0 ? sprintf( _n( '%d room', '%d rooms', $rooms, 'mb-real-estate' ), $rooms ) : '',
			area: $this->area_label( $area ),
			floor: $this->floor_label( (int) $this->meta( $post_id, MetaKey::Floor ), (int) $this->meta( $post_id, MetaKey::FloorsTotal ) ),
			address: implode( ', ', array_filter( $address, static fn ( string $part ): bool => '' !== $part ) ),
			agency: $this->plain_text( $this->terms( $post_id, Agency::TAXONOMY )[0]->name ?? '' ),
			age: $this->age_label( $age ),
			is_sold: (bool) $this->meta( $post_id, MetaKey::Sold ),
		);
	}

	/**
	 * Returns a meta value.
	 *
	 * @param int     $post_id Property ID.
	 * @param MetaKey $key     Meta key.
	 * @return mixed
	 */
	private function meta( int $post_id, MetaKey $key ): mixed {
		return get_post_meta( $post_id, $key->value, true );
	}

	/**
	 * Returns the terms of a property sorted by name: the card shows the first one that fits.
	 *
	 * @param int    $post_id  Property ID.
	 * @param string $taxonomy Taxonomy name.
	 * @return array<int, WP_Term>
	 */
	private function terms( int $post_id, string $taxonomy ): array {
		$terms = get_the_terms( $post_id, $taxonomy );

		return is_array( $terms ) ? array_values( $terms ) : array();
	}

	/**
	 * Returns the district name, or the city name if no district is set.
	 *
	 * @param int $post_id Property ID.
	 * @return string
	 */
	private function district( int $post_id ): string {
		$locations = $this->terms( $post_id, Location::TAXONOMY );
		$districts = array_values( array_filter( $locations, static fn ( WP_Term $term ): bool => $term->parent > 0 ) );

		return $this->plain_text( ( $districts[0] ?? $locations[0] ?? null )->name ?? '' );
	}

	/**
	 * Counts the photos of a property by ID, without loading the attachments.
	 *
	 * @param int $post_id Property ID.
	 * @return int
	 */
	private function photo_count( int $post_id ): int {
		return count(
			get_posts(
				array(
					'post_type'      => 'attachment',
					'post_mime_type' => 'image',
					'post_parent'    => $post_id,
					'numberposts'    => -1,
					'orderby'        => 'none',
					'fields'         => 'ids',
				)
			)
		);
	}

	/**
	 * Returns the badge text.
	 *
	 * @param Badge|null $badge Badge.
	 * @return string
	 */
	private function badge_label( ?Badge $badge ): string {
		return match ( $badge ) {
			Badge::Fresh        => __( 'New', 'mb-real-estate' ),
			Badge::PriceReduced => __( 'Price reduced', 'mb-real-estate' ),
			null                => '',
		};
	}

	/**
	 * Returns the area with at most one decimal.
	 *
	 * @param float $area Area in square meters.
	 * @return string
	 */
	private function area_label( float $area ): string {
		$area = round( $area, 1 );

		if ( $area <= 0 ) {
			return '';
		}

		$number = number_format_i18n( $area, floor( $area ) === $area ? 0 : 1 );

		/* translators: %s: area in square meters. */
		return sprintf( __( '%s m²', 'mb-real-estate' ), $this->plain_text( $number ) );
	}

	/**
	 * Returns the floor of an apartment or the number of floors of a house; floor 0 means a house.
	 *
	 * @param int $floor        Floor, 0 for a house.
	 * @param int $floors_total Number of floors in the building.
	 * @return string
	 */
	private function floor_label( int $floor, int $floors_total ): string {
		if ( $floor > 0 ) {
			/* translators: %s: floor and number of floors, such as 5/9. */
			return sprintf( __( '%s fl.', 'mb-real-estate' ), Figures::floor_of_total( $floor, $floors_total ) );
		}

		/* translators: %d: number of floors. */
		return $floors_total > 0 ? sprintf( _n( '%d floor', '%d floors', $floors_total, 'mb-real-estate' ), $floors_total ) : '';
	}

	/**
	 * Returns the time since the publication in words.
	 *
	 * @param ListingAge|null $age Listing age.
	 * @return string
	 */
	private function age_label( ?ListingAge $age ): string {
		if ( null === $age ) {
			return '';
		}

		// One unit has its own string: the singular form of _n() also covers 21 and 31 in Ukrainian.
		if ( $age->count <= 1 ) {
			return match ( $age->unit ) {
				AgeUnit::Day   => 0 === $age->count ? __( 'Today', 'mb-real-estate' ) : __( 'Yesterday', 'mb-real-estate' ),
				AgeUnit::Week  => __( 'A week ago', 'mb-real-estate' ),
				AgeUnit::Month => __( 'A month ago', 'mb-real-estate' ),
				AgeUnit::Year  => __( 'A year ago', 'mb-real-estate' ),
			};
		}

		$format = match ( $age->unit ) {
			/* translators: %d: number of days. */
			AgeUnit::Day   => _n( '%d day ago', '%d days ago', $age->count, 'mb-real-estate' ),
			/* translators: %d: number of weeks. */
			AgeUnit::Week  => _n( '%d week ago', '%d weeks ago', $age->count, 'mb-real-estate' ),
			/* translators: %d: number of months. */
			AgeUnit::Month => _n( '%d month ago', '%d months ago', $age->count, 'mb-real-estate' ),
			/* translators: %d: number of years. */
			AgeUnit::Year  => _n( '%d year ago', '%d years ago', $age->count, 'mb-real-estate' ),
		};

		return sprintf( $format, $age->count );
	}

	/**
	 * Decodes the HTML entities WordPress keeps in titles, term names and formatted numbers.
	 *
	 * @param string $text Text with entities.
	 * @return string
	 */
	private function plain_text( string $text ): string {
		return html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
}
