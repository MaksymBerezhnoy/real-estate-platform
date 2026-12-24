import { CatalogPage } from './catalog-page.js';
import { expect, test } from './fixtures.js';
import { PropertyPage } from './property-page.js';

// In px: the size for a finger, and the least one where links stand on neighbouring lines.
const TOUCH_TARGET = 44;
const LEAST_TARGET = 24;

/*
 * Lists the links and controls whose height for a finger is less than the given one, within an element.
 * The height is measured by the points that lead to the control: its area may be larger than its box.
 */
const readLowTargets = ( root, least ) =>
	root.evaluate( ( element, minimum ) => {
		const low = [];

		for ( const target of element.querySelectorAll(
			'a[href], button, input, select'
		) ) {
			const { width, height } = target.getBoundingClientRect();
			// Hidden, or only for screen readers.
			if (
				width <= 1 ||
				height <= 1 ||
				! target.checkVisibility( { visibilityProperty: true } )
			) {
				continue;
			}

			target.scrollIntoView( { block: 'center', behavior: 'instant' } );
			const box = target.getBoundingClientRect();
			const x = box.x + box.width / 2;
			const y = box.y + box.height / 2;
			const count = ( direction ) => {
				let pixels = 0;
				while (
					pixels < minimum &&
					target.contains(
						document.elementFromPoint(
							x,
							y + direction * ( pixels + 0.5 )
						)
					)
				) {
					pixels++;
				}
				return pixels;
			};
			const size = count( -1 ) + count( 1 );

			if ( size < minimum ) {
				low.push(
					`${ target.ariaLabel ?? target.textContent.trim() }: ${ size }`
				);
			}
		}

		return low;
	}, least );

// Lists the links and buttons with a border whose text is not in the middle of their height.
const readUnevenButtons = ( page ) =>
	page.locator( 'body' ).evaluate( ( body ) =>
		[ ...body.querySelectorAll( 'a[href], button' ) ]
			.filter(
				( button ) =>
					button.textContent.trim() &&
					button.checkVisibility( { visibilityProperty: true } ) &&
					parseFloat(
						window.getComputedStyle( button ).borderTopWidth
					) > 0
			)
			.map( ( button ) => {
				const range = document.createRange();
				range.selectNodeContents( button );
				const text = range.getBoundingClientRect();
				const box = button.getBoundingClientRect();
				const above = text.top - box.top;
				const below = box.bottom - text.bottom;
				return {
					name: button.textContent.trim(),
					shift: Math.round( above - below ),
				};
			} )
			.filter( ( { shift } ) => Math.abs( shift ) > 2 )
	);

// Lists the links whose text partly leads to another link: the areas of neighbouring lines are higher than the lines.
const readCoveredTexts = ( root ) =>
	root.evaluate( ( element ) =>
		[ ...element.querySelectorAll( 'a[href]' ) ]
			.filter( ( link ) => {
				link.scrollIntoView( { block: 'center', behavior: 'instant' } );
				const range = document.createRange();
				range.selectNodeContents( link );
				return [ ...range.getClientRects() ].some(
					( { x, y, width, height } ) =>
						[ 1, height / 2, height - 1 ].some(
							( offset ) =>
								! link.contains(
									document.elementFromPoint(
										x + width / 2,
										y + offset
									)
								)
						)
				);
			} )
			.map( ( link ) => link.textContent.trim() )
	);

for ( const { home, catalog: catalogPath, about, others, crumbs, agency } of [
	{
		home: '/',
		catalog: '/properties/',
		about: '/about/',
		others: [ '/agencies/', '/mortgage/' ],
		crumbs: 'Навігаційні стежки',
		agency: "Усі об'єкти агентства",
	},
	{
		home: '/en/',
		catalog: '/en/properties/',
		about: '/en/about-the-project/',
		others: [ '/en/real-estate-agencies/', '/en/mortgage-calculator/' ],
		crumbs: 'Breadcrumbs',
		agency: 'All properties of the agency',
	},
] ) {
	test( `links and controls from ${ home } are large enough for a finger`, async ( {
		page,
	} ) => {
		await page.setViewportSize( { width: 375, height: 812 } );

		for ( const path of [ home, ...others ] ) {
			await test.step( path, async () => {
				await page.goto( path );
				expect(
					await readLowTargets( page.locator( 'body' ), TOUCH_TARGET )
				).toEqual( [] );
				expect.soft( await readUnevenButtons( page ) ).toEqual( [] );
			} );
		}

		await test.step( 'the page about the project', async () => {
			await page.goto( about );
			expect(
				await readLowTargets( page.getByRole( 'main' ), LEAST_TARGET )
			).toEqual( [] );
		} );

		const catalog = await CatalogPage.open( page, '', catalogPath );

		await test.step( 'the catalog with its filters', async () => {
			await catalog.moreFilters().click();
			await expect( catalog.district ).toBeVisible();
			expect(
				await readLowTargets( page.locator( 'body' ), TOUCH_TARGET )
			).toEqual( [] );
			expect.soft( await readUnevenButtons( page ) ).toEqual( [] );
		} );

		await test.step( 'a property', async () => {
			await PropertyPage.open( catalog, catalog.cardWithPhotos() );
			const main = page.getByRole( 'main' );
			const breadcrumbs = main.getByRole( 'navigation', {
				name: crumbs,
				exact: true,
			} );

			// Without a button that has a border there would be nothing to compare below.
			const button = main.getByRole( 'link', {
				name: agency,
				exact: true,
			} );
			await expect( button ).toBeVisible();
			await expect( button ).toHaveCSS( 'border-top-width', '1px' );

			for ( const width of [ 320, 375, 768 ] ) {
				await page.setViewportSize( { width, height: 812 } );
				const low = await readLowTargets( main, TOUCH_TARGET );

				// On a phone the breadcrumbs may take several lines, close to each other.
				expect( low ).toEqual(
					width < 768
						? await readLowTargets( breadcrumbs, TOUCH_TARGET )
						: []
				);
				expect(
					await readLowTargets( breadcrumbs, LEAST_TARGET )
				).toEqual( [] );
				expect
					.soft( await readCoveredTexts( breadcrumbs ) )
					.toEqual( [] );
				expect.soft( await readUnevenButtons( page ) ).toEqual( [] );
			}
		} );
	} );
}
