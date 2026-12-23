/*
 * Fails when a page was checked without its own limits. Lighthouse CI picks the limits by the address after
 * redirects and passes a page that has none. So if the home page starts to lead to /en/, nothing about it is
 * checked, and if the catalog leads to the home page, it gets the limits of the home page.
 */
import { readdirSync, readFileSync } from 'node:fs';
import config from './lighthouserc.cjs';

const patterns = config.ci.assert.assertMatrix.map(
	( { matchingUrlPattern } ) => new RegExp( matchingUrlPattern )
);

const folder = new URL( '.lighthouseci/', import.meta.url );
const reports = readdirSync( folder )
	.filter( ( name ) => /^lhr-.+\.json$/.test( name ) )
	.map( ( name ) => JSON.parse( readFileSync( new URL( name, folder ) ) ) );

const problems = new Set();

for ( const { requestedUrl, finalUrl } of reports ) {
	if ( finalUrl !== requestedUrl ) {
		problems.add( `${ requestedUrl } leads to ${ finalUrl }` );
	}
	if ( ! patterns.some( ( pattern ) => pattern.test( finalUrl ) ) ) {
		problems.add( `${ finalUrl } has no limits` );
	}
}

for ( const pattern of patterns ) {
	if ( ! reports.some( ( { finalUrl } ) => pattern.test( finalUrl ) ) ) {
		problems.add( `No page was checked with the limits of ${ pattern }` );
	}
}

// The numbers for the comments next to the limits.
const median = ( values ) =>
	values.sort( ( a, b ) => a - b )[ Math.floor( values.length / 2 ) ];

for ( const [ url, runs ] of Object.entries(
	Object.groupBy( reports, ( { finalUrl } ) => finalUrl )
) ) {
	const paint = median(
		runs.map(
			( { audits } ) => audits[ 'largest-contentful-paint' ].numericValue
		)
	);
	console.log( `${ url }: largest paint ${ Math.round( paint ) } ms` );
}

if ( problems.size ) {
	console.error( [ ...problems ].join( '\n' ) );
	console.error( 'Fix the addresses in lighthouserc.cjs.' );
	process.exitCode = 1;
} else {
	console.log( 'Every page was checked with its own limits.' );
}
