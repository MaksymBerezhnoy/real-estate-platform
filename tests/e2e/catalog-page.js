import { expect } from '@playwright/test';

import { pickStrings, toNumber } from './strings.js';

// The text of a price without "per month" or "per m²".
const PRICE = /^\$[\d\s.,]+$/;

// The plugin strings the test looks for, by site language.
const STRINGS = {
	en: {
		filters: 'Property filters',
		text: 'Search by district, street or title',
		type: 'Property type',
		district: 'District',
		floor: 'Floor',
		floorFrom: 'from',
		floorTo: 'to',
		wrongFloor: 'Floor “from”: enter a whole number from 1 to 200.',
		sort: 'Sort order',
		priceFrom: 'Price from',
		price: 'Price to',
		areaFrom: 'Area from',
		areaTo: 'Area to',
		rooms: 'Number of rooms',
		twoRooms: '2 rooms',
		cardRooms: /^\d+ rooms?$/,
		// A card of an apartment says on which floor it is, such as "5/9 fl.".
		houseFloors: /^\d+ floors?$/,
		agency: ( name ) => `Agency: ${ name }`,
		removeAgency: 'Remove the agency filter',
		show: 'Show',
		more: ( count ) => ( count ? `Filters (${ count })` : 'Filters' ),
		reset: 'Reset the filters',
		results: 'Found properties',
		total: /^Properties found: /,
		map: 'Show on the map',
		pages: 'Pages',
		previous: 'Previous, page 1',
		photos: /^\s*\d+ photos\s*$/,
	},
	uk: {
		filters: 'Фільтри об’єктів',
		text: 'Пошук за районом, вулицею або назвою',
		type: 'Тип нерухомості',
		district: 'Район',
		floor: 'Поверх',
		floorFrom: 'від',
		floorTo: 'до',
		wrongFloor: 'Поверх «від»: введіть ціле число від 1 до 200.',
		sort: 'Сортування',
		priceFrom: 'Ціна від',
		price: 'Ціна до',
		areaFrom: 'Площа від',
		areaTo: 'Площа до',
		rooms: 'Кількість кімнат',
		twoRooms: '2 кімн.',
		cardRooms: /^\d+ кімн\.$/,
		houseFloors: /^\d+ поверх(и|ів)?$/,
		agency: ( name ) => `Агентство: ${ name }`,
		removeAgency: 'Прибрати фільтр за агентством',
		show: 'Показати',
		more: ( count ) => ( count ? `Фільтри (${ count })` : 'Фільтри' ),
		reset: 'Скинути фільтри',
		results: 'Знайдені об’єкти',
		total: /^Знайдено об’єктів: /,
		map: 'Показати на карті',
		pages: 'Сторінки',
		previous: 'Назад, сторінка 1',
		photos: /^\s*(?!1 )\d+ фото\s*$/,
	},
};

/**
 * The catalog page: its elements as a visitor knows them, by role, label and text.
 */
export class CatalogPage {
	static async open( page, query = '', path = '/properties/' ) {
		const response = await page.goto( `${ path }${ query }` );
		expect( response.status() ).toBe( 200 );

		return CatalogPage.on( page, path );
	}

	// Takes the page after a link or a form has led to the catalog.
	static async on( page, path = '/properties/' ) {
		await expect( page ).toHaveURL( ( url ) => url.pathname === path );
		// The cards are counted when all of them are there.
		await page.waitForLoadState();

		return new CatalogPage( page, await pickStrings( page, STRINGS ) );
	}

