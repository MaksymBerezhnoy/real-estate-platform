const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

// With --experimental-modules the default config is an array: scripts first, then modules.
const [ scriptConfig, ...moduleConfigs ] = [ defaultConfig ].flat();

// The default entry finds the blocks; scripts that are not blocks are listed here.
const config = {
	...scriptConfig,
	entry: () => ( {
		...scriptConfig.entry(),
		'admin/index-page': './admin/index-page/index.js',
		'editor/property-panel': './editor/property-panel/index.js',
		// The waiting indicator that several blocks share, see BlockRegistrar.
		waiting: './blocks/waiting.scss',
	} ),
};

// A module that no block.json names: the view script of the search form imports it by its address, and only
// when a visitor sends a phrase in the AI mode.
const modules = moduleConfigs.map( ( moduleConfig ) => ( {
	...moduleConfig,
	entry: () => ( {
		...moduleConfig.entry(),
		'property-search/request': './blocks/property-search/request.js',
	} ),
} ) );

module.exports = modules.length ? [ config, ...modules ] : config;
