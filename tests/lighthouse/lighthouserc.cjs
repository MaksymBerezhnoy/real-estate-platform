const { execFileSync } = require( 'node:child_process' );

const site =
	process.env.LIGHTHOUSE_BASE_URL ?? 'https://real-estate-platform.ddev.site';

// The addresses of the properties change with the data, so one is found at run time.
const property = execFileSync(
	process.execPath,
	[ `${ __dirname }/property-url.mjs`, site ],
	// The certificate of DDEV is not trusted by Node.js. Only this one public page is read.
	{ encoding: 'utf8', env: { NODE_TLS_REJECT_UNAUTHORIZED: '0' } }
);

module.exports = {
	ci: {
		collect: {
			url: [ `${ site }/`, `${ site }/properties/`, property ],
			numberOfRuns: 5,
			settings: { chromeFlags: '--ignore-certificate-errors' },
		},
		upload: {
			target: 'filesystem',
			outputDir: 'reports',
		},
	},
};
