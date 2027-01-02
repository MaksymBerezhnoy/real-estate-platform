import { CatalogPage } from './catalog-page.js';
import { expect, test } from './fixtures.js';
import { readAnimation, watchForFlash } from './waiting.js';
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

// A transparent pixel instead of every tile of the map.
const TILE = Buffer.from(
	'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
	'base64'
);

for ( const [ path, map, title ] of [
	[ '/properties/', '/map/', 'Пошук на карті' ],
	[ '/en/properties/', '/en/map-search/', 'Map search' ],
] ) {
	test( `the filters of ${ path } keep one link to the map, which the keyboard opens`, async ( {
		page,
		browserName,
	} ) => {
		// The map asks a third-party server for its tiles.
		await page.route( /tile\.openstreetmap\.org/, ( route ) =>
			route.fulfill( { contentType: 'image/png', body: TILE } )
		);
		const catalog = await CatalogPage.open( page, '', path );
		const total = await catalog.readTotal();
		await page.evaluate( () => ( window.isMarked = true ) );

		const expectLink = async () => {
			await expect( catalog.map ).toHaveCount( 1 );
			// The filters of the catalog are not carried over to the map.
			expect(
				new URL( await catalog.map.getAttribute( 'href' ), page.url() )
			).toMatchObject( { pathname: map, search: '' } );
		};
		await expectLink();

		await test.step( 'the link stays after the router has replaced the panel', async () => {
			await catalog.waitForScript();
			await catalog.twoRooms.check();
			await catalog.expectTwoRooms( total );
			await expectLink();
			await catalog.openPage( 2 );
			await expectLink();
			expect( await page.evaluate( () => window.isMarked ) ).toBe( true );
		} );

		await test.step( 'the link stands before the sort order, in its row', async () => {
			const link = await catalog.map.boundingBox();
			const sort = await catalog.sort.boundingBox();

			expect( link.height ).toBeGreaterThanOrEqual( 44 );
			expect( link.x + link.width ).toBeLessThanOrEqual( sort.x );
			expect( link.y ).toBeLessThan( sort.y + sort.height );
			expect( link.y + link.height ).toBeGreaterThan( sort.y );
		} );

		await test.step( 'on a tablet the link has a row above the count and the order, which share one', async () => {
			await page.setViewportSize( { width: 768, height: 1024 } );
			const link = await catalog.map.boundingBox();
			const count = await catalog.total.boundingBox();
			const sort = await catalog.sort.boundingBox();

			expect( link.x ).toBeCloseTo( count.x, 0 );
			expect( link.y + link.height ).toBeLessThanOrEqual( count.y );
			expect( count.x + count.width ).toBeLessThanOrEqual( sort.x );
			expect( count.y ).toBeLessThan( sort.y + sort.height );
			expect( count.y + count.height ).toBeGreaterThan( sort.y );
			expect( sort.x + sort.width ).toBeGreaterThan( 768 - 100 );
		} );

		await test.step( 'the keyboard reaches the link, shows where it is and opens the map', async () => {
			await catalog.sort.focus();
			// Safari stops at a link only with the Option key.
			await page.keyboard.press(
				browserName === 'webkit' ? 'Alt+Shift+Tab' : 'Shift+Tab'
			);
			await expect( catalog.map ).toBeFocused();
			await expect( catalog.map ).toHaveCSS( 'outline-style', 'solid' );
			await expect( catalog.map ).toHaveCSS( 'outline-width', '2px' );

			await page.keyboard.press( 'Enter' );
			await expect( page ).toHaveURL(
				( url ) => url.pathname === map && url.search === ''
			);
			await expect(
				page.getByRole( 'heading', { level: 1, name: title } )
			).toBeVisible();
		} );
	} );
}

