import { expect, test } from './fixtures.js';

// The texts the test looks for, by the address that does not exist.
const PAGES = [
	{
		address: '/no-such-page/',
		catalog: '/properties/',
		link: 'До каталогу',
		field: 'Пошук за районом, вулицею або назвою',
	},
	{
		address: '/en/no-such-page/',
		catalog: '/en/properties/',
		link: 'Go to the catalog',
		field: 'Search by district, street or title',
	},
];

for ( const { address, catalog, link, field } of PAGES ) {
	test( `the missing page ${ address } leads to the catalog`, async ( {
		page,
	} ) => {
		const response = await page.goto( address );
		expect( response.status() ).toBe( 404 );

		const main = page.getByRole( 'main' );
		await expect(
			main.getByRole( 'link', { name: link, exact: true } )
		).toHaveAttribute( 'href', new RegExp( `${ catalog }$` ) );

		const search = main.getByRole( 'searchbox', { name: field } );
		await search.fill( 'abc' );
		await search.press( 'Enter' );
		await expect( page ).toHaveURL(
			( url ) =>
				url.pathname === catalog &&
				url.searchParams.get( 'mbre_text' ) === 'abc'
		);
	} );
}
