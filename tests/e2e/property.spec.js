import { CatalogPage } from './catalog-page.js';
import { expect, test } from './fixtures.js';
import { PropertyPage } from './property-page.js';

test( 'a visitor looks at a property, its photos and the monthly payment', async ( {
	page,
} ) => {
	const catalog = await CatalogPage.open( page );
	const property = await PropertyPage.open(
		catalog,
		catalog.cardWithPhotos()
	);
	const address = page.url();

	await test.step( 'the page has the facts and the calculator', async () => {
		await expect( property.type ).toHaveText( /\S/ );
		for ( const name of property.strings.facts ) {
			await expect( property.fact( name ) ).toHaveText( /\S/ );
		}

		await expect( property.calculator.region ).toBeVisible();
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
		await expect( property.calculator.payment ).toHaveText( payment );
	} );
} );
