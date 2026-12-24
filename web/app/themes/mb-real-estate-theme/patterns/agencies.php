<?php
/**
 * Title: Agencies
 * Slug: mb-real-estate-theme/agencies
 * Description: Agencies with links to their properties.
 * Inserter: no
 *
 * @package MB\RealEstate\Theme
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

$mbre_all = mbre_page_links( array( 'agencies' => array( __( 'All agencies', 'mb-real-estate-theme' ) ) ) );
?>
<!-- wp:group {"align":"wide","anchor":"agencies","style":{"spacing":{"blockGap":"var:preset|spacing|50"}},"layout":{"type":"default"}} -->
<div class="wp-block-group alignwide" id="agencies"><!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|20"}},"layout":{"type":"flex","flexWrap":"wrap","justifyContent":"space-between"}} -->
<div class="wp-block-group"><!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|20"}},"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:heading -->
<h2 class="wp-block-heading"><?php echo wp_kses( __( 'Agencies in the catalog', 'mb-real-estate-theme' ), array() ); ?></h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"textColor":"muted"} -->
<p class="has-muted-color has-text-color"><?php echo wp_kses( __( 'Choose an agency to see its properties in the catalog.', 'mb-real-estate-theme' ), array() ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->
<?php foreach ( $mbre_all as list( $mbre_text, $mbre_url ) ) { ?>

<!-- wp:paragraph {"className":"mbre-more-link","style":{"typography":{"fontWeight":"600"}}} -->
<p class="mbre-more-link" style="font-weight:600"><a href="<?php echo esc_url( $mbre_url ); ?>"><?php echo wp_kses( $mbre_text, array() ); ?></a></p>
<!-- /wp:paragraph -->
<?php } ?></div>
<!-- /wp:group -->

<!-- wp:mbre/agencies {"count":4} /--></div>
<!-- /wp:group -->
