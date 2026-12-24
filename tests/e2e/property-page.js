import { expect } from '@playwright/test';

import { Calculator } from './calculator.js';
import { pickStrings } from './strings.js';

// The plugin strings the test looks for, by site language.
const STRINGS = {
	en: {
		type: 'Property type',
		facts: [ 'Rooms', 'Area' ],
		features: 'Features',
		similar: 'Similar properties',
		monthly: /^from \$[\d\s.,]+ per month$/,
		gallery: 'Property photos',
		nextPhoto: 'Next photo',
		photo: ( number ) => new RegExp( `^Photo ${ number } of \\d+: ` ),
	},
	uk: {
		type: 'Тип нерухомості',
		facts: [ 'Кімнати', 'Площа' ],
		features: 'Характеристики',
		similar: "Схожі об'єкти",
		monthly: /^від \$[\d\s.,]+ на місяць$/,
		gallery: "Фото об'єкта",
		nextPhoto: 'Наступне фото',
		photo: ( number ) => new RegExp( `^Фото ${ number } з \\d+: ` ),
	},
};

/**
 * The page of a property: its elements as a visitor knows them, by role, label and text.
 */
export class PropertyPage {
	// Follows a card of the catalog and checks that its property has opened.
	static async open( catalog, card ) {
		const { page } = catalog;
		const { title, address, price } = await catalog.read( card );

		// The link covers the card, so a click anywhere on the card follows it.
		await card.click();
		await expect( page ).toHaveURL( address );
		// Not from a response event: the browser may have prefetched the page. WebKit does not tell the status,
		// but an error page has no title and price of the property either, see below.
		const status = await page.evaluate(
			() =>
				window.performance.getEntriesByType( 'navigation' )[ 0 ]
					.responseStatus
		);
		expect( [ 200, undefined ] ).toContain( status );
		const property = new PropertyPage(
			page,
			await pickStrings( page, STRINGS ),
			await Calculator.on( page )
		);
		await expect( property.heading ).toHaveText( title );
		await expect( property.price( price ) ).toBeVisible();

		return property;
	}

	constructor( page, strings, calculator ) {
		const main = page.getByRole( 'main' );

		this.page = page;
		this.strings = strings;
		this.main = main;
		this.heading = page.getByRole( 'heading', { level: 1 } );
		this.firstPhoto = main
			.getByRole( 'link' )
			.filter( { has: page.getByRole( 'img' ) } )
			.first();
		this.viewer = page.getByRole( 'dialog', { name: strings.gallery } );
		this.nextPhoto = this.viewer.getByRole( 'button', {
			name: strings.nextPhoto,
		} );
		this.monthlyLink = main.getByRole( 'link', { name: strings.monthly } );
		this.calculator = calculator;
		// The next element after the title.
		this.address = this.heading
			.locator( 'xpath=following-sibling::*[1]' )
			.getByRole( 'paragraph' );
		this.similar = main.getByRole( 'heading', { name: strings.similar } );
		this.type = this.fact( strings.type );
		// The whole parts of the page, to measure the space between them.
		this.facts = this.type.locator( 'xpath=ancestor::dl/..' );
		this.features = main
			.getByRole( 'heading', { name: strings.features } )
			.locator( 'xpath=..' );
		// The calculator, only when it is the element the address points to.
		this.linkTarget = calculator.region.and( page.locator( ':target' ) );
	}

	// Not in a card: a similar property may cost the same.
	price( text ) {
		return this.main
			.getByText( text, { exact: true } )
			.and( this.page.locator( ':not(article *)' ) );
	}

	get description() {
		return this.main.locator( '.property_description__js' );
	}

	// The value is the next element after its name.
	fact( name ) {
		return this.main
			.getByRole( 'term' )
			.filter( { hasText: name } )
			.locator( 'xpath=following-sibling::dd' );
	}

	// The label of the current photo. Not looked up in the viewer: a closed dialog has no role.
	photo( number ) {
		return this.main.getByText( this.strings.photo( number ) );
	}

	// The thousands separator depends on the language.
	async readMonthlyPayment() {
		const text = await this.monthlyLink.innerText();
		return text.match( /\$[\d\s.,]*\d/ )[ 0 ];
	}
}
