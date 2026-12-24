const { execFileSync } = require( 'node:child_process' );

const site =
	process.env.LIGHTHOUSE_BASE_URL ?? 'https://real-estate-platform.ddev.site';

// The addresses of the properties change with the data, so one is found at run time.
const property = ( home ) =>
	execFileSync(
		process.execPath,
		[ `${ __dirname }/property-url.mjs`, `${ home }/properties/` ],
		{
			encoding: 'utf8',
			// Node.js does not trust the certificate of DDEV. Only this one public page is read.
			env: {
				NODE_TLS_REJECT_UNAUTHORIZED: '0',
				NODE_NO_WARNINGS: '1',
			},
		}
	);

// The home page, the catalog, a property and the pages of the theme in Ukrainian and in English.
const url = [
	[ site, 'about', 'agencies', 'mortgage' ],
	[
		`${ site }/en`,
		'about-the-project',
		'real-estate-agencies',
		'mortgage-calculator',
	],
].flatMap( ( [ home, ...pages ] ) => [
	`${ home }/`,
	`${ home }/properties/`,
	property( home ),
	...pages.map( ( slug ) => `${ home }/${ slug }/` ),
] );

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
	// Check at every upgrade of Lighthouse CI that this audit still exists: for a missing one it takes
	// document-latency-insight, whose value is 0, so the limit would always pass with only a warning in the log.
	'server-response-time': [ 'error', { maxNumericValue: 300 } ],
	'resource-summary:image:size': [
		'error',
		{ maxNumericValue: images * KILOBYTE },
	],
	// Measured 69-76 KB.
	'resource-summary:script:size': [
		'error',
		{ maxNumericValue: 90 * KILOBYTE },
	],
	'categories:accessibility': [ 'error', { minScore: 1 } ],
	'categories:seo': [ 'error', { minScore: 1 } ],
} );

const page = ( path, assertions ) => ( {
	matchingUrlPattern: `^https?://[^/]+${ path }`,
	aggregationMethod: 'median',
	assertions,
} );

module.exports = {
	ci: {
		collect: {
			url,
			numberOfRuns: 5,
			settings: { chromeFlags: '--ignore-certificate-errors' },
		},
		// That each page gets its limits is checked in check-pages.mjs.
		assert: {
			assertMatrix: [
				// Measured 4.1 s and 430 KB: the photo of the first screen and three districts.
				page( '/$', limits( { lcp: 4800, images: 460 } ) ),
				// Measured 2.2 s and 2.7 KB: three WebP photos 768 pixels wide. A single one in JPEG weighs 2.7 KB
				// itself, which already gives more than 4 KB.
				page( '/properties/$', limits( { lcp: 2700, images: 4 } ) ),
				// Measured 1.7 s and 2.7 KB, three photos too.
				page( '/property/', limits( { lcp: 2100, images: 4 } ) ),
				// The same pages in English. Measured 4.1, 2.2 and 1.7 s with the same photos.
				page( '/en/$', limits( { lcp: 4800, images: 460 } ) ),
				page( '/en/properties/$', limits( { lcp: 2700, images: 4 } ) ),
				page( '/en/property/', limits( { lcp: 2100, images: 4 } ) ),
				// The pages of the theme. Measured 1.4 s on all six: there is not a single image.
				page( '/about/$', limits( { lcp: 1900, images: 0 } ) ),
				page(
					'/en/about-the-project/$',
					limits( { lcp: 1900, images: 0 } )
				),
				page( '/agencies/$', limits( { lcp: 1900, images: 0 } ) ),
				page(
					'/en/real-estate-agencies/$',
					limits( { lcp: 1900, images: 0 } )
				),
				page( '/mortgage/$', limits( { lcp: 1900, images: 0 } ) ),
				page(
					'/en/mortgage-calculator/$',
					limits( { lcp: 1900, images: 0 } )
				),
			],
		},
		upload: {
			target: 'filesystem',
			outputDir: 'reports',
		},
	},
};