for ( const [ path, all, apartments, houses, type, page2 ] of [
	[
		'/properties/',
		'Нерухомість на продаж у Києві',
		'Квартири на продаж у Києві',
		'Будинки на продаж у Києві',
		'Будинок',
		/ – сторінка 2 – /,
	],
	[
		'/en/properties/',
		'Real estate for sale in Kyiv',
		'Apartments for sale in Kyiv',
		'Houses for sale in Kyiv',
		'House',
		/ – Page 2 – /,
	],
] ) {
	test( `the heading and the title of ${ path } name the chosen type`, async ( {
		page,
	} ) => {
		const catalog = await CatalogPage.open( page, '', path );
		const expectTitle = async ( text ) => {
			await expect( catalog.heading ).toHaveText( text );
			await expect( page ).toHaveTitle(
				`${ text } – Real Estate Platform`
			);
		};
		await expectTitle( all );

		await test.step( 'they follow the filters without a page load', async () => {
			await catalog.waitForScript();
			await page.evaluate( () => ( window.isMarked = true ) );
			await catalog.type.selectOption( type );
			await expectTitle( houses );
			await page.goBack();
			await expectTitle( all );
			await catalog.openPage( 2 );
			await expect( catalog.heading ).toHaveText( all );
			await expect( page ).toHaveTitle( page2 );
			expect( await page.evaluate( () => window.isMarked ) ).toBe( true );
		} );

		await test.step( 'the links of the footer lead to the types', async () => {
			for ( const text of [ apartments, houses ] ) {
				await page
					.getByRole( 'contentinfo' )
					.getByRole( 'link', { name: text.split( ' ' )[ 0 ] } )
					.click();
				await expectTitle( text );
			}
		} );
	} );
}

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

test( 'a wrong floor is explained and stops every filter until it is corrected', async ( {
	page,
} ) => {
	const catalog = await CatalogPage.open( page );
	const total = await catalog.readTotal();
	await catalog.waitForScript();
	const searches = catalog.recordSearches();
	const bubbles = await catalog.recordBrowserMessages();
	const announcements = await catalog.recordWrongFloorAnnouncements();

	await test.step( 'the message comes when the visitor leaves the field', async () => {
		await catalog.floorFrom.fill( '500' );
		await page.keyboard.press( 'Tab' );
		// Sooner than the pause in typing, which would bring the message too.
		await expect( catalog.wrongFloor ).toBeVisible( { timeout: 200 } );
		await catalog.expectWrongFloor();
		await expect( catalog.floorTo ).toBeFocused();
		await expect.poll( announcements ).toBe( 1 );
	} );

	await test.step( 'the message comes after a pause in typing too', async () => {
		await catalog.floorFrom.fill( '' );
		await catalog.expectNoWrongFloor();
		await catalog.floorFrom.fill( '501' );
		await catalog.expectWrongFloor();
		await expect( catalog.floorFrom ).toBeFocused();
		await expect( catalog.floorFrom ).toHaveValue( '501' );
	} );

	await test.step( 'an unfinished number stays as typed', async () => {
		await catalog.floorFrom.fill( '' );
		await catalog.expectNoWrongFloor();
		await catalog.floorFrom.pressSequentially( '0e' );
		await catalog.expectWrongFloor();
		// The browser gives no value for "0e". "0" would mean that the page has rewritten the field.
		await expect( catalog.floorFrom ).toHaveValue( '' );
	} );

	await test.step( 'Enter leads to the wrong floor', async () => {
		await catalog.floorFrom.fill( '500' );
		await catalog.expectWrongFloor();
		await catalog.text.press( 'Enter' );
		await expect( catalog.floorFrom ).toBeFocused();
	} );

	await test.step( 'another filter leads to the wrong floor, also to one that the browser accepts', async () => {
		await catalog.floorFrom.fill( '1e2' );
		await catalog.twoRooms.check();
		await expect( catalog.floorFrom ).toBeFocused();
		await catalog.expectWrongFloor();
	} );

	await test.step( 'a right floor removes the message and applies every filter', async () => {
		await catalog.floorFrom.fill( '3' );
		await catalog.expectNoWrongFloor();
		await catalog.expectTwoRooms( total );
	} );

	// Not one search before the correction, and no message of the browser next to the one of the page.
	expect( searches ).toEqual( [ { mbre_rooms: '2', mbre_floor_min: '3' } ] );
	expect( await bubbles() ).toBe( 0 );
	// Once for each of the three times that the floor became wrong, not for every key or pause.
	expect( await announcements() ).toBe( 3 );
} );

