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

				// The link to the map has a row of its own above them, wide enough for a finger.
				const map = await catalog.map.boundingBox();
				expect( map.height ).toBeGreaterThanOrEqual( 44 );
				expect( map.x ).toBeGreaterThanOrEqual( 24 );
				expect( map.x + map.width ).toBeLessThanOrEqual( width - 24 );
				expect( map.width ).toBeGreaterThanOrEqual( width - 48 - 1 );
				expect( map.y + map.height ).toBeLessThanOrEqual( total.y );
				await expect( catalog.map ).toBeInViewport( { ratio: 1 } );
				expect(
					await page.evaluate(
						() =>
							document.documentElement.scrollWidth -
							document.documentElement.clientWidth
					)
				).toBeLessThanOrEqual( 0 );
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

test( 'the button of the filters does not take back what the visitor has typed or chosen', async ( {
	page,
} ) => {
	await page.setViewportSize( PHONE );
	const catalog = await CatalogPage.open( page );
	await catalog.waitForScript();
	const searches = catalog.recordSearches();
	const sendAnswer = await catalog.holdAnswers();

	await test.step( 'a text that is being searched for stays', async () => {
		await catalog.text.fill( 'вулиця' );
		await expect.poll( () => searches.length ).toBe( 1 );
		await catalog.moreFilters().click();
		await expectVisible( catalog );
		await expect( catalog.text ).toHaveValue( 'вулиця' );
		await expect( catalog.results ).toHaveAttribute( 'aria-busy', 'true' );
	} );

	await test.step( 'so does a price, and the search has both', async () => {
		await catalog.price.selectOption( '100000' );
		await expect.poll( () => searches.length ).toBe( 2 );
		await catalog.moreFilters().click();
		await expectHidden( catalog );
		await catalog.moreFilters().click();
		await expect( catalog.price ).toHaveValue( '100000' );
		await expect( catalog.results ).toHaveAttribute( 'aria-busy', 'true' );
	} );

	sendAnswer();
	await expect( catalog.moreFilters( 1 ) ).toBeVisible();
	await expect( catalog.text ).toHaveValue( 'вулиця' );
	await expect( catalog.price ).toHaveValue( '100000' );
	expect( searches[ 1 ] ).toEqual( {
		mbre_text: 'вулиця',
		mbre_price_max: '100000',
	} );
} );

test( 'the button of the filters does not bring a corrected floor back', async ( {
	page,
} ) => {
	await page.setViewportSize( PHONE );
	const catalog = await CatalogPage.open( page, '?mbre_floor_min=500' );
	await catalog.waitForScript();
	const searches = catalog.recordSearches();
	const sendAnswer = await catalog.holdAnswers();

	await catalog.floorFrom.fill( '3' );
	await expect.poll( () => searches.length ).toBe( 1 );
	await catalog.moreFilters().click();
	await expectHidden( catalog );
	await catalog.moreFilters().click();
	await expect( catalog.floorFrom ).toHaveValue( '3' );
	await catalog.expectNoWrongFloor();

	sendAnswer();
	await expect( catalog.moreFilters( 1 ) ).toBeVisible();
	await expect( catalog.floorFrom ).toHaveValue( '3' );
} );

test( 'a screen reader hears about the properties after a search, not after the button of the filters', async ( {
	page,
} ) => {
	await page.setViewportSize( PHONE );
	const catalog = await CatalogPage.open( page );
	await catalog.waitForScript();
	const announcements = await catalog.recordAnnouncements();

	await catalog.moreFilters().click();
	await expectVisible( catalog );
	await catalog.moreFilters().click();
	await expectHidden( catalog );
	await catalog.moreFilters().click();
	await catalog.price.selectOption( '100000' );
	await expect( catalog.moreFilters( 1 ) ).toBeVisible();

	// The only one, and it comes last: an earlier one would be in the list by now.
	await expect.poll( announcements ).toHaveLength( 1 );
	expect( ( await announcements() )[ 0 ] ).toMatch( catalog.strings.total );
} );

test( 'the filters of a phone work through the "Show" button when the router is missing', async ( {
	page,
} ) => {
	await page.route( /interactivity-router/, ( route ) => route.abort() );
	await page.setViewportSize( PHONE );
	const catalog = await CatalogPage.open( page );
	await catalog.waitForScript();
	await catalog.moreFilters().click();
	await catalog.text.fill( 'вулиця' );
	await expect( catalog.showButton ).toBeVisible();

	await catalog.moreFilters().click();
	await catalog.moreFilters().click();
	await catalog.twoRooms.check();
	await catalog.showButton.click();
	await expect( page ).toHaveURL(
		( { searchParams } ) =>
			searchParams.get( 'mbre_text' ) === 'вулиця' &&
			searchParams.get( 'mbre_rooms' ) === '2'
	);
} );

test( 'Back to a wrong floor opens the filters of a phone again', async ( {
	page,
} ) => {
	await page.setViewportSize( PHONE );
	const catalog = await CatalogPage.open(
		page,
		'?mbre_floor_min=500&mbre_rooms=2'
	);
	await catalog.waitForScript();
	await catalog.expectWrongFloor();

	await catalog.reset.click();
	await expect( catalog.moreFilters() ).toBeVisible();
	await catalog.expectNoWrongFloor();
	await catalog.moreFilters().click();
	await expectHidden( catalog );

	await page.goBack();
	await catalog.expectWrongFloor();
	await expectVisible( catalog );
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

test( 'every limit of the price and the area fits its list', async ( {
	page,
} ) => {
	await page.setViewportSize( PHONE );
	const catalog = await CatalogPage.open( page );
	await catalog.waitForScript();
	await catalog.moreFilters().click();

	for ( const width of [ 375, 768, 1024, 1280, 1440 ] ) {
		await page.setViewportSize( { width, height: 900 } );

		for ( const list of [
			catalog.priceFrom,
			catalog.price,
			catalog.areaFrom,
			catalog.areaTo,
		] ) {
			const room = await list.evaluate( ( select ) => {
				const style = window.getComputedStyle( select );
				const context = document
					.createElement( 'canvas' )
					.getContext( '2d' );
				context.font = `${ style.fontWeight } ${ style.fontSize } ${ style.fontFamily }`;
				const longest = Math.max(
					...[ ...select.options ].map(
						( { text } ) => context.measureText( text ).width
					)
				);
				// The arrow of the list takes about 20 pixels.
				return (
					select.clientWidth -
					parseFloat( style.paddingLeft ) -
					parseFloat( style.paddingRight ) -
					20 -
					longest
				);
			} );
			expect( room, `${ width } px` ).toBeGreaterThanOrEqual( 0 );
		}

		// A floor has two digits: a field across half of the screen looks like a search.
		const floor = await catalog.floorFrom.boundingBox();
		expect( floor.width, `${ width } px` ).toBeLessThan( 200 );
	}
} );
