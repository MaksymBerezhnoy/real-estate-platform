import { CatalogPage } from './catalog-page.js';
import { expect, test } from './fixtures.js';
import { HomePage } from './home-page.js';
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

test( 'the catalog follows the typed text, and Back does not go through its letters', async ( {
	page,
} ) => {
	await HomePage.open( page );
	const homeAddress = page.url();
	const catalog = await CatalogPage.open( page );
	const total = await catalog.readTotal();
	const { title, address } = await catalog.read( catalog.cards.first() );
	const found = catalog.cards.filter( {
		has: page.locator( `a[href="${ address }"]` ),
	} );

	const searches = [];
	page.on( 'request', ( request ) => {
		if ( new URL( request.url() ).searchParams.has( 'mbre_text' ) ) {
			searches.push( request.url() );
		}
	} );

	await test.step( 'the search waits for a pause in typing', async () => {
		await catalog.waitForScript();
		await catalog.text.pressSequentially( title, { delay: 30 } );
		await expect( page ).toHaveURL(
			( url ) => url.searchParams.get( 'mbre_text' ) === title
		);
		await expect.poll( () => catalog.readTotal() ).toBeLessThan( total );

		await expect( found ).toBeVisible();
		await expect( catalog.text ).toBeFocused();
		await expect( catalog.text ).toHaveValue( title );
		// Usually one. A slow machine may take a delay between two keys for a pause.
		expect( searches.length ).toBeLessThan( title.length / 2 );
	} );

	await test.step( 'an empty field shows the whole catalog again', async () => {
		await catalog.text.clear();
		await expect.poll( () => catalog.readTotal() ).toBe( total );
		await expect( page ).toHaveURL( ( url ) => url.search === '' );
	} );

	await test.step( 'Back leaves the catalog', async () => {
		await page.goBack();
		await expect( page ).toHaveURL( homeAddress );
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
