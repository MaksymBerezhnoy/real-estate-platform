import { CatalogPage } from './catalog-page.js';
import { expect, test } from './fixtures.js';

const PHONE = { width: 375, height: 812 };

// In px. With all the filters above it the first card began at 671, and with a filter chosen at 731.
const FIRST_CARD_TOP = 420;

const hiddenFilters = ( catalog ) => [
	catalog.type,
	catalog.district,
	catalog.price,
	catalog.floorFrom,
	catalog.floorTo,
	catalog.twoRooms,
];

const expectHidden = async ( catalog ) => {
	for ( const control of hiddenFilters( catalog ) ) {
		await expect( control ).toBeHidden();
	}
};

const expectVisible = async ( catalog ) => {
	for ( const control of hiddenFilters( catalog ) ) {
		await expect( control ).toBeVisible();
	}
};

const readTop = async ( locator ) => ( await locator.boundingBox() ).y;

for ( const path of [ '/properties/', '/en/properties/' ] ) {
	test( `the first property of ${ path } is on the first screen of a phone`, async ( {
		page,
	} ) => {
		for ( const width of [ 320, 375 ] ) {
			await page.setViewportSize( { ...PHONE, width } );

			for ( const [ query, count ] of [
				[ '', 0 ],
				[ '?mbre_rooms=2&mbre_price_max=100000', 2 ],
			] ) {
				const catalog = await CatalogPage.open( page, query, path );
				await catalog.waitForScript();

				expect( await readTop( catalog.cards.first() ) ).toBeLessThan(
					FIRST_CARD_TOP
				);
				await expect( catalog.text ).toBeVisible();
				await expect( catalog.moreFilters( count ) ).toBeVisible();
				await expectHidden( catalog );

				// The number of properties and the sort order share a row.
				const total = await catalog.total.boundingBox();
				const sort = await catalog.sort.boundingBox();
				expect( total.x + total.width ).toBeLessThanOrEqual( sort.x );
				expect( total.y ).toBeLessThan( sort.y + sort.height );
				expect( sort.x + sort.width ).toBeLessThanOrEqual( width - 24 );
			}
		}
	} );
}

test( 'the filters of a phone stay open while they change the results', async ( {
	page,
} ) => {
	await page.setViewportSize( PHONE );
	const catalog = await CatalogPage.open( page );
	await catalog.waitForScript();

	await catalog.moreFilters().focus();
	await page.keyboard.press( 'Enter' );
	await expectVisible( catalog );
	await expect( catalog.moreFilters() ).toHaveAttribute(
		'aria-expanded',
		'true'
	);

	await test.step( 'the button counts them, and the focus stays', async () => {
		await catalog.price.selectOption( '100000' );
		await expect( catalog.moreFilters( 1 ) ).toBeVisible();
		await catalog.twoRooms.focus();
		await page.keyboard.press( 'Space' );
		await expect( catalog.moreFilters( 2 ) ).toBeVisible();
		await catalog.waitForAnswer();

		await expectVisible( catalog );
		await expect( catalog.twoRooms ).toBeFocused();
	} );

	await test.step( 'Back takes a filter out of the number', async () => {
		await page.goBack();
		await expect( catalog.moreFilters( 1 ) ).toBeVisible();
		await expectVisible( catalog );
	} );

	await test.step( 'the button closes them and keeps the results', async () => {
		// By keyboard: Safari does not focus a button on a click.
		await catalog.moreFilters( 1 ).focus();
		await page.keyboard.press( 'Enter' );
		await expectHidden( catalog );
		await expect( catalog.moreFilters( 1 ) ).toBeFocused();
		await expect( page ).toHaveURL(
			( url ) => url.search === '?mbre_price_max=100000'
		);
	} );
} );

test( 'the filters of a phone do not close over a wrong floor', async ( {
	page,
} ) => {
	await page.setViewportSize( PHONE );
	const catalog = await CatalogPage.open( page );
	await catalog.waitForScript();
	await catalog.moreFilters().click();

	await catalog.floorFrom.fill( '500' );
	await catalog.expectWrongFloor();
	await catalog.moreFilters().click();
	await catalog.expectWrongFloor();
	await expect( catalog.floorFrom ).toBeFocused();

	await catalog.floorFrom.fill( '3' );
	await expect( catalog.moreFilters( 1 ) ).toBeVisible();
	await catalog.moreFilters( 1 ).click();
	await expectHidden( catalog );
} );

test( 'a wrong floor in the address opens the filters of a phone', async ( {
	page,
} ) => {
	await page.setViewportSize( PHONE );
	const catalog = await CatalogPage.open( page, '?mbre_floor_min=500' );
	await catalog.waitForScript();
	await catalog.expectWrongFloor();

	// The answer has no wrong floor any more, and the panel must not close under the hands of the visitor.
	await catalog.floorFrom.fill( '3' );
	await expect( catalog.moreFilters( 1 ) ).toBeVisible();
	await catalog.waitForAnswer();
	await expectVisible( catalog );
	await expect( catalog.floorFrom ).toBeFocused();
} );

test( 'a wide screen shows every filter, the name of the rooms and a link that resets', async ( {
	page,
} ) => {
	for ( const width of [ 600, 1440 ] ) {
		await page.setViewportSize( { width, height: 812 } );
		const catalog = await CatalogPage.open( page, '?mbre_rooms=2' );
		await catalog.waitForScript();

		await expectVisible( catalog );
		await expect( catalog.moreFilters( 1 ) ).toBeHidden();

		const rooms = await catalog.form
			.getByText( catalog.strings.rooms, { exact: true } )
			.boundingBox();
		expect( rooms.width ).toBeGreaterThan( 40 );
		await expect( catalog.reset ).toHaveCSS( 'border-top-width', '0px' );
	}
} );

test.describe( 'without JavaScript', () => {
	test.use( { javaScriptEnabled: false } );

	test( 'a phone shows every filter without the button', async ( {
		page,
	} ) => {
		await page.setViewportSize( PHONE );
		const catalog = await CatalogPage.open( page );
		const total = await catalog.readTotal();

		await expectVisible( catalog );
		await expect( catalog.moreFilters() ).toBeHidden();

		await catalog.twoRooms.check();
		await catalog.showButton.click();
		await catalog.expectTwoRooms( total );
	} );
} );
