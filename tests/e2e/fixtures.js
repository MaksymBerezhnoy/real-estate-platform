import { expect, test as base } from '@playwright/test';

export { expect };

/**
 * The test of Playwright that also fails when a script of the page throws an error.
 */
export const test = base.extend( {
	page: async ( { page }, use ) => {
		const pageErrors = [];
		page.on( 'pageerror', ( error ) => pageErrors.push( error.stack ) );

		await use( page );

		expect( pageErrors ).toEqual( [] );
	},
} );
