/**
 * creel's build: WordPress's own build settings, plus the licences of the packages it bundles.
 *
 * Minifying drops each package's copyright notice from the built scripts, so its licence file goes
 * into build/licenses/ instead, and ships in the release zip with them. Each starts with where the
 * package's source is, as the release zip holds only the built scripts (MPL-2.0 asks for this).
 *
 * License: GPL-2.0-or-later
 */
const path = require( 'path' );
const CopyWebpackPlugin = require( 'copy-webpack-plugin' );
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

/**
 * The packages bundled into creel's scripts.
 */
const BUNDLED = [ 'leaflet', 'exifreader' ];

module.exports = {
	...defaultConfig,
	plugins: [
		...defaultConfig.plugins,
		new CopyWebpackPlugin( {
			patterns: BUNDLED.map( ( name ) => {
				// A package's own files may be hidden by its exports, but its package.json isn't.
				const manifest = require.resolve( `${ name }/package.json` );
				const { version } = require( manifest );

				return {
					from: path.join( path.dirname( manifest ), 'LICENSE' ),
					to: `licenses/${ name }.txt`,
					transform: ( licence ) =>
						`${ name } ${ version }, bundled into creel's scripts. Its source: https://www.npmjs.com/package/${ name }/v/${ version }\n\n${ licence }`,
				};
			} ),
		} ),
	],
};