	constructor( page, strings ) {
		const form = page.getByRole( 'search', { name: strings.filters } );
		const results = page.getByRole( 'region', { name: strings.results } );

		this.page = page;
		this.strings = strings;
		this.heading = page.getByRole( 'heading', { level: 1 } );
		this.form = form;
		this.results = results;
		this.twoRooms = this.rooms( '2' );
		this.text = form.getByRole( 'searchbox', { name: strings.text } );
		this.type = form.getByRole( 'combobox', { name: strings.type } );
		this.district = form.getByRole( 'combobox', {
			name: strings.district,
		} );
		this.price = form.getByRole( 'combobox', { name: strings.price } );
		this.priceFrom = form.getByRole( 'combobox', {
			name: strings.priceFrom,
		} );
		this.areaFrom = form.getByRole( 'combobox', {
			name: strings.areaFrom,
		} );
		this.areaTo = form.getByRole( 'combobox', { name: strings.areaTo } );
		const floor = form.getByRole( 'group', { name: strings.floor } );
		this.floorFrom = floor.getByRole( 'spinbutton', {
			name: strings.floorFrom,
		} );
		this.floorTo = floor.getByRole( 'spinbutton', {
			name: strings.floorTo,
		} );
		this.wrongFloor = form.getByText( strings.wrongFloor );
		this.sort = form.getByRole( 'combobox', { name: strings.sort } );
		this.removeAgency = form.getByRole( 'link', {
			name: strings.removeAgency,
		} );
		this.showButton = form.getByRole( 'button', { name: strings.show } );
		this.reset = form.getByRole( 'link', {
			name: strings.reset,
			exact: true,
		} );
		this.total = form.getByText( strings.total );
		this.map = form.getByRole( 'link', { name: strings.map, exact: true } );
		this.cards = results.getByRole( 'article' );
		// The line of the waiting indicator. Not for a screen reader, so it has no role and no name.
		this.waitingBar = results.locator( '.mbre-waiting-bar' );
		this.pages = results.getByRole( 'navigation', { name: strings.pages } );
		this.toFirstPage = this.pages.getByRole( 'link', {
			name: strings.previous,
			exact: true,
		} );
	}

	rooms( name ) {
		return this.form
			.getByRole( 'group', { name: this.strings.rooms } )
			.getByRole( 'radio', { name, exact: true } );
	}

	// The button that shows the filters on a phone, with the number of the chosen ones.
	moreFilters( count = 0 ) {
		return this.form.getByRole( 'button', {
			name: this.strings.more( count ),
			exact: true,
		} );
	}

	async expectWrongFloor() {
		await expect( this.wrongFloor ).toBeVisible();
		await expect( this.floorFrom ).toHaveAttribute(
			'aria-invalid',
			'true'
		);
		await expect( this.floorFrom ).toHaveAccessibleDescription(
			this.strings.wrongFloor
		);
		await expect( this.floorTo ).not.toHaveAttribute( 'aria-invalid' );
	}

	async expectNoWrongFloor() {
		await expect( this.wrongFloor ).toBeHidden();
		await expect( this.floorFrom ).not.toHaveAttribute( 'aria-invalid' );
	}

	// Returns a list that gets the filters of every search from now on.
	recordSearches() {
		const searches = [];

		this.page.on( 'request', ( request ) => {
			const url = new URL( request.url() );

			if ( url.pathname === '/properties/' ) {
				searches.push( Object.fromEntries( url.searchParams ) );
			}
		} );

		return searches;
	}

	/*
	 * Returns a function that lists what a screen reader was told from now on.
	 * The text of the live region is not enough: it looks the same after the second time.
	 */
	async recordAnnouncements() {
		const texts = await this.page.evaluateHandle( () => {
			const list = [];
			new window.MutationObserver( ( changes ) => {
				for ( const { target, addedNodes } of changes ) {
					if ( target.closest( '[aria-live]' ) ) {
						list.push(
							...[ ...addedNodes ].map( ( node ) =>
								// WordPress adds a space to a text that repeats the previous one.
								node.textContent.trim()
							)
						);
					}
				}
			} ).observe( document.body, { childList: true, subtree: true } );
			return list;
		} );

		return () => texts.jsonValue();
	}

	// Returns a function that counts how many times a screen reader was told about the wrong floor from now on.
	async recordWrongFloorAnnouncements() {
		const announcements = await this.recordAnnouncements();

		return async () =>
			( await announcements() ).filter(
				( text ) => text === this.strings.wrongFloor
			).length;
	}

	// Reads the choice in every list of the panel.
	async readLists() {
		return {
			type: await this.type.inputValue(),
			district: await this.district.inputValue(),
			price: await this.price.inputValue(),
			sort: await this.sort.inputValue(),
		};
	}

