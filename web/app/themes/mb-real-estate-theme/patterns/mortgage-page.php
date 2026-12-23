<?php
/**
 * Title: Mortgage page
 * Slug: mb-real-estate-theme/mortgage-page
 * Description: Text of the page of the mortgage: the calculator and a link to the catalog.
 * Inserter: no
 *
 * @package MB\RealEstate\Theme
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:paragraph {"fontSize":"large"} -->
<p class="has-large-font-size"><?php echo wp_kses( __( 'Enter the price of the home, then change the down payment, the term and the rate.', 'mb-real-estate-theme' ), array() ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:mbre/mortgage-calculator /-->

<!-- wp:paragraph -->
<p><?php echo wp_kses( __( 'The calculator is not an offer from a bank.', 'mb-real-estate-theme' ), array() ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( mbre_catalog_url() ); ?>"><?php echo wp_kses( __( 'Choose a home in the catalog', 'mb-real-estate-theme' ), array() ); ?></a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons -->
