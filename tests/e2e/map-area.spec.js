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
		// A count under the name of the other search.
		mixedUp: [
			'Об’єктів у намальованій області: 3.',
			'Об’єктів у цій області: 2.',
		],
		failed: 'Не вдалося завантажити об’єкти.',
		retry: 'Спробувати ще раз',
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
		mixedUp: [
			'Properties in the drawn area: 3.',
			'Properties in this area: 2.',
		],
		failed: 'The properties could not be loaded.',
		retry: 'Try again',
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

// Three properties near the centre of Kyiv, as the search answers for the fields of a marker.
const ITEMS = [
	[ 85400, 50.4501, 30.5234 ],
	[ 1240000, 50.47, 30.56 ],
	[ 120000, 50.43, 30.49 ],
].map( ( [ price, latitude, longitude ], index ) => ( {
	id: 9001 + index,
	link: `/property/stub-${ index + 1 }/`,
	title: `Stub ${ index + 1 }`,
	price,
	latitude,
	longitude,
} ) );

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
 * @param {(number: number) => Object}      answer Returns what differs for the number of a request, from 0: { status, delay }.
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
		const { status = 200, delay = 0 } = answer(
			polygons.push( polygon ) - 1
		);
		const items = isRing( polygon ) ? ITEMS.slice( 0, 2 ) : ITEMS;

		if ( delay ) {
			await new Promise( ( resolve ) => setTimeout( resolve, delay ) );
		}

		// The page may have cancelled the request by now.
		await route
			.fulfill( {
				status,
				json: items,
				headers: { 'X-WP-Total': String( items.length ) },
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
			await expect( getNotice( page ) ).toHaveText( site.points( 1 ) );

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

			// Shift and a drag do not zoom into a box: the release is one more corner.
			const box = await getRegion( page ).boundingBox();
			await page.keyboard.down( 'Shift' );
			await page.mouse.move( box.x + 150, box.y + 250 );
			await page.mouse.down();
			await page.mouse.move( box.x + 250, box.y + 350, { steps: 5 } );
			await page.mouse.up();
			await page.keyboard.up( 'Shift' );
			await expect( getNotice( page ) ).toHaveText( site.points( 4 ) );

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
	} ) => {
		const polygons = await open( page );
		const region = getRegion( page );
		const draw = getButton( page, site.draw );

		await draw.focus();
		await page.keyboard.press( 'Enter' );
		await expect( draw ).toHaveAttribute( 'aria-pressed', 'true' );
		await expect( draw ).toBeFocused();

		// Enter marks the centre of the map, the arrow keys move the map under it.
		await region.focus();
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

		await getButton( page, site.done ).focus();
		await page.keyboard.press( 'Enter' );
		await expect( getNotice( page ) ).toHaveText( site.foundInArea );
		await expect( draw ).toBeFocused();

		const ring = getRing( polygons.at( -1 ) );
		expect( ring ).toHaveLength( 4 );
		// East of the first corner, then south of the second.
		expect( ring[ 1 ][ 1 ] ).toBeGreaterThan( ring[ 0 ][ 1 ] );
		expect( ring[ 1 ][ 0 ] ).toBeCloseTo( ring[ 0 ][ 0 ], 3 );
		expect( ring[ 2 ][ 0 ] ).toBeLessThan( ring[ 1 ][ 0 ] );

		// Escape on the map leaves the focus there.
		await draw.press( 'Enter' );
		await region.focus();
		await page.keyboard.press( 'Escape' );
		await expect( draw ).toHaveAttribute( 'aria-pressed', 'false' );
		await expect( region ).toBeFocused();

		const count = polygons.length;
		await getButton( page, site.clear ).focus();
		await page.keyboard.press( 'Enter' );
		await expect( getNotice( page ) ).toHaveText( site.found );
		await expect( draw ).toBeFocused();
		// A move of the map just before does not repeat the request.
		await expectNoRequest( page, polygons, count + 1 );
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
				window.mbreNotices.push( element.textContent )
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
			number === 1 ? { status: 500 } : {}
		);
		const retry = getButton( page, site.retry );

		await getRegion( page ).focus();
		await page.keyboard.press( 'ArrowRight' );
		await expect( getNotice( page ) ).toHaveText( site.failed );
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
			`${ site.tooFew } ${ site.failed }`
		);
		await expect( retry ).toBeVisible();
		expect( polygons ).toHaveLength( 2 );

		await retry.click();
		await expect( getNotice( page ) ).toHaveText( site.found );
		await expect( retry ).toBeHidden();
	} );

	test.describe( 'on a phone', () => {
		test.use( { viewport: { width: 375, height: 800 }, hasTouch: true } );

		test( `an area is drawn on the map of ${ path } with a finger`, async ( {
			page,
		} ) => {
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

			for ( const [ x, y ] of [
				[ -100, -60 ],
				[ 100, -60 ],
				[ 0, 120 ],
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
	} );
}
