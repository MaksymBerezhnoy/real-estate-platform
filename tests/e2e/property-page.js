import { pickStrings } from './catalog-page.js';

// The plugin strings the test looks for, by site language.
const STRINGS = {
	en: {
		facts: [ 'Rooms', 'Area', 'Property type' ],
		monthly: /^from \$[\d\s.,]+ per month$/,
		calculator: 'Mortgage calculator',
		payment: 'Monthly payment',
		gallery: 'Property photos',
		nextPhoto: 'Next photo',
		photo: ( number ) => new RegExp( `^Photo ${ number } of \\d+: ` ),
	},
	uk: {
		facts: [ 'Кімнати', 'Площа', 'Тип нерухомості' ],
		monthly: /^від \$[\d\s.,]+ на місяць$/,
		calculator: 'Іпотечний калькулятор',
		payment: 'Щомісячний платіж',
		gallery: "Фото об'єкта",
		nextPhoto: 'Наступне фото',
		photo: ( number ) => new RegExp( `^Фото ${ number } з \\d+: ` ),
	},
};

/**
 * The page of a property: its elements as a visitor knows them, by role, label and text.
 */
export class PropertyPage {
	// Takes the page a property is already open on.
	static async on( page ) {
		return new PropertyPage( page, await pickStrings( page, STRINGS ) );
	}

	constructor( page, strings ) {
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
		this.calculator = main.getByRole( 'region', {
			name: strings.calculator,
		} );
		// The calculator, only when it is the element the address points to.
		this.linkTarget = this.calculator.and( page.locator( ':target' ) );
	}

	// Not in a card: a similar property may cost the same.
	price( text ) {
		return this.main
			.getByText( text, { exact: true } )
			.and( this.page.locator( ':not(article *)' ) );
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

	get payment() {
		return this.calculator
			.getByText( this.strings.payment, { exact: true } )
			.locator( 'xpath=following-sibling::*[1]' );
	}
}
