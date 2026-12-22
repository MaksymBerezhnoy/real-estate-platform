import { expect } from '@playwright/test';

/**
 * Picks the strings of the language the open page is in.
 *
 * @param {import('@playwright/test').Page} page              Open page.
 * @param {Object}                          stringsByLanguage Strings by the two letters of the language.
 */
export async function pickStrings( page, stringsByLanguage ) {
	const language = await page.locator( 'html' ).getAttribute( 'lang' );
	const strings = stringsByLanguage[ language.slice( 0, 2 ) ];
	expect( strings, `Strings for "${ language }"` ).toBeDefined();

	return strings;
}

/**
 * Reads a whole number, such as a price or a total. The thousands separator depends on the language.
 *
 * @param {string} text Text with the number.
 */
export const toNumber = ( text ) => Number( text.replace( /\D/g, '' ) );
