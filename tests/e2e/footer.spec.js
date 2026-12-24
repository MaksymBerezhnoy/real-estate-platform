import { expect, test } from './fixtures.js';

for ( const path of [ '/', '/en/' ] ) {
	test( `the footer of ${ path } has its lists side by side from 600 pixels`, async ( {
		page,
	} ) => {
		await page.goto( path );
		const footer = page.getByRole( 'contentinfo' );
		const headings = footer.getByRole( 'heading', { level: 2 } );
		await expect( headings ).toHaveCount( 3 );

		const readBoxes = () =>
			headings.evaluateAll( ( elements ) =>
				elements.map( ( element ) => {
					const { x, y } = element.getBoundingClientRect();
					return { x: Math.round( x ), y: Math.round( y ) };
				} )
			);

		for ( const [ width, columns ] of [
			[ 375, 1 ],
			[ 599, 1 ],
			[ 600, 3 ],
			[ 768, 3 ],
			[ 781, 3 ],
			[ 782, 3 ],
			[ 1440, 3 ],
		] ) {
			await page.setViewportSize( { width, height: 900 } );
			const boxes = await readBoxes();
			const lines = new Set( boxes.map( ( { y } ) => y ) ).size;

			expect
				.soft( new Set( boxes.map( ( { x } ) => x ) ).size )
				.toBe( columns );
			expect
				.soft( lines, `Lines at ${ width } px` )
				.toBe( columns > 1 ? 1 : 3 );
			// The last list stands in the right half of the screen.
			expect.soft( boxes[ 2 ].x > width / 2 ).toBe( columns > 1 );
		}
	} );
}
