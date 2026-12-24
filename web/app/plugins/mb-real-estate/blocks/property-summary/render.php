<?php
/**
 * Property summary block template.
 *
 * @package MB\RealEstate
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @var WP_Block             $block      Block instance.
 */

declare( strict_types=1 );

use MB\RealEstate\Card\Figures;
use MB\RealEstate\Card\Initials;
use MB\RealEstate\Card\PropertyCardFactory;
use MB\RealEstate\Grid\CatalogTerms;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\Meta\TermMetaKey;
use MB\RealEstate\Mortgage\Mortgage;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Feature;
use MB\RealEstate\Taxonomies\PropertyTerms;
use MB\RealEstate\Taxonomies\PropertyType;

defined( 'ABSPATH' ) || exit;

// get_post( 0 ) would return the current post of the loop.
$mbre_post_id = (int) ( $block->context['postId'] ?? 0 );
$mbre_post    = $mbre_post_id > 0 ? get_post( $mbre_post_id ) : null;

if ( ! $mbre_post instanceof WP_Post || ! Property::is_viewable( $mbre_post ) ) {
	return;
}

$mbre_part    = $attributes['part'];
$mbre_wrapper = array( 'class' => "mbre-property-summary mbre-property-summary--$mbre_part" );
$mbre_number  = static fn ( MetaKey $key ): int => (int) get_post_meta( $mbre_post_id, $key->value, true );