test( 'the error of a floor does not move the rooms away from a click', async ( {
	page,
} ) => {
	const catalog = await CatalogPage.open( page );
	await catalog.waitForScript();
	const announcements = await catalog.recordWrongFloorAnnouncements();

	await catalog.floorFrom.fill( '500' );
	const moved = await catalog.clickSlowly( catalog.twoRooms );

	expect.soft( moved ).toEqual( { x: 0, y: 0 } );
	await expect( catalog.twoRooms ).toBeChecked();
	await catalog.expectWrongFloor();
	await expect( catalog.floorFrom ).toBeFocused();
	await expect.poll( announcements ).toBe( 1 );
} );

test( 'the error of a floor does not move the reset link away from a click', async ( {
	page,
} ) => {
	const catalog = await CatalogPage.open( page, '?mbre_rooms=2' );
	await catalog.waitForScript();
	const announcements = await catalog.recordWrongFloorAnnouncements();

	await catalog.floorFrom.fill( '500' );
	const moved = await catalog.clickSlowly( catalog.reset );

	expect.soft( moved ).toEqual( { x: 0, y: 0 } );
	await expect( page ).toHaveURL( ( { search } ) => search === '' );
	await catalog.waitForAnswer();
	await catalog.expectNoWrongFloor();
	await expect( catalog.floorFrom ).toHaveValue( '' );
	// The visitor has given the floor up: there is nothing to say about it.
	expect( await announcements() ).toBe( 0 );
} );

test( 'the error of a floor comes when the visitor clicks beside the filters', async ( {
	page,
} ) => {
	const catalog = await CatalogPage.open( page );
	await catalog.waitForScript();

	await catalog.floorFrom.fill( '500' );
	await catalog.clickSlowly( catalog.heading );

	await catalog.expectWrongFloor();
	await expect( catalog.floorFrom ).not.toBeFocused();

	// A button that is held, as on the scroll bar, does not keep the error back for good.
	await catalog.floorFrom.fill( '' );
	await catalog.expectNoWrongFloor();
	await catalog.floorFrom.fill( '501' );
	await catalog.heading.hover();
	await page.mouse.down();
	await catalog.expectWrongFloor();
	await page.mouse.up();
} );

test( 'the panel shows the filters of the results after a wrong floor has stopped a change', async ( {
	page,
} ) => {
	const catalog = await CatalogPage.open( page );
	const total = await catalog.readTotal();
	await catalog.waitForScript();

	await catalog.twoRooms.check();
	await catalog.expectTwoRooms( total );
	const found = await catalog.readTotal();
	const lists = await catalog.readLists();

	const changeEveryFilter = async () => {
		await catalog.floorFrom.fill( '500' );

		for ( const list of [
			catalog.type,
			catalog.district,
			catalog.price,
			catalog.sort,
		] ) {
			await list.selectOption( { index: 1 } );
		}

		await catalog.rooms( '3' ).check();
		await catalog.expectWrongFloor();
	};
	const expectAppliedFilters = async () => {
		await expect.poll( () => catalog.readLists() ).toEqual( lists );
		await expect( catalog.twoRooms ).toBeChecked();
		await catalog.expectNoWrongFloor();
		await expect( catalog.floorFrom ).toHaveValue( '' );
		expect( await catalog.readTotal() ).toBe( found );
	};

	await test.step( 'the second page takes back what was not applied', async () => {
		await changeEveryFilter();
		await catalog.openPage( 2 );
		await expectAppliedFilters();
	} );

	await test.step( 'so does Back', async () => {
		await changeEveryFilter();
		await page.goBack();
		await catalog.expectPage( 1 );
		await expectAppliedFilters();
	} );

	await test.step( 'the next filter brings nothing else with it', async () => {
		await catalog.type.selectOption( { index: 1 } );
		const type = await catalog.type.inputValue();
		await expect( page ).toHaveURL(
			( url ) => url.search === `?mbre_type=${ type }&mbre_rooms=2`
		);
	} );
} );

