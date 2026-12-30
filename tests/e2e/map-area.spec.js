import { expect, test } from './fixtures.js';

// A transparent pixel instead of every tile: the test does not depend on the tile server.
const TILE = Buffer.from(
	'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
	'base64'
);

const SITES = [
	{
		path: '/map/',
		map: 'Карта',
		draw: 'Намалювати область',
		done: 'Готово',
		clear: 'Очистити область',
		found: 'Об’єктів у цій області: 3.',
		foundInArea: 'Об’єктів у намальованій області: 2.',
		noneInArea:
			'У намальованій області немає об’єктів. Намалюйте більшу область або очистіть її.',
		cappedInArea:
			'Об’єктів у намальованій області: 8 343, на карті показано 2 найновіших. Намалюйте меншу область, щоб побачити інші.',
		// A count under the name of the other search.
		mixedUp: [
			'Об’єктів у намальованій області: 3.',
			'Об’єктів у цій області: 2.',
		],
		failedKept:
			'Не вдалося завантажити об’єкти цієї області. На карті залишилися попередні.',
		retry: 'Спробувати ще раз',
		touch: 'Торкайтеся карти, щоб позначити кути області, потім натисніть «Готово».',
		hint: 'Позначте кути області: клацайте по карті або пересувайте її стрілками й натискайте Enter, щоб позначити її центр. Потім натисніть «Готово». Escape скасовує.',
		points: ( count ) =>
			`Позначено кутів: ${ count }. Після останнього натисніть «Готово».`,
		tooFew: 'Область повинна мати щонайменше три кути, тому пошук не змінився.',
		crossing:
			'Контур перетинає сам себе, тому пошук не змінився. Намалюйте область ще раз.',
	},
	{
		path: '/en/map-search/',
		map: 'Map',
		draw: 'Draw area',
		done: 'Done',
		clear: 'Clear area',
		found: 'Properties in this area: 3.',
		foundInArea: 'Properties in the drawn area: 2.',
		noneInArea:
			'No properties in the drawn area. Draw a larger area or clear it.',
		cappedInArea:
			'Properties in the drawn area: 8,343, the 2 newest shown on the map. Draw a smaller area to see the others.',
		mixedUp: [
			'Properties in the drawn area: 3.',
			'Properties in this area: 2.',
		],
		failedKept:
			'The properties of this area could not be loaded. The map still shows the previous ones.',
		retry: 'Try again',
		touch: 'Tap the map to mark the corners of the area, then choose “Done”.',
		hint: 'Mark the corners of the area: click the map, or move it with the arrow keys and press Enter to mark its centre. Then choose “Done”. Escape cancels.',
		points: ( count ) =>
			`Corners marked: ${ count }. Choose “Done” after the last one.`,
		tooFew: 'An area needs at least three corners, so the search has not changed.',
		crossing:
			'The outline crosses itself, so the search has not changed. Draw the area again.',
	},
];

// The box of the search: no vertex may leave it.
const BOX = { south: 49.9, west: 29.8, north: 50.9, east: 31.3 };

// The least height of a marker that is a price label; a point is lower.
const LABEL_HEIGHT = 32;

const getItem = ( [ price, latitude, longitude ], index ) => ( {
	id: 9001 + index,
	link: `/property/stub-${ index + 1 }/`,
	title: `Stub ${ index + 1 }`,
	price,
	latitude,
	longitude,
} );

// Three properties near the centre of Kyiv, as the search answers for the fields of a marker.
const ITEMS = [
	[ 85400, 50.4501, 30.5234 ],
	[ 1240000, 50.47, 30.56 ],
	[ 120000, 50.43, 30.49 ],
].map( getItem );

/**
 * Makes properties for places of the screen.
 *
 * @param {string}     polygon The visible part of the map, as the page sent it.
 * @param {Object}     box     Where the map is on the screen: { width, height }.
 * @param {number[][]} places  Pixels from the left and from the top of the map.
 * @return {Object[]} The properties, as the search answers.
 */
const getItemsAt = ( polygon, box, places ) => {
	const numbers = polygon.split( ',' ).map( Number );
	const latitudes = numbers.filter( ( value, index ) => index % 2 === 0 );
	const longitudes = numbers.filter( ( value, index ) => index % 2 === 1 );
	const north = Math.max( ...latitudes );
	const west = Math.min( ...longitudes );
	const tall = north - Math.min( ...latitudes );
	const wide = Math.max( ...longitudes ) - west;

	return places.map( ( [ x, y ], index ) =>
		getItem(
			[
				90000 + index * 1000,
				north - ( tall * y ) / box.height,
				west + ( wide * x ) / box.width,
			],
			index
		)
	);
};

// A drawn area is a closed ring; the visible part of the map is four corners.
const isRing = ( polygon ) => {
	const numbers = polygon.split( ',' );

	return (
		numbers[ 0 ] === numbers.at( -2 ) && numbers[ 1 ] === numbers.at( -1 )
	);
};

/**
 * Answers the tiles and the search of the map instead of the servers: three properties
 * for the visible part of the map, two of them for a drawn area.
 *
 * @param {import('@playwright/test').Page} page   Page.
 * @param {(number: number) => Object}      answer Returns what differs for the number of a request, from 0: { status, delay, items, total }. May be asynchronous.
 * @return {Promise<string[]>} The "polygon" argument of each request of the search, filled as they come.
 */
const stubMap = async ( page, answer = () => ( {} ) ) => {
	const polygons = [];

	await page.route( /tile\.openstreetmap\.org/, ( route ) =>
		route.fulfill( { contentType: 'image/png', body: TILE } )
	);
	await page.route( /mbre\/v1\/properties/, async ( route ) => {
		const polygon = new URL( route.request().url() ).searchParams.get(
			'polygon'
		);
		const {
			status = 200,
			delay = 0,
			items = isRing( polygon ) ? ITEMS.slice( 0, 2 ) : ITEMS,
			total = items.length,
		} = await answer( polygons.push( polygon ) - 1 );

		if ( delay ) {
			await new Promise( ( resolve ) => setTimeout( resolve, delay ) );
		}

		// The page may have cancelled the request by now.
		await route
			.fulfill( {
				status,
				json: items,
				headers: { 'X-WP-Total': String( total ) },
			} )
			.catch( () => {} );
	} );

	return polygons;
};

/**
 * Checks what the search checks before it reads an area, and that the ring is closed.
 *
 * @param {string} polygon The argument as it was sent.
 * @return {number[][]} The vertices, the repeated first one included.
 */
