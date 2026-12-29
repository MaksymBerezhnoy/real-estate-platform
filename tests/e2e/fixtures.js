import { expect, test as base } from '@playwright/test';

export { expect };

// The phrase parser of the AI search, which asks a language model that is paid for by the request.
const PARSER = /\/mbre\/v1\/search\/parse/;

/**
 * The test of Playwright that also fails when a script of the page throws an error, and in which no page reaches
 * the phrase parser: a test that needs its answer gives one with page.route(), which comes before this.
 */
export const test = base.extend( {
	context: async ( { context }, use ) => {
		await context.route( PARSER, ( route ) => route.abort() );
		await use( context );
	},
	page: async ( { page }, use ) => {
		const pageErrors = [];
		page.on( 'pageerror', ( error ) => pageErrors.push( error.stack ) );

		await use( page );

		expect( pageErrors ).toEqual( [] );
	},
} );
