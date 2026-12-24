<?php
/**
 * Title: About the project
 * Slug: mb-real-estate-theme/about
 * Description: What the project is, what it consists of, how fast it is and what it does not have.
 * Inserter: no
 *
 * @package MB\RealEstate\Theme
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

$mbre_parts = array(
	__( 'A search by district, price, rooms, floor and text that updates the page without loading it.', 'mb-real-estate-theme' ),
	__( 'A table of its own for the search, next to the usual WordPress records.', 'mb-real-estate-theme' ),
	__( 'A plugin with its own blocks and a block theme.', 'mb-real-estate-theme' ),
	__( 'Ukrainian and English versions of the pages and properties.', 'mb-real-estate-theme' ),
	__( 'Automatic checks of the code, the pages and their speed for every change.', 'mb-real-estate-theme' ),
);

// From docs/benchmarks/scaling.md, the same numbers as in the README: change them together.
// The numbers are translated like the texts around them. The translation of WordPress, which number_format_i18n() needs, is
// downloaded by a command of the plugin, and the theme also works without it.
$mbre_times = array(
	array( __( 'Two-room apartments, cheapest first', 'mb-real-estate-theme' ), __( '1,997', 'mb-real-estate-theme' ), __( '2.7', 'mb-real-estate-theme' ) ),
	array( __( 'No filters, cheapest first', 'mb-real-estate-theme' ), __( '1,869', 'mb-real-estate-theme' ), __( '7.8', 'mb-real-estate-theme' ) ),
	array( __( 'An area of 2 × 2 km, for the future map', 'mb-real-estate-theme' ), __( '1,279', 'mb-real-estate-theme' ), __( '0.9', 'mb-real-estate-theme' ) ),
	array( __( 'A house in one district, 3 rooms, up to $100,000', 'mb-real-estate-theme' ), '74', '80' ),
);

$mbre_repository = 'https://github.com/MaksymBerezhnoy/real-estate-platform/';
$mbre_links      = array(
	$mbre_repository                                   => __( 'Code on GitHub', 'mb-real-estate-theme' ),
	$mbre_repository . 'blob/main/README.md#decisions' => __( 'Decisions and their reasons', 'mb-real-estate-theme' ),
	$mbre_repository . 'blob/main/README.md#measurement-methodology' => __( 'How the search was measured', 'mb-real-estate-theme' ),
	$mbre_repository . 'blob/main/README.md#roadmap'   => __( 'Plans in detail', 'mb-real-estate-theme' ),
	$mbre_repository . 'blob/main/data/README.md'      => __( 'Sources and licenses of the data and photos', 'mb-real-estate-theme' ),
);
?>
<!-- wp:paragraph {"fontSize":"large"} -->
<p class="has-large-font-size"><?php echo wp_kses( __( 'A demo catalog of apartments and houses for sale in Kyiv. It shows how a large catalog on WordPress can search fast and stay easy to maintain.', 'mb-real-estate-theme' ), array() ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p><?php echo wp_kses( __( 'The agencies, properties, prices and phone numbers are invented. The streets and the borders of the districts are real: they come from OpenStreetMap.', 'mb-real-estate-theme' ), array() ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2 class="wp-block-heading"><?php echo wp_kses( __( 'What is inside', 'mb-real-estate-theme' ), array() ); ?></h2>
<!-- /wp:heading -->

<!-- wp:list -->
<ul class="wp-block-list">
<?php
foreach ( $mbre_parts as $mbre_part ) {
	?>
	<!-- wp:list-item -->
<li><?php echo wp_kses( $mbre_part, array() ); ?></li>
<!-- /wp:list-item --><?php } ?></ul>
<!-- /wp:list -->

<!-- wp:heading -->
<h2 class="wp-block-heading"><?php echo wp_kses( __( 'How fast the search is', 'mb-real-estate-theme' ), array() ); ?></h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p><?php echo wp_kses( __( 'One search among 100,000 properties, in milliseconds: with the usual WordPress query and with the table of the project.', 'mb-real-estate-theme' ), array() ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:table {"hasFixedLayout":false,"borderColor":"line","style":{"border":{"width":"1px"}}} -->
<figure class="wp-block-table"><table class="has-border-color has-line-border-color" style="border-width:1px"><thead><tr><th class="has-text-align-left" data-align="left"><?php echo wp_kses( __( 'Search', 'mb-real-estate-theme' ), array() ); ?></th><th class="has-text-align-right" data-align="right">WordPress</th><th class="has-text-align-right" data-align="right"><?php echo wp_kses( __( 'Table', 'mb-real-estate-theme' ), array() ); ?></th></tr></thead><tbody>
<?php
foreach ( $mbre_times as list( $mbre_search, $mbre_before, $mbre_after ) ) {
	?>
	<tr><td class="has-text-align-left" data-align="left"><?php echo wp_kses( $mbre_search, array() ); ?></td><td class="has-text-align-right" data-align="right"><?php echo esc_html( $mbre_before ); ?></td><td class="has-text-align-right" data-align="right"><?php echo esc_html( $mbre_after ); ?></td></tr><?php } ?></tbody></table></figure>
<!-- /wp:table -->

<!-- wp:paragraph -->
<p><?php echo wp_kses( __( 'The last row is the limit of this approach: with a rare combination of filters the table is not faster. All of it was measured in a container on a laptop, not on a server, as the median of 21 runs.', 'mb-real-estate-theme' ), array() ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2 class="wp-block-heading"><?php echo wp_kses( __( 'What comes next', 'mb-real-estate-theme' ), array() ); ?></h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p><?php echo wp_kses( __( 'First a map and a search in plain words, then a network of sites for agencies. Rentals, visitor accounts, requests to agencies and payments are not planned.', 'mb-real-estate-theme' ), array() ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2 class="wp-block-heading"><?php echo wp_kses( __( 'Read more', 'mb-real-estate-theme' ), array() ); ?></h2>
<!-- /wp:heading -->

<!-- wp:list {"className":"mbre-link-list","style":{"typography":{"lineHeight":"2"}}} -->
<ul style="line-height:2" class="wp-block-list mbre-link-list">
<?php
foreach ( $mbre_links as $mbre_url => $mbre_text ) {
	?>
	<!-- wp:list-item -->
<li><a href="<?php echo esc_url( $mbre_url ); ?>"><?php echo wp_kses( $mbre_text, array() ); ?></a></li>
<!-- /wp:list-item --><?php } ?></ul>
<!-- /wp:list -->
