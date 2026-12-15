/**
 * An overview map: soft heat shading of the squares its catches fall in, never their positions,
 * drawn from the data the page holds (Map_Data). Hovering a square outlines it and says how many
 * catches it holds; clicking it opens a popup of its newest four, each linking to its page, then
 * either "See all N in the list", opening the square's catches on the Catches page, or "and N
 * more". As the map zooms out, neighbouring cells merge into bigger squares (./squares.js), and it
 * stops zooming in at level 15. A map's filters give it new data to draw (see show()).
 *
 * Its look (./look.js) gives its base map, its buttons, its shading's colours and strength, and
 * the view it starts at, which otherwise fits all its catches.
 *
 * License: GPL-2.0-or-later
 */
import { _n, sprintf } from '@wordpress/i18n';
import { HeatLayer } from 'leaflet.heat';
import { createMap, L } from './base-map';
import { cellsAcross, mergeCells, squareEdges, squareId } from './squares';

/**
 * The closest an overview map zooms in.
 */
const MAX_ZOOM = 15;

/**
 * The closest a map starts, fitting its catches: near enough to see where a square is.
 */
const START_ZOOM = 13;

/**
 * The colour a square is outlined in while it's pointed at.
 */
const OUTLINE = '#0b2a38';

/**
 * An overview map's data, as the page holds it.
 *
 * @typedef {Object} MapData
 * @property {string}                     size  Its cells' size: 250m, 1km or 5km.
 * @property {string}                     list  The Catches page's address listing its catches,
 *                                              which a popup's "See all N in the list" adds its
 *                                              square to, or '' for popups that end "and N more".
 * @property {import('./squares').Cell[]} cells Its cells, each with how many catches it holds and its newest.
 */

/**
 * Draws an overview map in an element.
 *
 * @param {HTMLElement}           element          The element the map fills.
 * @param {MapData}               data             The map's data.
 * @param {Object}                options          How it's drawn.
 * @param {import('./look').Look} options.look     Its look.
 * @param {string}                [options.zoomAt] The corner of its buttons, as Leaflet
 *                                                 names it, such as topright, out of the
 *                                                 way of filters at the top left.
 * @return {{map: L.Map, show: (data: MapData) => void}} The map, and a way to show other data,
 *         fitting its catches.
 */
export function drawOverview( element, data, { look, zoomAt = 'topleft' } ) {
	const map = createMap( element, look, { maxZoom: MAX_ZOOM, zoomAt } );
	element.style.setProperty( '--creel-shading-strength', look.strength );
	let shown = data;

	// Fits the map to its catches. A map with none shows the world.
	const fit = () => {
		const corners = shown.cells.flatMap( ( cell ) => {
			const { south, west, north, east } = squareEdges( shown.size, {
				...cell,
				across: 1,
			} );
			return [
				[ south, west ],
				[ north, east ],
			];
		} );
		if ( corners.length ) {
			map.fitBounds( L.latLngBounds( corners ), {
				padding: [ 32, 32 ],
				maxZoom: START_ZOOM,
			} );
		} else {
			map.fitWorld();
		}
	};
	if ( look.view ) {
		map.setView(
			[ look.view.latitude, look.view.longitude ],
			look.view.zoom
		);
	} else {
		fit();
	}

	const heat = new HeatLayer( [], {
		max: 1,
		minOpacity: 0.2,
		// Every zoom gets its own squares, so the shading is full strength at each.
		maxZoom: 0,
		gradient: Object.fromEntries( look.shading ),
	} ).addTo( map );
	const squares = L.featureGroup().addTo( map );

	const draw = () => {
		const { size, cells } = shown;
		const merged = mergeCells( cells, cellsAcross( size, map.getZoom() ) );
		const most = Math.max( 1, ...merged.map( ( { count } ) => count ) );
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
					shown
				)
			);
		}

		const radius = Math.max( 12, pixels * 0.75 );
		heat.setOptions( { radius, blur: radius * 0.9 } );
		heat.setLatLngs( points );
	};
	draw();
	map.on( 'zoomend', draw );

	return {
		map,
		show( other ) {
			shown = other;
			map.closePopup();
			fit();
			draw();
		},
	};
}

/**
 * A square as something to point at: outlined with its count while pointed at, and opening its
 * popup when clicked. It's otherwise unseen, under the shading.
 *
 * @param {L.LatLngBounds}             bounds The square's edges.
 * @param {import('./squares').Square} square The square.
 * @param {MapData}                    data   The map's data.
 * @return {L.Rectangle} The square's layer.
 */
function squareLayer( bounds, square, data ) {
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
	layer.bindPopup( () => popup( square, data ), {
		maxWidth: 300,
		minWidth: 230,
	} );

	return layer;
}

/**
 * A square's popup: how many catches it holds, its newest four, each with its cover, title, date
 * and location, linking to its page, and then a link to them all on the Catches page or, on some
 * maps, how many more.
 *
 * @param {import('./squares').Square} square The square.
 * @param {MapData}                    data   The map's data.
 * @return {HTMLElement} The popup's content.
 */
function popup( square, { size, list } ) {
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

	const entries = document.createElement( 'ul' );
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
		entries.append( item );
	}
	content.append( entries );

	const others = square.count - square.newest.length;
	if ( list ) {
		const all = textElement(
			'a',
			sprintf(
				/* translators: %d: how many catches a map square holds. */
				_n(
					'See %d in the list →',
					'See all %d in the list →',
					square.count,
					'creel'
				),
				square.count
			),
			'creel-map-popup-all'
		);
		all.href = `${ list }${ list.includes( '?' ) ? '&' : '?' }square=${ squareId(
			size,
			square
		) }`;
		content.append( all );
	} else if ( others > 0 ) {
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
