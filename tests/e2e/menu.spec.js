import { CatalogPage } from './catalog-page.js';
import { expect, test } from './fixtures.js';
import { PropertyPage } from './property-page.js';

// The links of the theme in both languages, by the landmark that holds them.
const SITES = {
	uk: {
		banner: [
			[ 'Купити', '/properties/' ],
			[ 'Карта', '/map/' ],
			[ 'Агентства', '/agencies/' ],
			[ 'Іпотека', '/mortgage/' ],
			[ 'Про проєкт', '/about/' ],
		],
		contentinfo: [
			[ 'Квартири', '/property-type/apartment/' ],
			[ 'Будинки', '/property-type/house/' ],
			[ /^Усі об.єкти$/, '/properties/' ],
			[ 'Пошук на карті', '/map/' ],
			[ 'Подільський', '/properties/?mbre_district=' ],
			[ 'Печерський', '/properties/?mbre_district=' ],
			[ 'Дніпровський', '/properties/?mbre_district=' ],
			[ 'Про проєкт', '/about/' ],
			[ 'Агентства', '/agencies/' ],
		],
	},
	en: {
		banner: [
			[ 'Buy', '/en/properties/' ],
			[ 'Map', '/en/map-search/' ],
			[ 'Agencies', '/en/real-estate-agencies/' ],
			[ 'Mortgage', '/en/mortgage-calculator/' ],
			[ 'About the project', '/en/about-the-project/' ],
		],
		contentinfo: [
			[ 'Apartments', '/en/property-type/apartment-en/' ],
			[ 'Houses', '/en/property-type/house-en/' ],
			[ 'All properties', '/en/properties/' ],
			[ 'Map search', '/en/map-search/' ],
			[ 'Podilskyi', '/en/properties/?mbre_district=' ],
			[ 'Pecherskyi', '/en/properties/?mbre_district=' ],
			[ 'Dniprovskyi', '/en/properties/?mbre_district=' ],
			[ 'About the project', '/en/about-the-project/' ],
			[ 'Agencies', '/en/real-estate-agencies/' ],
		],
	},
};

for ( const [ path, language ] of [
	[ '/', 'uk' ],
	[ '/en/', 'en' ],
] ) {
	test( `the links of the header and the footer on ${ path } lead to pages in its language`, async ( {
		page,
	} ) => {
		await page.goto( path );
		await expect( page.locator( 'html' ) ).toHaveAttribute(
			'lang',
			new RegExp( `^${ language }\\b` )
		);

		const home = new URL( page.url() );

		for ( const [ landmark, links ] of Object.entries(
			SITES[ language ]
		) ) {
			for ( const [ name, address ] of links ) {
				await test.step( `${ landmark }: ${ name }`, async () => {
					const link = page
						.getByRole( landmark )
						.getByRole( 'link', { name, exact: true } );
					const url = new URL(
						await link.getAttribute( 'href' ),
						home
					);
					// The ID of a district is new on every site.
					expect( url.href.replace( /(?<==)\d+$/, '' ) ).toBe(
						new URL( address, home ).href
					);

					const response = await page.request.get( url.href );
					expect( response.status() ).toBe( 200 );
					const html = await response.text();
					expect( html ).toContain( `<html lang="${ language }` );

					if ( url.search ) {
						expect( html ).toContain(
							`<meta name="description" content="${ name }`
						);
					}
				} );
			}
		}
	} );
}

for ( const { home, catalog, name, map } of [
	{ home: '/', catalog: '/properties/', name: 'Карта', map: '/map/' },
	{
		home: '/en/',
		catalog: '/en/properties/',
		name: 'Map',
		map: '/en/map-search/',
	},
] ) {
	test( `the header leads from ${ home }, the catalog and a property to ${ map } and marks it there`, async ( {
		page,
	} ) => {
		// The map of the page asks for its tiles, which the test does not need.
		await page.route( /tile\.openstreetmap\.org/, ( route ) =>
			route.abort()
		);
		const banner = page.getByRole( 'banner' );
		const link = banner.getByRole( 'link', { name, exact: true } );
		const current = banner.locator( 'a[aria-current="page"]' );
		const expectLink = async () => {
			await expect( link ).toHaveCount( 1 );
			expect(
				new URL( await link.getAttribute( 'href' ), page.url() )
					.pathname
			).toBe( map );
			// The catalog and a property are not pages of the menu, and the home page is not in it.
			await expect( current ).toHaveCount( 0 );
		};

		await test.step( 'the home page', async () => {
			await page.goto( home );
			await expectLink();
		} );

		const list = await CatalogPage.open( page, '', catalog );
		await test.step( 'the catalog', expectLink );

		await PropertyPage.open( list, list.cards.first() );
		await test.step( 'a property', expectLink );

		await test.step( 'the link opens the map search and is marked there', async () => {
			await link.click();
			await expect( page ).toHaveURL( map );
			await expect( current ).toHaveText( [ name ] );
		} );
	} );
}

test( 'the English home page opens under its own address', async ( {
	page,
} ) => {
	const response = await page.goto( '/en/' );

	expect( response.status() ).toBe( 200 );
	expect( new URL( page.url() ).pathname ).toBe( '/en/' );
	await expect( page.locator( 'html' ) ).toHaveAttribute( 'lang', /^en\b/ );
} );
