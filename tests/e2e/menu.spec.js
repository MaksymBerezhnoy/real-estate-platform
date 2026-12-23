import { expect, test } from './fixtures.js';

// The links of the theme in both languages, by the landmark that holds them.
const SITES = {
	uk: {
		banner: [
			[ 'Купити', '/properties/' ],
			[ 'Агентства', '/agencies/' ],
			[ 'Іпотека', '/mortgage/' ],
			[ 'Про проєкт', '/about/' ],
		],
		contentinfo: [
			[ 'Квартири', '/property-type/apartment/' ],
			[ 'Будинки', '/property-type/house/' ],
			[ /^Усі об.єкти$/, '/properties/' ],
			[ 'Подільський', '/properties/?mbre_district=' ],
			[ 'Печерський', '/properties/?mbre_district=' ],
			[ 'Оболонський', '/properties/?mbre_district=' ],
			[ 'Голосіївський', '/properties/?mbre_district=' ],
			[ 'Про проєкт', '/about/' ],
			[ 'Агентствам', '/agencies/' ],
		],
	},
	en: {
		banner: [
			[ 'Buy', '/en/properties/' ],
			[ 'Agencies', '/en/real-estate-agencies/' ],
			[ 'Mortgage', '/en/mortgage-calculator/' ],
			[ 'About the project', '/en/about-the-project/' ],
		],
		contentinfo: [
			[ 'Apartments', '/en/property-type/apartment-en/' ],
			[ 'Houses', '/en/property-type/house-en/' ],
			[ 'All properties', '/en/properties/' ],
			[ 'Podilskyi', '/en/properties/?mbre_district=' ],
			[ 'Pecherskyi', '/en/properties/?mbre_district=' ],
			[ 'Obolonskyi', '/en/properties/?mbre_district=' ],
			[ 'Holosiivskyi', '/en/properties/?mbre_district=' ],
			[ 'About the project', '/en/about-the-project/' ],
			[ 'For agencies', '/en/real-estate-agencies/' ],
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

test( 'the English home page opens under its own address', async ( {
	page,
} ) => {
	const response = await page.goto( '/en/' );

	expect( response.status() ).toBe( 200 );
	expect( new URL( page.url() ).pathname ).toBe( '/en/' );
	await expect( page.locator( 'html' ) ).toHaveAttribute( 'lang', /^en\b/ );
} );
