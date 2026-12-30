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
		cards: 'Об’єкти в цій області',
		waiting: 'Завантаження об’єктів…',
		showAll: 'Показати всі 50',
		area: ' м²',
		catalog: [ 'Показати списком', '/properties/' ],
		footer: 'Пошук на карті',
		other: 'EN, English',
		zoomOut: 'Віддалити',
		library: 'JavaScript-бібліотека для інтерактивних карт',
		prices: [ '$85 тис.', '$1,2 млн', '$120 тис.' ],
		found: 'Об’єктів у цій області: 3.',
		capped: 'Об’єктів у цій області: 8 343, на карті показано 3. Наблизьте карту, щоб побачити інші.',
		none: 'У цій області немає об’єктів. Пересуньте карту або віддаліть її.',
		failed: 'Не вдалося завантажити об’єкти.',
		failedKept:
			'Не вдалося завантажити об’єкти цієї області. На карті залишилися попередні.',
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
		cards: 'Properties in this area',
		waiting: 'Loading the properties…',
		showAll: 'Show all 50',
		area: ' m²',
		catalog: [ 'Show as a list', '/en/properties/' ],
		footer: 'Map search',
		other: 'UA, Українська',
		zoomOut: 'Zoom out',
		library: 'A JavaScript library for interactive maps',
		prices: [ '$85K', '$1.2M', '$120K' ],
		found: 'Properties in this area: 3.',
		capped: 'Properties in this area: 8,343, 3 shown on the map. Zoom in to see the others.',
		none: 'No properties in this area. Move the map or zoom out.',
		failed: 'The properties could not be loaded.',
		failedKept:
			'The properties of this area could not be loaded. The map still shows the previous ones.',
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

// The card of a property as the search returns it in "card_html", without the photo and the facts.
const getCard = ( { link, title, price }, more = '' ) =>
	`<article class="mbre-property-card mbre-property-card--row wp-block-mbre-property-card"><h2 class="mbre-property-card__title"><a class="mbre-property-card__link" href="${ link }"><span class="screen-reader-text">${ title }</span></a></h2><div class="mbre-property-card__body"><p class="mbre-property-card__row"><span class="mbre-property-card__price">$${ price }</span></p>${ more }</div></article>`;

// The same three properties with their cards.
const CARDS = ITEMS.map( ( item ) => ( {
	...item,
	card_html: getCard( item ),
} ) );

/*
 * A card that tries to run a script in five ways, the last one an animation that writes the address
 * of a link after the page was checked. The search escapes what it prints, and the list does not
 * rely on that: it copies only what a card consists of.
 */
const HOSTILE = {
	id: 9004,
	link: '/property/stub-4/',
	title: 'Stub 4',
	price: 85400,
	latitude: 50.44,
	longitude: 30.54,
};
HOSTILE.card_html = getCard(
	HOSTILE,
	`<script>window.mbreRan = 'script';</script><img alt="" src="data:image/png;base64,${ TILE.toString(
		'base64'
	) }" onload="window.mbreRan = 'onload';"><a href="jav&#x09;ascript:window.mbreRan='address'" style="color: red">Trap</a><iframe srcdoc="<script>parent.mbreRan = 'frame';</script>"></iframe><svg width="40" height="40" viewBox="0 0 40 40"><a><animate attributeName="href" values="#;javascript:window.mbreRan='animate'"/><rect width="40" height="40"/></a></svg>`
);

/*
 * Fifty properties with cards, more than a list beside the map shows at once: a grid around the
 * centre of Kyiv and the last one apart from it, where no other marker lies over its own.
 */
const MANY = Array.from( { length: 50 }, ( _, index ) => {
	const item = {
		id: 9101 + index,
		link: `/property/many-${ index + 1 }/`,
		title: `Many ${ index + 1 }`,
		price: 50000 + 1000 * index,
		latitude:
			index === 49 ? 50.52 : 50.41 + 0.02 * Math.floor( index / 10 ),
		longitude: index === 49 ? 30.62 : 30.43 + 0.02 * ( index % 10 ),
	};

	return { ...item, card_html: getCard( item ) };
} );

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

/*
 * Fifty properties of the area of a request: one at each edge, under the zoom buttons, over the credit
 * and beside the zoom buttons, a crowd in the middle, some all over the map, and three at one address.
 * Newest first, as the search answers. The width of the map is in px.
 */
const getCrowd = ( url, mapWidth ) => {
	const corners = getCorners( url );
	const [ south, west ] = corners[ 0 ];
	const [ north, east ] = corners[ 2 ];
	// Parts of the width from the left and of the height from the top.
	const places = [
		[ 0.005, 0.5 ],
		[ 0.995, 0.5 ],
		[ 0.5, 0.005 ],
		[ 0.2, 0.995 ],
		[ 0.04, 0.08 ],
		[ 0.9, 0.99 ],
		[ 60 / mapWidth, 0.08 ],
	];

	for ( let index = 0; index < 30; index++ ) {
		const radius = 0.12 * Math.sqrt( index / 30 );
		places.push( [
			0.5 + radius * Math.cos( index * 2.4 ),
			0.5 + radius * Math.sin( index * 2.4 ),
		] );
	}

	for ( let index = 1; index <= 11; index++ ) {
		places.push( [
			0.1 + 0.8 * ( ( index * 0.618 ) % 1 ),
			0.1 + 0.8 * ( ( index * 0.381 ) % 1 ),
		] );
	}

	// The same address twice more, and the house next to it, 2 px away.
	const [ lastX, lastY ] = places.at( -1 );
	places.push( [ lastX, lastY ], [ lastX + 2 / mapWidth, lastY ] );

	return places.map( ( [ left, top ], index ) => ( {
		id: 9101 + index,
		link: `/property/stub-${ index + 1 }/`,
		title: `Stub ${ index + 1 }`,
		price: 60000 + index * 37000,
		latitude: north - top * ( north - south ),
		longitude: west + left * ( east - west ),
	} ) );
};

// In px: a price label is 32 high and a point 14; the labels keep 8 from the edge of the map and 4 from each other.
const LABEL_HEIGHT = 30;
const LABEL_PADDING = 8;
const LABEL_GAP = 4;
const POINT_SIZE = 14;

// The markers of getCrowd() at the edges and beside the zoom buttons, and the three in one place.
const EDGE_MARKERS = [ 0, 1, 2, 3, 6 ];
const SAME_ADDRESS = [ 47, 48, 49 ];

/*
 * Measures the map: its size, the boxes of its controls and of its markers, all from the corner of the map.
 * With "isFocusing" every marker gets the focus before it is measured.
 */
