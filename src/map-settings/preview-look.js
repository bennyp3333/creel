/**
 * The look Settings › creel › Maps' preview shows, from its fields as they stand, before they're
 * saved: as Map_Look works out a map's look from the saved settings, for a map that keeps the
 * site's choices.
 *
 * License: GPL-2.0-or-later
 */

/**
 * The closest zoom a custom tile address may say its provider draws (as Base_Maps).
 */
const CLOSEST_ZOOM = 22;

/**
 * A custom tile address's closest zoom until the angler gives one (as Base_Maps).
 */
const CUSTOM_ZOOM = 19;

/**
 * The characters a credit typed as text can't hold as HTML, and what stands for each.
 */
const ENTITIES = {
	'&': '&amp;',
	'<': '&lt;',
	'>': '&gt;',
	'"': '&quot;',
	"'": '&#39;',
};

/**
 * What the screen holds for the preview (Settings::render_map_preview_field()).
 *
 * @typedef {Object} Preview
 * @property {Object<string, import('../map/look').BaseMap>}          baseMaps     The presets, by ID.
 * @property {import('../map/look').BaseMap}                          outline      USGS's rivers and lakes.
 * @property {Object<string, string>}                                 colours      Each colours' CSS filter.
 * @property {Object<string, Object<string, Object<string, string>>>} waterFilters Bolder blue's
 *                                                                                 filters, by preset and colours.
 * @property {Array<[number, string]>}                                shading      The Classic shading.
 * @property {number}                                                 strength     How strong shading is.
 */

/**
 * The preview's look.
 *
 * @param {Preview}                preview What the screen holds.
 * @param {Object<string, string>} fields  The Maps fields' values, by name without
 *                                         creel_settings[…].
 * @return {import('../map/look').Look|null} The look, or null when the base map picked is a custom
 *         tile address that isn't one, or has no credit.
 */
export function previewLook( preview, fields ) {
	const custom = customMap( fields );
	const mapOf = ( id ) =>
		( 'custom' === id ? custom : preview.baseMaps[ id ] ) ?? null;
	const base = mapOf( fields.base_map );
	if ( ! base ) {
		return null;
	}
	const second = mapOf( fields.second_base_map );
	const colours =
		fields.map_colours in preview.colours ? fields.map_colours : 'full';
	// Bolder blue needs the base map's water colour.
	const bolder =
		'bolder' === fields.map_water && !! preview.waterFilters[ base.id ];
	const waterFilters = {};
	const layer = ( map ) => {
		const filters = bolder && preview.waterFilters[ map.id ]?.[ colours ];
		if ( ! filters ) {
			return { ...map, filter: preview.colours[ colours ] };
		}
		Object.assign( waterFilters, filters );

		return { ...map, filter: `url(#${ Object.keys( filters )[ 0 ] })` };
	};

	return {
		base: layer( base ),
		second: second && second.id !== base.id ? layer( second ) : null,
		outline: 'outlined' === fields.map_water ? preview.outline : null,
		waterFilters,
		shading: preview.shading,
		strength: preview.strength,
		zoomButtons: true,
		wheelZoom: false,
		fullScreen: true,
		view: null,
	};
}

/**
 * The custom tile address typed, as a base map: https, with {z}, {x} and {y} in it (as
 * Base_Maps::is_tile_address()), and a credit, as saving needs. Its credit shows as typed, as
 * text: links come once it's saved.
 *
 * @param {Object<string, string>} fields The Maps fields' values.
 * @return {import('../map/look').BaseMap|null} The base map, or null if it isn't a tile address
 *         or has no credit.
 */
function customMap( fields ) {
	const url = ( fields.custom_tile_url ?? '' ).trim();
	if (
		! url.startsWith( 'https://' ) ||
		! [ '{z}', '{x}', '{y}' ].every( ( part ) => url.includes( part ) ) ||
		/[\s"'<>\\]/.test( url )
	) {
		return null;
	}
	const credit = ( fields.custom_attribution ?? '' ).trim();
	if ( ! credit ) {
		return null;
	}
	const zoom = parseInt( fields.custom_max_zoom, 10 );

	return {
		id: 'custom',
		name: 'Custom',
		url,
		attribution: credit.replace(
			/[&<>"']/g,
			( character ) => ENTITIES[ character ]
		),
		maxZoom: Math.max(
			1,
			Math.min( CLOSEST_ZOOM, Number.isNaN( zoom ) ? CUSTOM_ZOOM : zoom )
		),
		servers: 'abc',
	};
}
