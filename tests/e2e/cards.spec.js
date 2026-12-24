import { CatalogPage } from './catalog-page.js';
import { expect, test } from './fixtures.js';

const LONG_ADDRESS =
	'A very long name of a street that takes more than one line on a card of any width, 100';

// In px: a phone where three facts with icons do not fit on a line, and the least size of a text.
const NARROW = 320;
const LEAST_TEXT = 13;

// The vertical positions of a card and of what has to line up in it, its icons and its smallest text.
const readCards = ( catalog ) =>
	catalog.cards.evaluateAll( ( cards ) =>
		cards.map( ( card ) => {
			const readTop = ( element ) =>
				Math.round( element.getBoundingClientRect().top );

			return {
				row: readTop( card ),
				footer: readTop( [ ...card.querySelectorAll( 'p' ) ].at( -1 ) ),
				facts: [ ...card.querySelectorAll( 'li' ) ].map( readTop ),
				icons: [ ...card.querySelectorAll( 'li' ) ].filter( ( fact ) =>
					fact.querySelector( 'svg' ).checkVisibility()
				).length,
				text: Math.min(
					...[ ...card.querySelectorAll( 'p, span, li' ) ].map(
						( element ) =>
							parseFloat(
								window.getComputedStyle( element ).fontSize
							)
					)
				),
			};
		} )
	);

for ( const path of [ '/properties/', '/en/properties/' ] ) {
	test( `the cards of ${ path } line up at every width`, async ( {
		page,
	} ) => {
		for ( const width of [ NARROW, 375, 768, 1024, 1280, 1440 ] ) {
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

				const cards = await readCards( catalog );
				if ( width === NARROW ) {
					const lines = cards.map(
						( { facts } ) => new Set( facts ).size
					);
					expect
						.soft( Math.max( ...lines ), 'Lines of facts' )
						.toBe( 1 );
				} else {
					expect
						.soft(
							Math.min( ...cards.map( ( { icons } ) => icons ) ),
							'Icons of facts'
						)
						.toBe( 3 );
				}
				expect
					.soft(
						Math.min( ...cards.map( ( { text } ) => text ) ),
						'Smallest text'
					)
					.toBeGreaterThanOrEqual( LEAST_TEXT );

				const footers = {};
				for ( const { row, footer, facts } of cards ) {
					expect( facts ).toHaveLength( 3 );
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