const getRing = ( polygon ) => {
	const numbers = polygon.split( ',' );
	const ring = [];

	expect( Buffer.byteLength( polygon ) ).toBeLessThanOrEqual( 4000 );
	expect( numbers.length % 2 ).toBe( 0 );
	expect( numbers.length / 2 ).toBeLessThanOrEqual( 100 );

	for ( let index = 0; index < numbers.length; index += 2 ) {
		const [ latitude, longitude ] = numbers.slice( index, index + 2 );

		// Six decimal places, no exponent.
		expect( latitude ).toMatch( /^\d{2}\.\d{6}$/ );
		expect( longitude ).toMatch( /^\d{2}\.\d{6}$/ );
		expect( Number( latitude ) ).toBeGreaterThanOrEqual( BOX.south );
		expect( Number( latitude ) ).toBeLessThanOrEqual( BOX.north );
		expect( Number( longitude ) ).toBeGreaterThanOrEqual( BOX.west );
		expect( Number( longitude ) ).toBeLessThanOrEqual( BOX.east );
		ring.push( [ Number( latitude ), Number( longitude ) ] );
	}

	expect( ring.at( -1 ) ).toEqual( ring[ 0 ] );

	return ring;
};

for ( const site of SITES ) {
	const { path } = site;
	const getRegion = ( page ) =>
		page.getByRole( 'region', { name: site.map, exact: true } );
	const getButton = ( page, name ) =>
		page.getByRole( 'button', { name, exact: true } );
	// The shapes of the area and of the drawing: nothing else on the map is a path.
	const getShapes = ( page ) => getRegion( page ).locator( 'path' );
	const getNotice = ( page ) => page.getByRole( 'status' );
	// The copy of the text about a drawing that lies over the map.
	const getHint = ( page ) =>
		page.locator( 'p[aria-hidden="true"][data-wp-text]' );
	const getMarkers = ( page ) =>
		getRegion( page ).locator( 'a[href*="/property/"]' );

	/**
	 * Opens the page and waits for the answer about the visible area.
	 *
	 * @param {import('@playwright/test').Page} page   Page.
	 * @param {(number: number) => Object}      answer See stubMap().
	 * @return {Promise<string[]>} The areas of the requests.
	 */
	const open = async ( page, answer ) => {
		// The arrow keys move the map at once.
		await page.emulateMedia( { reducedMotion: 'reduce' } );
		const polygons = await stubMap( page, answer );
		await page.goto( path );
		await expect( getNotice( page ) ).toHaveText( site.found );
		expect( polygons ).toHaveLength( 1 );

		return polygons;
	};

	/**
	 * Clicks the map at each offset from its centre, in pixels.
	 *
	 * @param {import('@playwright/test').Page} page    Page.
	 * @param {number[][]}                      offsets Pairs of x and y.
	 */
	const mark = async ( page, offsets ) => {
		// The whole map is on the screen, clear of the header of the site.
		await getRegion( page ).evaluate( ( element ) =>
			element.scrollIntoView( { block: 'center' } )
		);
		const box = await getRegion( page ).boundingBox();

		for ( const [ x, y ] of offsets ) {
			await page.mouse.click(
				box.x + box.width / 2 + x,
				box.y + box.height / 2 + y
			);
		}
	};

	// No request is on its way: the map asks 300 ms after it has rested.
	const expectNoRequest = async ( page, polygons, count ) => {
		await page.waitForTimeout( 800 );
		expect( polygons ).toHaveLength( count );
	};

	test( `an area drawn on the map of ${ path } limits the search until it is cleared`, async ( {
		page,
	} ) => {
		const polygons = await open( page );
		const region = getRegion( page );
		const draw = getButton( page, site.draw );
		const done = getButton( page, site.done );
		const clear = getButton( page, site.clear );

		await test.step( 'the button starts the drawing and says so', async () => {
			await expect( draw ).toHaveAttribute( 'aria-pressed', 'false' );
			await expect( done ).toBeHidden();
			await expect( clear ).toBeHidden();

			await draw.click();
			await expect( draw ).toHaveAttribute( 'aria-pressed', 'true' );
			await expect( done ).toBeVisible();
			await expect( getNotice( page ) ).toHaveText( site.hint );
		} );

		await test.step( 'the pointer marks corners and does not move the map', async () => {
			const box = await region.boundingBox();
			const centre = [ box.x + box.width / 2, box.y + box.height / 2 ];

			await page.mouse.move( centre[ 0 ] - 120, centre[ 1 ] - 100 );
			await page.mouse.down();
			await page.mouse.move( centre[ 0 ], centre[ 1 ] - 100, {
				steps: 5,
			} );
			await page.mouse.up();
			// A drag neither moves the map nor marks a corner where it ends.
			await page.waitForTimeout( 300 );
			await expect( getNotice( page ) ).toHaveText( site.hint );
			await expect( getHint( page ) ).toHaveText( site.hint );

			// A press that slips a few pixels is still a click.
			await page.mouse.move( centre[ 0 ], centre[ 1 ] - 100 );
			await page.mouse.down();
			await page.mouse.move( centre[ 0 ] + 3, centre[ 1 ] - 98 );
			await page.mouse.up();
			await expect( getNotice( page ) ).toHaveText( site.points( 1 ) );
			await expect( getHint( page ) ).toHaveText( site.points( 1 ) );

			await mark( page, [
				[ 120, 80 ],
				[ -120, 80 ],
			] );
			await expect( getNotice( page ) ).toHaveText( site.points( 3 ) );
			// A click on a price marks a corner too, it does not open the property.
			await expect( page ).toHaveURL( path );
			await expectNoRequest( page, polygons, 1 );
		} );

		await test.step( '"Done" sends the area once and keeps its shape on the map', async () => {
			await done.click();
			await expect( getNotice( page ) ).toHaveText( site.foundInArea );
			await expect( draw ).toBeFocused();
			await expect( draw ).toHaveAttribute( 'aria-pressed', 'false' );
			await expect( done ).toBeHidden();
			await expect( clear ).toBeVisible();
			await expect( getShapes( page ) ).toHaveCount( 1 );

			expect( polygons ).toHaveLength( 2 );
			const ring = getRing( polygons[ 1 ] );
			expect( ring ).toHaveLength( 4 );
			// The first corner is where the pointer was released, north of the last two.
			expect( ring[ 0 ][ 0 ] ).toBeGreaterThan( ring[ 1 ][ 0 ] );
			expect( ring[ 1 ][ 1 ] ).toBeGreaterThan( ring[ 2 ][ 1 ] );
		} );

		await test.step( 'moving the map does not search again', async () => {
			await region.focus();
			await page.keyboard.press( 'ArrowRight' );
			await page.keyboard.press( 'ArrowDown' );
			await page.keyboard.press( '-' );
			await expectNoRequest( page, polygons, 2 );
			await expect( getNotice( page ) ).toHaveText( site.foundInArea );
			await expect( getShapes( page ) ).toHaveCount( 1 );
		} );

		await test.step( '"Clear area" goes back to the visible area', async () => {
			await clear.click();
			await expect( getNotice( page ) ).toHaveText( site.found );
			await expect( draw ).toBeFocused();
			await expect( clear ).toBeHidden();
			await expect( getShapes( page ) ).toHaveCount( 0 );

			expect( polygons ).toHaveLength( 3 );
			// The four corners of what is visible, as before the drawing.
			expect( polygons[ 2 ].split( ',' ) ).toHaveLength( 8 );
			expect( polygons[ 2 ] ).not.toBe( polygons[ 0 ] );
			await expectNoRequest( page, polygons, 3 );
		} );
	} );

	test( `the map of ${ path } keeps its search when a drawing is wrong or dropped`, async ( {
		page,
	} ) => {
		const polygons = await open( page );
		const draw = getButton( page, site.draw );
		const done = getButton( page, site.done );
		const clear = getButton( page, site.clear );

		await test.step( 'an outline that crosses itself is refused with a message', async () => {
			await draw.click();
			await mark( page, [
				[ -100, -100 ],
				[ 100, 100 ],
				[ 100, -100 ],
				[ -100, 100 ],
			] );
			await done.click();
			await expect( getNotice( page ) ).toHaveText(
				`${ site.crossing } ${ site.found }`
			);
			await expect( getShapes( page ) ).toHaveCount( 0 );
			await expect( clear ).toBeHidden();
			await expect( draw ).toBeFocused();
		} );

		await test.step( 'so are two corners, and a click on the first one adds nothing', async () => {
			await draw.click();
			await expect( getNotice( page ) ).toHaveText( site.hint );
			await mark( page, [
				[ -100, 0 ],
				[ 100, 0 ],
				[ -96, 3 ],
			] );
			await expect( getNotice( page ) ).toHaveText( site.points( 2 ) );
			await done.click();
			await expect( getNotice( page ) ).toHaveText(
				`${ site.tooFew } ${ site.found }`
			);
		} );

		await test.step( 'the refusal is said once: the next move of the map leaves the count alone', async () => {
			await getRegion( page ).focus();
			await page.keyboard.press( 'ArrowRight' );
			await expect( getNotice( page ) ).toHaveText( site.found );
			await expectNoRequest( page, polygons, 2 );
			// The steps below count from the request of the page again.
			polygons.length = 1;
		} );

		await test.step( 'while an area is drawn a price cannot be followed from the keyboard', async () => {
			const price = getRegion( page ).getByRole( 'link', {
				name: /Stub 1$/,
			} );

			await expect( price ).toHaveAttribute( 'tabindex', '0' );
			await draw.click();
			await expect( price ).toHaveAttribute( 'tabindex', '-1' );
			await page.keyboard.press( 'Escape' );
			await expect( price ).toHaveAttribute( 'tabindex', '0' );
		} );

		await test.step( 'Escape drops the drawing', async () => {
			// Right after the button, whether or not the browser focuses a clicked button.
			await draw.click();
			await page.keyboard.press( 'Escape' );
			await expect( draw ).toHaveAttribute( 'aria-pressed', 'false' );
			await expect( draw ).toBeFocused();

			await draw.click();
			await mark( page, [
				[ -100, -100 ],
				[ 100, -100 ],
				[ 0, 100 ],
			] );
			await expect( getShapes( page ) ).toHaveCount( 4 );

			// Shift and a drag do not zoom into a box, and mark no corner.
			const box = await getRegion( page ).boundingBox();
			await page.keyboard.down( 'Shift' );
			await page.mouse.move( box.x + 150, box.y + 250 );
			await page.mouse.down();
			await page.mouse.move( box.x + 250, box.y + 350, { steps: 5 } );
			await page.mouse.up();
			await page.keyboard.up( 'Shift' );
			await page.waitForTimeout( 300 );
			await expect( getNotice( page ) ).toHaveText( site.points( 3 ) );
			await expect( getShapes( page ) ).toHaveCount( 4 );

			await page.keyboard.press( 'Escape' );
			await expect( draw ).toHaveAttribute( 'aria-pressed', 'false' );
			await expect( done ).toBeHidden();
			await expect( getNotice( page ) ).toHaveText( site.found );
			await expect( getShapes( page ) ).toHaveCount( 0 );
			await expectNoRequest( page, polygons, 1 );
		} );

		await test.step( 'an area that is set survives a wrong drawing', async () => {
			await draw.click();
			await mark( page, [
				[ -100, -100 ],
				[ 100, -100 ],
				[ 0, 100 ],
			] );
			await done.click();
			await expect( getNotice( page ) ).toHaveText( site.foundInArea );
			expect( polygons ).toHaveLength( 2 );

			await draw.click();
			await mark( page, [ [ 0, 0 ] ] );
			// The second press of the button drops the drawing, as Escape does.
			await draw.click();
			await expect( getNotice( page ) ).toHaveText( site.foundInArea );

			await draw.click();
			await done.click();
			await expect( getNotice( page ) ).toHaveText(
				`${ site.tooFew } ${ site.foundInArea }`
			);
			await expect( getShapes( page ) ).toHaveCount( 1 );
			await expect( clear ).toBeVisible();
			await expectNoRequest( page, polygons, 2 );
		} );

		await test.step( 'after a drawing the pointer moves the map again', async () => {
			await clear.click();
			await expect( getNotice( page ) ).toHaveText( site.found );
			expect( polygons ).toHaveLength( 3 );

			const box = await getRegion( page ).boundingBox();
			await page.mouse.move( box.x + 200, box.y + 300 );
			await page.mouse.down();
			await page.mouse.move( box.x + 320, box.y + 300, { steps: 5 } );
			await page.mouse.up();
			await expect.poll( () => polygons.length ).toBe( 4 );
		} );
	} );

	test( `an area can be drawn on the map of ${ path } from the keyboard`, async ( {
		page,
		browserName,
	} ) => {
		// Safari moves to buttons and links with the Option key.
		const tab = browserName === 'webkit' ? 'Alt+Tab' : 'Tab';
		const polygons = await open( page );
		const region = getRegion( page );
		const draw = getButton( page, site.draw );
		const done = getButton( page, site.done );
		const clear = getButton( page, site.clear );
		// Forward only: over the zoom buttons and the links of the credit, and over the prices when nothing is drawn.
		const tabTo = async ( button ) => {
			for ( let presses = 0; presses < 12; presses++ ) {
				await page.keyboard.press( tab );

				if (
					await button.evaluate(
						( element ) =>
							element === element.ownerDocument.activeElement
					)
				) {
					return;
				}
			}

			await expect( button ).toBeFocused();
		};

		// The button is before the map, and from the keyboard it hands the focus on to the map.
		await draw.focus();
		await page.keyboard.press( 'Enter' );
		await expect( draw ).toHaveAttribute( 'aria-pressed', 'true' );
		await expect( region ).toBeFocused();

		// Enter marks the centre of the map, the arrow keys move the map under it.
		await page.keyboard.press( 'Enter' );
		// The same place twice is one corner.
		await page.keyboard.press( 'Enter' );
		await expect( getNotice( page ) ).toHaveText( site.points( 1 ) );
		await page.keyboard.press( 'ArrowRight' );
		await page.keyboard.press( 'ArrowRight' );
		await page.keyboard.press( 'Enter' );
		await page.keyboard.press( 'ArrowDown' );
		await page.keyboard.press( 'ArrowDown' );
		await page.keyboard.press( 'Enter' );
		await expect( getNotice( page ) ).toHaveText( site.points( 3 ) );
		// The map moved four times: nothing is searched while an area is drawn.
		await expectNoRequest( page, polygons, 1 );

		await tabTo( done );
		await page.keyboard.press( 'Enter' );
		await expect( getNotice( page ) ).toHaveText( site.foundInArea );
		// "Clear area" took the place of "Done", and its focus: not 50 prices away.
		await expect( clear ).toBeFocused();
		expect( polygons ).toHaveLength( 2 );

		const ring = getRing( polygons.at( -1 ) );
		expect( ring ).toHaveLength( 4 );
		// East of the first corner, then south of the second.
		expect( ring[ 1 ][ 1 ] ).toBeGreaterThan( ring[ 0 ][ 1 ] );
		expect( ring[ 1 ][ 0 ] ).toBeCloseTo( ring[ 0 ][ 0 ], 3 );
		expect( ring[ 2 ][ 0 ] ).toBeLessThan( ring[ 1 ][ 0 ] );

		// Escape on the map leaves the focus there. The map did not move: no search.
		await draw.focus();
		await page.keyboard.press( 'Enter' );
		await expect( region ).toBeFocused();
		await page.keyboard.press( 'Escape' );
		await expect( draw ).toHaveAttribute( 'aria-pressed', 'false' );
		await expect( region ).toBeFocused();
		await expectNoRequest( page, polygons, 2 );

		await tabTo( clear );
		await page.keyboard.press( 'Enter' );
		await expect( getNotice( page ) ).toHaveText( site.found );
		await expect( draw ).toBeFocused();
		await expectNoRequest( page, polygons, 3 );

		// A map moved during a drawing that is dropped is searched once, when the drawing ends.
		await page.keyboard.press( 'Enter' );
		await page.keyboard.press( 'ArrowLeft' );
		await page.keyboard.press( 'ArrowLeft' );
		await expectNoRequest( page, polygons, 3 );
		await page.keyboard.press( 'Escape' );
		await expect.poll( () => polygons.length ).toBe( 4 );
		expect( isRing( polygons[ 3 ] ) ).toBe( false );
		await expectNoRequest( page, polygons, 4 );
	} );

	test( `an area of many corners on the map of ${ path } is sent with at most 100`, async ( {
		page,
	} ) => {
		const polygons = await open( page );
		// Each more than 8 px from its neighbours: a click that close to the first corner closes the outline.
		const corners = 110;

		await getButton( page, site.draw ).click();
		await mark(
			page,
			Array.from( { length: corners }, ( unused, index ) => {
				const angle = ( 2 * Math.PI * index ) / corners;

				return [
					Math.round( 150 * Math.cos( angle ) ),
					Math.round( 150 * Math.sin( angle ) ),
				];
			} )
		);
		await expect( getNotice( page ) ).toHaveText( site.points( corners ) );
		await getButton( page, site.done ).click();
		await expect( getNotice( page ) ).toHaveText( site.foundInArea );

		expect( polygons ).toHaveLength( 2 );
		expect( getRing( polygons[ 1 ] ) ).toHaveLength( 100 );
		await expect( getShapes( page ) ).toHaveCount( 1 );
	} );

	test( `the text under the map of ${ path } names the area its count is about`, async ( {
		page,
	} ) => {
		// Every answer after the first takes long enough to see what is said meanwhile.
		const polygons = await open( page, ( number ) =>
			number ? { delay: 700 } : {}
		);
		const notice = getNotice( page );

		// Every text the region has had, as a screen reader would hear them.
		await notice.evaluate( ( element ) => {
			window.mbreNotices = [];
			new window.MutationObserver( () =>
				window.mbreNotices.push( element.textContent.trim() )
			).observe( element, {
				childList: true,
				characterData: true,
				subtree: true,
			} );
		} );

		await getButton( page, site.draw ).click();
		await mark( page, [
			[ -100, -100 ],
			[ 100, -100 ],
			[ 0, 100 ],
		] );
		await getButton( page, site.done ).click();
		// The answer for the visible part is still the one on the map.
		await expect( notice ).toHaveText( site.found );
		await expect( notice ).toHaveText( site.foundInArea );

		await getButton( page, site.clear ).click();
		await expect( notice ).toHaveText( site.foundInArea );
		await expect( notice ).toHaveText( site.found );

		expect( polygons ).toHaveLength( 3 );
		const heard = await page.evaluate( () => window.mbreNotices );
		expect( heard ).toContain( site.foundInArea );
		site.mixedUp.forEach( ( text ) =>
			expect( heard ).not.toContain( text )
		);
	} );

	test( `the text under the map of ${ path } tells an empty drawn area from a crowded one`, async ( {
		page,
	} ) => {
		// The first area has no property, the second more than the map shows.
		const polygons = await open(
			page,
			( number ) => [ {}, { items: [] }, { total: 8343 } ][ number ]
		);
		const drawArea = async ( size ) => {
			await getButton( page, site.draw ).click();
			await mark( page, [
				[ -size, -size ],
				[ size, -size ],
				[ 0, size ],
			] );
			await getButton( page, site.done ).click();
		};

		await drawArea( 60 );
		await expect( getNotice( page ) ).toHaveText( site.noneInArea );
		await expect( getMarkers( page ) ).toHaveCount( 0 );
		// The way out that the text names.
		await expect( getButton( page, site.clear ) ).toBeVisible();

		// A new area replaces the one of the search.
		await drawArea( 120 );
		await expect( getNotice( page ) ).toHaveText( site.cappedInArea );
		await expect( getMarkers( page ) ).toHaveCount( 2 );
		await expect( getShapes( page ) ).toHaveCount( 1 );
		expect( polygons ).toHaveLength( 3 );
		expect( isRing( polygons[ 2 ] ) ).toBe( true );
	} );

	test( `a click on the first corner closes the outline on the map of ${ path }`, async ( {
		page,
	} ) => {
		const polygons = await open( page );
		const draw = getButton( page, site.draw );

		await draw.click();
		// A square, then a click a few pixels off its first corner.
		await mark( page, [
			[ -100, -100 ],
			[ 100, -100 ],
			[ 100, 100 ],
			[ -100, 100 ],
			[ -95, -104 ],
		] );
		await expect( getNotice( page ) ).toHaveText( site.foundInArea );
		await expect( draw ).toHaveAttribute( 'aria-pressed', 'false' );
		await expect( getButton( page, site.done ) ).toBeHidden();
		await expect( getButton( page, site.clear ) ).toBeVisible();
		// The focus is on the map that was clicked, or on the button: not lost.
		await expect( page.locator( ':focus' ) ).toHaveCount( 1 );

		expect( polygons ).toHaveLength( 2 );
		// Four corners and the first one again.
		expect( getRing( polygons[ 1 ] ) ).toHaveLength( 5 );
	} );

	test( `a failed search and a drawing on the map of ${ path } do not hide each other`, async ( {
		page,
	} ) => {
		const polygons = await open( page, ( number ) =>
			number === 1 || number === 3 ? { status: 500 } : {}
		);
		const retry = getButton( page, site.retry );

		// The three prices of the first answer stay on the map, and the text says so.
		await getRegion( page ).focus();
		await page.keyboard.press( 'ArrowRight' );
		await expect( getNotice( page ) ).toHaveText( site.failedKept );
		await expect( retry ).toBeVisible();

		// The hint of the drawing has no "Try again" beside it.
		await getButton( page, site.draw ).click();
		await expect( getNotice( page ) ).toHaveText( site.hint );
		await expect( retry ).toBeHidden();

		await mark( page, [
			[ -100, 0 ],
			[ 100, 0 ],
		] );
		await getButton( page, site.done ).click();
		await expect( getNotice( page ) ).toHaveText(
			`${ site.tooFew } ${ site.failedKept }`
		);
		await expect( retry ).toBeVisible();
		// The request that failed is not repeated by itself when the drawing ends.
		await expectNoRequest( page, polygons, 2 );
		await expect( retry ).toBeVisible();

		await retry.click();
		await expect( getNotice( page ) ).toHaveText( site.found );
		await expect( retry ).toBeHidden();

		// The search of a drawn area fails: the outline is the new area, the prices are the old ones.
		await getButton( page, site.draw ).click();
		await mark( page, [
			[ -100, -60 ],
			[ 100, -60 ],
			[ 0, 120 ],
		] );
		await getButton( page, site.done ).click();
		await expect( getNotice( page ) ).toHaveText( site.failedKept );
		await expect( getShapes( page ) ).toHaveCount( 1 );
		await expect( getMarkers( page ) ).toHaveCount( 3 );
		await expect( retry ).toBeVisible();
		await expect( getButton( page, site.clear ) ).toBeVisible();
		expect( isRing( polygons.at( -1 ) ) ).toBe( true );

		// "Try again" asks for the drawn area, not for the visible one.
		await retry.click();
		await expect( getNotice( page ) ).toHaveText( site.foundInArea );
		await expect( retry ).toBeHidden();
		expect( polygons.at( -1 ) ).toBe( polygons.at( -2 ) );
	} );

	test( `no price label of the map of ${ path } lies under a button of the area`, async ( {
		page,
	} ) => {
		await page.emulateMedia( { reducedMotion: 'reduce' } );
		let items = null;
		const polygons = await stubMap( page, async ( number ) => {
			if ( ! items ) {
				// A row of properties behind the buttons, from the left edge of the map to the right one.
				const box = await getRegion( page ).boundingBox();
				const button = await getButton( page, site.draw ).boundingBox();
				const y = button.y + button.height / 2 - box.y;
				const places = [];

				// And behind the row below them, where "Done" and the text about the drawing appear.
				for ( let x = 30; x < box.width - 30; x += 45 ) {
					places.push( [ x, y ], [ x, y + 55 ], [ x, y + 95 ] );
				}

				items = getItemsAt( polygons[ number ], box, places );
			}

			return { items };
		} );
		await page.goto( path );
		await expect( getMarkers( page ) ).not.toHaveCount( 0 );

		// How many price labels touch a button, and how many labels there are.
		const readLabels = () =>
			page.evaluate(
				( [ names, mapName, labelHeight ] ) => {
					const buttons = [
						...document.querySelectorAll(
							'button, p[aria-hidden="true"][data-wp-text]'
						),
					]
						.filter(
							( button ) =>
								( button.tagName === 'P' ||
									names.includes(
										button.textContent.trim()
									) ) &&
								! button.hidden
						)
						.map( ( button ) => button.getBoundingClientRect() );
					const labels = [
						...document.querySelectorAll(
							`[role="region"][aria-label="${ mapName }"] a[href*="/property/"]`
						),
					]
						.map( ( link ) => link.getBoundingClientRect() )
						.filter( ( box ) => box.height >= labelHeight );

					return {
						buttons: buttons.length,
						labels: labels.length,
						covered: labels.filter( ( label ) =>
							buttons.some(
								( button ) =>
									label.left < button.right &&
									button.left < label.right &&
									label.top < button.bottom &&
									button.top < label.bottom
							)
						).length,
					};
				},
				[ [ site.draw, site.done, site.clear ], site.map, LABEL_HEIGHT ]
			);
		const expectClear = async ( buttons ) => {
			// The labels take their places after the button has appeared or gone.
			await expect.poll( readLabels ).toMatchObject( {
				buttons,
				covered: 0,
			} );
			expect( ( await readLabels() ).labels ).toBeGreaterThan( 0 );
		};

		await expectClear( 1 );

		// "Done" and the text about the drawing appear under "Draw area".
		await getButton( page, site.draw ).click();
		await expectClear( 3 );

		await mark( page, [
			[ -100, 0 ],
			[ 100, 0 ],
			[ 0, 150 ],
		] );
		// The text is shorter now.
		await expectClear( 3 );
		await getButton( page, site.done ).click();
		await expect( getButton( page, site.clear ) ).toBeVisible();
		await expectClear( 2 );

		await getButton( page, site.clear ).click();
		await expectClear( 1 );
	} );

	test( `a refusal on the map of ${ path } outlives a zoom that began before it`, async ( {
		page,
	} ) => {
		// With motion: the zoom takes a quarter of a second.
		const polygons = await stubMap( page );
		await page.goto( path );
		await expect( getNotice( page ) ).toHaveText( site.found );
		const hint = getHint( page );

		await getButton( page, site.draw ).click();
		await mark( page, [
			[ -100, 0 ],
			[ 100, 0 ],
		] );
		await expect( hint ).toHaveText( site.points( 2 ) );
		await getRegion( page ).focus();
		await page.keyboard.press( 'Equal' );
		await getButton( page, site.done ).click();
		await expect( hint ).toHaveText( site.tooFew );

		// The map is searched where the zoom left it, and the refusal stays.
		await expect.poll( () => polygons.length ).toBe( 2 );
		await page.waitForTimeout( 800 );
		await expect( hint ).toHaveText( site.tooFew );

		// A move that begins after the refusal takes it away.
		await getRegion( page ).focus();
		await page.keyboard.press( 'ArrowRight' );
		await expect( hint ).toBeHidden();
	} );

	for ( const [ name, answer ] of [
		[ 'failed', { status: 500 } ],
		[ 'was still running', { delay: 3000 } ],
	] ) {
		test( `the map of ${ path } is searched after a dropped drawing where a search ${ name } before`, async ( {
			page,
		} ) => {
			const polygons = await open( page, ( number ) =>
				number === 1 ? answer : {}
			);
			const region = getRegion( page );

			// Closer, where the search does not answer, and back to the answer the map has.
			await region.focus();
			await page.keyboard.press( 'Equal' );
			await expect.poll( () => polygons.length ).toBe( 2 );

			if ( answer.status ) {
				await expect( getNotice( page ) ).toHaveText( site.failedKept );
			}

			await page.keyboard.press( 'Minus' );
			await expect( region ).toHaveAttribute( 'aria-busy', 'false' );
			await expect( getNotice( page ) ).toHaveText( site.found );
			await expectNoRequest( page, polygons, 2 );

			// Closer again under a drawing that is dropped: that view has no answer yet.
			await getButton( page, site.draw ).click();
			await region.focus();
			await page.keyboard.press( 'Equal' );
			await expectNoRequest( page, polygons, 2 );
			await page.keyboard.press( 'Escape' );
			await expect.poll( () => polygons.length ).toBe( 3 );
			expect( polygons[ 2 ] ).toBe( polygons[ 1 ] );
			await expect( region ).toHaveAttribute( 'aria-busy', 'false' );
			await expect( getNotice( page ) ).toHaveText( site.found );
			await expectNoRequest( page, polygons, 3 );
		} );
	}

	test.describe( 'on a screen lower than the map', () => {
		test.use( { viewport: { width: 1440, height: 900 } } );

		test( `the text about a drawing on the map of ${ path } is over the map`, async ( {
			page,
		} ) => {
			const polygons = await open( page );
			const draw = getButton( page, site.draw );
			const hint = getHint( page );
			const isAtTop = () => page.evaluate( () => window.scrollY === 0 );

			await expect( hint ).toBeHidden();
			/*
			 * After a plain focus() WebKit brings into view, a moment later, the element that has
			 * the focus by then. A key pressed in that moment, as only a script can, would take the
			 * page to the map: the focus is given without that request.
			 */
			await draw.evaluate( ( button ) =>
				button.focus( { preventScroll: true } )
			);
			await page.keyboard.press( 'Enter' );
			await expect( hint ).toHaveText( site.hint );
			await expect( hint ).toBeInViewport( { ratio: 1 } );
			// The focus is on the map, which is lower than the screen, and the page has not moved.
			await expect( getRegion( page ) ).toBeFocused();
			expect( await isAtTop() ).toBe( true );
			// One text is announced, the one under the map.
			await expect( page.getByRole( 'status' ) ).toHaveCount( 1 );
			await expect( getNotice( page ) ).toHaveText( site.hint );

			// Two corners after two moves of the map: refused, and the map is searched where it is now.
			await page.keyboard.press( 'ArrowRight' );
			await page.keyboard.press( 'Enter' );
			await page.keyboard.press( 'ArrowDown' );
			await page.keyboard.press( 'Enter' );
			await expect( hint ).toHaveText( site.points( 2 ) );
			await getButton( page, site.done ).click();
			await expect( hint ).toHaveText( site.tooFew );
			await expect( hint ).toBeInViewport( { ratio: 1 } );
			await expect.poll( () => polygons.length ).toBe( 2 );
			// The answer of that search does not take the refusal away.
			await expectNoRequest( page, polygons, 2 );
			await expect( hint ).toHaveText( site.tooFew );
			await expect( getNotice( page ) ).toHaveText(
				`${ site.tooFew } ${ site.found }`
			);
			// Announced with the count, and seen once: under the map only the count is drawn.
			const parts = getNotice( page ).locator( 'span' );
			await expect( parts.last() ).toHaveText( site.found );
			expect( ( await parts.first().boundingBox() ).width ).toBeLessThan(
				2
			);
			expect( await isAtTop() ).toBe( true );

			// The next thing the visitor does takes it away.
			await draw.click();
			await expect( hint ).toHaveText( site.hint );
			// A press on the text leaves the focus in the block: Escape, which the text names, still works.
			await hint.click();
			await expect( page.locator( ':focus' ) ).toHaveCount( 1 );
			await page.keyboard.press( 'Escape' );
			await expect( hint ).toBeHidden();
			await expect( getNotice( page ) ).toHaveText( site.found );
		} );

		test( `a click on a zoom button of the map of ${ path } leaves the page where it is`, async ( {
			page,
		} ) => {
			const polygons = await open( page );
			const region = getRegion( page );

			// The whole map does not fit: a browser asked to show it would scroll the page.
			await expect( region ).not.toBeInViewport( { ratio: 1 } );
			await region.locator( '.leaflet-control-zoom-in' ).click();
			// The library gives the focus to the map after the click.
			await expect( region ).toBeFocused();
			await expect.poll( () => polygons.length ).toBe( 2 );
			expect( await page.evaluate( () => window.scrollY ) ).toBe( 0 );
		} );
	} );

	test( `the second click of a double click that closes an outline on the map of ${ path } does nothing`, async ( {
		page,
	} ) => {
		await page.route( /\/property\/stub-\d+\/$/, ( route ) =>
			route.fulfill( { contentType: 'text/html', body: 'Stub' } )
		);
		// The zooms of the tiles the map asks for.
		const zooms = new Set();
		page.on( 'request', ( request ) => {
			const zoom = request
				.url()
				.match( /tile\.openstreetmap\.org\/(\d+)\// );

			if ( zoom ) {
				zooms.add( zoom[ 1 ] );
			}
		} );
		const polygons = await open( page );
		const draw = getButton( page, site.draw );
		const clear = getButton( page, site.clear );
		await getRegion( page ).evaluate( ( element ) =>
			element.scrollIntoView( { block: 'center' } )
		);
		const box = await getRegion( page ).boundingBox();
		const corners = ( [ x, y ] ) => [
			[ x, y ],
			[ x + 150, y ],
			[ x + 75, y + 130 ],
		];

		// On the map itself: the second click would zoom in.
		const free = [ box.x + box.width / 2 - 200, box.y + box.height - 220 ];
		await draw.click();

		for ( const corner of corners( free ) ) {
			await page.mouse.click( ...corner );
		}

		await expect( getNotice( page ) ).toHaveText( site.points( 3 ) );
		await page.mouse.dblclick( ...free );
		await expect( getNotice( page ) ).toHaveText( site.foundInArea );
		await expectNoRequest( page, polygons, 2 );
		expect( [ ...zooms ] ).toHaveLength( 1 );
		await clear.click();
		await expect( getNotice( page ) ).toHaveText( site.found );

		// On a price: the second click would open the property, also when the link takes presses again.
		const price = await getMarkers( page ).first().boundingBox();
		const taken = [ price.x + price.width / 2, price.y + price.height / 2 ];
		await draw.click();

		for ( const corner of corners( taken ) ) {
			await page.mouse.click( ...corner );
		}

		await expect( getNotice( page ) ).toHaveText( site.points( 3 ) );
		await page.mouse.click( ...taken );
		await expect( clear ).toBeVisible();
		await page.mouse.click( ...taken, { clickCount: 2 } );
		await expect( getNotice( page ) ).toHaveText( site.foundInArea );
		await page.waitForTimeout( 300 );
		await expect( page ).toHaveURL( path );
		await expect( getShapes( page ) ).toHaveCount( 1 );
		expect( [ ...zooms ] ).toHaveLength( 1 );

		// Later the price is a link again.
		await page.waitForTimeout( 500 );
		await page.mouse.click( ...taken );
		await expect( page ).toHaveURL( /\/property\/stub-\d\/$/ );
	} );

	test.describe( 'with forced colours', () => {
		test.use( { forcedColors: 'active' } );

		test( `the mark of the centre of the map of ${ path } is still drawn`, async ( {
			page,
			browserName,
		} ) => {
			test.skip(
				browserName !== 'chromium',
				'Only Chromium shows a page in forced colours here.'
			);
			await open( page );
			const region = getRegion( page );
			const draw = getButton( page, site.draw );
			// The middle of the map, a little wider than the mark of 24 px.
			const readCentre = async () => {
				const box = await region.boundingBox();

				return page.screenshot( {
					clip: {
						x: box.x + box.width / 2 - 16,
						y: box.y + box.height / 2 - 16,
						width: 32,
						height: 32,
					},
				} );
			};

			await region.evaluate( ( element ) =>
				element.scrollIntoView( { block: 'center' } )
			);
			// From the keyboard: the mark is for the keyboard only.
			await draw.focus();
			await page.keyboard.press( 'Enter' );
			await expect( region ).toBeFocused();
			const marked = await readCentre();

			// The same map without the mark: the focus has left it.
			await draw.focus();
			await expect( draw ).toBeFocused();
			expect( marked.equals( await readCentre() ) ).toBe( false );
		} );
	} );

	test.describe( 'with a mouse and a finger', () => {
		test.use( { hasTouch: true } );

		test( `a press on a marker of the map of ${ path } marks a corner while an area is drawn`, async ( {
			page,
		} ) => {
			await page.emulateMedia( { reducedMotion: 'reduce' } );
			await page.route( /\/property\/stub-\d+\/$/, ( route ) =>
				route.fulfill( { contentType: 'text/html', body: 'Stub' } )
			);
			let items = null;
			const polygons = await stubMap( page, async ( number ) => {
				if ( ! items ) {
					// A crowd in the middle of the map: some of its markers are points without a label.
					const box = await getRegion( page ).boundingBox();
					const places = [];

					for ( let index = 0; index < 12; index++ ) {
						places.push( [
							box.width / 2 + ( index % 4 ) * 24,
							box.height / 2 + Math.floor( index / 4 ) * 24,
						] );
					}

					items = getItemsAt( polygons[ number ], box, places );
				}

				return { items };
			} );
			await page.goto( path );
			const markers = getMarkers( page );
			await expect( markers ).toHaveCount( 12 );
			await getRegion( page ).evaluate( ( element ) =>
				element.scrollIntoView( { block: 'center' } )
			);

			/*
			 * The middle of a point and of a price label on the screen, with the address of each.
			 * Of the markers that nothing covers there when the links take presses.
			 */
			const readTargets = () =>
				markers.evaluateAll( ( links, labelHeight ) => {
					const targets = links
						.map( ( link ) => {
							const box = link.getBoundingClientRect();
							const x = box.left + box.width / 2;
							const y = box.top + box.height / 2;

							return {
								href: link.getAttribute( 'href' ),
								isLabel: box.height >= labelHeight,
								isOnTop:
									link.ownerDocument.elementFromPoint(
										x,
										y
									) === link,
								x,
								y,
							};
						} )
						.filter( ( target ) => target.isOnTop );

					return {
						point: targets.find( ( target ) => ! target.isLabel ),
						label: targets.find( ( target ) => target.isLabel ),
					};
				}, LABEL_HEIGHT );
			const expectNothingOpen = async () => {
				await expect(
					getRegion( page ).locator( 'a:hover, a:focus' )
				).toHaveCount( 0 );
				expect(
					await markers.evaluateAll(
						( links, labelHeight ) =>
							links.filter(
								( link ) =>
									link.getBoundingClientRect().height >=
									labelHeight
							).length,
						LABEL_HEIGHT
					)
				).toBe( labels );
				await expect( page ).toHaveURL( path );
			};

			const { point, label } = await readTargets();
			expect( point ).toBeTruthy();
			expect( label ).toBeTruthy();
			const labels = await markers.evaluateAll(
				( links, labelHeight ) =>
					links.filter(
						( link ) =>
							link.getBoundingClientRect().height >= labelHeight
					).length,
				LABEL_HEIGHT
			);
			const draw = getButton( page, site.draw );

			// A finger: no first tap that opens the label of a point, no property opened.
			await draw.tap();
			await expect(
				getRegion( page ).locator( 'a[tabindex="-1"]' )
			).toHaveCount( 12 );
			await page.touchscreen.tap( point.x, point.y );
			await expect( getNotice( page ) ).toHaveText( site.points( 1 ) );
			await expectNothingOpen();
			await page.touchscreen.tap( label.x, label.y );
			await expect( getNotice( page ) ).toHaveText( site.points( 2 ) );
			await expectNothingOpen();
			await page.keyboard.press( 'Escape' );

			// The pointer.
			await draw.click();
			await page.mouse.click( point.x, point.y );
			await expect( getNotice( page ) ).toHaveText( site.points( 1 ) );
			await expectNothingOpen();
			await page.mouse.click( label.x, label.y );
			await expect( getNotice( page ) ).toHaveText( site.points( 2 ) );
			await expectNothingOpen();

			// The corners and the line of the drawing are painted above the prices they were put on.
			expect(
				await getRegion( page ).evaluate( ( element ) => {
					const view = element.ownerDocument.defaultView;
					// The layers of the map, each with its place in the stack.
					const getLayer = ( node ) =>
						Number(
							view.getComputedStyle(
								node.closest(
									'.leaflet-pane:not(.leaflet-map-pane)'
								)
							).zIndex
						);
					const paths = [ ...element.querySelectorAll( 'path' ) ];

					return {
						paths: paths.length,
						isAbove: paths.every(
							( shape ) =>
								getLayer( shape ) >
								getLayer(
									element.querySelector(
										'a[href*="/property/"]'
									)
								)
						),
						takesPresses: paths.some(
							( shape ) =>
								view.getComputedStyle( shape ).pointerEvents !==
								'none'
						),
					};
				} )
			).toEqual( { paths: 3, isAbove: true, takesPresses: false } );
			// Away from the markers, so that none is under the pointer when they take presses again.
			await draw.hover();
			await page.keyboard.press( 'Escape' );
			await expect( getNotice( page ) ).not.toHaveText(
				site.points( 2 )
			);

			// The markers are links again: a tap opens the label of a point, the next one the property.
			await expect(
				getRegion( page ).locator( 'a[tabindex="0"]' )
			).toHaveCount( 12 );
			const link = getRegion( page ).locator(
				`a[href="${ point.href }"]`
			);
			await page.touchscreen.tap( point.x, point.y );
			await expect
				.poll( async () => ( await link.boundingBox() ).height )
				.toBeGreaterThanOrEqual( LABEL_HEIGHT );
			await expect( page ).toHaveURL( path );
			await page.touchscreen.tap( point.x, point.y );
			await expect( page ).toHaveURL( point.href );
		} );
	} );

	test.describe( 'on a phone', () => {
		test.use( { viewport: { width: 375, height: 800 }, hasTouch: true } );

		test( `an area is drawn on the map of ${ path } with a finger`, async ( {
			page,
		} ) => {
			// A phone, whatever the browser of the test says about its pointer.
			await page.addInitScript( () => {
				const matchMedia = window.matchMedia.bind( window );

				window.matchMedia = ( query ) =>
					query === '(pointer: coarse)'
						? { matches: true }
						: matchMedia( query );
			} );
			const polygons = await open( page );
			const hasNoOverflow = () =>
				page.evaluate(
					() =>
						document.documentElement.scrollWidth <=
						document.documentElement.clientWidth
				);

			await getButton( page, site.draw ).tap();
			const box = await getRegion( page ).boundingBox();
			const centre = [ box.x + box.width / 2, box.y + box.height / 2 ];

			// The text about the drawing speaks of a finger, is inside the map, and a finger on the map does not scroll the page.
			await expect( getHint( page ) ).toHaveText( site.touch );
			await expect( getNotice( page ) ).toHaveText( site.touch );
			const hint = await getHint( page ).boundingBox();
			expect( hint.height ).toBeLessThan( 80 );
			expect( hint.x ).toBeGreaterThanOrEqual( box.x );
			expect( hint.x + hint.width ).toBeLessThanOrEqual(
				box.x + box.width
			);
			await expect( getHint( page ) ).toBeInViewport( { ratio: 1 } );
			expect(
				await getRegion( page ).evaluate(
					( element ) =>
						element.ownerDocument.defaultView.getComputedStyle(
							element
						).touchAction
				)
			).toBe( 'none' );

			// Below that text.
			for ( const [ x, y ] of [
				[ -100, 0 ],
				[ 100, 0 ],
				[ 0, 150 ],
			] ) {
				await page.touchscreen.tap( centre[ 0 ] + x, centre[ 1 ] + y );
			}

			await expect( getNotice( page ) ).toHaveText( site.points( 3 ) );
			expect( await hasNoOverflow() ).toBe( true );

			// Large enough for a finger, and inside the map.
			for ( const name of [ site.draw, site.done ] ) {
				const size = await getButton( page, name ).boundingBox();

				expect( size.height ).toBeGreaterThanOrEqual( 44 );
				expect( size.width ).toBeGreaterThanOrEqual( 44 );
				expect( size.x + size.width ).toBeLessThanOrEqual(
					box.x + box.width
				);
			}

			await getButton( page, site.done ).tap();
			await expect( getNotice( page ) ).toHaveText( site.foundInArea );
			expect( getRing( polygons.at( -1 ) ) ).toHaveLength( 4 );

			const clear = getButton( page, site.clear );
			expect(
				( await clear.boundingBox() ).height
			).toBeGreaterThanOrEqual( 44 );
			expect( await hasNoOverflow() ).toBe( true );
			await clear.tap();
			await expect( getNotice( page ) ).toHaveText( site.found );
		} );

		test( `while an area is drawn on the map of ${ path } a swipe does not move it and a pinch zooms it`, async ( {
			page,
			browserName,
		} ) => {
			test.skip(
				browserName !== 'chromium',
				'Only Chromium can be sent the touches of a gesture.'
			);
			const polygons = await open( page );
			const region = getRegion( page );
			const session = await page.context().newCDPSession( page );
			const touch = ( type, fingers ) =>
				session.send( 'Input.dispatchTouchEvent', {
					type,
					touchPoints: fingers.map( ( [ x, y ], id ) => ( {
						x: Math.round( x ),
						y: Math.round( y ),
						id,
					} ) ),
				} );
			// Moves each finger from its first place to its last one in steps.
			const drag = async ( from, to ) => {
				await touch( 'touchStart', from );

				for ( let step = 1; step <= 6; step++ ) {
					await touch(
						'touchMove',
						from.map( ( [ x, y ], finger ) => [
							x + ( ( to[ finger ][ 0 ] - x ) * step ) / 6,
							y + ( ( to[ finger ][ 1 ] - y ) * step ) / 6,
						] )
					);
				}

				await touch( 'touchEnd', [] );
			};
			// Where the map is: a marked corner moves with it and with its scale. A price label may also step aside.
			const readPlaces = () =>
				getShapes( page ).evaluateAll( ( shapes ) =>
					shapes.map( ( shape ) => {
						const box = shape.getBoundingClientRect();

						return [ Math.round( box.x ), Math.round( box.y ) ];
					} )
				);

			await region.evaluate( ( element ) =>
				element.scrollIntoView( { block: 'center' } )
			);
			const box = await region.boundingBox();
			const [ x, y ] = [ box.x + box.width / 2, box.y + box.height / 2 ];
			const swipe = () =>
				drag( [ [ x + 60, y + 200 ] ], [ [ x - 60, y + 200 ] ] );
			const pinch = () =>
				drag(
					[
						[ x - 30, y + 200 ],
						[ x + 30, y + 200 ],
					],
					[
						[ x - 150, y + 200 ],
						[ x + 150, y + 200 ],
					]
				);

			// The gesture is a real one: without a drawing it moves the map, which then searches again.
			await swipe();
			await expect.poll( () => polygons.length ).toBe( 2 );
			await expect( getNotice( page ) ).toHaveText( site.found );

			await getButton( page, site.draw ).tap();
			await page.touchscreen.tap( x - 100, y );
			await expect( getNotice( page ) ).toHaveText( site.points( 1 ) );
			const places = await readPlaces();
			const scrolled = await page.evaluate( () => window.scrollY );
			expect( places.length ).toBeGreaterThan( 0 );

			// One finger marks corners: it neither moves the map nor scrolls the page, and a swipe is no tap.
			await swipe();
			expect( await readPlaces() ).toEqual( places );
			expect( await page.evaluate( () => window.scrollY ) ).toBe(
				scrolled
			);
			await expect( getNotice( page ) ).toHaveText( site.points( 1 ) );

			// Two fingers still zoom the map, not the page, and the corner stays.
			await pinch();
			await expect.poll( readPlaces ).not.toEqual( places );
			expect(
				await page.evaluate( () => window.visualViewport.scale )
			).toBe( 1 );
			await expect( getNotice( page ) ).toHaveText( site.points( 1 ) );

			await page.touchscreen.tap( x + 100, y );
			await page.touchscreen.tap( x, y + 150 );
			await expect( getNotice( page ) ).toHaveText( site.points( 3 ) );
			expect( polygons ).toHaveLength( 2 );

			await getButton( page, site.done ).tap();
			await expect( getNotice( page ) ).toHaveText( site.foundInArea );
			expect( getRing( polygons.at( -1 ) ) ).toHaveLength( 4 );
		} );
	} );
}
