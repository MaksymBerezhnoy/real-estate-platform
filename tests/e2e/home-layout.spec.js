import { Calculator } from './calculator.js';
import { expect, test } from './fixtures.js';
import { HomePage } from './home-page.js';

const SITES = [
	{
		path: '/',
		properties: 'Нові об’єкти',
		districts: 'Райони Києва',
		allDistricts: /^Увесь Київ/,
		agencies: 'Агентства в каталозі',
		allAgencies: 'Усі агентства',
		agenciesPage: '/agencies/',
		mortgage: 'Порахуйте щомісячний платіж',
	},
	{
		path: '/en/',
		properties: 'New properties',
		districts: 'Districts of Kyiv',
		allDistricts: /^All of Kyiv/,
		agencies: 'Agencies in the catalog',
		allAgencies: 'All agencies',
		agenciesPage: '/en/real-estate-agencies/',
		mortgage: 'Calculate your monthly payment',
	},
];

// A direct child of the main element with this heading.
const findSection = ( page, name ) =>
	page
		.getByRole( 'heading', { level: 2, name, exact: true } )
		.locator( 'xpath=ancestor::*[parent::main]' );

// The link of a tile covers it whole, so the tile is what the link is positioned against.
const readTiles = ( section ) =>
	section.getByRole( 'link' ).evaluateAll( ( links ) =>
		links.map( ( { offsetParent } ) => {
			const { x, y, width, height } =
				offsetParent.getBoundingClientRect();
			return {
				x,
				y,
				width,
				height,
				isCut: offsetParent.scrollWidth > offsetParent.clientWidth,
			};
		} )
	);

const readBoxes = async ( locator ) => {
	const boxes = [];
	for ( const element of await locator.all() ) {
		boxes.push( await element.boundingBox() );
	}
	return boxes;
};

const countLines = ( boxes ) =>
	new Set( boxes.map( ( { y } ) => Math.round( y ) ) ).size;

// Every line of a grid has the same number of boxes, so no cell is empty.
const expectFullLines = ( boxes ) => {
	const lines = Object.values(
		Object.groupBy( boxes, ( { y } ) => Math.round( y ) )
	);
	expect( new Set( lines.map( ( { length } ) => length ) ).size ).toBe( 1 );
};

