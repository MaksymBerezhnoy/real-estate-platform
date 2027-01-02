import { CatalogPage } from './catalog-page.js';
import { expect, test } from './fixtures.js';
import { PropertyPage } from './property-page.js';

test.use( {
	viewport: { width: 390, height: 844 },
	isMobile: true,
	hasTouch: true,
} );

// In px: the padding and the border (34), two digits (18) and the arrows of the field (18), rounded up.
const MIN_FLOOR_WIDTH = 72;

const expectNoSideScroll = ( page ) =>
	expect
		.poll( () =>
			page.evaluate( () => {
				const { clientWidth, scrollWidth } = document.documentElement;
				return scrollWidth - clientWidth;
			} )
		)
		.toBeLessThanOrEqual( 0 );

const readTop = async ( locator ) => ( await locator.boundingBox() ).y;

test( 'the catalog, its filters and a property fit a phone', async ( {
	page,
} ) => {
	const catalog = await CatalogPage.open( page );
	const total = await catalog.readTotal();
	const { price } = await catalog.read( catalog.cardWithPhotos() );

	await test.step( 'the cards stand one under another', async () => {
		await expectNoSideScroll( page );
		const first = await catalog.cards.nth( 0 ).boundingBox();
		const second = await catalog.cards.nth( 1 ).boundingBox();

		expect( second.x ).toBe( first.x );
		expect( second.y ).toBeGreaterThanOrEqual( first.y + first.height );
	} );

	await test.step( 'every filter is on the screen and works by a tap', async () => {
		await catalog.waitForScript();
		await catalog.moreFilters().tap();
		for ( const control of [
			catalog.text,
			catalog.type,
			catalog.district,
			catalog.priceFrom,
			catalog.price,
			catalog.areaFrom,
			catalog.areaTo,
			catalog.floorFrom,
			catalog.floorTo,
			catalog.rooms,
			catalog.sort,
		] ) {
			await control.scrollIntoViewIfNeeded();
			await expect( control ).toBeInViewport( { ratio: 1 } );
		}
		for ( const field of [ catalog.floorFrom, catalog.floorTo ] ) {
			const { width } = await field.boundingBox();
			expect( width ).toBeGreaterThanOrEqual( MIN_FLOOR_WIDTH );
		}

		await catalog.rooms.selectOption( '2' );
		await catalog.expectTwoRooms( total );
		await expectNoSideScroll( page );
	} );

	await test.step( 'the price comes before the description, and the calculator after it', async () => {
		await catalog.page.goBack();
		await expect.poll( () => catalog.readTotal() ).toBe( total );
		const property = await PropertyPage.open(
			catalog,
			catalog.cardWithPhotos()
		);

		await expectNoSideScroll( page );
		// The lowest phone too: nobody has to scroll to learn the price.
		for ( const height of [ 844, 667 ] ) {
			await page.setViewportSize( { width: 375, height } );
			await expect( property.price( price ) ).toBeInViewport( {
				ratio: 1,
			} );
		}
		// The current page is not in the breadcrumbs of a phone, so nothing follows the last link.
		const separators = await page
			.locator( '.wp-block-breadcrumbs li' )
			.evaluateAll( ( items ) =>
				items
					.filter( ( item ) => item.checkVisibility() )
					.map(
						( item ) =>
							window.getComputedStyle( item, '::after' ).content
					)
			);
		expect( separators.pop() ).toBe( 'none' );
		expect( separators ).not.toContain( 'none' );
		const descriptionTop = await readTop( property.description );
		expect( await readTop( property.price( price ) ) ).toBeLessThan(
			descriptionTop
		);
		expect( descriptionTop ).toBeLessThan(
			await readTop( property.calculator.region )
		);
	} );
} );
