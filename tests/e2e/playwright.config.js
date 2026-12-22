import { defineConfig, devices } from '@playwright/test';

const isCI = !! process.env.CI;

export default defineConfig( {
	testDir: '.',
	forbidOnly: isCI,
	// No retries: a test that passes only the second time is a problem to look at.
	retries: 0,
	reporter: isCI
		? [ [ 'github' ], [ 'list' ], [ 'html', { open: 'never' } ] ]
		: 'list',
	// Otherwise the report, a public artifact, gets the email of the commit author and the whole diff.
	captureGitInfo: { commit: false, diff: false },
	use: {
		baseURL:
			process.env.E2E_BASE_URL ??
			'https://real-estate-platform.ddev.site',
		// The certificate of DDEV is trusted only where "mkcert -install" was run.
		ignoreHTTPSErrors: true,
		trace: 'retain-on-failure',
		screenshot: 'only-on-failure',
	},
	projects: [
		{
			name: 'chromium',
			use: { ...devices[ 'Desktop Chrome' ] },
		},
		{
			name: 'webkit',
			use: { ...devices[ 'Desktop Safari' ] },
		},
	],
} );
