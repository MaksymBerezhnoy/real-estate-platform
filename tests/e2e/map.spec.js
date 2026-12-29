import { expect, test } from './fixtures.js';

// A transparent pixel instead of every tile: the test does not depend on the tile server.
const TILE = Buffer.from(
	'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
	'base64'
);

const SITES = [
	{
		home: '/',
		path: '/map/',
		translation: '/en/map-search/',
		language: 'uk',
		title: 'Пошук на карті',
		map: 'Карта',
		list: 'Об’єкти на карті',
		catalog: [ 'Показати списком', '/properties/' ],
		footer: 'Пошук на карті',
		other: 'EN, English',
		zoomOut: 'Віддалити',
		library: 'JavaScript-бібліотека для інтерактивних карт',
		prices: [ '$85 тис.', '$1,2 млн', '$120 тис.' ],
		found: 'Об’єктів у цій області: 3.',
		capped: 'Об’єктів у цій області: 8 343, показано 3. Наблизьте карту, щоб побачити інші.',
		none: 'У цій області немає об’єктів. Пересуньте карту або віддаліть її.',
		failed: 'Не вдалося завантажити об’єкти.',
		retry: 'Спробувати ще раз',
	},
	{
		home: '/en/',
		path: '/en/map-search/',
		translation: '/map/',
		language: 'en',
		title: 'Map search',
		map: 'Map',
		list: 'Properties on the map',
		catalog: [ 'Show as a list', '/en/properties/' ],
		footer: 'Map search',
		other: 'UA, Українська',
		zoomOut: 'Zoom out',
		library: 'A JavaScript library for interactive maps',
		prices: [ '$85K', '$1.2M', '$120K' ],
		found: 'Properties in this area: 3.',
		capped: 'Properties in this area: 8,343, 3 shown. Zoom in to see the others.',
		none: 'No properties in this area. Move the map or zoom out.',
		failed: 'The properties could not be loaded.',
		retry: 'Try again',
	},
];

// The box of the search: no request of the map may leave it.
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

/**
 * Answers the tiles and the search of the map instead of the servers.
 *
 * @param {import('@playwright/test').Page} page   Page.
 * @param {(number: number) => Object}      answer Returns the answer for the number of a request, from 0: { items, total, status, delay }.
 * @return {Promise<URL[]>} The addresses of the requests of the search, filled as they come.
 */
