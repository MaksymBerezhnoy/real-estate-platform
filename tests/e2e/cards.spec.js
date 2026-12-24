import { CatalogPage } from './catalog-page.js';
import { expect, test } from './fixtures.js';

const LONG_ADDRESS =
	'A very long name of a street that takes more than one line on a card of any width, 100';

// The vertical positions of a card and of what has to line up in it.
const readCards = ( catalog ) =>
	catalog.cards.evaluateAll( ( cards ) =>
		cards.map( ( card ) => {
			const readTop = ( element ) =>
				Math.round( element.getBoundingClientRect().top );

			return {
				row: readTop( card ),
				footer: readTop( [ ...card.querySelectorAll( 'p' ) ].at( -1 ) ),
				facts: [ ...card.querySelectorAll( 'li' ) ].map( readTop ),
			};
		} )
	);

for ( const path of [ '/properties/', '/en/properties/' ] ) {
	test( `the cards of ${ path } line up at every width`, async ( {
		page,
	} ) => {
		for ( const width of [ 320, 375, 768, 1024, 1440 ] ) {
			await test.step( `${ width } px`, async () => {
				await page.setViewportSize( { width, height: 812 } );
				const catalog = await CatalogPage.open( page, '', path );
				// The first card gets higher than its neighbours, whatever the properties are.
				await catalog.cards
					.first()
					.getByRole( 'paragraph' )
					.nth( 1 )
					.evaluate( ( address, text ) => {
						address.textContent = text;
					}, LONG_ADDRESS );

				const footers = {};
				for ( const { row, footer, facts } of await readCards(
					catalog
				) ) {
					expect( facts ).toHaveLength( 3 );
					expect( new Set( facts ).size, 'Lines of facts' ).toBe( 1 );
					footers[ row ] ??= footer;
					expect(
						Math.abs( footer - footers[ row ] ),
						'Footers of a row'
					).toBeLessThanOrEqual( 1 );
				}
			} );
		}
	} );
}