test( 'a late answer does not take back what the visitor has chosen since', async ( {
	page,
} ) => {
	const catalog = await CatalogPage.open( page );
	const total = await catalog.readTotal();
	await catalog.waitForScript();
	const sendAnswer = await catalog.holdAnswers();

	await catalog.district.selectOption( { index: 1 } );
	await catalog.floorFrom.fill( '500' );
	await catalog.price.selectOption( { index: 1 } );
	await catalog.twoRooms.check();
	await catalog.expectWrongFloor();
	const lists = await catalog.readLists();

	sendAnswer();
	await expect.poll( () => catalog.readTotal() ).toBeLessThan( total );
	await catalog.waitForAnswer();
	await catalog.expectWrongFloor();
	await expect( catalog.floorFrom ).toHaveValue( '500' );
	expect( await catalog.readLists() ).toEqual( lists );
	await expect( catalog.twoRooms ).toBeChecked();

	await catalog.floorFrom.fill( '3' );
	await expect( page ).toHaveURL(
		( { search } ) =>
			search ===
			`?mbre_district=${ lists.district }&mbre_price_max=${ lists.price }&mbre_floor_min=3&mbre_rooms=2`
	);
} );

test( 'a late page does not take back a choice that a wrong floor has stopped', async ( {
	page,
} ) => {
	const catalog = await CatalogPage.open( page );
	await catalog.waitForScript();
	const sendAnswer = await catalog.holdAnswers();

	// The link gives up the wrong floor, but the visitor goes on with the form before the page is there.
	await catalog.floorFrom.fill( '500' );
	await catalog.expectWrongFloor();
	await catalog.pageLink( 2 ).click();
	await catalog.district.selectOption( { index: 1 } );
	const lists = await catalog.readLists();
	await expect( catalog.floorFrom ).toBeFocused();

	sendAnswer();
	await catalog.expectPage( 2 );
	await catalog.waitForAnswer();
	await catalog.expectWrongFloor();
	await expect( catalog.floorFrom ).toHaveValue( '500' );
	expect( await catalog.readLists() ).toEqual( lists );
	await expect( catalog.floorFrom ).toBeFocused();
} );

test( 'a late page does not take back the rooms when only the wrong floor is typed again', async ( {
	page,
} ) => {
	const catalog = await CatalogPage.open( page );
	await catalog.waitForScript();
	const sendAnswer = await catalog.holdAnswers();

	await catalog.floorFrom.fill( '500' );
	await catalog.twoRooms.check();
	await catalog.expectWrongFloor();
	await catalog.pageLink( 2 ).click();
	await catalog.floorFrom.fill( '501' );

	sendAnswer();
	await catalog.expectPage( 2 );
	await catalog.waitForAnswer();
	await expect( catalog.floorFrom ).toHaveValue( '501' );
	await expect( catalog.twoRooms ).toBeChecked();

	await catalog.floorFrom.fill( '3' );
	await expect( page ).toHaveURL(
		( { search } ) => search === '?mbre_floor_min=3&mbre_rooms=2'
	);
} );

test( 'a wrong floor in the address is explained once and can be corrected', async ( {
	page,
} ) => {
	const catalog = await CatalogPage.open( page, '?mbre_floor_min=500' );
	await catalog.waitForScript();

	await catalog.expectWrongFloor();
	await expect( catalog.wrongFloor ).toHaveCount( 1 );
	await expect( catalog.floorFrom ).toHaveValue( '500' );

	await catalog.floorFrom.fill( '3' );
	await catalog.expectNoWrongFloor();
	await expect( page ).toHaveURL(
		( url ) => url.search === '?mbre_floor_min=3'
	);
} );

