/**
 * An overview map: soft heat shading of the squares its catches fall in, never their positions,
 * drawn from the data the page holds (Map_Data). Hovering a square outlines it and says how many
 * catches it holds; clicking it opens a popup of its newest four, each linking to its page. As the
 * map zooms out, neighbouring cells merge into bigger squares (./squares.js), and it stops zooming
 * in at level 15.
 *
 * License: GPL-2.0-or-later
 */
import { _n, sprintf } from '@wordpress/i18n';
import { HeatLayer } from 'leaflet.heat';
import { createMap, L } from './base-map';
import { cellsAcross, mergeCells, squareEdges } from './squares';

/**
 * The closest an overview map zooms in.
 */
const MAX_ZOOM = 15;

/**
 * The closest a map starts, fitting its catches: near enough to see where a square is.
 */
const START_ZOOM = 13;

/**
 * The Classic shading, from the fewest catches to the most (as Map_Picture's).
 */
const CLASSIC = {
	0: '#3b4cc0',
	0.35: '#22b8cf',
	0.55: '#7bd34f',
	0.75: '#ffd23f',
	1: '#e4261b',
};

/**
 * The colour a square is outlined in while it's pointed at.
 */
const OUTLINE = '#0b2a38';

/**
 * Draws an overview map in an element.
 *
 * @param {HTMLElement} element    The element the map fills.
 * @param {Object}      data       The map's data, as the page holds it.
 * @param {string}      data.size  Its cells' size: 250m, 1km or 5km.
 * @param {boolean}     data.more  Whether a popup ends "and N more".
 * @param {Object[]}    data.cells Its cells, each with how many catches it holds and its newest.
 */
export function drawOverview( element, { size, more, cells } ) {
	const map = createMap( element, { maxZoom: MAX_ZOOM } );
	const corners = cells.flatMap( ( cell ) => {
		const { south, west, north, east } = squareEdges( size, {
			...cell,
			across: 1,
		} );
		return [
			[ south, west ],
			[ north, east ],
		];
	} );
	map.fitBounds( L.latLngBounds( corners ), {
		padding: [ 32, 32 ],
		maxZoom: START_ZOOM,
	} );

	const heat = new HeatLayer( [], {
		max: 1,
		minOpacity: 0.2,
		// Every zoom gets its own squares, so the shading is full strength at each.
		maxZoom: 0,
		gradient: CLASSIC,
	} ).addTo( map );
	const squares = L.featureGroup().addTo( map );

	const draw = () => {
		const merged = mergeCells( cells, cellsAcross( size, map.getZoom() ) );
		const most = Math.max( ...merged.map( ( { count } ) => count ) );
		const points = [];
		let pixels = 0;

		squares.clearLayers();
		for ( const square of merged ) {
			const { south, west, north, east } = squareEdges( size, square );
			// The middle on the map, as the map draws it, not halfway in degrees.
			const middle = map.unproject(
				map
					.project( [ north, west ], 0 )
					.add( map.project( [ south, east ], 0 ) )
					.divideBy( 2 ),
				0
			);
			points.push( [
				middle.lat,
				middle.lng,
				0.3 +
					( 0.7 * Math.log( 1 + square.count ) ) /
						Math.log( 1 + most ),
			] );
			pixels =
				map.project( [ north, east ] ).x -
				map.project( [ north, west ] ).x;
			squares.addLayer(
				squareLayer(
					L.latLngBounds( [ south, west ], [ north, east ] ),
					square,
					more
				)
			);
		}

		const radius = Math.max( 12, pixels * 0.75 );
		heat.setOptions( { radius, blur: radius * 0.9 } );
		heat.setLatLngs( points );
	};
	draw();
	map.on( 'zoomend', draw );
}

/**
 * A square as something to point at: outlined with its count while pointed at, and opening its
 * popup when clicked. It's otherwise unseen, under the shading.
 *
 * @param {L.LatLngBounds} bounds The square's edges.
 * @param {Object}         square The square.
 * @param {boolean}        more   Whether its popup ends "and N more".
 * @return {L.Rectangle} The square's layer.
 */
function squareLayer( bounds, square, more ) {
	const layer = L.rectangle( bounds, {
		stroke: false,
		fillOpacity: 0,
		color: OUTLINE,
		weight: 2,
	} );
	layer.on( 'mouseover', () => layer.setStyle( { stroke: true } ) );
	layer.on( 'mouseout', () => layer.setStyle( { stroke: false } ) );
	layer.bindTooltip(
		textElement(
			'span',
			sprintf(
				/* translators: %d: how many catches. */
				_n( '%d catch', '%d catches', square.count, 'creel' ),
				square.count
			)
		),
		{ sticky: true, direction: 'top' }
	);
	layer.bindPopup( () => popup( square, more ), {
		maxWidth: 300,
		minWidth: 230,
	} );

	return layer;
}

/**
 * A square's popup: how many catches it holds, its newest four, each with its cover, title, date
 * and location, linking to its page, and then, on some maps, how many more.
 *
 * @param {Object}  square The square.
 * @param {boolean} more   Whether it ends "and N more".
 * @return {HTMLElement} The popup's content.
 */
function popup( square, more ) {
	const content = document.createElement( 'div' );
	content.className = 'creel-map-popup';
	content.append(
		textElement(
			'p',
			sprintf(
				/* translators: %d: how many catches. */
				_n(
					'%d catch in this square',
					'%d catches in this square',
					square.count,
					'creel'
				),
				square.count
			),
			'creel-map-popup-count'
		)
	);

	const list = document.createElement( 'ul' );
	for ( const entry of square.newest ) {
		const link = document.createElement( 'a' );
		link.href = entry.link;
		if ( entry.cover ) {
			const cover = document.createElement( 'img' );
			cover.src = entry.cover;
			cover.alt = '';
			cover.loading = 'lazy';
			link.append( cover );
		}
		const text = document.createElement( 'span' );
		text.append( textElement( 'strong', entry.title ) );
		const facts = [ entry.date, entry.location ]
			.filter( Boolean )
			.join( ' · ' );
		if ( facts ) {
			text.append(
				textElement( 'span', facts, 'creel-map-popup-facts' )
			);
		}
		link.append( text );
		const item = document.createElement( 'li' );
		item.append( link );
		list.append( item );
	}
	content.append( list );

	const others = square.count - square.newest.length;
	if ( more && others > 0 ) {
		content.append(
			textElement(
				'p',
				sprintf(
					/* translators: %d: how many more catches. */
					_n( 'and %d more', 'and %d more', others, 'creel' ),
					others
				),
				'creel-map-popup-more'
			)
		);
	}

	return content;
}

/**
 * An element holding some words, as text.
 *
 * @param {string} tag         The element's tag.
 * @param {string} text        The words.
 * @param {string} [className] Its class.
 * @return {HTMLElement} The element.
 */
function textElement( tag, text, className = '' ) {
	const element = document.createElement( tag );
	element.textContent = text;
	if ( className ) {
		element.className = className;
	}
	return element;
}
