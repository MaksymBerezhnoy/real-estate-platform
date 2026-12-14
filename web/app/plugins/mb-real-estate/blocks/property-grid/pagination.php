<?php
/**
 * Pagination of the property grid with the filter panel.
 *
 * @package MB\RealEstate
 *
 * @var MB\RealEstate\Grid\GridFilters         $mbre_filters  Filters.
 * @var MB\RealEstate\Search\SearchCriteria    $mbre_criteria Search criteria.
 * @var MB\RealEstate\Search\SearchResult|null $mbre_result   Search result.
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

$mbre_last = $mbre_result->total_pages ?? 0;

if ( $mbre_last < 2 ) {
	return;
}

// The first page, the last one and the neighbours of the current one.
$mbre_current  = min( $mbre_criteria->page, $mbre_last + 1 );
$mbre_pages    = array_unique( array( 1, ...range( max( 1, $mbre_current - 1 ), min( $mbre_last, $mbre_current + 1 ) ), $mbre_last ) );
$mbre_previous = 0;
?>
<nav class="mbre-property-grid__pages" aria-label="<?php esc_attr_e( 'Pages', 'mb-real-estate' ); ?>">
	<?php foreach ( $mbre_pages as $mbre_page ) { ?>
		<?php if ( $mbre_page > $mbre_previous + 1 ) { ?>
			<span aria-hidden="true">…</span>
		<?php } ?>
		<a class="mbre-property-grid__page" data-wp-on--click="actions.changePage" href="<?php echo esc_url( $mbre_filters->url( $mbre_page ) ); ?>"<?php echo $mbre_page === $mbre_current ? ' aria-current="page"' : ''; ?>><?php echo esc_html( number_format_i18n( $mbre_page ) ); ?></a>
		<?php $mbre_previous = $mbre_page; ?>
	<?php } ?>
	<?php if ( $mbre_current < $mbre_last ) { ?>
		<a class="mbre-property-grid__page" data-wp-on--click="actions.changePage" href="<?php echo esc_url( $mbre_filters->url( $mbre_current + 1 ) ); ?>"><?php esc_html_e( 'Next', 'mb-real-estate' ); ?></a>
	<?php } ?>
</nav>
