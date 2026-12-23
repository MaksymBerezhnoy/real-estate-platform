<?php
/**
 * Title: Site footer
 * Slug: mb-real-estate-theme/footer
 * Description: Links to property types, districts and the project.
 * Inserter: no
 *
 * @package MB\RealEstate\Theme
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

// Titles and links.
$mbre_menus           = array(
	array(
		__( 'Buy', 'mb-real-estate-theme' ),
		array(
			...mbre_term_links(
				'mbre_property_type',
				array(
					'apartment' => __( 'Apartments', 'mb-real-estate-theme' ),
					'house'     => __( 'Houses', 'mb-real-estate-theme' ),
				)
			),
			array( __( 'All properties', 'mb-real-estate-theme' ), mbre_catalog_url() ),
		),
	),
	array(
		__( 'Districts', 'mb-real-estate-theme' ),
		mbre_term_links(
			'mbre_location',
			array(
				'podilskyi'    => __( 'Podilskyi', 'mb-real-estate-theme' ),
				'pecherskyi'   => __( 'Pecherskyi', 'mb-real-estate-theme' ),
				'obolonskyi'   => __( 'Obolonskyi', 'mb-real-estate-theme' ),
				'holosiivskyi' => __( 'Holosiivskyi', 'mb-real-estate-theme' ),
			)
		),
	),
	array(
		__( 'Project', 'mb-real-estate-theme' ),
		array(
			...mbre_page_links( array( 'about' => array( __( 'About the project', 'mb-real-estate-theme' ) ) ) ),
			array( __( 'Code on GitHub', 'mb-real-estate-theme' ), 'https://github.com/MaksymBerezhnoy/real-estate-platform' ),
			...mbre_page_links( array( 'agencies' => array( __( 'For agencies', 'mb-real-estate-theme' ), home_url( '/' ) . '#agencies' ) ) ),
		),
	),
);
$mbre_menu_attributes = array(
	'style'  => array( 'spacing' => array( 'blockGap' => '0' ) ),
	'layout' => array(
		'type'        => 'flex',
		'orientation' => 'vertical',
	),
);
?>
<!-- wp:group {"align":"full","className":"is-style-section-contrast","style":{"spacing":{"padding":{"top":"var:preset|spacing|90","bottom":"var:preset|spacing|60"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull is-style-section-contrast" style="padding-top:var(--wp--preset--spacing--90);padding-bottom:var(--wp--preset--spacing--60)"><!-- wp:group {"align":"wide","style":{"spacing":{"blockGap":"var:preset|spacing|70"}},"layout":{"type":"default"}} -->
<div class="wp-block-group alignwide"><!-- wp:columns {"style":{"spacing":{"blockGap":{"top":"var:preset|spacing|70","left":"var:preset|spacing|90"}}}} -->
<div class="wp-block-columns"><!-- wp:column {"width":"40%","style":{"spacing":{"blockGap":"var:preset|spacing|30"}}} -->
<div class="wp-block-column" style="flex-basis:40%"><!-- wp:site-title {"level":0,"isLink":false} /-->

<!-- wp:group {"layout":{"type":"constrained","contentSize":"360px","justifyContent":"left"}} -->
<div class="wp-block-group"><!-- wp:paragraph -->
<p><?php echo wp_kses( __( 'A platform for selling real estate in Kyiv. Properties from the city agencies in one catalog.', 'mb-real-estate-theme' ), array() ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:column -->

<?php
foreach ( $mbre_menus as list( $mbre_title, $mbre_links ) ) {
	if ( array() === $mbre_links ) {
		continue;
	}
	?>
<!-- wp:column {"width":"20%","style":{"spacing":{"blockGap":"var:preset|spacing|10"}}} -->
<div class="wp-block-column" style="flex-basis:20%"><!-- wp:heading {"style":{"typography":{"fontWeight":"600","letterSpacing":"0px","lineHeight":"1.5"}},"fontSize":"small","fontFamily":"body"} -->
<h2 class="wp-block-heading has-body-font-family has-small-font-size" style="font-weight:600;letter-spacing:0px;line-height:1.5"><?php echo wp_kses( $mbre_title, array() ); ?></h2>
<!-- /wp:heading -->

	<?php echo mbre_menu( $mbre_title, $mbre_links, $mbre_menu_attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Block markup, encoded by WordPress. ?></div>
<!-- /wp:column -->
<?php } ?></div>
<!-- /wp:columns -->

<!-- wp:group {"style":{"border":{"top":{"color":"var:preset|color|contrast-line","style":"solid","width":"1px"}},"spacing":{"padding":{"top":"var:preset|spacing|50"}}},"fontSize":"small","layout":{"type":"default"}} -->
<div class="wp-block-group has-small-font-size" style="border-top-color:var(--wp--preset--color--contrast-line);border-top-style:solid;border-top-width:1px;padding-top:var(--wp--preset--spacing--50)"><!-- wp:paragraph -->
<p><?php echo wp_kses( __( 'A demo project on WordPress. The property data is generated.', 'mb-real-estate-theme' ), array() ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
