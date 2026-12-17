import { expect, test } from '@playwright/test';

import { CatalogPage } from './catalog-page.js';
import { PropertyPage } from './property-page.js';

test( 'a visitor looks at a property, its photos and the monthly payment', async ( {
	page,
} ) => {
	const pageErrors = [];
	page.on( 'pageerror', ( error ) => pageErrors.push( error.stack ) );

	const catalog = await CatalogPage.open( page );
	const card = catalog.cardWithPhotos();
	const title = ( await catalog.link( card ).innerText() ).trim();
	const address = await catalog.link( card ).getAttribute( 'href' );
	const price = await card.getByText( /^\$[\d\s.,]+$/ ).innerText();

	await card.click();
	await expect( page ).toHaveURL( address );
	const property = await PropertyPage.on( page );

	await test.step( 'the page has the title, the price, the facts and the calculator', async () => {
		await expect( property.heading ).toHaveText( title );
		await expect(
			property.main.getByText( price, { exact: true } )
		).toBeVisible();

		for ( const name of property.strings.facts ) {
			await expect( property.fact( name ) ).toHaveText( /\S/ );
		}

		await expect( property.calculator ).toBeVisible();
	} );

	await test.step( 'the viewer opens, shows the next photo and closes by Escape', async () => {
		// Only the script writes this text. Before that a click opens the file of the photo.
		await expect( property.photo( 1 ) ).toBeAttached();

		await property.firstPhoto.click();
		await expect( property.viewer ).toBeVisible();

		await property.nextPhoto.click();
		await expect( property.photo( 2 ) ).toBeAttached();
		await expect( property.viewer.getByRole( 'img' ) ).toBeVisible();

		await page.keyboard.press( 'Escape' );
		await expect( property.viewer ).toBeHidden();
		await expect( property.firstPhoto ).toBeFocused();
		await expect( page ).toHaveURL( address );
	} );

	await test.step( 'the monthly payment leads to the calculator with the same number', async () => {
		const payment = await property.readMonthlyPayment();
		await property.monthlyLink.click();

		await expect( property.linkTarget ).toBeInViewport();
		await expect( property.payment ).toHaveText( payment );
	} );

	expect( pageErrors ).toEqual( [] );
} );
