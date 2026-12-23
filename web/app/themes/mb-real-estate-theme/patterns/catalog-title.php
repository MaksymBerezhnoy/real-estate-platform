<?php
/**
 * Title: Catalog title
 * Slug: mb-real-estate-theme/catalog-title
 * Description: Main heading of the catalog, with the chosen type and district.
 * Inserter: no
 *
 * @package MB\RealEstate\Theme
 */

declare( strict_types=1 );

use MB\RealEstate\Seo\CatalogTitle;

defined( 'ABSPATH' ) || exit;

// WordPress runs this file while it renders the page, so the filters of the address are known.
$mbre_title = class_exists( CatalogTitle::class ) ? CatalogTitle::of_request() : __( 'Real estate for sale in Kyiv', 'mb-real-estate-theme' );
?>
<!-- wp:heading {"level":1,"align":"wide","className":"mbre-catalog-title"} -->
<h1 class="wp-block-heading alignwide mbre-catalog-title"><?php echo esc_html( $mbre_title ); ?></h1>
<!-- /wp:heading -->
