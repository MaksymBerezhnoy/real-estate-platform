const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

// The default entry finds the blocks; editor scripts that are not blocks are listed here.
module.exports = {
	...defaultConfig,
	entry: () => ( {
		...defaultConfig.entry(),
		'editor/property-panel': './editor/property-panel/index.js',
	} ),
};
