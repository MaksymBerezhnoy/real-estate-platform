import { expect } from '@playwright/test';

import { pickStrings } from './strings.js';

// The plugin strings the test looks for, by site language.
const STRINGS = {
	en: {
		search: 'Search by parameters',
		district: 'District',
		price: 'Price to',
		type: 'Property type',
		rooms: 'Number of rooms',
		submit: 'Search',
		agencyLink: /^All properties of the agency/,
	},
	uk: {
		search: 'Пошук за параметрами',
		district: 'Район',
		price: 'Ціна до',
		type: 'Тип нерухомості',
		rooms: 'Кількість кімнат',
		submit: 'Знайти',
		agencyLink: /^Усі об’єкти агентства/,
	},
};

/**
 * The home page: its elements as a visitor knows them, by role, label and text.
 */
export class HomePage {
	static async open( page ) {
		const response = await page.goto( '/' );
		expect( response.status() ).toBe( 200 );

		return new HomePage( page, await pickStrings( page, STRINGS ) );
	}

	constructor( page, strings ) {
		const main = page.getByRole( 'main' );
		const form = main.getByRole( 'search', { name: strings.search } );

		this.type = form.getByRole( 'combobox', { name: strings.type } );
		this.district = form.getByRole( 'combobox', {
			name: strings.district,
		} );
		this.price = form.getByRole( 'combobox', { name: strings.price } );
		this.rooms = form.getByRole( 'combobox', { name: strings.rooms } );
		this.searchButton = form.getByRole( 'button', {
			name: strings.submit,
		} );
		this.fields = form
			.getByRole( 'searchbox' )
			.or( form.getByRole( 'textbox' ) )
			.or( form.getByRole( 'combobox' ) )
			.or( form.getByRole( 'button' ) );
		const agency = main
			.getByRole( 'listitem' )
			.filter( {
				has: page.getByRole( 'link', { name: strings.agencyLink } ),
			} )
			.first();
		this.agencyName = agency.getByRole( 'heading' );
		this.agencyLink = agency.getByRole( 'link' );
	}
}