const readMap = ( region, isFocusing = false ) =>
	region.evaluate( async ( element, focuses ) => {
		const frame = element.getBoundingClientRect();
		const left = frame.left + element.clientLeft;
		const top = frame.top + element.clientTop;
		const getBox = ( node ) => {
			const box = node.getBoundingClientRect();

			return {
				left: box.left - left,
				top: box.top - top,
				right: box.right - left,
				bottom: box.bottom - top,
			};
		};

		const markers = [];

		for ( const node of element.querySelectorAll(
			'a[href*="/property/"]'
		) ) {
			if ( focuses ) {
				node.focus( { preventScroll: true } );

				// The page draws the selection in the next frame, not inside the event.
				for (
					let tries = 0;
					tries < 50 && node.offsetHeight < focuses;
					tries++
				) {
					await new Promise( ( resolve ) =>
						setTimeout( resolve, 10 )
					);
				}
			}

			const box = node.getBoundingClientRect();
			const above = node.ownerDocument.elementFromPoint(
				box.left + box.width / 2,
				box.top + box.height / 2
			);

			markers.push( {
				...getBox( node ),
				href: node.getAttribute( 'href' ),
				name: node.getAttribute( 'aria-label' ),
				hasFocus: node === node.ownerDocument.activeElement,
				// Nothing lies over its middle.
				isOnTop: node === above,
				// The marker that lies over its middle, if one does.
				under:
					node === above
						? null
						: ( above?.closest( 'a' )?.getAttribute( 'href' ) ??
							null ),
			} );
		}

		return {
			// The corner of the map on the screen.
			x: left,
			y: top,
			width: element.clientWidth,
			height: element.clientHeight,
			controls: Array.from(
				element.querySelectorAll( '.leaflet-control' ),
				getBox
			),
			markers,
		};
	}, isFocusing && LABEL_HEIGHT );

const toBox = ( { x, y, width, height } ) => ( {
	left: x,
	top: y,
	right: x + width,
	bottom: y + height,
} );
const isLabel = ( box ) => box.bottom - box.top >= LABEL_HEIGHT;
const areApart = ( one, other, gap ) =>
	one.right + gap <= other.left ||
	other.right + gap <= one.left ||
	one.bottom + gap <= other.top ||
	other.bottom + gap <= one.top;

// Half a pixel of rounding is allowed.
const expectReadable = ( { width, height, controls }, labels, gap ) => {
	for ( const [ index, label ] of labels.entries() ) {
		expect( label.left ).toBeGreaterThanOrEqual( LABEL_PADDING - 0.5 );
		expect( label.top ).toBeGreaterThanOrEqual( LABEL_PADDING - 0.5 );
		expect( label.right ).toBeLessThanOrEqual(
			width - LABEL_PADDING + 0.5
		);
		expect( label.bottom ).toBeLessThanOrEqual(
			height - LABEL_PADDING + 0.5
		);

		for ( const control of controls ) {
			expect(
				areApart( label, control, LABEL_GAP - 0.5 ),
				`${ label.name } is clear of the controls`
			).toBe( true );
		}

		if ( gap === null ) {
			continue;
		}

		for ( const other of labels.slice( index + 1 ) ) {
			expect(
				areApart( label, other, gap - 0.5 ),
				`${ label.name } and ${ other.name } do not touch`
			).toBe( true );
		}
	}
};

// A point of the screen on a marker and on the map: a marker at an edge is partly outside.
const getTarget = ( map, marker ) => [
	map.x +
		Math.min(
			Math.max( ( marker.left + marker.right ) / 2, 2 ),
			map.width - 2
		),
	map.y +
		Math.min(
			Math.max( ( marker.top + marker.bottom ) / 2, 2 ),
			map.height - 2
		),
];

/*
 * Watches a marker for a while. Returns how many times it stopped being selected and whether it is
 * selected at the end.
 */
const watchSelection = ( link, time = 700 ) =>
	link.evaluate( async ( node, wait ) => {
		const isSelected = () =>
			node.classList.contains( 'mbre-property-map__marker--selected' );
		let was = isSelected();
		let losses = 0;
		const observer = new window.MutationObserver( () => {
			losses += was && ! isSelected() ? 1 : 0;
			was = isSelected();
		} );

		observer.observe( node, {
			attributes: true,
			attributeFilter: [ 'class' ],
		} );
		await new Promise( ( resolve ) => setTimeout( resolve, wait ) );
		observer.disconnect();

		return { losses, isSelected: isSelected() };
	}, time );

/*
 * Presses a marker as a script would and says whether the link refused to open. The link has no
 * address meanwhile, so the press never leaves the page. Without a type of pointer there is no
 * press before the click; "isCancelled" ends the press as a drag of the map by a finger does.
 */
