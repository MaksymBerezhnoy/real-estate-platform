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
	],
} );
