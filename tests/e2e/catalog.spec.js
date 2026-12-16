import { expect, test } from '@playwright/test';

import { CatalogPage } from './catalog-page.js';

test( 'a visitor filters the catalog, turns a page and opens a property', async ( {
	page,
} ) => {
	const pageErrors = [];
	page.on( 'pageerror', ( error ) => pageErrors.push( error.stack ) );

	const catalog = await CatalogPage.open( page );
	const firstLink = catalog.link( catalog.cards.first() );

	await test.step( 'the catalog has one heading and cards', async () => {
		await expect( catalog.heading ).toHaveCount( 1 );
		await expect( catalog.cards.first() ).toBeVisible();
	} );

	const total = await catalog.readTotal();
	// A page load would remove the mark.
	await page.evaluate( () => ( window.isMarked = true ) );
	const expectNoPageLoad = async () =>
		expect( await page.evaluate( () => window.isMarked ) ).toBe( true );

	await test.step( 'the filter works without a page load', async () => {
		// The button goes away when the script has taken over the form.
		await expect( catalog.showButton ).toBeHidden();
		await catalog.twoRooms.check();
		await catalog.expectTwoRooms( total );
		await expectNoPageLoad();
	} );

	const firstAddress = await firstLink.getAttribute( 'href' );

	await test.step( 'the second page keeps the filter', async () => {
		await catalog.pages
			.getByRole( 'link', { name: '2', exact: true } )
			.click();
		await catalog.expectPage( 2 );
		await expect( firstLink ).not.toHaveAttribute( 'href', firstAddress );
		await catalog.expectTwoRooms( total );
		await expectNoPageLoad();
	} );

	await test.step( 'Back shows the first page with the filter', async () => {
		await page.goBack();
		await catalog.expectPage( 1 );
		await expect( firstLink ).toHaveAttribute( 'href', firstAddress );
		await catalog.expectTwoRooms( total );
		await expectNoPageLoad();
	} );

	await test.step( 'a card opens the page of its property', async () => {
		const title = ( await firstLink.innerText() ).trim();
		const response = page.waitForResponse( firstAddress );
		// The link covers the card, so a click anywhere on the card follows it.
		await catalog.cards.first().click();

		expect( ( await response ).status() ).toBe( 200 );
		await expect( page ).toHaveURL( firstAddress );
		await expect( catalog.heading ).toHaveText( title );
	} );

	expect( pageErrors ).toEqual( [] );
} );

test.describe( 'without JavaScript', () => {
	test.use( { javaScriptEnabled: false } );

	test( 'the filter works through the button', async ( { page } ) => {
		const catalog = await CatalogPage.open( page );
		const total = await catalog.readTotal();

		await catalog.twoRooms.check();
		await catalog.showButton.click();
		await catalog.expectTwoRooms( total );
	} );
} );
