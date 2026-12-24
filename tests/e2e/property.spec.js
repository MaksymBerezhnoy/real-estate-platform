import { CatalogPage } from './catalog-page.js';
import { expect, test } from './fixtures.js';
import { PropertyPage } from './property-page.js';

/*
 * Measures the photo of the viewer as it is painted: its box may be larger. The original is the file
 * without the smaller sizes, whose width the browser would correct by the "sizes" attribute.
 */
const readPhoto = ( image ) =>
	image.evaluate( async ( element ) => {
		await element.decode();
		const original = new window.Image();
		original.src = element.src;
		await original.decode();

		const box = element.getBoundingClientRect();
		const scale = Math.min(
			box.width / original.naturalWidth,
			box.height / original.naturalHeight
		);
		const height = original.naturalHeight * scale;
		const top = box.top + ( box.height - height ) / 2;

		// The whole photo in the place between the bar and the bottom, but not larger than the file.
		const stage = element.parentElement.getBoundingClientRect();
		const expectedWidth = Math.min(
			stage.width,
			( stage.height * original.naturalWidth ) / original.naturalHeight,
			original.naturalWidth
		);

		return {
			scale,
			missingWidth: Math.abs(
				expectedWidth - original.naturalWidth * scale
			),
			above: Math.round( top ),
			below: Math.round( window.innerHeight - top - height ),
		};
	} );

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
		await expect( property.linkTarget ).toBeFocused();
		await expect( property.calculator.payment ).toHaveText( payment );
	} );

	await test.step( 'the arrow keys move a slider and change the payment', async () => {
		const { payment, sliders, years } = property.calculator;
		const firstPayment = await payment.innerText();

		await expect( sliders ).toHaveCount( 3 );
		for ( const slider of await sliders.all() ) {
			await expect( slider ).toBeEnabled();
		}

		await years.press( 'ArrowRight' );
		await expect( payment ).not.toHaveText( firstPayment );
	} );
} );

// The parts of the page in the order for the keyboard and screen readers.
const readBoxes = async ( property, price ) => {
	const boxes = [];
	for ( const part of [
		property.heading,
		property.address,
		property.price( price ),
		property.fact( property.strings.facts[ 0 ] ),
		property.description,
		property.calculator.region,
	] ) {
		boxes.push( await part.boundingBox() );
	}

	return boxes;
};

for ( const path of [ '/properties/', '/en/properties/' ] ) {
	test( `the price of a property from ${ path } comes right after its address`, async ( {
		page,
	} ) => {
		const catalog = await CatalogPage.open( page, '', path );
		const card = catalog.cardWithPhotos();
		const { price } = await catalog.read( card );
		const property = await PropertyPage.open( catalog, card );

		for ( const width of [ 320, 375 ] ) {
			await page.setViewportSize( { width, height: 812 } );
			const boxes = await readBoxes( property, price );
			const [ , address, amount ] = boxes;

			// Nothing but the edge of the panel is between them.
			expect( amount.y - address.y - address.height ).toBeLessThan( 60 );
			expect( amount.y ).toBeLessThan( 900 );
			// What is read later is lower on the screen.
			expect( boxes ).toEqual(
				boxes.toSorted( ( first, second ) => first.y - second.y )
			);
		}

		// The calculator is far below, but one tap away.
		await property.monthlyLink.click();
		await expect( property.linkTarget ).toBeInViewport();
		await expect( property.linkTarget ).toBeFocused();
	} );
}

test( 'the price of a property stays in view on a wide screen, and no column is empty', async ( {
	page,
} ) => {
	await page.setViewportSize( { width: 1440, height: 900 } );
	const catalog = await CatalogPage.open( page );
	const card = catalog.cardWithPhotos();
	const { price } = await catalog.read( card );
	const property = await PropertyPage.open( catalog, card );
	const amount = property.price( price );

	const calculator = await property.calculator.region.boundingBox();
	const description = await property.description.boundingBox();
	const similar = await property.similar.boundingBox();
	expect( ( await amount.boundingBox() ).x ).toBeGreaterThan(
		description.x + description.width
	);
	expect( calculator.x ).toBeCloseTo( description.x, 0 );
	expect( similar.y - calculator.y - calculator.height ).toBeLessThan( 100 );

	// The price would be far above the screen if it did not follow.
	await property.calculator.years.evaluate( ( slider ) =>
		slider.scrollIntoView( { block: 'start' } )
	);
	await expect( amount ).toBeInViewport();
} );

