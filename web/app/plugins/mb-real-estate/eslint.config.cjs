const defaultConfig = require( '@wordpress/scripts/config/eslint.config.cjs' );

// WordPress provides the @wordpress/* packages at run time, so they are not in package.json.
const wordpressPackages = '^@wordpress/';

module.exports = [
	...defaultConfig,
	{
		settings: {
			// Keeps import/no-extraneous-dependencies on for every other package.
			'import/internal-regex': wordpressPackages,
		},
		rules: {
			'import/no-unresolved': [
				'error',
				{ ignore: [ wordpressPackages ] },
			],
		},
	},
];
