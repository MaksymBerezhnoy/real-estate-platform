const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

// With --experimental-modules the default config is an array: scripts first, then modules.
const [ scriptConfig, ...moduleConfigs ] = [ defaultConfig ].flat();

// The default entry finds the blocks; editor scripts that are not blocks are listed here.
const config = {
	...scriptConfig,
	entry: () => ( {
		...scriptConfig.entry(),
		'editor/property-panel': './editor/property-panel/index.js',
	} ),
};

module.exports = moduleConfigs.length ? [ config, ...moduleConfigs ] : config;
