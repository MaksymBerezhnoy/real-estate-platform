import { Calculator } from './calculator.js';
import { CatalogPage } from './catalog-page.js';
import { expect, test } from './fixtures.js';
import { HomePage } from './home-page.js';
import { PropertyPage } from './property-page.js';

// The names of the property types are content: the data generator writes them in Ukrainian.
const HOUSE = /^(Будинок|House)$/;

// An option of the price filter.
const PRICE_LIMIT = 200_000;

test( 'a visitor searches on the home page, narrows the results and opens a property', async ( {
	page,
} ) => {
	const home = await HomePage.open( page );
	const house = home.type.getByRole( 'option', { name: HOUSE } );
	const type = await house.innerText();

	await home.type.selectOption( type );
	await home.rooms.selectOption( '4+' );
	await home.searchButton.click();

	const catalog = await CatalogPage.on( page );
	const chosenType = catalog.type.locator( 'option:checked' );
	const total = await catalog.readTotal();

	await test.step( 'the catalog opens with the filters of the home page', async () => {
		await expect( chosenType ).toHaveText( type );
		await expect( catalog.rooms( '4+' ) ).toBeChecked();
		await catalog.expectBigHouses();
	} );

	await test.step( 'a price limit narrows the results and keeps the other filters', async () => {
		await catalog.waitForScript();
		await catalog.price.selectOption( `${ PRICE_LIMIT }` );
		await expect.poll( () => catalog.readTotal() ).toBeLessThan( total );

		await expect( chosenType ).toHaveText( type );
		await expect( catalog.rooms( '4+' ) ).toBeChecked();
		await catalog.expectBigHouses();
		const prices = await catalog.readPrices();
		expect( Math.max( ...prices ) ).toBeLessThanOrEqual( PRICE_LIMIT );
	} );

	await test.step( 'a card opens its property', async () => {
		const property = await PropertyPage.open(
			catalog,
			catalog.cards.first()
		);
		await expect( property.type ).toHaveText( type );
	} );
} );

test( 'a district and a price from the home page meet the lowest price of the catalog', async ( {
	page,
} ) => {
	const home = await HomePage.open( page );
	const district = home.district.locator( 'option' ).nth( 1 );
	const name = await district.innerText();

	await home.district.selectOption( name );
	await home.price.selectOption( '500000' );
	await home.searchButton.click();

	const catalog = await CatalogPage.on( page );
	await expect( catalog.district.locator( 'option:checked' ) ).toHaveText(
		name
	);
	const total = await catalog.readTotal();

	await catalog.waitForScript();
	await catalog.priceFrom.selectOption( '100000' );
	await expect.poll( () => catalog.readTotal() ).toBeLessThan( total );

	const prices = await catalog.readPrices();
	expect( Math.min( ...prices ) ).toBeGreaterThanOrEqual( 100_000 );
	expect( Math.max( ...prices ) ).toBeLessThanOrEqual( 500_000 );
} );

test( 'an agency of the home page is a filter of the catalog that can be removed', async ( {
	page,
} ) => {
	const home = await HomePage.open( page );
	const agency = await home.agencyName.innerText();
	await home.agencyLink.click();

	const catalog = await CatalogPage.on( page );
	const total = await catalog.readTotal();

	await expect( catalog.agency( agency ) ).toBeVisible();
	await catalog.expectEveryCard( agency );

	await catalog.removeAgency.click();
	await expect( catalog.agency( agency ) ).toBeHidden();
	await expect.poll( () => catalog.readTotal() ).toBeGreaterThan( total );
	await expect( page ).toHaveURL( ( url ) => url.search === '' );
} );

test( 'the calculator of the home page always shows an amount', async ( {
	page,
} ) => {
	await HomePage.open( page );
	const calculator = await Calculator.on( page );
	const { payment, price } = calculator;
	const amount = /^\$\d[\d\s]*$/;

	await expect( payment ).toHaveText( amount );
	const firstPayment = await payment.innerText();

	await test.step( 'another price gives another payment', async () => {
		// The script turns the field on, and Playwright waits for that.
		await price.fill( '250000' );
		await expect( payment ).not.toHaveText( firstPayment );
		await expect( payment ).toHaveText( amount );
	} );

	await test.step( 'an unfinished number keeps the last payment', async () => {
		const previousPayment = await payment.innerText();
		await price.fill( '150000' );
		await expect( payment ).not.toHaveText( previousPayment );
		const lastPayment = await payment.innerText();

		await price.press( 'End' );
		await price.press( 'e' );
		// The browser gives no value for "150000e".
		await expect( price ).toHaveValue( '' );
		await expect( payment ).toHaveText( lastPayment );

		// Leaving the field puts the price in use back into it.
		await price.blur();
		await expect( price ).toHaveValue( '150000' );
		await expect( payment ).toHaveText( lastPayment );
	} );

	await test.step( 'an empty field gives an amount too', async () => {
		await price.fill( '' );
		await expect( payment ).toHaveText( '$0' );
	} );
} );