const stubMap = async ( page, answer = () => ( {} ) ) => {
	const requests = [];

	await page.route( /tile\.openstreetmap\.org/, ( route ) =>
		route.fulfill( { contentType: 'image/png', body: TILE } )
	);
	await page.route( /mbre\/v1\/properties/, async ( route ) => {
		const {
			items = ITEMS,
			total = items.length,
			status = 200,
			delay = 0,
		} = answer( requests.push( new URL( route.request().url() ) ) - 1 );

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

	return requests;
};

const getCorners = ( url ) => {
	const numbers = url.searchParams
		.get( 'polygon' )
		.split( ',' )
		.map( Number );

	return [ 0, 2, 4, 6 ].map( ( index ) => [
		numbers[ index ],
		numbers[ index + 1 ],
	] );
};

for ( const site of SITES ) {
	const { path, language, prices } = site;
	const names = prices.map(
		( price, index ) => `${ price }, Stub ${ index + 1 }`
	);
	const getRegion = ( page ) =>
		page.getByRole( 'region', { name: site.map, exact: true } );
	const getMarker = ( page, index ) =>
		getRegion( page ).getByRole( 'link', {
			name: names[ index ],
			exact: true,
		} );

	test( `the map of ${ path } shows the properties of its area as prices`, async ( {
		page,
	} ) => {
		const consoleErrors = [];
		page.on( 'console', ( message ) => {
			if (
				message.type() === 'error' &&
				! message.text().startsWith( 'Prefetch request denied' )
			) {
				consoleErrors.push( message.text() );
			}
		} );
		// The arrow keys move the map at once.
		await page.emulateMedia( { reducedMotion: 'reduce' } );
		const requests = await stubMap( page, ( number ) =>
			number === 0 ? {} : { total: 8343 }
		);

		await page.goto( path );
		const region = getRegion( page );

		await test.step( 'a marker is a link to the property, named by its price and title', async () => {
			for ( const [ index, item ] of ITEMS.entries() ) {
				const marker = getMarker( page, index );
				await expect( marker ).toBeVisible();
				await expect( marker ).toHaveAttribute( 'href', item.link );
			}

			await expect(
				region.locator( 'a[href*="/property/"]' )
			).toHaveCount( ITEMS.length );
			await expect(
				page.getByText( site.found, { exact: true } )
			).toBeVisible();
			await expect( region ).toHaveAttribute( 'aria-busy', 'false' );
		} );

		await test.step( 'the request is the visible area, inside the box of the search', async () => {
			expect( requests ).toHaveLength( 1 );
			const { searchParams } = requests[ 0 ];
			expect( searchParams.get( 'per_page' ) ).toBe( '50' );
			expect( searchParams.get( 'lang' ) ).toBe( language );
			expect( searchParams.get( '_fields' ) ).toBe(
				'id,link,title,price,latitude,longitude'
			);

			const corners = getCorners( requests[ 0 ] );
			for ( const [ latitude, longitude ] of corners ) {
				expect( latitude ).toBeGreaterThanOrEqual( BOX.south );
				expect( latitude ).toBeLessThanOrEqual( BOX.north );
				expect( longitude ).toBeGreaterThanOrEqual( BOX.west );
				expect( longitude ).toBeLessThanOrEqual( BOX.east );
			}
			// South-west, south-east, north-east, north-west around the centre of Kyiv.
			expect( corners[ 0 ][ 0 ] ).toBeLessThan( 50.45 );
			expect( corners[ 2 ][ 0 ] ).toBeGreaterThan( 50.45 );
			expect( corners[ 0 ][ 1 ] ).toBeLessThan( 30.52 );
			expect( corners[ 2 ][ 1 ] ).toBeGreaterThan( 30.52 );
		} );

		await test.step( 'the pointer and the focus select a marker', async () => {
			const first = getMarker( page, 0 );
			const second = getMarker( page, 1 );
			const selected = /mbre-property-map__marker--selected/;

			await first.hover();
			await expect( first ).toHaveClass( selected );
			await expect( second ).not.toHaveClass( selected );

			await second.focus();
			await expect( second ).toBeFocused();
			await expect( second ).toHaveClass( selected );

			await page.mouse.move( 0, 0 );
			await second.blur();
			await expect( first ).not.toHaveClass( selected );
			await expect( second ).not.toHaveClass( selected );
		} );

		await test.step( 'several moves of the map make one request, and the text says how many more there are', async () => {
			await region.focus();
			await page.keyboard.press( 'ArrowRight' );
			await page.keyboard.press( 'ArrowRight' );
			await page.keyboard.press( 'ArrowDown' );

			await expect(
				page.getByText( site.capped, { exact: true } )
			).toBeVisible();
			// Nothing else is on its way.
			await page.waitForTimeout( 1000 );
			expect( requests ).toHaveLength( 2 );
			expect( getCorners( requests[ 1 ] ) ).not.toEqual(
				getCorners( requests[ 0 ] )
			);
			await expect( getMarker( page, 0 ) ).toBeVisible();
		} );

		await test.step( 'the credit of the library is in the language of the page', async () => {
			await expect(
				region.getByRole( 'link', { name: 'Leaflet', exact: true } )
			).toHaveAttribute( 'title', site.library );
		} );

		expect( consoleErrors ).toEqual( [] );
	} );

	test( `the map of ${ path } stays inside the box of the search`, async ( {
		page,
	} ) => {
		await page.emulateMedia( { reducedMotion: 'reduce' } );
		const requests = await stubMap( page );

		await page.goto( path );
		const region = getRegion( page );
		await expect( getMarker( page, 0 ) ).toBeVisible();

		const zoomOut = region.getByRole( 'button', {
			name: site.zoomOut,
			exact: true,
		} );

		for ( const button of await region.getByRole( 'button' ).all() ) {
			const box = await button.boundingBox();
			expect( Math.round( box.width ) ).toBe( 44 );
			expect( Math.round( box.height ) ).toBe( 44 );
		}

		// The lowest zoom depends on the size of the map; it is never far from the first one.
		for ( let step = 0; step < 6; step++ ) {
			if (
				( await zoomOut.getAttribute( 'aria-disabled' ) ) === 'true'
			) {
				break;
			}

			await zoomOut.click();
		}

		await expect( zoomOut ).toHaveAttribute( 'aria-disabled', 'true' );

		// The zoom is the lowest one now, and the map is in the middle of the box.
		await page.waitForTimeout( 800 );
		const getSpans = ( url ) => {
			const corners = getCorners( url );

			return [
				corners[ 2 ][ 0 ] - corners[ 0 ][ 0 ],
				corners[ 2 ][ 1 ] - corners[ 0 ][ 1 ],
			];
		};
		const middle = getSpans( requests.at( -1 ) );

		// As far as the keyboard takes the map in each direction.
		await region.focus();
		for ( const key of [
			'ArrowLeft',
			'ArrowUp',
			'ArrowRight',
			'ArrowDown',
		] ) {
			const before = requests.length;

			for ( let step = 0; step < 12; step++ ) {
				await page.keyboard.press( key );
			}

			await expect.poll( () => requests.length ).toBe( before + 1 );

			// A map that could leave the box would send what is left of its view: a smaller area.
			const [ latitudes, longitudes ] = getSpans( requests.at( -1 ) );
			expect( longitudes ).toBeCloseTo( middle[ 1 ], 3 );
			// The same height in pixels is fewer degrees further north.
			expect( latitudes / middle[ 0 ] ).toBeGreaterThan( 0.95 );
			expect( latitudes / middle[ 0 ] ).toBeLessThan( 1.05 );

			// At the edge the map does not move, and what it shows is not asked for again.
			for ( let step = 0; step < 3; step++ ) {
				await page.keyboard.press( key );
				await page.waitForTimeout( 450 );
			}

			expect( requests ).toHaveLength( before + 1 );
		}

		for ( const url of requests ) {
			for ( const [ latitude, longitude ] of getCorners( url ) ) {
				expect( latitude ).toBeGreaterThanOrEqual( BOX.south );
				expect( latitude ).toBeLessThanOrEqual( BOX.north );
				expect( longitude ).toBeGreaterThanOrEqual( BOX.west );
				expect( longitude ).toBeLessThanOrEqual( BOX.east );
			}
		}
	} );

	test( `the map of ${ path } takes the focus of a marker that leaves it`, async ( {
		page,
	} ) => {
		await page.emulateMedia( { reducedMotion: 'reduce' } );
		// The second answer has no first property, the third one has it again.
		const requests = await stubMap( page, ( number ) =>
			number === 1 ? { items: ITEMS.slice( 1 ) } : {}
		);

		await page.goto( path );
		const region = getRegion( page );
		const marker = getMarker( page, 0 );
		const selected = /mbre-property-map__marker--selected/;

		await marker.focus();
		await expect( marker ).toHaveClass( selected );

		// The wheel zooms the map and leaves the focus where it is. A corner without markers and buttons,
		// on the screen: the bottom of the map is below it.
		await region.scrollIntoViewIfNeeded();
		const box = await region.boundingBox();
		await page.mouse.move( box.x + box.width - 40, box.y + 40 );
		await page.mouse.wheel( 0, -400 );

		await expect( marker ).toHaveCount( 0 );
		await expect( region ).toBeFocused();
		await expect( getMarker( page, 1 ) ).toBeVisible();

		await page.mouse.wheel( 0, 400 );
		await expect( marker ).toBeVisible();
		await expect( marker ).not.toHaveClass( selected );
		await expect( region ).toBeFocused();
		expect( requests ).toHaveLength( 3 );
	} );

	test( `the map of ${ path } keeps the newest answer and offers to repeat a failed one`, async ( {
		page,
	} ) => {
		await page.emulateMedia( { reducedMotion: 'reduce' } );
		// The first answer is late and would come after the second one; the third request fails.
		const answers = [
			{ items: ITEMS.slice( 0, 1 ), delay: 3000 },
			{ items: ITEMS.slice( 1, 2 ) },
			{ status: 500 },
			{ items: [] },
		];
		const requests = await stubMap(
			page,
			( number ) => answers[ number ] ?? {}
		);

		await page.goto( path );
		const region = getRegion( page );
		await expect( region.locator( '.leaflet-map-pane' ) ).toBeAttached();
		await expect.poll( () => requests.length ).toBe( 1 );

		await region.focus();
		await page.keyboard.press( 'ArrowRight' );
		await expect( getMarker( page, 1 ) ).toBeVisible();
		await page.waitForTimeout( 3500 );
		await expect( getMarker( page, 1 ) ).toBeVisible();
		await expect( getMarker( page, 0 ) ).toHaveCount( 0 );

		const retry = page.getByRole( 'button', {
			name: site.retry,
			exact: true,
		} );
		await expect( retry ).toBeHidden();

		await page.keyboard.press( 'ArrowLeft' );
		await expect(
			page.getByText( site.failed, { exact: true } )
		).toBeVisible();
		await expect( retry ).toBeVisible();
		// The markers of the last answer stay.
		await expect( getMarker( page, 1 ) ).toBeVisible();

		// From the keyboard: the button hides, and the focus must not be lost with it.
		await retry.focus();
		await page.keyboard.press( 'Enter' );
		await expect( region ).toBeFocused();
		await expect(
			page.getByText( site.none, { exact: true } )
		).toBeVisible();
		await expect( retry ).toBeHidden();
		await expect( region.locator( 'a[href*="/property/"]' ) ).toHaveCount(
			0
		);
		expect( requests ).toHaveLength( 4 );
	} );

	test( `the map of ${ path } has its markers on a phone, on a wide screen and with the real search`, async ( {
		page,
	} ) => {
		await page.setViewportSize( { width: 375, height: 800 } );
		const requests = await stubMap( page );
		await page.goto( path );
		await expect( getMarker( page, 0 ) ).toBeVisible();
		expect(
			await page.evaluate(
				() =>
					document.documentElement.scrollWidth -
					document.documentElement.clientWidth
			)
		).toBeLessThanOrEqual( 0 );

		// A wide map starts closer than the others, and still asks once.
		await page.setViewportSize( { width: 2560, height: 1400 } );
		requests.length = 0;
		await page.reload();
		await expect( getMarker( page, 0 ) ).toBeVisible();
		await page.waitForTimeout( 1000 );
		expect( requests ).toHaveLength( 1 );

		// The search of the site itself accepts the request of the map.
		await page.unroute( /mbre\/v1\/properties/ );
		const [ response ] = await Promise.all( [
			page.waitForResponse( /mbre\/v1\/properties/ ),
			page.reload(),
		] );
		expect( response.status() ).toBe( 200 );
		expect( response.headers() ).toHaveProperty( 'x-wp-total' );
	} );
}

for ( const site of SITES ) {
	const { path, translation, language, title, map, list } = site;

	test( `the map search page ${ path } shows the map in its language`, async ( {
		page,
	} ) => {
		const consoleErrors = [];
		page.on( 'console', ( message ) => {
			// WebKit says so about the speculation rules of WordPress on a site without HTTPS, as in CI.
			if (
				message.type() === 'error' &&
				! message.text().startsWith( 'Prefetch request denied' )
			) {
				consoleErrors.push( message.text() );
			}
		} );
		await page.route( /tile\.openstreetmap\.org/, ( route ) =>
			route.fulfill( { contentType: 'image/png', body: TILE } )
		);

		await page.goto( site.home );
		await page
			.getByRole( 'contentinfo' )
			.getByRole( 'link', { name: site.footer, exact: true } )
			.click();
		await expect( page ).toHaveURL( path );

		await test.step( 'the title, the language and the tags for search engines', async () => {
			await expect( page.locator( 'html' ) ).toHaveAttribute(
				'lang',
				new RegExp( `^${ language }\\b` )
			);
			await expect( page ).toHaveTitle( new RegExp( `^${ title }` ) );
			await expect(
				page.getByRole( 'heading', { level: 1 } )
			).toHaveText( [ title ] );

			const address = ( url ) => new URL( url, page.url() ).pathname;
			const head = page.locator( 'head' );
			expect(
				address(
					await head
						.locator( 'link[rel="canonical"]' )
						.getAttribute( 'href' )
				)
			).toBe( path );
			const alternates = await head
				.locator( 'link[rel="alternate"][hreflang]' )
				.evaluateAll( ( links ) =>
					links.map( ( link ) => [ link.hreflang, link.href ] )
				);
			expect(
				Object.fromEntries(
					alternates.map( ( [ code, url ] ) => [
						code.slice( 0, 2 ),
						address( url ),
					] )
				)
			).toMatchObject( {
				[ language ]: path,
				[ language === 'uk' ? 'en' : 'uk' ]: translation,
			} );
			await expect(
				head.locator( 'meta[name="robots"][content*="noindex"]' )
			).toHaveCount( 0 );
			await expect(
				head.locator( 'meta[name="description"]' )
			).toHaveAttribute( 'content', /Ки[єї]в|Kyiv/ );
		} );

		const region = page.getByRole( 'region', { name: map, exact: true } );

		await test.step( 'the map and the column of the list', async () => {
			await expect( region ).toBeVisible();
			// Leaflet has built the map inside the element.
			await expect(
				region.locator( '.leaflet-map-pane' )
			).toBeAttached();
			await expect(
				page.getByRole( 'complementary', { name: list, exact: true } )
			).toBeVisible();

			const link = page
				.getByRole( 'main' )
				.getByRole( 'link', { name: site.catalog[ 0 ], exact: true } );
			await expect( link ).toHaveAttribute(
				'href',
				new RegExp( `${ site.catalog[ 1 ] }$` )
			);
		} );

		for ( const width of [ 1440, 768, 375 ] ) {
			await test.step( `the map starts at ${ width } px, and nothing is wider`, async () => {
				await page.setViewportSize( { width, height: 900 } );
				// A new load: the map is built at this width, not resized to it.
				await page.reload();
				await expect( region ).toBeVisible();
				await expect(
					region.locator( '.leaflet-map-pane' )
				).toBeAttached();

				const sideScroll = await page.evaluate(
					() =>
						document.documentElement.scrollWidth -
						document.documentElement.clientWidth
				);
				expect( sideScroll ).toBeLessThanOrEqual( 0 );

				const box = await region.boundingBox();
				expect( box.x ).toBeGreaterThanOrEqual( 0 );
				expect( box.x + box.width ).toBeLessThanOrEqual( width );
				expect( box.height ).toBeGreaterThan( 0 );
			} );
		}

		await test.step( 'the switcher leads to the translation', async () => {
			await page.setViewportSize( { width: 1440, height: 900 } );
			await page
				.getByRole( 'banner' )
				.getByRole( 'link', { name: site.other, exact: true } )
				.click();
			await expect( page ).toHaveURL( translation );
			await expect(
				page.getByRole( 'heading', { level: 1 } )
			).toHaveCount( 1 );
		} );

		expect( consoleErrors ).toEqual( [] );
	} );
}