for ( const site of SITES ) {
	test( `the home page ${ site.path } is short on a phone`, async ( {
		page,
	} ) => {
		for ( const width of [ 320, 375 ] ) {
			await test.step( `${ width } px`, async () => {
				await page.setViewportSize( { width, height: 812 } );
				await page.goto( site.path );
				const { height, sideScroll } = await page.evaluate( () => {
					const { scrollHeight, scrollWidth, clientWidth } =
						document.documentElement;
					// The story of the hero is long on purpose: only its first screen counts.
					const { offsetHeight, children } =
						document.querySelector( '.photo_story__js' );
					return {
						height:
							scrollHeight -
							offsetHeight +
							children[ 1 ].offsetHeight,
						sideScroll: scrollWidth - clientWidth,
					};
				} );
				expect( height ).toBeLessThan( 4500 );
				expect( sideScroll ).toBeLessThanOrEqual( 0 );

				// Two by two, and no name is wider than its tile.
				const tiles = await readTiles(
					findSection( page, site.districts )
				);
				expect( tiles ).toHaveLength( 4 );
				expect( countLines( tiles ) ).toBe( 2 );
				expect( tiles.filter( ( { isCut } ) => isCut ) ).toEqual( [] );

				// One level of space around the calculator.
				const { price } = await Calculator.on( page );
				expect(
					( await price.boundingBox() ).width
				).toBeGreaterThanOrEqual( width - 100 );
			} );
		}
	} );

	test( `the new properties of ${ site.path } are a row that the keyboard scrolls on a phone`, async ( {
		page,
		browserName,
	} ) => {
		await page.setViewportSize( { width: 375, height: 812 } );
		await page.goto( site.path );
		const cards = findSection( page, site.properties ).getByRole(
			'article'
		);
		await expect( cards ).toHaveCount( 4 );
		expect( countLines( await readBoxes( cards ) ) ).toBe( 1 );

		// A part of the second card shows that the row goes on.
		await cards.first().scrollIntoViewIfNeeded();
		await expect( cards.nth( 1 ) ).toBeInViewport();
		await expect( cards.nth( 1 ) ).not.toBeInViewport( { ratio: 0.5 } );
		await expect( cards.last() ).not.toBeInViewport();

		// Safari goes through links with Option and Tab unless its settings say otherwise.
		const tab = browserName === 'webkit' ? 'Alt+Tab' : 'Tab';
		const back = browserName === 'webkit' ? 'Alt+Shift+Tab' : 'Shift+Tab';
		const links = cards.getByRole( 'link' );
		await links.first().focus();

		for ( const [ key, index ] of [
			[ tab, 1 ],
			[ tab, 2 ],
			[ tab, 3 ],
			[ back, 2 ],
			[ back, 1 ],
			[ back, 0 ],
		] ) {
			await page.keyboard.press( key );
			await expect( links.nth( index ) ).toBeFocused();
			await expect( cards.nth( index ) ).toBeInViewport( {
				ratio: 0.95,
			} );
		}

		// Firefox stops at the row itself too. An error of the script would fail the test, see fixtures.js.
		const row = cards.first().locator( 'xpath=ancestor::ul[1]' );
		await row.evaluate( ( element ) => {
			element.tabIndex = 0;
		} );
		await page.keyboard.press( back );
		await expect( row ).toBeFocused();
	} );

	test( `a card of the row on ${ site.path } is wide enough for its facts`, async ( {
		page,
	} ) => {
		// The facts of some properties take two lines on a card from 280 to 293 px wide.
		for ( const [ width, least, most ] of [
			[ 320, 256, 279 ],
			[ 360, 294, 300 ],
			[ 375, 294, 300 ],
		] ) {
			await page.setViewportSize( { width, height: 812 } );
			await page.goto( site.path );
			const cards = findSection( page, site.properties ).getByRole(
				'article'
			);
			const [ first, second ] = await readBoxes( cards );

			expect
				.soft( first.width, `${ width } px` )
				.toBeGreaterThan( least );
			expect
				.soft( first.width, `${ width } px` )
				.toBeLessThanOrEqual( most );
			// The next card is in sight.
			expect
				.soft( width - second.x, `${ width } px` )
				.toBeGreaterThan( 8 );
		}
	} );

	// The press gives the focus to the card. If the row moved then, the click would be lost.
	test( `a click on a card at the edge of the row on ${ site.path } opens it`, async ( {
		page,
	} ) => {
		await page.setViewportSize( { width: 375, height: 812 } );
		await page.goto( site.path );
		const cards = findSection( page, site.properties ).getByRole(
			'article'
		);
		await cards.first().scrollIntoViewIfNeeded();
		const address = await cards
			.nth( 1 )
			.getByRole( 'link' )
			.getAttribute( 'href' );
		const { x, y } = await cards.nth( 1 ).boundingBox();
		// Not in the last 15 px of the screen: right after a scroll the scrollbar of WebKit takes the click there.
		await page.mouse.click( x + 8, y + 100, { delay: 100 } );
		await expect( page ).toHaveURL( address );
	} );

	test( `the sections of ${ site.path } have no empty places on a wide screen`, async ( {
		page,
	} ) => {
		for ( const width of [ 600, 768, 1024, 1280, 1440 ] ) {
			await test.step( `${ width } px`, async () => {
				await page.setViewportSize( { width, height: 900 } );
				await page.goto( site.path );

				const districts = findSection( page, site.districts );
				const tiles = await readTiles( districts );
				expectFullLines( tiles );
				expect( tiles.filter( ( { isCut } ) => isCut ) ).toEqual( [] );
				await expect(
					districts.getByRole( 'link', { name: site.allDistricts } )
				).toHaveCount( 1 );

				const agencies = findSection( page, site.agencies );
				const boxes = await readBoxes(
					agencies.getByRole( 'listitem' )
				);
				expect( boxes ).toHaveLength( 4 );
				expectFullLines( boxes );

				const mortgage = findSection( page, site.mortgage );
				const { region } = await Calculator.on( page );
				expect( ( await region.boundingBox() ).width ).toBeCloseTo(
					( await mortgage.boundingBox() ).width,
					0
				);
			} );
		}

		// A scrollbar takes a place that media queries count and the page does not get.
		await page.addStyleTag( { content: 'html { margin-right: 15px; }' } );
		for ( const width of [ 990, 1000, 1310, 1320, 1330 ] ) {
			await page.setViewportSize( { width, height: 900 } );
			expectFullLines(
				await readBoxes(
					findSection( page, site.agencies ).getByRole( 'listitem' )
				)
			);
		}

		await findSection( page, site.agencies )
			.getByRole( 'link', { name: site.allAgencies, exact: true } )
			.click();
		await expect( page ).toHaveURL(
			( url ) => url.pathname === site.agenciesPage
		);
	} );
}

test( 'the lines of the search form have the same number of fields', async ( {
	page,
} ) => {
	const home = await HomePage.open( page );

	for ( const width of [ 375, 768, 1024, 1440 ] ) {
		await page.setViewportSize( { width, height: 900 } );
		const boxes = await readBoxes( home.fields );
		expect( boxes ).toHaveLength( 6 );

		const widths = boxes.map( ( box ) => Math.round( box.width ) );
		expect(
			Math.max( ...widths ) - Math.min( ...widths ),
			`${ width } px`
		).toBeLessThanOrEqual( 1 );
	}
} );