const isClickRefused = ( link, pointerType, isCancelled = false ) =>
	link.evaluate(
		( node, [ type, cancels ] ) => {
			const box = node.getBoundingClientRect();
			const position = {
				cancelable: true,
				clientX: box.left + box.width / 2,
				clientY: box.top + box.height / 2,
			};
			const href = node.getAttribute( 'href' );
			node.removeAttribute( 'href' );

			if ( type ) {
				node.dispatchEvent(
					new window.PointerEvent( 'pointerdown', {
						...position,
						pointerType: type,
					} )
				);
			}

			if ( cancels ) {
				node.dispatchEvent(
					new window.PointerEvent( 'pointercancel', {
						pointerType: type,
					} )
				);
			}

			const isRefused = ! node.dispatchEvent(
				new window.MouseEvent( 'click', {
					...position,
					bubbles: true,
					detail: 1,
				} )
			);
			node.setAttribute( 'href', href );

			return isRefused;
		},
		[ pointerType, isCancelled ]
	);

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
			// The cards of the list come with the markers, in the one request.
			expect( searchParams.get( '_fields' ) ).toBe(
				'id,link,title,price,latitude,longitude,card_html'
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

		await test.step( 'the zoom buttons come before the markers for the Tab key', async () => {
			const stops = await region
				.locator( 'a[href], button' )
				.evaluateAll( ( nodes ) =>
					nodes.map( ( node ) => {
						if ( node.matches( '[href*="/property/"]' ) ) {
							return 'marker';
						}

						return node.getAttribute( 'role' ) === 'button'
							? 'button'
							: 'credit';
					} )
				);

			expect(
				stops.filter( ( stop ) => stop === 'button' )
			).toHaveLength( 2 );
			expect( stops.indexOf( 'marker' ) ).toBeGreaterThan(
				stops.lastIndexOf( 'button' )
			);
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
			{ status: 500 },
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
		// The markers of the last answer stay, and the text says so.
		await expect(
			page.getByText( site.failedKept, { exact: true } )
		).toBeVisible();
		await expect( retry ).toBeVisible();
		await expect( getMarker( page, 1 ) ).toBeVisible();
		expect( ( await retry.boundingBox() ).height ).toBeGreaterThanOrEqual(
			44
		);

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

		// A failure with nothing on the map says only that.
		await page.keyboard.press( 'ArrowRight' );
		await expect(
			page.getByText( site.failed, { exact: true } )
		).toBeVisible();

		// The button also hides when the map moves another way: the wheel leaves the focus where it is.
		await retry.focus();
		await region.scrollIntoViewIfNeeded();
		const box = await region.boundingBox();
		await page.mouse.move( box.x + box.width - 40, box.y + 40 );
		await page.mouse.wheel( 0, -400 );
		await expect( getMarker( page, 0 ) ).toBeVisible();
		await expect( retry ).toBeHidden();
		await expect( region ).toBeFocused();
		expect( requests ).toHaveLength( 6 );
	} );

	// The width of the screen, its height, the width of the map and the least number of price labels.
	for ( const [ width, height, mapWidth, leastLabels ] of [
		[ 1280, 1100, 826, 6 ],
		[ 375, 800, 325, 4 ],
	] ) {
		test( `the map of ${ path } keeps a crowd of markers readable at ${ width } px`, async ( {
			page,
		} ) => {
			await page.emulateMedia( { reducedMotion: 'reduce' } );
			await page.setViewportSize( { width, height } );
			await page.route( /\/property\/stub-\d+\/$/, ( route ) =>
				route.fulfill( { contentType: 'text/html', body: 'Stub' } )
			);
			// The same properties for every area: a property does not move.
			let crowd = null;
			const requests = await stubMap( page, ( number ) => {
				crowd ??= getCrowd( requests[ number ], mapWidth );

				return { items: crowd, total: 8343 };
			} );

			await page.goto( path );
			const region = getRegion( page );
			const markers = region.locator( 'a[href*="/property/"]' );
			await expect( markers ).toHaveCount( 50 );
			await region.scrollIntoViewIfNeeded();

			await test.step( 'no two price labels touch, and none leaves the map or lies under a control', async () => {
				const map = await readMap( region );
				const labels = map.markers.filter( isLabel );

				// The crowd does not fit.
				expect( labels.length ).toBeGreaterThanOrEqual( leastLabels );
				expect( labels.length ).toBeLessThan( 50 );
				expectReadable( map, labels, LABEL_GAP );

				// A point may lie under another point, also the one beside a label, never under a label.
				for ( const marker of map.markers ) {
					const middle = [
						( marker.left + marker.right ) / 2,
						( marker.top + marker.bottom ) / 2,
					];

					expect(
						labels.some(
							( label ) =>
								label.href === marker.under &&
								label.left < middle[ 0 ] &&
								label.right > middle[ 0 ] &&
								label.top < middle[ 1 ] &&
								label.bottom > middle[ 1 ]
						),
						`${ marker.name } is not under a label`
					).toBe( false );
				}

				// Three properties at one address are beside each other, and none is hidden.
				const neighbours = SAME_ADDRESS.map(
					( index ) => map.markers[ index ]
				);
				for ( const [ index, one ] of neighbours.entries() ) {
					for ( const other of neighbours.slice( index + 1 ) ) {
						expect(
							isLabel( one ) ||
								isLabel( other ) ||
								Math.hypot(
									one.left - other.left,
									one.top - other.top
								) >=
									POINT_SIZE - 2
						).toBe( true );
					}
				}
			} );

			await test.step( 'a label beside its point has a tail from its edge to the point', async () => {
				const tails = await markers.evaluateAll( ( nodes ) =>
					nodes.flatMap( ( node ) => {
						const style = window.getComputedStyle(
							node,
							'::after'
						);

						// The area for the pointer of a point is not cut to a shape.
						if ( style.clipPath === 'none' ) {
							return [];
						}

						const box = node.getBoundingClientRect();
						// The place of the marker: the point of the property.
						const point =
							node.parentElement.getBoundingClientRect();
						// And where the point is drawn when it shares that place.
						const moved = [ 'x', 'y' ].map( ( axis ) =>
							parseFloat(
								node.style.getPropertyValue(
									`--mbre-point-${ axis }`
								)
							)
						);
						const long = parseFloat( style.width );
						const wide = parseFloat( style.height );
						const matrix = new window.DOMMatrix( style.transform );
						// "top" and "left" count from inside the border; the tail turns around its middle.
						const middle = [
							box.left +
								node.clientLeft +
								parseFloat( style.left ) +
								long / 2,
							box.top +
								node.clientTop +
								parseFloat( style.top ) +
								wide / 2,
						];
						const getPlace = ( x ) => [
							middle[ 0 ] + matrix.a * x + matrix.e,
							middle[ 1 ] + matrix.b * x + matrix.f,
						];
						const tip = getPlace( long / 2 );
						const base = getPlace( -long / 2 );

						return [
							{
								long,
								wide,
								miss: Math.hypot(
									tip[ 0 ] - point.left - moved[ 0 ],
									tip[ 1 ] - point.top - moved[ 1 ]
								),
								// How deep in the label the wide end of the tail is.
								depth: Math.min(
									base[ 0 ] - box.left,
									box.right - base[ 0 ],
									base[ 1 ] - box.top,
									box.bottom - base[ 1 ]
								),
							},
						];
					} )
				);

				expect( tails.length ).toBeGreaterThanOrEqual( 2 );

				for ( const tail of tails ) {
					expect( tail.long ).toBeGreaterThanOrEqual( 10 );
					expect( tail.wide ).toBeGreaterThanOrEqual( 10 );
					expect( tail.miss ).toBeLessThanOrEqual( 2 );
					expect( tail.depth ).toBeGreaterThanOrEqual( 1 );
				}
			} );

			await test.step( 'the keyboard reaches every property, and the one in focus is a label on top', async () => {
				const map = await readMap( region, true );

				for ( const marker of map.markers ) {
					expect( marker.hasFocus, marker.name ).toBe( true );
					expect( isLabel( marker ), marker.name ).toBe( true );
					expect( marker.isOnTop, marker.name ).toBe( true );
				}

				// Each was measured alone, so they may share a place.
				expectReadable( map, map.markers, null );
				await region.focus();
			} );

			await test.step( 'a marker at an edge or beside the zoom buttons stays open under a resting pointer, and one click opens it', async () => {
				for ( const index of EDGE_MARKERS ) {
					const map = await readMap( region );
					const marker = map.markers[ index ];
					const link = region.locator( `a[href="${ marker.href }"]` );

					await page.mouse.move( ...getTarget( map, marker ) );
					await expect( link ).toHaveClass(
						/mbre-property-map__marker--selected/
					);
					expect( await watchSelection( link ), marker.name ).toEqual(
						{ losses: 0, isSelected: true }
					);

					const open = await readMap( region );
					const label = open.markers[ index ];
					expect( isLabel( label ), marker.name ).toBe( true );
					expectReadable( open, [ label ], null );

					await page.mouse.down();
					await page.mouse.up();
					await expect( page ).toHaveURL( marker.href );
					await page.goBack();
					await expect( markers ).toHaveCount( 50 );
					await region.scrollIntoViewIfNeeded();
					await page.mouse.move( 0, 0 );
				}
			} );

			await test.step( 'the label of the marker in focus stays when the pointer passes over it', async () => {
				const map = await readMap( region );
				const marker = map.markers.find(
					( candidate ) => ! isLabel( candidate ) && candidate.isOnTop
				);
				const link = region.locator( `a[href="${ marker.href }"]` );
				const selected = /mbre-property-map__marker--selected/;

				await link.focus();
				await expect( link ).toHaveClass( selected );
				await page.mouse.move( ...getTarget( map, marker ) );
				await page.mouse.move( map.x + map.width - 30, map.y + 30 );
				expect( await watchSelection( link, 300 ) ).toEqual( {
					losses: 0,
					isSelected: true,
				} );

				// And when the focus leaves a marker that is under the pointer.
				await page.mouse.move( ...getTarget( map, marker ) );
				await region.focus();
				expect( await watchSelection( link, 300 ) ).toEqual( {
					losses: 0,
					isSelected: true,
				} );
				await page.mouse.move( 0, 0 );
				await expect( link ).not.toHaveClass( selected );

				// The pointer visits another marker and leaves: the one in focus has its label back.
				const other = map.markers.find(
					( candidate ) =>
						candidate.isOnTop &&
						Math.hypot(
							candidate.left - marker.left,
							candidate.top - marker.top
						) > 120
				);
				const visited = region.locator( `a[href="${ other.href }"]` );
				await link.focus();
				await page.mouse.move( ...getTarget( map, other ) );
				await expect( visited ).toHaveClass( selected );
				await page.mouse.move( 0, 0 );
				await expect( link ).toHaveClass( selected );
				expect( isLabel( toBox( await link.boundingBox() ) ) ).toBe(
					true
				);

				// The focus visits another marker and leaves: the one under the pointer has it back.
				await region.focus();
				await page.mouse.move( ...getTarget( map, marker ) );
				await expect( link ).toHaveClass( selected );
				await visited.focus();
				await expect( visited ).toHaveClass( selected );
				await region.focus();
				await expect( link ).toHaveClass( selected );
				await page.mouse.move( 0, 0 );
				await expect( link ).not.toHaveClass( selected );
			} );

			await test.step( 'two quick clicks on a marker do not zoom the map', async () => {
				const asked = requests.length;
				await markers.first().evaluate( ( node ) => {
					node.dispatchEvent(
						new window.MouseEvent( 'dblclick', {
							bubbles: true,
							cancelable: true,
						} )
					);
				} );
				// A zoom would ask for the new area.
				await page.waitForTimeout( 800 );
				expect( requests ).toHaveLength( asked );
			} );

			await test.step( 'only a finger has to press a point twice', async () => {
				const map = await readMap( region );
				const marker = map.markers.find(
					( candidate ) => ! isLabel( candidate )
				);
				const link = region.locator( `a[href="${ marker.href }"]` );

				expect( await isClickRefused( link, 'mouse' ) ).toBe( false );
				expect( await isClickRefused( link, 'pen' ) ).toBe( false );
				// A script or an assistive technology: a click with no press before it.
				expect( await isClickRefused( link ) ).toBe( false );
				// A finger that dragged the map by the point, then a click that is not a part of it.
				expect( await isClickRefused( link, 'touch', true ) ).toBe(
					false
				);
				expect( await isClickRefused( link, 'touch' ) ).toBe( true );
				await expect( link ).toHaveClass(
					/mbre-property-map__marker--selected/
				);
				expect( await isClickRefused( link, 'touch' ) ).toBe( false );
				await link.focus();
				await region.focus();
			} );

			await test.step( 'a zoom places the labels again without measuring a marker', async () => {
				await page.evaluate( () => {
					window.mbreMeasured = 0;
					const count = ( prototype, name, kind ) => {
						const original = Object.getOwnPropertyDescriptor(
							prototype,
							name
						);
						const replace = ( run ) =>
							function ( ...values ) {
								if (
									this.matches?.( 'a[href*="/property/"]' )
								) {
									window.mbreMeasured++;
								}

								return run.apply( this, values );
							};

						Object.defineProperty( prototype, name, {
							...original,
							[ kind ]: replace( original[ kind ] ),
						} );
					};

					count(
						window.Element.prototype,
						'getBoundingClientRect',
						'value'
					);
					count(
						window.Element.prototype,
						'getClientRects',
						'value'
					);
					count( window.Element.prototype, 'clientWidth', 'get' );
					count( window.HTMLElement.prototype, 'offsetWidth', 'get' );
					count(
						window.HTMLElement.prototype,
						'offsetHeight',
						'get'
					);
				} );

				const asked = requests.length;
				await page.keyboard.press( '+' );
				await expect.poll( () => requests.length ).toBe( asked + 1 );
				await expect( region ).toHaveAttribute( 'aria-busy', 'false' );
				expect( await page.evaluate( () => window.mbreMeasured ) ).toBe(
					0
				);

				const map = await readMap( region );
				const labels = map.markers.filter( isLabel );
				expectReadable( map, labels, LABEL_GAP );
				expect( labels.length ).toBeGreaterThan( 2 );
			} );

			await test.step( 'a click on a point with no pause after the pointer comes opens the property', async () => {
				const map = await readMap( region );
				const point = map.markers.find(
					( marker ) => ! isLabel( marker ) && marker.isOnTop
				);

				await page.mouse.move( 0, 0 );
				await region.locator( `a[href="${ point.href }"]` ).click();
				await expect( page ).toHaveURL( point.href );
			} );
		} );
	}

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

	const getAside = ( page ) =>
		page.getByRole( 'complementary', { name: site.list, exact: true } );
	const getList = ( page ) =>
		getAside( page ).getByRole( 'list', { name: site.cards, exact: true } );
	const getCards = ( page ) => getList( page ).locator( ':scope > li' );
	const getCardTitles = ( page ) =>
		getCards( page ).evaluateAll( ( cards ) =>
			cards.map( ( card ) => [
				card.querySelector( 'a' ).textContent,
				card.querySelector( 'a' ).getAttribute( 'href' ),
			] )
		);
	const selectedCard = /mbre-property-map__item--selected/;
	const selectedMarker = /mbre-property-map__marker--selected/;

	test( `the list of ${ path } shows the cards of the answer that draws the markers`, async ( {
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
		page.on( 'pageerror', ( error ) =>
			consoleErrors.push( error.message )
		);
		await page.emulateMedia( { reducedMotion: 'reduce' } );
		// The second area has one new property, one that left and two in the other order.
		const moved = [ HOSTILE, CARDS[ 2 ], CARDS[ 0 ] ];
		const requests = await stubMap( page, ( number ) =>
			number === 0 ? { items: CARDS } : { items: moved, total: 8343 }
		);

		await page.goto( path );
		const region = getRegion( page );
		const status = getAside( page ).getByRole( 'status' );

		await test.step( 'a card for each marker, in the order of the answer, from one request', async () => {
			await expect( getCards( page ) ).toHaveCount( CARDS.length );
			expect( await getCardTitles( page ) ).toEqual(
				CARDS.map( ( { title, link } ) => [ title, link ] )
			);
			await expect(
				region.locator( 'a[href*="/property/"]' )
			).toHaveCount( CARDS.length );
			// Each card keeps its own link, named by the title of the property.
			await expect(
				getList( page ).getByRole( 'link', {
					name: 'Stub 2',
					exact: true,
				} )
			).toHaveAttribute( 'href', CARDS[ 1 ].link );
			await expect( status ).toHaveText( site.found );
			await expect(
				getAside( page ).getByText( site.waiting, { exact: true } )
			).toBeHidden();
			await expect( getList( page ) ).toHaveAttribute(
				'aria-busy',
				'false'
			);
			expect( requests ).toHaveLength( 1 );
		} );

		await test.step( 'the pointer or the focus on a card selects its marker', async () => {
			const card = getCards( page ).nth( 1 );

			await card.hover();
			await expect( card ).toHaveClass( selectedCard );
			await expect( getMarker( page, 1 ) ).toHaveClass( selectedMarker );
			await expect( getMarker( page, 0 ) ).not.toHaveClass(
				selectedMarker
			);

			await page.mouse.move( 0, 0 );
			await expect( card ).not.toHaveClass( selectedCard );
			await expect( getMarker( page, 1 ) ).not.toHaveClass(
				selectedMarker
			);

			const link = getCards( page ).nth( 2 ).getByRole( 'link' );
			await link.focus();
			await expect( getMarker( page, 2 ) ).toHaveClass( selectedMarker );
			await expect( getCards( page ).nth( 2 ) ).toHaveClass(
				selectedCard
			);
			await expect( link ).toBeFocused();

			await link.blur();
			await expect( getMarker( page, 2 ) ).not.toHaveClass(
				selectedMarker
			);
		} );

		await test.step( 'the pointer or the focus on a marker selects its card and leaves the focus alone', async () => {
			const marker = getMarker( page, 0 );

			await marker.hover();
			await expect( getCards( page ).nth( 0 ) ).toHaveClass(
				selectedCard
			);
			await expect( getCards( page ).nth( 1 ) ).not.toHaveClass(
				selectedCard
			);
			await page.mouse.move( 0, 0 );
			await expect( getCards( page ).nth( 0 ) ).not.toHaveClass(
				selectedCard
			);

			await getMarker( page, 1 ).focus();
			await expect( getCards( page ).nth( 1 ) ).toHaveClass(
				selectedCard
			);
			await expect( getMarker( page, 1 ) ).toBeFocused();
			await getMarker( page, 1 ).blur();
			await expect( getCards( page ).nth( 1 ) ).not.toHaveClass(
				selectedCard
			);
		} );

		await test.step( 'the list is announced once, after the map has come to rest', async () => {
			await page.evaluate( () => {
				const node = document.querySelector( '[role="status"]' );
				window.mbreSaid = [];
				window.mbreKept = document.querySelector(
					'a[href="/property/stub-1/"].mbre-property-card__link'
				);
				new window.MutationObserver( () => {
					// The numbers have no-break spaces.
					const text = node.textContent.replace( /\s+/g, ' ' ).trim();

					if ( text !== window.mbreSaid.at( -1 ) ) {
						window.mbreSaid.push( text );
					}
				} ).observe( node, {
					subtree: true,
					childList: true,
					characterData: true,
				} );
			} );

			await region.focus();
			await page.keyboard.press( 'ArrowRight' );
			await page.keyboard.press( 'ArrowRight' );
			await page.keyboard.press( 'ArrowDown' );

			await expect( status ).toHaveText( site.capped );
			await page.waitForTimeout( 1000 );
			expect( requests ).toHaveLength( 2 );
			expect( await page.evaluate( () => window.mbreSaid ) ).toEqual( [
				site.capped,
			] );
		} );

		await test.step( 'the list follows the new answer and keeps the cards that stay', async () => {
			expect( await getCardTitles( page ) ).toEqual(
				moved.map( ( { title, link } ) => [ title, link ] )
			);
			await expect(
				region.locator( 'a[href*="/property/"]' )
			).toHaveCount( moved.length );
			expect(
				await page.evaluate(
					() =>
						window.mbreKept ===
						document.querySelector(
							'a[href="/property/stub-1/"].mbre-property-card__link'
						)
				)
			).toBe( true );
		} );

		await test.step( 'nothing in a card can run a script', async () => {
			const card = getCards( page ).nth( 0 );

			await expect(
				card.locator( 'script, iframe, animate, svg *' )
			).toHaveCount( 0 );
			await expect( card.locator( 'svg' ) ).toHaveCount( 1 );
			// An address that is not a page or a file is not copied, nor is a handler.
			expect(
				await card
					.locator( 'img' )
					.evaluate( ( image ) => image.getAttributeNames() )
			).toEqual( [ 'alt' ] );

			const trap = card.getByText( 'Trap', { exact: true } );
			expect(
				await trap.evaluate( ( node ) => node.getAttributeNames() )
			).toEqual( [] );
			// The link of the card lies over everything in it: the click is sent to the element.
			await trap.evaluate( ( node ) => node.click() );
			expect( await page.evaluate( () => window.mbreRan ) ).toBe(
				undefined
			);
		} );

		expect( consoleErrors ).toEqual( [] );
	} );

	test( `the list of ${ path } says that it is loading, empty or failed`, async ( {
		page,
	} ) => {
		await page.emulateMedia( { reducedMotion: 'reduce' } );
		const answers = [
			{ items: CARDS, delay: 1500 },
			{ items: [] },
			{ status: 500 },
			{ items: CARDS },
			{ items: CARDS.slice( 0, 1 ), delay: 1500 },
		];
		const requests = await stubMap(
			page,
			( number ) => answers[ number ] ?? {}
		);

		await page.goto( path );
		const region = getRegion( page );
		const aside = getAside( page );
		const status = aside.getByRole( 'status' );
		const waiting = aside.getByText( site.waiting, { exact: true } );
		const retry = aside.getByRole( 'button', {
			name: site.retry,
			exact: true,
		} );
		// Hidden elements have no role: the list is found by its hook-free tag.
		const list = aside.locator( 'ul' );

		await test.step( 'before the first answer', async () => {
			await expect( waiting ).toBeVisible();
			await expect( list ).toBeHidden();
			await expect( status ).toHaveText( '' );
			await expect( getCards( page ) ).toHaveCount( CARDS.length );
			await expect( waiting ).toBeHidden();
		} );

		await test.step( 'an area without properties', async () => {
			await region.focus();
			await page.keyboard.press( 'ArrowRight' );
			await expect( status ).toHaveText( site.none );
			await expect( list ).toBeHidden();
			await expect( list.locator( 'li' ) ).toHaveCount( 0 );
			await expect( waiting ).toBeHidden();
			await expect( retry ).toBeHidden();
		} );

		await test.step( 'a failed request and its button', async () => {
			await page.keyboard.press( 'ArrowRight' );
			await expect( status ).toHaveText( site.failed );
			await expect( retry ).toBeVisible();
			await expect( list ).toBeHidden();
			await expect( waiting ).toBeHidden();

			await retry.click();
			await expect( getCards( page ) ).toHaveCount( CARDS.length );
			await expect( status ).toHaveText( site.found );
			await expect( retry ).toBeHidden();
			expect( requests ).toHaveLength( 4 );
		} );

		await test.step( 'the cards of the previous area stay until the answer comes', async () => {
			await region.focus();
			await page.keyboard.press( 'ArrowLeft' );
			await expect( getList( page ) ).toHaveAttribute(
				'aria-busy',
				'true'
			);
			await expect( getList( page ) ).toHaveClass(
				/mbre-property-map__cards--stale/
			);
			await expect( getCards( page ) ).toHaveCount( CARDS.length );
			await expect( status ).toHaveText( site.found );

			await expect( getCards( page ) ).toHaveCount( 1 );
			await expect( getList( page ) ).not.toHaveClass(
				/mbre-property-map__cards--stale/
			);
		} );
	} );

	test( `the focus stays in the block of ${ path } when an answer hides what had it`, async ( {
		page,
	} ) => {
		await page.emulateMedia( { reducedMotion: 'reduce' } );
		await page.setViewportSize( { width: 375, height: 812 } );
		// A long list, a short one, then none.
		const requests = await stubMap(
			page,
			( number ) =>
				[ { items: MANY }, { items: CARDS }, { items: [] } ][ number ]
		);
		await page.goto( path );

		const region = getRegion( page );
		const more = getAside( page ).getByRole( 'button', {
			name: site.showAll,
			exact: true,
		} );
		// A turn of the wheel over the map asks for another area and gives the map no focus.
		const turnWheel = async ( delta, count ) => {
			await region.scrollIntoViewIfNeeded();
			const frame = await region.boundingBox();
			await page.mouse.move(
				frame.x + frame.width / 2,
				frame.y + frame.height / 2
			);
			await page.mouse.wheel( 0, delta );
			await expect.poll( () => requests.length ).toBe( count );
		};
		const focusInPlace = ( locator ) =>
			locator.evaluate( ( node ) =>
				node.focus( { preventScroll: true } )
			);

		await test.step( 'the "Show all" button hides with a list of ten cards or fewer', async () => {
			await expect( more ).toBeVisible();
			await focusInPlace( more );
			await turnWheel( -400, 2 );
			await expect( getCards( page ) ).toHaveCount( CARDS.length );
			await expect( more ).toBeHidden();
			await expect( region ).toBeFocused();
		} );

		await test.step( 'the list hides with an empty answer', async () => {
			const link = getCards( page ).nth( 0 ).getByRole( 'link' );
			await focusInPlace( link );
			await expect( link ).toBeFocused();
			await turnWheel( 400, 3 );
			await expect( getList( page ) ).toBeHidden();
			await expect( region ).toBeFocused();
		} );
	} );

	// Tall enough for the whole map at 1440 px: a card is looked for in the viewport.
	for ( const [ width, height, isBeside ] of [
		[ 1440, 1200, true ],
		[ 1024, 768, true ],
		[ 375, 812, false ],
	] ) {
		test( `the list of ${ path } is ${
			isBeside ? 'beside' : 'under'
		} the map at ${ width } px`, async ( { page, browserName } ) => {
			await page.emulateMedia( { reducedMotion: 'reduce' } );
			await page.setViewportSize( { width, height } );
			// The third area and the ones after it fail.
			const requests = await stubMap( page, ( number ) =>
				number < 2 ? { items: MANY } : { status: 500 }
			);
			await page.goto( path );

			const region = getRegion( page );
			const aside = getAside( page );
			await expect( getCards( page ) ).toHaveCount( MANY.length );

			const map = await region.boundingBox();
			const list = await getList( page ).boundingBox();
			const scroll = () =>
				getList( page ).evaluate( ( node ) => [
					node.scrollTop,
					node.scrollHeight - node.clientHeight,
					window.scrollY,
				] );
			const countShown = () =>
				getCards( page ).evaluateAll(
					( cards ) =>
						cards.filter( ( card ) => card.offsetParent ).length
				);
			const getMany = ( number ) =>
				region.locator( `a[href="/property/many-${ number }/"]` );
			const more = aside.getByRole( 'button', {
				name: site.showAll,
				exact: true,
			} );

			expect(
				await page.evaluate(
					() =>
						document.documentElement.scrollWidth -
						document.documentElement.clientWidth
				)
			).toBeLessThanOrEqual( 0 );

			if ( isBeside ) {
				expect( list.x ).toBeGreaterThanOrEqual( map.x + map.width );
				expect( list.width ).toBeGreaterThanOrEqual( 300 );
				expect( list.width ).toBeLessThanOrEqual( 380 );
				expect( map.width ).toBeGreaterThanOrEqual( 536 );
				// As tall as the map at most: the page does not grow with the list.
				expect( list.y + list.height ).toBeLessThanOrEqual(
					map.y + map.height + 1
				);
				expect( ( await scroll() )[ 1 ] ).toBeGreaterThan( 0 );
				// Every card is in the list, which scrolls by itself.
				expect( await countShown() ).toBe( MANY.length );
				await expect( more ).toBeHidden();
			} else {
				expect( list.y ).toBeGreaterThanOrEqual( map.y + map.height );
				expect( ( await scroll() )[ 1 ] ).toBe( 0 );
			}

			// The focus on a marker shows its card, so under the map this comes after the count of the first cards.
			const checkTab = () =>
				test.step( 'the Tab key goes from the last marker of the map on to the first card', async () => {
					const read = () =>
						page.evaluate( () => [
							document.hasFocus(),
							document.visibilityState,
							document.activeElement.tagName,
							window.diagLog.splice( 0 ).join( ',' ),
						] );
					await page.evaluate( () => {
						window.diagLog = [];
						for ( const type of [ 'focus', 'blur' ] ) {
							window.addEventListener(
								type,
								( event ) =>
									window.diagLog.push(
										`${ type }:${ event.target.tagName ?? 'window' }`
									),
								true
							);
						}
					} );
					const before = await read();
					await region.locator( 'a[href]' ).last().focus();
					const after = await read();
					const isOdd = ! after[ 3 ].includes( 'focus:A' );
					console.log( `DIAG ${ isOdd ? 'ODD' : 'ok' } ${ width } ${ path } ${ JSON.stringify( [ before, after ] ) }` );
					if ( isOdd ) {
						await page.bringToFront();
						console.log( `DIAG after bringToFront ${ JSON.stringify( await read() ) }` );
						await page.mouse.move( 5, 5 );
						await region.locator( 'a[href]' ).first().focus();
						console.log( `DIAG after another focus ${ JSON.stringify( await read() ) }` );
						await region.locator( 'a[href]' ).last().focus();
						console.log( `DIAG after focus again ${ JSON.stringify( await read() ) }` );
					}
					// Safari stops at a link only with the Option key.
					await page.keyboard.press(
						browserName === 'webkit' ? 'Alt+Tab' : 'Tab'
					);
					await expect(
						getCards( page ).nth( 0 ).getByRole( 'link' )
					).toBeFocused();
				} );

			if ( ! isBeside ) {
				await test.step( 'the first ten cards, the card of a marker in focus, then all of them', async () => {
					expect( await countShown() ).toBe( 10 );
					await expect( more ).toBeVisible();
					expect(
						( await more.boundingBox() ).height
					).toBeGreaterThanOrEqual( 44 );

					// The visitor is looking at the map: the card is shown, and the page does not jump to it.
					await region.scrollIntoViewIfNeeded();
					const [ , , top ] = await scroll();
					await getMany( 30 ).focus();
					await expect( getCards( page ).nth( 29 ) ).toHaveClass(
						selectedCard
					);
					expect( await countShown() ).toBe( 30 );
					await page.waitForTimeout( 300 );
					expect( ( await scroll() )[ 2 ] ).toBe( top );

					// Another area starts the list short again, but not shorter than the card with the focus.
					const kept = getCards( page ).nth( 19 ).getByRole( 'link' );
					// Without a scroll of the page: the pointer has to reach the map.
					await kept.evaluate( ( node ) =>
						node.focus( { preventScroll: true } )
					);
					await region.scrollIntoViewIfNeeded();
					const frame = await region.boundingBox();
					await page.mouse.move(
						frame.x + frame.width / 2,
						frame.y + frame.height / 2
					);
					await page.mouse.wheel( 0, -400 );
					await expect.poll( () => requests.length ).toBe( 2 );
					await expect.poll( countShown ).toBe( 20 );
					await expect( kept ).toBeFocused();
					await expect( getCards( page ).nth( 19 ) ).toBeVisible();
					await page.mouse.move( 0, 0 );

					await more.click();
					// The list is redrawn by a watcher, which may run after the click has returned.
					await expect.poll( countShown ).toBe( MANY.length );
					await expect( more ).toBeHidden();
					// The first of the new cards has the focus that the button had.
					await expect(
						getCards( page ).nth( 20 ).getByRole( 'link' )
					).toBeFocused();
				} );
				await checkTab();

				return;
			}

			await checkTab();

			if ( width !== 1440 ) {
				await test.step( 'a card in focus stays shown when the window gets too narrow for two columns', async () => {
					const kept = getCards( page ).nth( 39 ).getByRole( 'link' );
					await kept.focus();
					await page.setViewportSize( { width: 375, height: 812 } );
					// The map may ask again for its new size: that answer starts the list short.
					await page.waitForTimeout( 800 );
					await expect( more ).toBeVisible();
					await expect( kept ).toBeFocused();
					await expect( getCards( page ).nth( 39 ) ).toBeVisible();
					expect( await countShown() ).toBe( 40 );
				} );

				return;
			}

			// Safari brings a link in focus into view a moment later: that is over before the list is read.
			await page.waitForTimeout( 300 );

			const pageTop = ( await scroll() )[ 2 ];
			const lastCard = getCards( page ).nth( MANY.length - 1 );

			await test.step( 'the focus on a marker or on a card brings the card into the list, and moves nothing else', async () => {
				await getMany( 50 ).focus();
				await expect( lastCard ).toBeInViewport( { ratio: 1 } );
				await expect( lastCard ).toHaveClass( selectedCard );
				await expect( getMany( 50 ) ).toBeFocused();

				// A card that is in view already does not move.
				const [ listTop ] = await scroll();
				await getMany( 49 ).focus();
				expect( ( await scroll() )[ 0 ] ).toBe( listTop );

				// The link of a card has no size: the list scrolls for the whole card.
				for ( const index of [ 20, 3, 9 ] ) {
					await getCards( page )
						.nth( index )
						.getByRole( 'link' )
						.focus();
					await expect(
						getCards( page ).nth( index )
					).toBeInViewport( { ratio: 1 } );
				}

				expect( ( await scroll() )[ 2 ] ).toBe( pageTop );
			} );

			await test.step( 'a pointer that rests on a marker scrolls the list to its card, one that passes does not', async () => {
				await getList( page ).evaluate( ( node ) => {
					node.scrollTop = 0;
				} );
				await getMany( 50 ).hover();
				await page.mouse.move( 0, 0 );
				await page.waitForTimeout( 600 );
				expect( ( await scroll() )[ 0 ] ).toBe( 0 );

				// A marker that comes under a pointer at rest: the visitor did not point at it.
				const spot = await getMany( 50 ).boundingBox();
				const setPointerEvents = ( value ) =>
					getMany( 50 ).evaluate( ( node, events ) => {
						node.style.pointerEvents = events;
					}, value );
				await setPointerEvents( 'none' );
				await page.mouse.move(
					spot.x + spot.width / 2,
					spot.y + spot.height / 2,
					{ steps: 3 }
				);
				await setPointerEvents( '' );
				await page.waitForTimeout( 600 );
				expect( ( await scroll() )[ 0 ] ).toBe( 0 );

				// Then the pointer moves on it and rests. The first move only tells the browser where the pointer is.
				for ( const shift of [ 1, 2, 3 ] ) {
					await page.mouse.move(
						spot.x + spot.width / 2 + shift,
						spot.y + spot.height / 2
					);
				}
				await expect( lastCard ).toBeInViewport( { ratio: 1 } );
				expect( ( await scroll() )[ 2 ] ).toBe( pageTop );
				await page.mouse.move( 0, 0 );
			} );

			await test.step( 'the list of another area starts at its top', async () => {
				expect( ( await scroll() )[ 0 ] ).toBeGreaterThan( 0 );
				await region.focus();
				await page.keyboard.press( 'ArrowRight' );
				await expect.poll( () => requests.length ).toBe( 2 );
				await expect
					.poll( async () => ( await scroll() )[ 0 ] )
					.toBe( 0 );
			} );

			await test.step( 'the text of a failure and its button stand above the cards', async () => {
				await page.keyboard.press( 'ArrowRight' );
				const status = aside.getByRole( 'status' );
				const retry = aside.getByRole( 'button', {
					name: site.retry,
					exact: true,
				} );
				await expect( status ).toHaveText( site.failedKept );

				const first = await getCards( page ).nth( 0 ).boundingBox();
				for ( const above of [ status, retry ] ) {
					const box = await above.boundingBox();
					expect( box.y + box.height ).toBeLessThanOrEqual( first.y );
				}

				// A real click: a card over the button would take it.
				await retry.click();
				await expect.poll( () => requests.length ).toBe( 4 );
				await expect( page ).toHaveURL( new RegExp( `${ path }$` ) );
			} );
		} );
	}

	test( `the list of ${ path } has the cards of the real search in the language of the page`, async ( {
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
		await page.setViewportSize( { width: 1440, height: 900 } );
		await page.route( /tile\.openstreetmap\.org/, ( route ) =>
			route.fulfill( { contentType: 'image/png', body: TILE } )
		);

		const [ response ] = await Promise.all( [
			page.waitForResponse( /mbre\/v1\/properties/ ),
			page.goto( path ),
		] );
		const items = await response.json();
		expect( items.length ).toBeGreaterThan( 0 );

		await expect( getCards( page ) ).toHaveCount( items.length );
		await expect(
			getRegion( page ).locator( 'a[href*="/property/"]' )
		).toHaveCount( items.length );
		expect(
			( await getCardTitles( page ) ).map( ( [ , link ] ) => link )
		).toEqual( items.map( ( { link } ) => link ) );

		const card = getCards( page ).nth( 0 ).locator( 'article' );
		await expect( card ).toContainText( site.area );
		await expect( card.getByRole( 'heading', { level: 2 } ) ).toHaveText(
			items[ 0 ].title
		);
		// The list copies a card of the server whole: nothing of it is outside what a card may have.
		const [ shown, sent ] = await getCards( page )
			.nth( 0 )
			.evaluate(
				( item, html ) => [
					item.innerHTML,
					new window.DOMParser().parseFromString( html, 'text/html' )
						.body.innerHTML,
				],
				items[ 0 ].card_html
			);
		expect( shown ).toBe( sent );

		// The stylesheet of the card is on the page: the photo stands beside the text.
		await expect( card ).toHaveCSS( 'flex-direction', 'row' );
		expect(
			await card
				.locator( ':scope > div' )
				.first()
				.evaluate( ( media ) => media.getBoundingClientRect().width )
		).toBe( 132 );

		// A plain request for the same area has no cards and is a small answer.
		const plain = new URL( response.url() );
		plain.searchParams.delete( '_fields' );
		const answer = await page.request.get( plain.toString() );
		expect( answer.status() ).toBe( 200 );
		expect( Object.keys( ( await answer.json() )[ 0 ] ) ).not.toContain(
			'card_html'
		);

		expect( consoleErrors ).toEqual( [] );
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

for ( const [ width, mapWidth ] of [
	[ 375, 325 ],
	[ 1280, 826 ],
] ) {
	test.describe( `with a finger at ${ width } px`, () => {
		test.use( { hasTouch: true, viewport: { width, height: 1100 } } );

		test( 'the first tap on a point of the map shows its price, the second one opens the property', async ( {
			page,
		} ) => {
			await page.emulateMedia( { reducedMotion: 'reduce' } );
			await page.route( /\/property\/stub-\d+\/$/, ( route ) =>
				route.fulfill( { contentType: 'text/html', body: 'Stub' } )
			);
			let crowd = null;
			const requests = await stubMap( page, ( number ) => {
				crowd ??= getCrowd( requests[ number ], mapWidth );

				return { items: crowd };
			} );

			await page.goto( '/en/map-search/' );
			const region = page.getByRole( 'region', {
				name: 'Map',
				exact: true,
			} );
			const markers = region.locator( 'a[href*="/property/"]' );
			await expect( markers ).toHaveCount( 50 );
			await region.scrollIntoViewIfNeeded();

			const first = await readMap( region );
			const inside = first.markers.findIndex(
				( marker ) => ! isLabel( marker ) && marker.isOnTop
			);
			let points = 0;

			// A point in the crowd, then the markers at the edges and beside the zoom buttons.
			for ( const index of [ inside, ...EDGE_MARKERS ] ) {
				const map = await readMap( region );
				const marker = map.markers[ index ];
				const link = region.locator( `a[href="${ marker.href }"]` );
				const target = getTarget( map, marker );

				if ( ! isLabel( marker ) ) {
					points++;
					await page.touchscreen.tap( ...target );
					await expect( link ).toHaveClass(
						/mbre-property-map__marker--selected/
					);
					expect(
						await watchSelection( link, 400 ),
						marker.name
					).toEqual( { losses: 0, isSelected: true } );
					await expect( page ).toHaveURL( '/en/map-search/' );
					const open = await readMap( region );
					expect( isLabel( open.markers[ index ] ) ).toBe( true );
					expectReadable( open, [ open.markers[ index ] ], null );
				}

				// The same place of the screen: the label may have moved away from the point.
				await page.touchscreen.tap( ...target );
				await expect( page ).toHaveURL( marker.href );
				await page.goBack();
				await expect( markers ).toHaveCount( 50 );
				await region.scrollIntoViewIfNeeded();
			}

			expect( points ).toBeGreaterThan( 0 );
		} );
	} );
}
