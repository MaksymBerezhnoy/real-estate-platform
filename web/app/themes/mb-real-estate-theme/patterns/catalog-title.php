<?php
/**
 * Title: Catalog title
 * Slug: mb-real-estate-theme/catalog-title
 * Description: Main heading of the catalog.
 * Inserter: no
 *
 * @package MB\RealEstate\Theme
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:heading {"level":1,"align":"wide"} -->
<h1 class="wp-block-heading alignwide"><?php echo wp_kses( __( 'Real estate for sale in Kyiv', 'mb-real-estate-theme' ), array() ); ?></h1>
<!-- /wp:heading -->
