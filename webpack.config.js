/**
 * creel's build: WordPress's own build settings, plus the licences of the packages it bundles.
 *
 * Minifying drops each package's copyright notice from the built scripts, so its licence file goes
 * into build/licenses/ instead, and ships in the release zip with them. Each starts with where the
 * package's source is, as the release zip holds only the built scripts (MPL-2.0 asks for this).
 *
 * License: GPL-2.0-or-later
 */
const fs = require( 'fs' );
const path = require( 'path' );
const CopyWebpackPlugin = require( 'copy-webpack-plugin' );
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

/**
 * The packages bundled into creel's scripts: Leaflet.heat brings simpleheat with it.
 */
const BUNDLED = [
	'leaflet',
	'exifreader',
	'leaflet.heat',
	'simpleheat',
	'leaflet.markercluster',
];

/**
 * Licences kept in licenses/, by package, for packages whose own leaves its licence file out:
 * Leaflet.markercluster 2.0.0's, copied from its source at that version. A new version of one
 * needs its licence copied again.
 */
const LICENCES_IN_REPO = {
	'leaflet.markercluster': 'licenses/leaflet.markercluster.txt',
};

/**
 * A package's folder: the nearest above its main file that holds its package.json. A package's
 * exports may hide its package.json from require.resolve(), but never its main file.
 *
 * @param {string} name The package's name.
 * @return {string} Its folder.
 */
function packageFolder( name ) {
	let folder = path.dirname( require.resolve( name ) );
	while ( ! isPackage( folder, name ) ) {
		const above = path.dirname( folder );
		if ( above === folder ) {
			throw new Error( `${ name }'s package.json wasn't found.` );
		}
		folder = above;
	}
	return folder;
}

/**
 * Whether a folder is a package's own.
 *
 * @param {string} folder The folder.
 * @param {string} name   The package's name.
 * @return {boolean} Whether its package.json names the package.
 */
function isPackage( folder, name ) {
	const manifest = path.join( folder, 'package.json' );
	return (
		fs.existsSync( manifest ) &&
		JSON.parse( fs.readFileSync( manifest, 'utf8' ) ).name === name
	);
}

module.exports = {
	...defaultConfig,
	plugins: [
		...defaultConfig.plugins,
		new CopyWebpackPlugin( {
			patterns: BUNDLED.map( ( name ) => {
				const folder = packageFolder( name );
				const { version } = JSON.parse(
					fs.readFileSync(
						path.join( folder, 'package.json' ),
						'utf8'
					)
				);

				return {
					from: LICENCES_IN_REPO[ name ]
						? path.join( __dirname, LICENCES_IN_REPO[ name ] )
						: path.join( folder, 'LICENSE' ),
					to: `licenses/${ name }.txt`,
					transform: ( licence ) =>
						`${ name } ${ version }, bundled into creel's scripts. Its source: https://www.npmjs.com/package/${ name }/v/${ version }\n\n${ licence }`,
				};
			} ),
		} ),
	],
};
