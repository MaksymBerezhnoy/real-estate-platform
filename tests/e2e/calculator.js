import { pickStrings } from './strings.js';

// The plugin strings the test looks for, by site language.
const STRINGS = {
	en: {
		title: 'Mortgage calculator',
		price: 'Property price, $',
		payment: 'Monthly payment',
	},
	uk: {
		title: 'Іпотечний калькулятор',
		price: "Ціна об'єкта, $",
		payment: 'Щомісячний платіж',
	},
};

/**
 * The mortgage calculator. The price field is there only outside the page of a property.
 */
export class Calculator {
	static async on( page ) {
		return new Calculator( page, await pickStrings( page, STRINGS ) );
	}

	constructor( page, strings ) {
		this.region = page
			.getByRole( 'main' )
			.getByRole( 'region', { name: strings.title } );
		this.price = this.region.getByRole( 'spinbutton', {
			name: strings.price,
		} );
		// The amount is the next element after its name.
		this.payment = this.region
			.getByText( strings.payment, { exact: true } )
			.locator( 'xpath=following-sibling::*[1]' );
	}
}
