const { execFileSync } = require( 'node:child_process' );

const site =
	process.env.LIGHTHOUSE_BASE_URL ?? 'https://real-estate-platform.ddev.site';

// The addresses of the properties change with the data, so one is found at run time.
const property = execFileSync(
	process.execPath,
	[ `${ __dirname }/property-url.mjs`, site ],
	{
		encoding: 'utf8',
		// Node.js does not trust the certificate of DDEV. Only this one public page is read.
		env: { NODE_TLS_REJECT_UNAUTHORIZED: '0', NODE_NO_WARNINGS: '1' },
	}
);

const KILOBYTE = 1024;

/*
 * The limits catch regressions on the site that GitHub Actions builds. They say little about a real one:
 * PHP's own server sends the files uncompressed, and the photos there are plain colored pictures.
 *
 * Errors are for what hardly changes from run to run. The blocking time does: one busy moment of the
 * runner gives 200-500 ms where the other runs give 0, so it only warns.
 */
const limits = ( { lcp, images } ) => ( {
	'largest-contentful-paint': [ 'error', { maxNumericValue: lcp } ],
	// Measured up to 0.02. Google calls up to 0.1 good.
	'cumulative-layout-shift': [ 'error', { maxNumericValue: 0.05 } ],
	'total-blocking-time': [ 'warn', { maxNumericValue: 200 } ],
	// Measured 40-70 ms. The LCP above is simulated and stays the same when the server answers 1.5 s later.
	'server-response-time': [ 'error', { maxNumericValue: 300 } ],
	'resource-summary:image:size': [
		'error',
		{ maxNumericValue: images * KILOBYTE },
	],
	// Measured 67-70 KB.
	'resource-summary:script:size': [
		'error',
		{ maxNumericValue: 90 * KILOBYTE },
	],
	'categories:accessibility': [ 'error', { minScore: 1 } ],
	// Measured 0.92: the pages have no meta description. One more failed audit gives less than 0.9.
	'categories:seo': [ 'error', { minScore: 0.9 } ],
} );

const page = ( path, assertions ) => ( {
	matchingUrlPattern: `^https?://[^/]+${ path }`,
	aggregationMethod: 'median',
	assertions,
} );

module.exports = {
	ci: {
		collect: {
			url: [ `${ site }/`, `${ site }/properties/`, property ],
			numberOfRuns: 5,
			settings: { chromeFlags: '--ignore-certificate-errors' },
		},
		assert: {
			assertMatrix: [
				// Measured 3.9 s and 436 KB: the photo of the first screen and three districts.
				page( '/$', limits( { lcp: 4800, images: 550 } ) ),
				// Measured 2.1 s and 8 KB.
				page( '/properties/$', limits( { lcp: 2700, images: 60 } ) ),
				// Measured 1.5 s and 8 KB.
				page( '/property/', limits( { lcp: 2100, images: 60 } ) ),
			],
		},
		upload: {
			target: 'filesystem',
			outputDir: 'reports',
		},
	},
};
