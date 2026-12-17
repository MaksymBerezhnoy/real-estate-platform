import { expect } from '@playwright/test';

// The plugin strings the test looks for, by site language.
const STRINGS = {
	en: {
		filters: 'Property filters',
		rooms: 'Number of rooms',
		twoRooms: '2 rooms',
		show: 'Show',
		results: 'Found properties',
		total: /^Properties found: /,
		pages: 'Pages',
		photos: /^\s*\d+ photos\s*$/,
	},
	uk: {
		filters: "Фільтри об'єктів",
		rooms: 'Кількість кімнат',
		twoRooms: '2 кімн.',
		show: 'Показати',
		results: "Знайдені об'єкти",
		// WordPress may print the apostrophe of a text, unlike one of a label, as a typographic one.
		total: /^Знайдено об['’]єктів: /,
		pages: 'Сторінки',
		photos: /^\s*(?!1 )\d+ фото\s*$/,
	},
};

/**
 * Picks the strings of the language the open page is in.
 */
export async function pickStrings( page, stringsByLanguage ) {
	const language = await page.locator( 'html' ).getAttribute( 'lang' );
	const strings = stringsByLanguage[ language.slice( 0, 2 ) ];
	expect( strings, `Strings for "${ language }"` ).toBeDefined();

	return strings;
}

/**
 * The catalog page: its elements as a visitor knows them, by role, label and text.
 */
export class CatalogPage {
	static async open( page ) {
		const response = await page.goto( '/properties/' );
		expect( response.status() ).toBe( 200 );

		return new CatalogPage( page, await pickStrings( page, STRINGS ) );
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

	// The thousands separator depends on the language.
	async readTotal() {
		return Number( ( await this.total.innerText() ).replace( /\D/g, '' ) );
	}

	// The text of the link is the title of the property.
	link( card ) {
		return card.getByRole( 'heading' ).getByRole( 'link' );
	}

	// The first property with a gallery to walk through.
	cardWithPhotos() {
		return this.cards
			.filter( { has: this.page.getByText( this.strings.photos ) } )
			.first();
	}

	// Checks the address, the panel, the number of found properties and every card on the page.
	async expectTwoRooms( totalBefore ) {
		await expect( this.page ).toHaveURL(
			( url ) => url.searchParams.get( 'mbre_rooms' ) === '2'
		);
		// Without JavaScript this is a new document: its cards are counted when all of them are there.
		await this.page.waitForLoadState();
		await expect( this.twoRooms ).toBeChecked();
		await expect.poll( () => this.readTotal() ).toBeLessThan( totalBefore );

		const count = await this.cards.count();
		expect( count ).toBeGreaterThan( 0 );
		const { twoRooms } = this.strings;
		await expect(
			this.cards.filter( {
				has: this.page.getByText( twoRooms, { exact: true } ),
			} ),
			`Every card says "${ twoRooms }", the text from STRINGS`
		).toHaveCount( count );
	}

	async expectPage( number ) {
		await expect(
			this.pages.getByRole( 'link', { name: `${ number }`, exact: true } )
		).toHaveAttribute( 'aria-current', 'page' );
	}
}