	// The script has compared the panel with the answer when the results are not busy any more.
	async waitForAnswer() {
		await expect( this.results ).toHaveAttribute( 'aria-busy', 'false' );
	}

	/*
	 * Clicks as slowly as a person who holds the button longer than the pause in typing.
	 * Returns how far the element has moved under the pointer before the button was released.
	 */
	async clickSlowly( element ) {
		const { x, y, width, height } = await element.boundingBox();
		await this.page.mouse.move( x + width / 2, y + height / 2 );
		await this.page.mouse.down();
		await this.page.waitForTimeout( 500 );
		const pressed = await element.boundingBox();
		await this.page.mouse.up();

		return { x: pressed.x - x, y: pressed.y - y };
	}

	// Holds the answers of the catalog back until the returned function is called.
	async holdAnswers() {
		let release;
		const isReleased = new Promise( ( resolve ) => {
			release = resolve;
		} );
		await this.page.route(
			( url ) => url.pathname === '/properties/',
			async ( route ) => {
				await isReleased;
				await route.continue();
			}
		);

		return release;
	}

	// Returns a function that counts the fields the browser has refused: it shows a bubble next to them.
	async recordBrowserMessages() {
		const counter = await this.form.evaluateHandle( ( form ) => {
			const count = { value: 0 };
			form.addEventListener( 'invalid', () => count.value++, true );
			return count;
		} );

		return () => counter.evaluate( ( { value } ) => value );
	}

	agency( name ) {
		return this.form.getByText( this.strings.agency( name ), {
			exact: true,
		} );
	}

	async readTotal() {
		return toNumber( await this.total.innerText() );
	}

	// The button goes away when the script has taken over the form.
	async waitForScript() {
		await expect( this.showButton ).toBeHidden();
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

	// Reads what the page of the property must repeat.
	async read( card ) {
		return {
			title: ( await this.link( card ).innerText() ).trim(),
			address: await this.link( card ).getAttribute( 'href' ),
			price: await card.getByText( PRICE ).innerText(),
		};
	}

	// Checks the address, the panel, the number of found properties and every card on the page.
	async expectTwoRooms( totalBefore ) {
		await expect( this.page ).toHaveURL(
			( url ) => url.searchParams.get( 'mbre_rooms' ) === '2'
		);
		// Without JavaScript this is a new document, see on().
		await this.page.waitForLoadState();
		await expect( this.twoRooms ).toBeChecked();
		await expect.poll( () => this.readTotal() ).toBeLessThan( totalBefore );

		await this.expectEveryCard( this.strings.twoRooms );
	}

	// Checks that every card on the page has an element with exactly this text.
	async expectEveryCard( text ) {
		const count = await this.cards.count();
		expect( count ).toBeGreaterThan( 0 );
		await expect(
			this.cards.filter( {
				has: this.page.getByText( text, { exact: true } ),
			} ),
			`Every card says "${ text }"`
		).toHaveCount( count );
	}

	// Checks that every card on the page is of a house with 4 rooms or more.
	async expectBigHouses() {
		await this.readFromCards( this.strings.houseFloors );
		const rooms = await this.readFromCards( this.strings.cardRooms );
		expect( Math.min( ...rooms ) ).toBeGreaterThanOrEqual( 4 );
	}

	readPrices() {
		return this.readFromCards( PRICE );
	}

	// Reads one number from every card on the page.
	async readFromCards( pattern ) {
		const texts = await this.cards.getByText( pattern ).allInnerTexts();
		expect( texts.length ).toBeGreaterThan( 0 );
		expect( texts, `Every card has ${ pattern }` ).toHaveLength(
			await this.cards.count()
		);

		return texts.map( toNumber );
	}

	pageLink( number ) {
		return this.pages.getByRole( 'link', {
			name: `${ number }`,
			exact: true,
		} );
	}

	async openPage( number ) {
		await this.pageLink( number ).click();
		await this.expectPage( number );
	}

	async expectPage( number ) {
		await expect( this.pageLink( number ) ).toHaveAttribute(
			'aria-current',
			'page'
		);
	}
}
