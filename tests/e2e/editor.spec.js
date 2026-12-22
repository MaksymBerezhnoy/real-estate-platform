import { EditorPage } from './editor-page.js';
import { expect, test } from './fixtures.js';

const password = process.env.E2E_ADMIN_PASSWORD;

// Such as "$158 500". The space may be one that does not break the line.
const toPrice = ( number ) =>
	new RegExp(
		`\\$${ number.toLocaleString( 'en-US' ).replaceAll( ',', '\\s' ) }`
	);

// In GitHub Actions a missing password is an error, not a reason to skip.
test.skip(
	! password && ! process.env.CI,
	'Changes a property, so it needs a site made for the tests.'
);
test.skip(
	( { browserName } ) => browserName !== 'chromium',
	'Two browsers would change the same property at the same time.'
);

test( 'an editor changes the price, and the previews of the blocks follow without a page load', async ( {
	page,
} ) => {
	// The oldest property is on the last page of the catalog, where no other test looks.
	const response = await page.request.get(
		'/wp-json/wp/v2/properties?order=asc&per_page=1&_fields=id,meta'
	);
	const [ { id, meta } ] = await response.json();
	const oldPrice = meta.mbre_price;
	const newPrice = oldPrice + 1000;

	await EditorPage.logIn( page, password );
	const editor = await EditorPage.open( page, id );
	const card = editor.block( 'mbre/property-card' );
	const summary = editor.block( 'mbre/property-summary' );

	await test.step( 'the previews show the saved price', async () => {
		await editor.addBlocks(
			[ 'mbre/property-card' ],
			[ 'mbre/property-summary', { part: 'price' } ]
		);
		await expect( card ).toContainText( toPrice( oldPrice ) );
		await expect( summary ).toContainText( toPrice( oldPrice ) );
	} );

	await test.step( 'after saving they show the new one', async () => {
		// A page load would remove the mark.
		await page.evaluate( () => ( window.isMarked = true ) );
		await editor.openDetails();
		await expect( editor.price ).toHaveValue( `${ oldPrice }` );
		await editor.price.fill( `${ newPrice }` );
		await editor.saveButton.click();

		await expect( card ).toContainText( toPrice( newPrice ) );
		await expect( summary ).toContainText( toPrice( newPrice ) );
		expect( await page.evaluate( () => window.isMarked ) ).toBe( true );
	} );

	await test.step( 'the price is still there after a page load', async () => {
		await page.reload();
		await editor.waitUntilReady();
		await editor.openDetails();
		await expect( editor.price ).toHaveValue( `${ newPrice }` );
	} );
} );