test.describe( 'without JavaScript', () => {
	test.use( { javaScriptEnabled: false } );

	test( 'a wrong floor in the address is explained and does not filter', async ( {
		page,
	} ) => {
		const total = await ( await CatalogPage.open( page ) ).readTotal();
		const catalog = await CatalogPage.open( page, '?mbre_floor_min=500' );

		await catalog.expectWrongFloor();
		await expect( catalog.floorFrom ).toHaveValue( '500' );
		expect( await catalog.readTotal() ).toBe( total );
	} );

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

test( 'a reversed range of floors is put in order when the visitor leaves its fields', async ( {
	page,
} ) => {
	const catalog = await CatalogPage.open( page );
	await catalog.waitForScript();
	const { floorFrom, floorTo } = catalog;

	// The search has got these floors, and the panel has been compared with the answer.
	const expectSearch = async ( from, to ) => {
		await expect( page ).toHaveURL(
			( { searchParams } ) =>
				searchParams.get( 'mbre_floor_min' ) === from &&
				searchParams.get( 'mbre_floor_max' ) === to
		);
		await catalog.waitForAnswer();
	};

	await test.step( 'the fields do not change under the cursor', async () => {
		await floorFrom.fill( '5' );
		await expectSearch( '5', null );
		// A pause after the first digit of "12" is a search for the floors from 5 to 1.
		await floorTo.pressSequentially( '1' );
		await expectSearch( '5', '1' );
		await expect( floorFrom ).toHaveValue( '5' );
		await expect( floorTo ).toHaveValue( '1' );
		// The visitor looks into another window and comes back: the browser sends this, but the field stays active.
		await floorTo.dispatchEvent( 'focusout' );
		await expect( floorTo ).toBeFocused();
		await floorTo.pressSequentially( '2' );
		await expectSearch( '5', '12' );
		await expect( floorTo ).toHaveValue( '12' );
	} );

	await test.step( 'nor when the visitor goes from one field to the other', async () => {
		await floorFrom.fill( '20' );
		await expectSearch( '20', '12' );
		await floorFrom.press( 'Tab' );
		await expect( floorTo ).toBeFocused();
		await expect( floorFrom ).toHaveValue( '20' );
		await expect( floorTo ).toHaveValue( '12' );
	} );

	await test.step( 'they change places after both, and the results stay', async () => {
		const total = await catalog.readTotal();
		await catalog.text.focus();
		await expect( floorFrom ).toHaveValue( '12' );
		await expect( floorTo ).toHaveValue( '20' );
		expect( await catalog.readTotal() ).toBe( total );
	} );

	await test.step( 'a link with a reversed range opens in order', async () => {
		await page.reload();
		await expect( floorFrom ).toHaveValue( '12' );
		await expect( floorTo ).toHaveValue( '20' );
		await catalog.waitForScript();
		await expect( floorFrom ).toHaveValue( '12' );
	} );
} );

test( 'a line over the results shows a slow answer, and not a fast one or a restored page', async ( {
	page,
} ) => {
	const catalog = await CatalogPage.open( page );
	await catalog.waitForScript();
	const sendAnswer = await catalog.holdAnswers();
	const readBoxes = () =>
		Promise.all(
			[ catalog.results, catalog.cards.first() ].map( ( element ) =>
				element.boundingBox()
			)
		);
	const show = () =>
		page.evaluate( () =>
			window.dispatchEvent(
				new window.PageTransitionEvent( 'pageshow', {
					persisted: true,
				} )
			)
		);
	const boxes = await readBoxes();
	await expect( catalog.waitingBar ).toBeHidden();

	await catalog.twoRooms.check();
	await expect( catalog.results ).toHaveAttribute( 'aria-busy', 'true' );
	await expect( catalog.waitingBar ).toBeVisible();
	// The old results stay where they were.
	expect( await readBoxes() ).toEqual( boxes );

	await test.step( 'nothing slides for a visitor who has asked for less motion', async () => {
		const read = () => readAnimation( catalog.waitingBar, '::before' );
		expect( await read() ).toBe( 'mbre-waiting-slide' );
		await page.emulateMedia( { reducedMotion: 'reduce' } );
		expect( await read() ).toBe( 'mbre-waiting-pulse' );
		await page.emulateMedia( { reducedMotion: null } );
	} );

	await test.step( 'a page restored from the cache is not busy', async () => {
		await show();
		await catalog.waitForAnswer();
		await expect( catalog.waitingBar ).toBeHidden();
	} );

	sendAnswer();
	await expect( catalog.twoRooms ).toBeChecked();
	await catalog.waitForAnswer();
	await expect( catalog.waitingBar ).toBeHidden();

	await test.step( 'results that are kept in memory come without the line', async () => {
		await catalog.rooms( '1' ).check();
		await expect( page ).toHaveURL( /mbre_rooms=1/ );
		await catalog.waitForAnswer();
		const searches = catalog.recordSearches();
		const stopWatching = await watchForFlash( catalog.waitingBar );

		await catalog.twoRooms.check();
		await expect( page ).toHaveURL( /mbre_rooms=2/ );
		await catalog.waitForAnswer();
		expect( searches ).toHaveLength( 0 );
		expect( await stopWatching() ).toBe( false );
	} );
} );