test( 'the parts of a property keep their space when some of them are missing', async ( {
	page,
} ) => {
	const catalog = await CatalogPage.open( page );
	const property = await PropertyPage.open(
		catalog,
		catalog.cardWithPhotos()
	);
	const { calculator, description, facts, features } = property;
	const readGap = async ( upper, lower ) => {
		const { y, height } = await upper.boundingBox();
		return ( await lower.boundingBox() ).y - y - height;
	};

	for ( const width of [ 375, 1440 ] ) {
		await page.setViewportSize( { width, height: 812 } );
		await page.reload();
		const gap = await readGap( features, calculator.region );
		const { y: top } = await facts.boundingBox();
		expect( gap ).toBeGreaterThan( 0 );

		// The generated properties have every part. The server prints nothing for a missing one, so removing
		// its element gives the same page.
		await description.evaluate( ( element ) => element.remove() );
		expect( await readGap( facts, features ) ).toBeCloseTo( gap, 0 );

		await features.evaluate( ( element ) => element.remove() );
		expect( await readGap( facts, calculator.region ) ).toBeCloseTo(
			gap,
			0
		);

		// Now the calculator is the first part, right in the place of the facts.
		await facts.evaluate( ( element ) => element.remove() );
		expect( ( await calculator.region.boundingBox() ).y ).toBeCloseTo(
			top,
			0
		);
	}
} );

test.describe( 'without JavaScript', () => {
	test.use( { javaScriptEnabled: false } );

	test( 'the calculator shows a payment, and its sliders are off', async ( {
		page,
	} ) => {
		const catalog = await CatalogPage.open( page );
		const property = await PropertyPage.open(
			catalog,
			catalog.cards.first()
		);
		const { payment, sliders } = property.calculator;

		await expect( payment ).toHaveText(
			await property.readMonthlyPayment()
		);
		await expect( sliders ).toHaveCount( 3 );
		for ( const slider of await sliders.all() ) {
			await expect( slider ).toBeDisabled();
		}

		await property.monthlyLink.click();
		await expect( property.linkTarget ).toBeInViewport();
		await expect( property.linkTarget ).toBeFocused();
	} );
} );

for ( const [ name, opened, sizes ] of [
	[ 'a phone', [ 375, 812 ], [ [ 812, 375 ] ] ],
	[ 'a tablet', [ 768, 1024 ], [ [ 1024, 768 ] ] ],
	[
		'a computer',
		[ 600, 700 ],
		[
			[ 1440, 900 ],
			[ 2560, 1600 ],
			[ 600, 700 ],
		],
	],
] ) {
	test( `the photo of the viewer fits the screen of ${ name }, also after it changes`, async ( {
		page,
	} ) => {
		const setSize = ( [ width, height ] ) =>
			page.setViewportSize( { width, height } );
		await setSize( opened );
		const catalog = await CatalogPage.open( page );
		const property = await PropertyPage.open(
			catalog,
			catalog.cardWithPhotos()
		);
		await expect( property.photo( 1 ) ).toBeAttached();
		await property.firstPhoto.click();
		const photo = property.viewer.getByRole( 'img' );

		for ( const size of [ opened, ...sizes ] ) {
			await setSize( size );
			const screen = size.join( '×' );

			await expect
				.poll( async () => ( await readPhoto( photo ) ).missingWidth, {
					message: `Width at ${ screen }`,
					timeout: 3000,
				} )
				.toBeLessThanOrEqual( 2 );

			const { scale, above, below } = await readPhoto( photo );
			expect
				.soft( Math.abs( above - below ), `Space at ${ screen }` )
				.toBeLessThanOrEqual( 1 );
			// The bar with the button stays free.
			expect.soft( above ).toBeGreaterThanOrEqual( 60 );
			expect
				.soft( scale, `Scale at ${ screen }` )
				.toBeLessThanOrEqual( 1 );
		}
	} );
}
