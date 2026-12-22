// Lints the tests with the rules of the plugin: "npm run lint:js" in the plugin directory reads this file.
const pluginConfig = require( '../web/app/plugins/mb-real-estate/eslint.config.cjs' );

module.exports = [
	...pluginConfig,
	{
		ignores: [
			'**/playwright-report/**',
			'**/test-results/**',
			'**/.lighthouseci/**',
			'**/reports/**',
		],
	},
	{
		rules: {
			// Each directory installs its own packages, and the linter runs without them. k6 has its modules built in.
			'import/no-unresolved': [
				'error',
				{ ignore: [ '^@playwright/', '^k6' ] },
			],
			// There is no React here. The rule takes "use" of a Playwright fixture for a hook.
			'react-hooks/rules-of-hooks': 'off',
		},
	},
	{
		// Command line tools: the console is their output.
		files: [ 'lighthouse/**', 'load/**' ],
		rules: { 'no-console': 'off' },
	},
	{
		files: [ 'load/**' ],
		languageOptions: { globals: { __ENV: 'readonly' } },
		// The generator of random numbers works on bits.
		rules: { 'no-bitwise': 'off' },
	},
];
