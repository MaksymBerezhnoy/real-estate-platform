import { Calculator } from './calculator.js';
import { expect, test } from './fixtures.js';

const SITES = [
	{
		path: '/',
		properties: 'Нові об’єкти',
		districts: 'Райони Києва',
		allDistricts: /^Усі райони/,
		agencies: 'Агентства в каталозі',
		allAgencies: 'Усі агентства',
		agenciesPage: '/agencies/',
		mortgage: 'Порахуйте щомісячний платіж',
	},
	{
		path: '/en/',
		properties: 'New properties',
		districts: 'Districts of Kyiv',
		allDistricts: /^All districts/,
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
					return {
						height: scrollHeight,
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

		for ( const card of await cards.all() ) {
			await card.getByRole( 'link' ).focus();
			await expect( card ).toBeInViewport( { ratio: 0.95 } );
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

		await findSection( page, site.agencies )
			.getByRole( 'link', { name: site.allAgencies, exact: true } )
			.click();
		await expect( page ).toHaveURL(
			( url ) => url.pathname === site.agenciesPage
		);
	} );
}
