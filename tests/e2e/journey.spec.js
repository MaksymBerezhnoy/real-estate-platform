import { CatalogPage } from './catalog-page.js';
import { expect, test } from './fixtures.js';
import { HomePage } from './home-page.js';

/*
 * One visit across the features of stage 2, with the search of the site itself: a phrase in the AI mode, the
 * catalog with what was read, then the map with a drawn area. The parts are tested one by one in
 * ai-search.spec.js, map.spec.js and map-area.spec.js. The phrase parser is never called: the test answers for it.
 */
const PARSER = /\/mbre\/v1\/search\/parse/;
const SEARCH = /\/mbre\/v1\/properties/;

// A transparent pixel instead of every tile: the test does not depend on the tile server.
const TILE = Buffer.from(
	'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
	'base64'
);

const SITES = [
	{
		home: '/',
		language: 'uk',
		catalog: '/properties/',
		phrase: 'двокімнатна квартира',
		notice: /^Ваш запит перетворено на фільтри нижче/,
		mapLink: 'Пошук на карті',
		mapPage: '/map/',
		map: 'Карта',
		draw: 'Намалювати область',
		done: 'Готово',
		clear: 'Очистити область',
		found: /Об’єктів у цій області: \d/,
		foundInArea: /Об’єктів у намальованій області: (\d[\d\s]*)[.,]/,
	},
	{
		home: '/en/',
		language: 'en',
		catalog: '/en/properties/',
		phrase: 'a flat with two rooms',
		notice: /^Your request was turned into the filters below/,
		mapLink: 'Map search',
		mapPage: '/en/map-search/',
		map: 'Map',
		draw: 'Draw area',
		done: 'Done',
		clear: 'Clear area',
		found: /Properties in this area: \d/,
		foundInArea: /Properties in the drawn area: (\d[\d,]*)[.,]/,
	},
];

for ( const site of SITES ) {
	test( `a visitor of ${ site.home } describes a home, reads the filters, then searches a drawn area of the map`, async ( {
		page,
	} ) => {
		const phrases = [];
		await page.route( PARSER, async ( route ) => {
			phrases.push( route.request().postDataJSON() );
			await route.fulfill( {
				json: {
					status: 'parsed',
					reason: null,
					lang: site.language,
					filters: { rooms: 2 },
				},
			} );
		} );
		await page.route( /tile\.openstreetmap\.org/, ( route ) =>
			route.fulfill( { contentType: 'image/png', body: TILE } )
		);

		const home = await HomePage.open( page, site.home );

		// A site without a key has no AI mode: only CI must have it.
		if ( ! process.env.CI && ! ( await home.aiMode.count() ) ) {
			test.skip( true, 'The site has no API key, so no AI mode.' );
		}

		await test.step( 'a phrase opens the catalog with the filters read from it', async () => {
			await home.aiMode.click();
			await home.phrase.fill( site.phrase );
			await home.findButton.click();
			const catalog = await CatalogPage.on( page, site.catalog );

			expect( phrases ).toEqual( [
				{ text: site.phrase, lang: site.language },
			] );
			expect( new URL( page.url() ).search ).toBe( '?mbre_rooms=2' );
			await expect( catalog.form.getByText( site.notice ) ).toBeVisible();
			await expect( catalog.rooms ).toHaveValue( '2' );
			// The search of the site has such properties, see the seed in ci.yml.
			await expect( catalog.cards.first() ).toBeVisible();
		} );

		await test.step( 'Back returns the form without sending the phrase again', async () => {
			await page.goBack();
			await expect( home.aiMode ).toHaveAttribute(
				'aria-pressed',
				'true'
			);
			await expect( home.phrase ).toBeVisible();
			await expect( home.request ).toHaveAttribute(
				'aria-busy',
				'false'
			);
			expect( phrases ).toHaveLength( 1 );
		} );

		const region = page.getByRole( 'region', {
			name: site.map,
			exact: true,
		} );
		const notice = page.getByRole( 'status' );
		const markers = region.locator( 'a[href*="/property/"]' );
		const getButton = ( name ) =>
			page.getByRole( 'button', { name, exact: true } );

		await test.step( 'the footer leads to the map, which shows the properties of its area', async () => {
			await page
				.getByRole( 'contentinfo' )
				.getByRole( 'link', { name: site.mapLink, exact: true } )
				.click();
			await expect( page ).toHaveURL( site.mapPage );
			await expect( notice ).toHaveText( site.found );
			await expect( markers.first() ).toBeVisible();
		} );

		await test.step( 'a drawn area is searched by the site, and the map says how many it has found', async () => {
			await region.evaluate( ( element ) =>
				element.scrollIntoView( { block: 'center' } )
			);
			const box = await region.boundingBox();
			const centre = [ box.x + box.width / 2, box.y + box.height / 2 ];

			await getButton( site.draw ).click();

			for ( const [ x, y ] of [
				[ -220, -150 ],
				[ 220, -150 ],
				[ 220, 150 ],
				[ -220, 150 ],
			] ) {
				await page.mouse.click( centre[ 0 ] + x, centre[ 1 ] + y );
			}

			const [ response ] = await Promise.all( [
				page.waitForResponse( SEARCH ),
				getButton( site.done ).click(),
			] );

			expect( response.status() ).toBe( 200 );
			// Four corners and the first one again.
			expect(
				new URL( response.url() ).searchParams
					.get( 'polygon' )
					.split( ',' )
			).toHaveLength( 10 );
			const total = Number( response.headers()[ 'x-wp-total' ] );
			expect( total ).toBeGreaterThan( 0 );

			await expect( notice ).toHaveText( site.foundInArea );
			const [ , said ] = ( await notice.textContent() )
				.trim()
				.match( site.foundInArea );
			expect( Number( said.replace( /\D/g, '' ) ) ).toBe( total );
			await expect( markers ).toHaveCount( Math.min( total, 50 ) );
			await expect( getButton( site.clear ) ).toBeVisible();
		} );

		await test.step( 'a marker opens its property, and Back returns to the map', async () => {
			const box = await markers.first().boundingBox();
			const point = [ box.x + box.width / 2, box.y + box.height / 2 ];

			// Markers may lie on each other: the one under the pointer is the one that opens.
			await page.mouse.move( ...point );
			const address = await page.evaluate(
				( [ x, y ] ) =>
					document.elementFromPoint( x, y ).closest( 'a' ).href,
				point
			);
			await page.mouse.click( ...point );

			await expect( page ).toHaveURL( address );
			expect( new URL( address ).pathname ).toContain( '/property/' );
			await expect(
				page.getByRole( 'heading', { level: 1 } )
			).toBeVisible();

			await page.goBack();
			await expect( page ).toHaveURL( site.mapPage );
			await expect( markers.first() ).toBeVisible();
		} );
	} );
}
