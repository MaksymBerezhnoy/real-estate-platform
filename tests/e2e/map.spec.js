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
	},
];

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
