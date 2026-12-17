<?php
/**
 * Agencies block template.
 *
 * @package MB\RealEstate
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

declare( strict_types=1 );

use MB\RealEstate\Card\Initials;
use MB\RealEstate\Grid\CatalogTerms;
use MB\RealEstate\Taxonomies\Agency;

defined( 'ABSPATH' ) || exit;

$mbre_agencies = get_terms(
	array(
		'taxonomy'     => Agency::TAXONOMY,
		'hide_empty'   => true,
		'hierarchical' => false,
		'orderby'      => 'name',
	)
);

if ( ! is_array( $mbre_agencies ) || array() === $mbre_agencies ) {
	return;
}

// get_terms() sorts by one field. The sort is stable, so equal agencies keep the order of their names.
usort( $mbre_agencies, static fn ( WP_Term $a, WP_Term $b ): int => $b->count <=> $a->count );

$mbre_count   = max( 1, min( 12, (int) ( $attributes['count'] ?? 3 ) ) );
$mbre_wrapper = array(
	'class' => 'mbre-agencies',
	// Safari does not announce a list without markers as a list.
	'role'  => 'list',
);
?>
<ul <?php echo get_block_wrapper_attributes( $mbre_wrapper ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapes every attribute itself. ?>>
	<?php foreach ( array_slice( $mbre_agencies, 0, $mbre_count ) as $mbre_agency ) { ?>
		<?php $mbre_name = html_entity_decode( $mbre_agency->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ); ?>
		<li class="mbre-agencies__card">
			<div class="mbre-agencies__header">
				<span class="mbre-agencies__initials" aria-hidden="true"><?php echo esc_html( Initials::of( $mbre_name ) ); ?></span>
				<h3 class="mbre-agencies__name"><?php echo esc_html( $mbre_name ); ?></h3>
			</div>
			<a class="mbre-agencies__link" href="<?php echo esc_url( (string) CatalogTerms::url( $mbre_agency ) ); ?>"><?php esc_html_e( 'All properties of the agency', 'mb-real-estate' ); ?><span class="screen-reader-text"> <?php echo esc_html( $mbre_name ); ?></span></a>
		</li>
	<?php } ?>
</ul>
