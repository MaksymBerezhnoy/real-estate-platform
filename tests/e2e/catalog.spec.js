import { CatalogPage } from './catalog-page.js';
import { expect, test } from './fixtures.js';
import { PropertyPage } from './property-page.js';

test( 'a visitor filters the catalog, turns a page and opens a property', async ( {
	page,
} ) => {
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
		await catalog.waitForScript();
		await catalog.twoRooms.check();
		await catalog.expectTwoRooms( total );
		await expectNoPageLoad();
	} );

	const firstAddress = await firstLink.getAttribute( 'href' );

	await test.step( 'the second page keeps the filter', async () => {
		await catalog.openPage( 2 );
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

	await test.step( '"Previous" leads from the second page to the first', async () => {
		await expect( catalog.toFirstPage ).toHaveCount( 0 );
		await catalog.openPage( 2 );
		await catalog.toFirstPage.click();
		await catalog.expectPage( 1 );
		await expect( firstLink ).toHaveAttribute( 'href', firstAddress );
		await catalog.expectTwoRooms( total );
		await expectNoPageLoad();
	} );

	await test.step( 'a card opens the page of its property', async () => {
		await PropertyPage.open( catalog, catalog.cards.first() );
	} );
} );

test.describe( 'without JavaScript', () => {
	test.use( { javaScriptEnabled: false } );

	test( 'the filter works through the button and the pages through links', async ( {
		page,
	} ) => {
		const catalog = await CatalogPage.open( page );
		const total = await catalog.readTotal();

		await catalog.twoRooms.check();
		await catalog.showButton.click();
		await catalog.expectTwoRooms( total );

		await catalog.openPage( 2 );
		await catalog.toFirstPage.click();
		await catalog.expectPage( 1 );
		await catalog.expectTwoRooms( total );
	} );
} );
