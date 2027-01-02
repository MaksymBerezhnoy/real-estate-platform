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
		text: 'Search by district, street or title',
		agencyLink: /^All properties of the agency/,
		aiTitle: 'Describe what matters to you',
		modes: 'Search mode',
		classic: 'Classic',
		ai: 'AI search',
		phrase: 'Your request in your own words',
		request: 'Your request',
		find: 'Find',
		examples: 'Try:',
		plainSearch: 'Search by text',
		searching: 'Searching…',
		pending: 'Reading your request…',
		emptyPhrase: 'Type what you are looking for.',
		limited:
			/^The AI search has had too many requests\. Try again after \d{1,2}:\d{2}/,
	},
	uk: {
		search: 'Пошук за параметрами',
		district: 'Район',
		price: 'Ціна до',
		type: 'Тип нерухомості',
		rooms: 'Кількість кімнат',
		submit: 'Знайти',
		text: 'Пошук за районом, вулицею або назвою',
		agencyLink: /^Усі об’єкти агентства/,
		aiTitle: 'Опишіть, що для вас важливо',
		modes: 'Режим пошуку',
		classic: 'Класичний',
		ai: 'AI-пошук',
		phrase: 'Запит своїми словами',
		request: 'Ваш запит',
		find: 'Знайти',
		examples: 'Спробуйте:',
		plainSearch: 'Шукати за текстом',
		searching: 'Шукаємо…',
		pending: 'Читаємо ваш запит…',
		emptyPhrase: 'Введіть, що ви шукаєте.',
		limited:
			/^До AI-пошуку надійшло забагато запитів\. Спробуйте після \d{1,2}:\d{2}/,
	},
};

/**
 * The home page: its elements as a visitor knows them, by role, label and text.
 */
export class HomePage {
	static async open( page, path = '/' ) {
		const response = await page.goto( path );
		expect( response.status() ).toBe( 200 );

		return new HomePage( page, await pickStrings( page, STRINGS ) );
	}

	constructor( page, strings ) {
		const main = page.getByRole( 'main' );
		const form = main.getByRole( 'search', { name: strings.search } );
		// The same form: its name is the title of the mode.
		const aiForm = main.getByRole( 'search', { name: strings.aiTitle } );
		const modes = main.getByRole( 'group', { name: strings.modes } );

		this.strings = strings;
		this.form = form;
		this.aiForm = aiForm;
		this.modes = modes;
		this.classicMode = modes.getByRole( 'button', {
			name: strings.classic,
		} );
		this.aiMode = modes.getByRole( 'button', { name: strings.ai } );
		this.phrase = aiForm.getByRole( 'searchbox', {
			name: strings.phrase,
		} );
		// While the button waits, its text says so.
		this.findButton = aiForm.getByRole( 'button', {
			name: new RegExp(
				`^(?:${ strings.find }|${ strings.searching })$`
			),
		} );
		this.searching = this.findButton.getByText( strings.searching );
		// Not for a screen reader, so it has no role and no name.
		this.spinner = this.findButton.locator( '.mbre-waiting-spinner' );
		// The line of the phrase and its button, which is busy while the parser reads.
		this.request = aiForm.getByRole( 'group', {
			name: strings.request,
			exact: true,
		} );
		this.status = aiForm.getByRole( 'status' );
		this.examples = aiForm
			.getByRole( 'group', { name: strings.examples } )
			.getByRole( 'button' );
		this.plainSearch = aiForm.getByRole( 'button', {
			name: strings.plainSearch,
		} );
		this.text = form.getByRole( 'searchbox', { name: strings.text } );
		this.type = form.getByRole( 'combobox', { name: strings.type } );
		this.district = form.getByRole( 'combobox', {
			name: strings.district,
		} );
		this.price = form.getByRole( 'combobox', { name: strings.price } );
		this.rooms = form.getByRole( 'combobox', { name: strings.rooms } );
		this.searchButton = form.getByRole( 'button', {
			name: new RegExp(
				`^(?:${ strings.submit }|${ strings.searching })$`
			),
		} );
		// The classic fields, without the switch of the modes.
		this.fields = this.text
			.or( form.getByRole( 'combobox' ) )
			.or( this.searchButton );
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
