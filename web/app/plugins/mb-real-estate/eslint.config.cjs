const defaultConfig = require( '@wordpress/scripts/config/eslint.config.cjs' );

// WordPress provides most @wordpress/* packages at run time, so they are not in package.json.
// The few that are bundled instead, such as @wordpress/icons, must be added there: the build
// fails without them, the linter does not notice.
const wordpressPackages = '^@wordpress/';

module.exports = [
	...defaultConfig,
	{
		settings: {
			// Keeps import/no-extraneous-dependencies on for every other package.
			'import/internal-regex': wordpressPackages,
		},
		rules: {
			'@wordpress/i18n-text-domain': [
				'error',
				{ allowedTextDomain: 'mb-real-estate' },
			],
			'import/no-unresolved': [
				'error',
				{ ignore: [ wordpressPackages ] },
			],
		},
	},
];
