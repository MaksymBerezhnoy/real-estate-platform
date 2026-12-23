/**
 * The admin page of the search index. Needs a site with the admin in English, such as the one in GitHub Actions.
 */
export class IndexPage {
	static async open( page ) {
		await page.goto( '/wp/wp-admin/tools.php?page=mbre-property-index' );

		return new IndexPage( page );
	}

	constructor( page ) {
		this.root = page.locator( '.index_page__js' );
		this.rebuildButton = this.root.getByRole( 'button', {
			name: 'Rebuild',
		} );
		this.startOverButton = this.root.getByRole( 'button', {
			name: 'Start over',
		} );
		this.refreshButton = this.root.getByRole( 'button', {
			name: 'Refresh',
		} );
		// What a screen reader is told, politely and at once.
		this.announcement = page.locator( '#a11y-speak-polite' );
		this.alert = page.locator( '#a11y-speak-assertive' );
		this.published = this.number( 'Published properties' );
		this.rows = this.number( 'Properties in the index' );
	}

	number( name ) {
		return this.root.getByRole( 'row', { name } ).getByRole( 'cell' );
	}
}
