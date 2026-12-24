<?php
/**
 * Title: Page not found
 * Slug: mb-real-estate-theme/page-not-found
 * Description: Text of the 404 page with the property search and links to the catalog and the home page.
 * Inserter: no
 *
 * @package MB\RealEstate\Theme
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:heading {"level":1} -->
<h1 class="wp-block-heading"><?php echo wp_kses( __( 'Page not found', 'mb-real-estate-theme' ), array() ); ?></h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"textColor":"muted","fontSize":"large"} -->
<p class="has-muted-color has-text-color has-large-font-size"><?php echo wp_kses( __( 'It may have been deleted, or the link is outdated. Search for a property or start from the home page.', 'mb-real-estate-theme' ), array() ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:mbre/property-search /-->

<!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button {"className":"is-style-outline"} -->
<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( mbre_catalog_url() ); ?>"><?php echo wp_kses( __( 'Go to the catalog', 'mb-real-estate-theme' ), array() ); ?></a></div>
<!-- /wp:button -->

<!-- wp:button {"className":"is-style-outline"} -->
<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo wp_kses( __( 'Go to the home page', 'mb-real-estate-theme' ), array() ); ?></a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons -->
