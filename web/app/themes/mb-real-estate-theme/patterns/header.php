<?php
/**
 * Title: Site header
 * Slug: mb-real-estate-theme/header
 * Description: Site title, the main menu and the languages.
 * Inserter: no
 *
 * @package MB\RealEstate\Theme
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

$mbre_menu = mbre_menu(
	__( 'Main navigation', 'mb-real-estate-theme' ),
	array(
		array( __( 'Buy', 'mb-real-estate-theme' ), mbre_catalog_url() ),
		// Without its page a link leads to the section of the home page.
		...mbre_page_links(
			array(
				'agencies' => array( __( 'Agencies', 'mb-real-estate-theme' ), home_url( '/' ) . '#agencies' ),
				'mortgage' => array( __( 'Mortgage', 'mb-real-estate-theme' ), home_url( '/' ) . '#mortgage' ),
				'about'    => array( __( 'About the project', 'mb-real-estate-theme' ) ),
			)
		),
	),
	array(
		'className' => 'mbre-menu',
		'style'     => array(
			'layout'  => array( 'selfStretch' => 'fill' ),
			'spacing' => array(
				'blockGap' => array(
					'top'  => 'var:preset|spacing|10',
					'left' => 'var:preset|spacing|70',
				),
			),
		),
		'layout'    => array(
			'type'     => 'flex',
			'flexWrap' => 'wrap',
		),
	)
);
?>
<!-- wp:group {"align":"full","style":{"spacing":{"padding":{"top":"var:preset|spacing|30","bottom":"var:preset|spacing|30"}},"border":{"bottom":{"color":"var:preset|color|line","style":"solid","width":"1px"}}},"backgroundColor":"base","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull has-base-background-color has-background" style="border-bottom-color:var(--wp--preset--color--line);border-bottom-style:solid;border-bottom-width:1px;padding-top:var(--wp--preset--spacing--30);padding-bottom:var(--wp--preset--spacing--30)"><!-- wp:group {"align":"wide","style":{"spacing":{"blockGap":{"top":"var:preset|spacing|30","left":"var:preset|spacing|80"}}},"layout":{"type":"flex","flexWrap":"wrap","verticalAlignment":"center"}} -->
<div class="wp-block-group alignwide"><!-- wp:site-title {"level":0} /-->

<?php echo $mbre_menu; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Block markup, encoded by WordPress. ?>
<?php if ( WP_Block_Type_Registry::get_instance()->is_registered( 'polylang/language-switcher' ) ) { ?>

<!-- wp:polylang/language-switcher {"layout":"horizontal","className":"mbre-languages"} /-->
<?php } ?></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
