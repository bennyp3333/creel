/**
 * creel's build: WordPress's own build settings, plus the licences of the packages it bundles.
 *
 * Minifying drops each package's copyright notice from the built scripts, so its licence file goes
 * into build/licenses/ instead, and ships in the release zip with them.
 *
 * License: GPL-2.0-or-later
 */
const CopyWebpackPlugin = require( 'copy-webpack-plugin' );
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

/**
 * The packages bundled into creel's scripts.
 */
const BUNDLED = [ 'leaflet' ];

module.exports = {
	...defaultConfig,
	plugins: [
		...defaultConfig.plugins,
		new CopyWebpackPlugin( {
			patterns: BUNDLED.map( ( name ) => ( {
				from: require.resolve( `${ name }/LICENSE` ),
				to: `licenses/${ name }.txt`,
			} ) ),
		} ),
	],
};
