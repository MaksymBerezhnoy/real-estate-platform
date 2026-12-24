<?php
/**
 * Title: Districts of Kyiv
 * Slug: mb-real-estate-theme/districts
 * Description: Photos of districts with links to their properties.
 * Inserter: no
 *
 * @package MB\RealEstate\Theme
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

$mbre_tiles = mbre_main_districts();

if ( array() === $mbre_tiles ) {
	return;
}

$mbre_tiles[''] = array( __( 'All of Kyiv', 'mb-real-estate-theme' ), mbre_catalog_url() );
?>
<!-- wp:group {"align":"wide","style":{"spacing":{"blockGap":"var:preset|spacing|50"}},"layout":{"type":"default"}} -->
<div class="wp-block-group alignwide"><!-- wp:heading -->
<h2 class="wp-block-heading"><?php echo wp_kses( __( 'Districts of Kyiv', 'mb-real-estate-theme' ), array() ); ?></h2>
<!-- /wp:heading -->

<!-- wp:group {"className":"mbre-districts","style":{"spacing":{"blockGap":"var:preset|spacing|40"}},"layout":{"type":"grid","columnCount":4}} -->
<div class="wp-block-group mbre-districts">
<?php
foreach ( $mbre_tiles as $mbre_slug => list( $mbre_name, $mbre_link ) ) {
	// Attributes, photo, color and layer of the tile without a photo, which leads to the whole catalog.
	$mbre_url   = '';
	$mbre_img   = '';
	$mbre_class = 'mbre-tile mbre-more-tile';
	$mbre_color = 'primary';
	$mbre_dim   = 100;
	$mbre_layer = 'has-background-dim-100 has-background-dim';

	if ( '' !== $mbre_slug ) {
		// Each photo shows the district or the view from it, see assets/images/README.md.
		$mbre_photo = esc_url( get_theme_file_uri( "assets/images/district-$mbre_slug.webp" ) );
		$mbre_url   = '"url":"' . $mbre_photo . '",';
		$mbre_img   = '<img class="wp-block-cover__image-background" alt="" src="' . $mbre_photo . '" data-object-fit="cover"/>';
		$mbre_class = 'mbre-tile';
		$mbre_color = 'contrast';
		$mbre_dim   = 50;
		// The block saves no class for 50%, and the editor would call other markup broken.
		$mbre_layer = 'has-background-dim';
	}
	?>
<!-- wp:cover {<?php echo $mbre_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>"dimRatio":<?php echo (int) $mbre_dim; ?>,"overlayColor":"<?php echo esc_attr( $mbre_color ); ?>","isUserOverlayColor":true,"contentPosition":"bottom left","className":"<?php echo esc_attr( $mbre_class ); ?>","style":{"border":{"radius":"var:preset|border-radius|large"},"spacing":{"padding":{"top":"var:preset|spacing|40","right":"var:preset|spacing|40","bottom":"var:preset|spacing|40","left":"var:preset|spacing|40"}}},"layout":{"type":"default"}} -->
<div class="wp-block-cover has-custom-content-position is-position-bottom-left <?php echo esc_attr( $mbre_class ); ?>" style="border-radius:var(--wp--preset--border-radius--large);padding-top:var(--wp--preset--spacing--40);padding-right:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--40);padding-left:var(--wp--preset--spacing--40)"><?php echo $mbre_img; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?><span aria-hidden="true" class="wp-block-cover__background has-<?php echo esc_attr( $mbre_color ); ?>-background-color <?php echo esc_attr( $mbre_layer ); ?>"></span><div class="wp-block-cover__inner-container"><!-- wp:paragraph {"style":{"elements":{"link":{"color":{"text":"var:preset|color|base"}}},"typography":{"fontWeight":"700"}},"textColor":"base","fontFamily":"heading"} -->
<p class="has-base-color has-text-color has-link-color has-heading-font-family" style="font-weight:700"><a href="<?php echo esc_url( $mbre_link ); ?>"><?php echo wp_kses( $mbre_name, array() ); ?></a></p>
<!-- /wp:paragraph --></div></div>
<!-- /wp:cover -->
<?php } ?></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
