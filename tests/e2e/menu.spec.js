import { expect, test } from './fixtures.js';

// The links of the theme on the Ukrainian site, by the landmark that holds them.
const LINKS = {
	banner: [
		[ 'Купити', '/properties/' ],
		[ 'Агентства', '/#agencies' ],
		[ 'Іпотека', '/#mortgage' ],
		[ 'Про проєкт', '/about/' ],
	],
	contentinfo: [
		[ 'Квартири', '/property-type/apartment/' ],
		[ 'Будинки', '/property-type/house/' ],
		[ /^Усі об.єкти$/, '/properties/' ],
		[ 'Подільський', '/location/kyiv/podilskyi/' ],
		[ 'Печерський', '/location/kyiv/pecherskyi/' ],
		[ 'Оболонський', '/location/kyiv/obolonskyi/' ],
		[ 'Голосіївський', '/location/kyiv/holosiivskyi/' ],
		[ 'Про проєкт', '/about/' ],
		[ 'Агентствам', '/#agencies' ],
	],
};

test( 'the links of the header and the footer lead to Ukrainian pages', async ( {
	page,
} ) => {
	await page.goto( '/' );
	await expect( page.locator( 'html' ) ).toHaveAttribute( 'lang', 'uk' );

	const home = new URL( page.url() );

	for ( const [ landmark, links ] of Object.entries( LINKS ) ) {
		for ( const [ name, address ] of links ) {
			await test.step( `${ landmark }: ${ name }`, async () => {
				const link = page
					.getByRole( landmark )
					.getByRole( 'link', { name, exact: true } );
				const url = new URL( await link.getAttribute( 'href' ), home );
				expect( url.href ).toBe( new URL( address, home ).href );

				if ( url.hash ) {
					await expect( page.locator( url.hash ) ).toBeAttached();
					return;
				}

				const response = await page.request.get( url.href );
				expect( response.status() ).toBe( 200 );
				expect( await response.text() ).toContain( '<html lang="uk"' );
			} );
		}
	}
} );

test( 'the English home page opens under its own address', async ( {
	page,
} ) => {
	const response = await page.goto( '/en/' );

	expect( response.status() ).toBe( 200 );
	expect( new URL( page.url() ).pathname ).toBe( '/en/' );
	await expect( page.locator( 'html' ) ).toHaveAttribute( 'lang', /^en\b/ );
} );
