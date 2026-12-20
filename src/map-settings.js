/**
 * Settings › creel › Maps' live preview: the journal's catches as an overview map, drawn by the
 * shared map code in the look the fields below it give (./map-settings/preview-look.js), redrawn
 * as they change and before they're saved. It keeps the view the angler moved it to, and its
 * legend opens from its (i) button as visitors' does (./map/legend.js).
 *
 * It also shows the custom tile address's fields only while it's picked, and offers Bolder blue
 * only on base maps whose water colour creel knows.
 *
 * License: GPL-2.0-or-later
 */
import { __ } from '@wordpress/i18n';
import { drawOverview } from './map/overview';
import { toggleLegendsOnPress } from './map/legend';
import { previewLook } from './map-settings/preview-look';
import './map-settings/preview.css';

/**
 * The fields' names start with the option's.
 */
const OPTION = 'creel_settings';

/**
 * How long typing pauses before the preview redraws, in milliseconds.
 */
const PAUSE = 400;

const preview = document.querySelector( '.creel-map-preview' );
const settings = preview?.closest( 'form' );

if ( preview && settings ) {
	const data = JSON.parse( preview.dataset.creelPreview );
	const legend = preview.querySelector( '.creel-map-legend' );
	toggleLegendsOnPress();
	const note = document.createElement( 'p' );
	note.className = 'creel-map-preview-note';
	note.hidden = true;
	preview.querySelector( '.creel-map-frame' ).append( note );
	let shown = null;
	let wait;

	const draw = () => {
		const fields = valuesOf( settings );
		offerChoices( settings, data, fields );

		const look = previewLook( data, fields );
		// A new element each time, as the map code listens on it.
		const old = preview.querySelector( '.creel-map' );
		const element = old.cloneNode( false );
		const view = shown && {
			latitude: shown.map.getCenter().lat,
			longitude: shown.map.getCenter().lng,
			zoom: shown.map.getZoom(),
		};
		shown?.map.remove();
		old.replaceWith( element );
		shown = null;

		note.hidden = !! look;
		note.textContent = look
			? ''
			: __(
					'Type a tile address starting with https://, with {z}, {x} and {y} in it, and its provider’s credit, to see it here.',
					'creel'
				);
		if ( look ) {
			shown = drawOverview( element, data.map, {
				look: { ...look, view: view ?? look.view },
			} );
		}
		showLegend( legend, data, fields );
	};

	settings.addEventListener( 'change', draw );
	settings.addEventListener( 'input', ( event ) => {
		if ( 'text' === event.target.type || 'url' === event.target.type ) {
			window.clearTimeout( wait );
			wait = window.setTimeout( draw, PAUSE );
		}
	} );
	draw();
}

/**
 * The Maps fields' values, by name without creel_settings[…]. A tick's hidden 0 comes before it,
 * so a ticked box's 1 is the one kept.
 *
 * @param {HTMLFormElement} form The settings' form.
 * @return {Object<string, string>} The values.
 */
function valuesOf( form ) {
	const values = {};
	for ( const [ name, value ] of new window.FormData( form ) ) {
		if ( name.startsWith( `${ OPTION }[` ) ) {
			values[ name.slice( OPTION.length + 1, -1 ) ] = value;
		}
	}

	return values;
}

/**
 * Shows the custom tile address's fields only while it's picked, and offers Bolder blue only on
 * base maps whose water colour creel knows, moving the choice to As drawn when it's taken away.
 *
 * @param {HTMLFormElement}        form   The settings' form.
 * @param {Object}                 data   What the screen holds for the preview.
 * @param {Object<string, string>} fields The Maps fields' values.
 */
function offerChoices( form, data, fields ) {
	const custom = form.querySelector( '.creel-custom-base-map' );
	if ( custom ) {
		custom.hidden = 'custom' !== fields.base_map;
	}

	const bolder = form.querySelector(
		`input[name="${ OPTION }[map_water]"][value="bolder"]`
	);
	if ( ! bolder ) {
		return;
	}
	bolder.disabled = ! ( fields.base_map in data.waterFilters );
	if ( bolder.disabled && bolder.checked ) {
		bolder.checked = false;
		form.querySelector(
			`input[name="${ OPTION }[map_water]"][value="as-drawn"]`
		).checked = true;
		fields.map_water = 'as-drawn';
	}
}

/**
 * Shows the legend as visitors will see it (Map_Html::legend()): behind its (i) button, the
 * shading, and the angler's wording or creel's own; or nothing while it's turned off.
 *
 * @param {HTMLElement}            legend The legend's box.
 * @param {Object}                 data   What the screen holds for the preview.
 * @param {Object<string, string>} fields The Maps fields' values.
 */
function showLegend( legend, data, fields ) {
	legend.hidden = '1' !== fields.map_legend;
	const ramp = document.createElement( 'span' );
	ramp.className = 'creel-map-legend-ramp';
	ramp.setAttribute( 'aria-hidden', 'true' );
	ramp.style.background = `linear-gradient(90deg, ${ data.shading
		.map( ( [ at, colour ] ) => `${ colour } ${ at * 100 }%` )
		.join( ', ' ) })`;
	const scale = document.createElement( 'span' );
	scale.className = 'creel-map-legend-scale';
	scale.append(
		`${ __( 'Fewer', 'creel' ) } `,
		ramp,
		` ${ __( 'More', 'creel' ) }`
	);
	const dot = document.createElement( 'span' );
	dot.setAttribute( 'aria-hidden', 'true' );
	dot.textContent = '·';
	legend
		.querySelector( '.creel-map-legend-text' )
		.replaceChildren(
			scale,
			' ',
			dot,
			' ',
			( fields.map_legend_text?.trim() || data.legend.own ).replaceAll(
				'{size}',
				data.legend.size
			)
		);
}
