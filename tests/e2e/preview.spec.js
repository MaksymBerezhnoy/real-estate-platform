import { CatalogPage } from './catalog-page.js';
import { expect, test } from './fixtures.js';

const contentOf = ( page, name ) =>
	page
		.locator( `meta[property="${ name }"], meta[name="${ name }"]` )
		.getAttribute( 'content' );

// Checks that the address leads to an image, as a messenger or a browser sees it.
const expectImage = async ( page, url ) => {
	const response = await page.request.get( url );

	expect( response.status() ).toBe( 200 );
	expect( response.headers()[ 'content-type' ] ).toMatch( /^image\// );
};

test( 'a link to the site has a photo and an icon', async ( { page } ) => {
	await page.goto( '/' );

	await expectImage( page, await contentOf( page, 'og:image' ) );
	for ( const icon of await page.locator( 'link[rel*="icon"]' ).all() ) {
		await expectImage( page, await icon.getAttribute( 'href' ) );
	}
	await expect( page.locator( 'link[rel="icon"]' ) ).not.toHaveCount( 0 );
} );

test( 'a link to a property has its own photo and title', async ( {
	page,
} ) => {
	await page.goto( '/' );
	const common = await contentOf( page, 'og:image' );

	const catalog = await CatalogPage.open( page );
	const { title, address } = await catalog.read( catalog.cardWithPhotos() );
	await page.goto( address );

	const photo = await contentOf( page, 'og:image' );
	expect( photo ).not.toBe( common );
	await expectImage( page, photo );
	expect( await contentOf( page, 'og:title' ) ).toBe( title );
	expect( await contentOf( page, 'og:url' ) ).toBe( address );
} );
