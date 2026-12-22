<?php
/**
 * Title: Home page hero
 * Slug: mb-real-estate-theme/hero
 * Description: Photo of Kyiv with the page title and the property search.
 * Inserter: no
 *
 * @package MB\RealEstate\Theme
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

$mbre_photo     = get_theme_file_uri( 'assets/images/hero-kyiv-podil.webp' );
$mbre_districts = mbre_term_links(
	'mbre_location',
	array(
		'podilskyi'    => __( 'Podilskyi', 'mb-real-estate-theme' ),
		'pecherskyi'   => __( 'Pecherskyi', 'mb-real-estate-theme' ),
		'obolonskyi'   => __( 'Obolonskyi', 'mb-real-estate-theme' ),
		'holosiivskyi' => __( 'Holosiivskyi', 'mb-real-estate-theme' ),
	)
);
?>
<!-- wp:cover {"url":"<?php echo esc_url( $mbre_photo ); ?>","dimRatio":60,"overlayColor":"contrast","isUserOverlayColor":true,"align":"full","className":"mbre-hero","style":{"spacing":{"padding":{"top":"var:preset|spacing|110","right":"var:preset|spacing|60","bottom":"var:preset|spacing|110","left":"var:preset|spacing|60"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-cover alignfull mbre-hero" style="padding-top:var(--wp--preset--spacing--110);padding-right:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--110);padding-left:var(--wp--preset--spacing--60)"><img class="wp-block-cover__image-background" alt="" src="<?php echo esc_url( $mbre_photo ); ?>" data-object-fit="cover"/><span aria-hidden="true" class="wp-block-cover__background has-contrast-background-color has-background-dim-60 has-background-dim"></span><div class="wp-block-cover__inner-container"><!-- wp:group {"align":"wide","layout":{"type":"constrained","contentSize":"940px","justifyContent":"left"}} -->
<div class="wp-block-group alignwide"><!-- wp:heading {"level":1,"textColor":"base","fontSize":"display"} -->
<h1 class="wp-block-heading has-base-color has-text-color has-display-font-size"><?php echo wp_kses( __( 'Find your home in Kyiv', 'mb-real-estate-theme' ), array() ); ?></h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"textColor":"base","fontSize":"large"} -->
<p class="has-base-color has-text-color has-large-font-size"><?php echo wp_kses( __( 'Apartments and houses from the city agencies in one catalog.', 'mb-real-estate-theme' ), array() ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:mbre/property-search /-->
<?php if ( array() !== $mbre_districts ) { ?>

<!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|30"}},"layout":{"type":"flex","flexWrap":"wrap"}} -->
<div class="wp-block-group"><!-- wp:paragraph {"textColor":"base","fontSize":"small"} -->
<p class="has-base-color has-text-color has-small-font-size"><?php echo wp_kses( __( 'Districts:', 'mb-real-estate-theme' ), array() ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:buttons {"style":{"spacing":{"blockGap":"var:preset|spacing|20"}}} -->
<div class="wp-block-buttons"><?php foreach ( $mbre_districts as list( $mbre_name, $mbre_url ) ) { ?>
<!-- wp:button {"textColor":"base","className":"is-style-outline","style":{"border":{"radius":"var:preset|border-radius|full","width":"1px"},"spacing":{"padding":{"top":"var:preset|spacing|20","right":"var:preset|spacing|40","bottom":"var:preset|spacing|20","left":"var:preset|spacing|40"}},"typography":{"fontWeight":"500"}},"fontSize":"small"} -->
<div class="wp-block-button is-style-outline"><a class="wp-block-button__link has-base-color has-text-color has-small-font-size has-custom-font-size wp-element-button" href="<?php echo esc_url( $mbre_url ); ?>" style="border-width:1px;border-radius:var(--wp--preset--border-radius--full);padding-top:var(--wp--preset--spacing--20);padding-right:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--20);padding-left:var(--wp--preset--spacing--40);font-weight:500"><?php echo wp_kses( $mbre_name, array() ); ?></a></div>
<!-- /wp:button -->
<?php } ?></div>
<!-- /wp:buttons --></div>
<!-- /wp:group -->
<?php } ?></div>
<!-- /wp:group --></div></div>
<!-- /wp:cover -->
