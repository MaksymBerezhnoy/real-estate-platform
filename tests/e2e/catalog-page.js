import { expect } from '@playwright/test';

// The plugin strings the test looks for, by site language. The only place that depends on it.
const STRINGS = {
	en: {
		filters: 'Property filters',
		rooms: 'Number of rooms',
		twoRooms: '2 rooms',
		show: 'Show',
		results: 'Found properties',
		total: /^Properties found: /,
		pages: 'Pages',
	},
	uk: {
		filters: "Фільтри об'єктів",
		rooms: 'Кількість кімнат',
		twoRooms: '2 кімнати',
		show: 'Показати',
		results: "Знайдені об'єкти",
		total: /^Знайдено об'єктів: /,
		pages: 'Сторінки',
	},
};

/**
 * The catalog page: its elements as a visitor knows them, by role, label and text.
 */
export class CatalogPage {
	/**
	 * Opens the catalog.
	 *
	 * @param {import('@playwright/test').Page} page Browser page.
	 * @return {Promise<CatalogPage>} Catalog page.
	 */
	static async open( page ) {
		const response = await page.goto( '/properties/' );
		expect( response.status() ).toBe( 200 );

		const language = await page.locator( 'html' ).getAttribute( 'lang' );
		const strings = STRINGS[ language.slice( 0, 2 ) ];
		expect( strings, `Strings for "${ language }"` ).toBeDefined();

		return new CatalogPage( page, strings );
	}

	constructor( page, strings ) {
		const form = page.getByRole( 'search', { name: strings.filters } );
		const results = page.getByRole( 'region', { name: strings.results } );

		this.page = page;
		this.strings = strings;
		this.heading = page.getByRole( 'heading', { level: 1 } );
		this.twoRooms = form
			.getByRole( 'group', { name: strings.rooms } )
			.getByRole( 'radio', { name: '2', exact: true } );
		this.showButton = form.getByRole( 'button', { name: strings.show } );
		this.total = form.getByText( strings.total );
		this.cards = results.getByRole( 'article' );
		this.pages = results.getByRole( 'navigation', { name: strings.pages } );
	}

	/**
	 * Reads the number of found properties. Its thousands separator depends on the language.
	 *
	 * @return {Promise<number>} Number.
	 */
	async readTotal() {
		return Number( ( await this.total.innerText() ).replace( /\D/g, '' ) );
	}

	/**
	 * Returns the title of a card, which is the text of its only link.
	 *
	 * @param {import('@playwright/test').Locator} card Card.
	 * @return {import('@playwright/test').Locator} Link.
	 */
	link( card ) {
		return card.getByRole( 'heading' ).getByRole( 'link' );
	}

	/**
	 * Checks the address, the filter, the number of found properties and every card on the page.
	 *
	 * @param {number} totalBefore Number of found properties without the filter.
	 */
	async expectTwoRooms( totalBefore ) {
		await expect( this.page ).toHaveURL(
			( url ) => url.searchParams.get( 'mbre_rooms' ) === '2'
		);
		await expect( this.twoRooms ).toBeChecked();
		await expect.poll( () => this.readTotal() ).toBeLessThan( totalBefore );

		const count = await this.cards.count();
		expect( count ).toBeGreaterThan( 0 );
		await expect(
			this.cards.filter( {
				has: this.page.getByText( this.strings.twoRooms, {
					exact: true,
				} ),
			} )
		).toHaveCount( count );
	}

	/**
	 * Checks which page of the results is shown.
	 *
	 * @param {number} number Page number.
	 */
	async expectPage( number ) {
		await expect(
			this.pages.getByRole( 'link', { name: `${ number }`, exact: true } )
		).toHaveAttribute( 'aria-current', 'page' );
	}
}
