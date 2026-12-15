/**
 * Tests for the look Settings › creel › Maps' preview shows, from the fields as they stand.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, test } from 'vitest';
import { previewLook } from './preview-look';

const OSM = {
	id: 'openstreetmap',
	name: 'OpenStreetMap',
	url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
	attribution: '&copy; OpenStreetMap contributors',
	maxZoom: 19,
	servers: '',
};
const IMAGERY = {
	id: 'usgs-imagery',
	name: 'USGS Imagery',
	url: 'https://basemap.nationalmap.gov/arcgis/rest/services/USGSImageryOnly/MapServer/tile/{z}/{y}/{x}',
	attribution: 'U.S. Geological Survey',
	maxZoom: 16,
	servers: '',
};
const OUTLINE = { ...IMAGERY, id: 'usgs-hydro', name: 'USGS rivers and lakes' };
const CLASSIC = [
	[ 0, '#3b4cc0' ],
	[ 1, '#e4261b' ],
];

// What the screen holds, as Settings::render_map_preview_field() prints it.
const PREVIEW = {
	baseMaps: { openstreetmap: OSM, 'usgs-imagery': IMAGERY },
	outline: OUTLINE,
	colours: { full: '', muted: 'saturate(0.3)', grey: 'saturate(0)' },
	waterFilters: {
		openstreetmap: {
			full: {
				'creel-water-aad3df-full':
					'<filter id="creel-water-aad3df-full"/>',
			},
			grey: {
				'creel-water-aad3df-grey':
					'<filter id="creel-water-aad3df-grey"/>',
			},
		},
	},
	shading: CLASSIC,
	strength: 0.85,
};

const FIELDS = {
	base_map: 'openstreetmap',
	custom_tile_url: '',
	custom_attribution: '',
	custom_max_zoom: '19',
	map_colours: 'full',
	map_water: 'as-drawn',
	second_base_map: '',
};

describe( 'The preview of Settings › creel › Maps', () => {
	test( 'shows the base map picked, in the colours picked, with its shading', () => {
		const look = previewLook( PREVIEW, {
			...FIELDS,
			base_map: 'usgs-imagery',
			map_colours: 'muted',
		} );

		expect( look.base ).toEqual( { ...IMAGERY, filter: 'saturate(0.3)' } );
		expect( look.second ).toBeNull();
		expect( look.outline ).toBeNull();
		expect( look.waterFilters ).toEqual( {} );
		expect( look.shading ).toBe( CLASSIC );
		expect( look.strength ).toBe( 0.85 );
		expect( look.zoomButtons ).toBe( true );
		expect( look.wheelZoom ).toBe( false );
		expect( look.fullScreen ).toBe( true );
		expect( look.view ).toBeNull();
	} );

	test( 'turns water Bolder blue only on a base map whose water colour creel knows', () => {
		const look = previewLook( PREVIEW, {
			...FIELDS,
			map_colours: 'grey',
			map_water: 'bolder',
			second_base_map: 'usgs-imagery',
		} );

		expect( look.base.filter ).toBe( 'url(#creel-water-aad3df-grey)' );
		expect( look.waterFilters ).toEqual( {
			'creel-water-aad3df-grey': '<filter id="creel-water-aad3df-grey"/>',
		} );
		expect( look.second ).toEqual( { ...IMAGERY, filter: 'saturate(0)' } );
	} );

	test( 'draws water as drawn when Bolder blue is picked on a base map without a water colour', () => {
		const look = previewLook( PREVIEW, {
			...FIELDS,
			base_map: 'usgs-imagery',
			map_water: 'bolder',
			second_base_map: 'openstreetmap',
		} );

		expect( look.base.filter ).toBe( '' );
		expect( look.second.filter ).toBe( '' );
		expect( look.waterFilters ).toEqual( {} );
	} );

	test( 'outlines water with USGS’s rivers and lakes', () => {
		expect(
			previewLook( PREVIEW, { ...FIELDS, map_water: 'outlined' } ).outline
		).toBe( OUTLINE );
	} );

	test( 'offers no switch to the base map already shown', () => {
		expect(
			previewLook( PREVIEW, {
				...FIELDS,
				second_base_map: 'openstreetmap',
			} ).second
		).toBeNull();
	} );

	test( 'shows a custom tile address as typed, its credit as plain text', () => {
		const look = previewLook( PREVIEW, {
			...FIELDS,
			base_map: 'custom',
			custom_tile_url: ' https://{s}.tiles.example.com/{z}/{x}/{y}.png ',
			custom_attribution: 'Tiles <b>&</b> Example',
			custom_max_zoom: '40',
		} );

		expect( look.base ).toEqual( {
			id: 'custom',
			name: 'Custom',
			url: 'https://{s}.tiles.example.com/{z}/{x}/{y}.png',
			attribution: 'Tiles &lt;b&gt;&amp;&lt;/b&gt; Example',
			maxZoom: 22,
			servers: 'abc',
			filter: '',
		} );
	} );

	test( 'shows nothing for a custom tile address that isn’t one', () => {
		for ( const address of [
			'',
			'http://tiles.example.com/{z}/{x}/{y}.png',
			'https://tiles.example.com/{z}/{x}.png',
			'https://tiles.example.com/{z}/{x}/{y}.png" onerror="x',
		] ) {
			expect(
				previewLook( PREVIEW, {
					...FIELDS,
					base_map: 'custom',
					custom_tile_url: address,
					custom_attribution: 'Tiles © Example',
				} )
			).toBeNull();
		}
	} );

	test( 'shows nothing for a custom tile address without its credit', () => {
		for ( const credit of [ '', '  ' ] ) {
			expect(
				previewLook( PREVIEW, {
					...FIELDS,
					base_map: 'custom',
					custom_tile_url:
						'https://tiles.example.com/{z}/{x}/{y}.png',
					custom_attribution: credit,
				} )
			).toBeNull();
		}
	} );
} );