if ( 'features' === $mbre_part ) {
	$mbre_features = PropertyTerms::find( $mbre_post_id, Feature::TAXONOMY );

	if ( array() === $mbre_features ) {
		return;
	}

	$mbre_id                         = wp_unique_prefixed_id( 'mbre-property-summary-' );
	$mbre_wrapper['aria-labelledby'] = $mbre_id;
	?>
	<section <?php echo get_block_wrapper_attributes( $mbre_wrapper ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapes every attribute itself. ?>>
		<h2 class="mbre-property-summary__title" id="<?php echo esc_attr( $mbre_id ); ?>"><?php echo esc_html_x( 'Features', 'property page heading', 'mb-real-estate' ); ?></h2>
		<ul class="mbre-property-summary__features" role="list">
			<?php foreach ( $mbre_features as $mbre_feature ) { ?>
				<li class="mbre-property-summary__feature"><?php echo esc_html( $mbre_feature->name ); ?></li>
			<?php } ?>
		</ul>
	</section>
	<?php
	return;
}

$mbre_card = ( new PropertyCardFactory() )->build( $mbre_post );

if ( 'address' === $mbre_part ) {
	if ( '' === $mbre_card->address ) {
		return;
	}
	?>
	<div <?php echo get_block_wrapper_attributes( $mbre_wrapper ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapes every attribute itself. ?>>
		<p class="mbre-property-summary__address">
			<svg class="mbre-property-summary__icon" aria-hidden="true" width="18" height="18" viewBox="0 0 24 24"><path d="M12 21s7-6.2 7-11a7 7 0 0 0-14 0c0 4.8 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>
			<?php echo esc_html( $mbre_card->address ); ?>
		</p>
	</div>
	<?php
	return;
}

if ( 'facts' === $mbre_part ) {
	$mbre_rooms  = $mbre_number( MetaKey::Rooms );
	$mbre_floor  = $mbre_number( MetaKey::Floor );
	$mbre_floors = $mbre_number( MetaKey::FloorsTotal );
	// Floor 0 means a house, which has only a number of floors.
	$mbre_is_house = 0 === $mbre_floor;
	$mbre_storey   = (string) ( $mbre_is_house ? $mbre_floors : $mbre_floor );

	if ( ! $mbre_is_house && $mbre_floors > 0 ) {
		/* translators: 1: floor of the apartment, 2: number of floors in the building. */
		$mbre_storey = sprintf( __( '%1$d of %2$d', 'mb-real-estate' ), $mbre_floor, $mbre_floors );
	}

	$mbre_facts = array(
		array(
			'label' => __( 'Rooms', 'mb-real-estate' ),
			'value' => (string) $mbre_rooms,
			'icon'  => 'M3 18v-7a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v7M3 15h18M7 9V7h10v2',
		),
		array(
			'label' => __( 'Area', 'mb-real-estate' ),
			'value' => $mbre_card->area,
			'icon'  => 'M6 4h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zM9 4v4M4 15h4',
		),
		array(
			'label' => $mbre_is_house ? __( 'Floors', 'mb-real-estate' ) : __( 'Floor', 'mb-real-estate' ),
			'value' => $mbre_storey,
			'icon'  => 'M7 3h10a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1zM10 8h4M10 12h4M10 16h4',
		),
		array(
			'label' => __( 'Property type', 'mb-real-estate' ),
			'value' => PropertyTerms::main( $mbre_post_id, PropertyType::TAXONOMY )->name ?? '',
			'icon'  => 'M4 11l8-7 8 7v9H4zM10 20v-6h4v6',
		),
	);
	$mbre_facts = array_filter( $mbre_facts, static fn ( array $fact ): bool => ! in_array( $fact['value'], array( '', '0' ), true ) );

	if ( array() === $mbre_facts ) {
		return;
	}
	?>
	<div <?php echo get_block_wrapper_attributes( $mbre_wrapper ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapes every attribute itself. ?>>
		<dl class="mbre-property-summary__facts">
			<?php foreach ( $mbre_facts as $mbre_fact ) { ?>
				<div class="mbre-property-summary__fact">
					<dt class="mbre-property-summary__label">
						<span class="mbre-property-summary__plate">
							<svg class="mbre-property-summary__icon" aria-hidden="true" width="18" height="18" viewBox="0 0 24 24"><path d="<?php echo esc_attr( $mbre_fact['icon'] ); ?>"/></svg>
						</span>
						<?php echo esc_html( $mbre_fact['label'] ); ?>
					</dt>
					<dd class="mbre-property-summary__value"><?php echo esc_html( $mbre_fact['value'] ); ?></dd>
				</div>
			<?php } ?>
		</dl>
	</div>
	<?php
	return;
}

$mbre_agency     = PropertyTerms::main( $mbre_post_id, Agency::TAXONOMY );
$mbre_agency_url = null !== $mbre_agency ? CatalogTerms::url( $mbre_agency ) : null;
$mbre_initials   = Initials::of( $mbre_card->agency );
$mbre_monthly    = '';
// Nobody has to call about a sold property.
$mbre_phone = null !== $mbre_agency && ! $mbre_card->is_sold ? TermMetaKey::Phone->of( $mbre_agency->term_id ) : '';
// A phone dials digits, after a plus or without it.
$mbre_dialed = (string) preg_replace( '/(?!^\+)[^0-9]/', '', $mbre_phone );
$mbre_anchor = '';

if ( '' === $mbre_card->price && ! $mbre_card->is_sold && null === $mbre_agency ) {
	return;
}

if ( ! $mbre_card->is_sold ) {
	$mbre_mortgage = new Mortgage( $mbre_number( MetaKey::Price ) );
	/* translators: %s: monthly mortgage payment. */
	$mbre_monthly = sprintf( __( 'from %s per month', 'mb-real-estate' ), Figures::money( $mbre_mortgage->monthly_payment ) );

	// The calculator is not shown for a property with a password, even an entered one.
	if ( Property::is_public( $mbre_post ) ) {
		$mbre_anchor = sanitize_url( '#' . trim( $attributes['calculatorAnchor'], "# \t\n\r" ) );
	}
}
?>
<div <?php echo get_block_wrapper_attributes( $mbre_wrapper ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapes every attribute itself. ?>>
	<?php if ( '' !== $mbre_card->price || $mbre_card->is_sold ) { ?>
		<div>
			<?php if ( $mbre_card->is_sold ) { ?>
				<p class="mbre-property-summary__sold"><?php esc_html_e( 'Sold', 'mb-real-estate' ); ?></p>
			<?php } ?>
			<?php if ( '' !== $mbre_card->price ) { ?>
				<p class="mbre-property-summary__price"><?php echo esc_html( $mbre_card->price ); ?></p>
			<?php } ?>
			<?php if ( '' !== $mbre_card->price_per_meter || '' !== $mbre_monthly ) { ?>
				<p class="mbre-property-summary__note">
					<?php
					echo esc_html( $mbre_card->price_per_meter );
					echo '' !== $mbre_card->price_per_meter && '' !== $mbre_monthly ? ' · ' : '';

					// An anchor without usable characters leaves an empty URL or a bare "#".
					if ( strlen( $mbre_anchor ) > 1 ) {
						printf( '<a class="mbre-property-summary__link" href="%1$s">%2$s</a>', esc_url( $mbre_anchor ), esc_html( $mbre_monthly ) );
					} else {
						echo esc_html( $mbre_monthly );
					}
					?>
				</p>
			<?php } ?>
		</div>
	<?php } ?>
	<?php if ( null !== $mbre_agency ) { ?>
		<div class="mbre-property-summary__agency">
			<?php if ( '' !== $mbre_initials ) { ?>
				<span class="mbre-property-summary__initials" aria-hidden="true"><?php echo esc_html( $mbre_initials ); ?></span>
			<?php } ?>
			<div>
				<p class="mbre-property-summary__name"><?php echo esc_html( $mbre_agency->name ); ?></p>
				<p class="mbre-property-summary__label"><?php esc_html_e( 'Real estate agency', 'mb-real-estate' ); ?></p>
			</div>
		</div>
		<?php if ( '' !== trim( $mbre_dialed, '+' ) ) { ?>
			<a class="mbre-property-summary__button mbre-property-summary__button--call" href="<?php echo esc_url( "tel:$mbre_dialed", array( 'tel' ) ); ?>">
				<span class="screen-reader-text"><?php esc_html_e( 'Call the agency', 'mb-real-estate' ); ?> </span>
				<span class="mbre-property-summary__phone"><svg class="mbre-property-summary__icon" aria-hidden="true" width="18" height="18" viewBox="0 0 24 24"><path d="M6 3h3l2 5-2.5 1.5a11 11 0 0 0 6 6L16 13l5 2v3a3 3 0 0 1-3 3A15 15 0 0 1 3 6a3 3 0 0 1 3-3z"/></svg><?php echo esc_html( $mbre_phone ); ?></span>
			</a>
		<?php } ?>
		<?php if ( null !== $mbre_agency_url ) { ?>
			<a class="mbre-property-summary__button" href="<?php echo esc_url( $mbre_agency_url ); ?>"><?php esc_html_e( 'All properties of the agency', 'mb-real-estate' ); ?></a>
		<?php } ?>
	<?php } ?>
</div>
