/**
 * Tests for the Conditions box's states: a catch's conditions as text, its corrections as typed and
 * sent, and the line per source saying where the values came from or why one is missing.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import {
	badCorrections,
	boxRows,
	correctFields,
	correctionChanges,
	fieldText,
	settled,
	sourceLines,
	typedAfter,
	typedOf,
	unitOf,
	waterHidden,
	withoutCorrection,
} from './conditions';

/**
 * The names creel gives the conditions' values, as Photo_Import_Screen prints them.
 */
const NAMES = {
	skies: {
		sunny: 'Sunny',
		'partly-cloudy': 'Partly cloudy',
		overcast: 'Overcast',
		fog: 'Fog',
		rain: 'Rain',
		snow: 'Snow',
		thunderstorm: 'Thunderstorm',
		clear: 'Clear',
	},
	sunStages: { dawn: 'Dawn', day: 'Day', dusk: 'Dusk', night: 'Night' },
	moonPhases: {
		'first-quarter': 'First quarter',
		'full-moon': 'Full moon',
	},
	trends: { rising: 'rising', falling: 'falling', steady: 'steady' },
	points: {
		n: 'N',
		ne: 'NE',
		e: 'E',
		se: 'SE',
		s: 'S',
		sw: 'SW',
		w: 'W',
		nw: 'NW',
	},
	settingsUrl: 'https://example.com/wp-admin/options-general.php?page=creel',
};

/**
 * Where the tests are: an imperial journal in English as the US writes it.
 */
const IMPERIAL = { units: 'imperial', names: NAMES, locale: 'en-US' };
const METRIC = { ...IMPERIAL, units: 'metric' };

/**
 * A catch off Oregon at 5:10 am on a river with a gauge, everything found, as the catches route
 * gives its conditions.
 */
const FOUND = {
	values: {
		sun_stage: 'dawn',
		moon_phase: 'first-quarter',
		sky: 'partly-cloudy',
		air_temperature: 14.2,
		wind_speed: 19.7,
		wind_direction: 345,
		pressure: 1018.8,
		pressure_trend: 'steady',
		flow: 29.704372,
		level: 0.758952,
		water_temperature: 19.9,
	},
	corrections: {},
	missing: {},
	sources: {
		weather: { looked_up: '2026-10-17T11:48:00-04:00', last_tried: null },
		water: {
			looked_up: '2026-10-17T11:49:00-04:00',
			last_tried: null,
			gauge: {
				id: 'USGS-99990001',
				name: 'EXAMPLE RIVER NEAR MILLBROOK',
			},
			location: { name: 'Upper river', link: 'https://example.com/loc' },
		},
	},
	water_hidden: false,
};

/**
 * The conditions with some of creel's values missing, each for a reason.
 *
 * @param {Object<string, string>} missing The reasons, by condition.
 * @param {Object}                 sources More about the sources.
 * @return {Object} The conditions.
 */
function without( missing, sources = {} ) {
	const values = { ...FOUND.values };
	for ( const condition of Object.keys( missing ) ) {
		delete values[ condition ];
	}

	return {
		...FOUND,
		values,
		missing,
		sources: {
			weather: { ...FOUND.sources.weather, ...sources.weather },
			water: { ...FOUND.sources.water, ...sources.water },
		},
	};
}

const WEATHER = [
	'sky',
	'air_temperature',
	'wind_speed',
	'wind_direction',
	'pressure',
	'pressure_trend',
];
const WATER = [ 'flow', 'level', 'water_temperature' ];

/**
 * Each of some conditions missing for one reason.
 *
 * @param {string[]} conditions The conditions.
 * @param {string}   reason     Why.
 * @return {Object<string, string>} The reasons, by condition.
 */
const each = ( conditions, reason ) =>
	Object.fromEntries(
		conditions.map( ( condition ) => [ condition, reason ] )
	);

/**
 * Lines with their spaces made plain: some languages' times put a narrow one before AM.
 *
 * @param {Array<{text: string}>} lines The lines.
 * @return {string[]} Their text, plain.
 */
const plain = ( lines ) =>
	lines.map( ( line ) => line.text.replace( /\s/g, ' ' ) );

describe( 'boxRows', () => {
	it( 'shows each condition as text under its label, in imperial', () => {
		expect(
			boxRows( FOUND, {}, IMPERIAL ).map( ( row ) => [
				row.label,
				row.text,
			] )
		).toEqual( [
			[ 'Sky', 'Partly cloudy' ],
			[ 'Air temperature', '58°F' ],
			[ 'Wind', '12 mph from the N' ],
			[ 'Pressure', '30.09 inHg, steady' ],
			[ 'Sun stage', 'Dawn' ],
			[ 'Moon', 'First quarter' ],
			[ 'Flow', '1,049 ft³/s' ],
			[ 'Level', '2.49 ft' ],
			[ 'Water temperature', '68°F' ],
		] );
	} );

	it( 'shows them in metric', () => {
		expect(
			boxRows( FOUND, {}, METRIC ).map( ( row ) => row.text )
		).toEqual( [
			'Partly cloudy',
			'14°C',
			'20 km/h from the N',
			'1019 hPa, steady',
			'Dawn',
			'First quarter',
			'29.7 m³/s',
			'0.76 m',
			'20°C',
		] );
	} );

	it( 'leaves out a condition creel has no value for, and reads a sunny sky at night as Clear', () => {
		const night = without( {
			...each( WATER, 'no_gauge' ),
			wind_direction: 'none_found',
		} );
		night.values = { ...night.values, sky: 'sunny', sun_stage: 'night' };

		expect(
			boxRows( night, {}, IMPERIAL ).map( ( row ) => [
				row.field,
				row.text,
			] )
		).toEqual( [
			[ 'sky', 'Clear' ],
			[ 'air', '58°F' ],
			[ 'wind', '12 mph' ],
			[ 'pressure', '30.09 inHg, steady' ],
			[ 'sun', 'Night' ],
			[ 'moon', 'First quarter' ],
		] );
	} );

	it( 'marks a correction as typed, with creel’s own value to put back', () => {
		const rows = boxRows( FOUND, { sky: 'fog' }, IMPERIAL );

		expect( rows[ 0 ] ).toEqual( {
			field: 'sky',
			label: 'Sky',
			text: 'Fog',
			typed: true,
			creel: 'Partly cloudy',
		} );
		expect( rows.filter( ( row ) => row.typed ) ).toHaveLength( 1 );
	} );

	it( 'gives a value typed where creel found none nothing to put back, so it can only be removed', () => {
		const creek = without( { water_temperature: 'not_measured' } );

		expect(
			boxRows( creek, { water_temperature: '55' }, IMPERIAL ).at( -1 )
		).toEqual( {
			field: 'water',
			label: 'Water temperature',
			text: '55°F',
			typed: true,
			creel: '',
		} );
	} );

	it( 'shows the wind with its typed direction, and creel’s whole wind to put back', () => {
		const wind = boxRows( FOUND, { wind_direction: 'e' }, IMPERIAL )[ 2 ];

		expect( [ wind.text, wind.typed, wind.creel ] ).toEqual( [
			'12 mph from the E',
			true,
			'12 mph from the N',
		] );
	} );

	it( 'shows creel’s value while a field is emptied or holds what isn’t a number', () => {
		const rows = boxRows(
			FOUND,
			{ air_temperature: '', flow: 'lots' },
			IMPERIAL
		);

		expect( [ rows[ 1 ].text, rows[ 1 ].typed ] ).toEqual( [
			'58°F',
			false,
		] );
		expect( [ rows[ 6 ].text, rows[ 6 ].typed ] ).toEqual( [
			'1,049 ft³/s',
			false,
		] );
	} );
} );

describe( 'typing corrections', () => {
	it( 'shows creel’s value in each field until one is typed, in the unit system', () => {
		expect(
			[
				'sky',
				'air_temperature',
				'wind_speed',
				'wind_direction',
				'pressure',
				'pressure_trend',
				'flow',
				'level',
				'water_temperature',
			].map( ( condition ) =>
				fieldText( condition, { pressure: '30.2' }, FOUND, 'imperial' )
			)
		).toEqual( [
			'partly-cloudy',
			'58',
			'12',
			'n',
			'30.2',
			'steady',
			'1049',
			'2.49',
			'68',
		] );
		expect(
			fieldText( 'flow', {}, without( { flow: 'no_gauge' } ), 'metric' )
		).toBe( '' );
	} );

	it( 'names each number field’s unit in the unit system', () => {
		expect(
			[
				'air_temperature',
				'wind_speed',
				'pressure',
				'flow',
				'level',
				'water_temperature',
			].map( ( condition ) => [
				unitOf( condition, 'imperial' ),
				unitOf( condition, 'metric' ),
			] )
		).toEqual( [
			[ '°F', '°C' ],
			[ 'mph', 'km/h' ],
			[ 'inHg', 'hPa' ],
			[ 'ft³/s', 'm³/s' ],
			[ 'ft', 'm' ],
			[ '°F', '°C' ],
		] );
	} );

	it( 'keeps what’s typed, but drops a value typed back to creel’s own', () => {
		let typed = typedAfter( {}, 'air_temperature', '5', FOUND, 'imperial' );
		typed = typedAfter( typed, 'air_temperature', '50', FOUND, 'imperial' );
		expect( typed ).toEqual( { air_temperature: '50' } );

		expect(
			typedAfter( typed, 'air_temperature', '58', FOUND, 'imperial' )
		).toEqual( {} );
		expect(
			typedAfter( {}, 'sky', 'partly-cloudy', FOUND, 'imperial' )
		).toEqual( {} );
		expect(
			typedAfter( {}, 'wind_direction', 'n', FOUND, 'imperial' )
		).toEqual( {} );
	} );

	it( 'keeps a decimal point typed after creel’s own digits, so more can follow', () => {
		const metric = typedAfter(
			{},
			'level',
			'0.76',
			{ values: { level: 2 } },
			'metric'
		);
		expect( metric ).toEqual( { level: '0.76' } );
		expect(
			typedAfter( {}, 'level', '2.', { values: { level: 2 } }, 'metric' )
		).toEqual( { level: '2.' } );
		expect(
			fieldText(
				'level',
				typedAfter(
					{},
					'level',
					'2.',
					{ values: { level: 2 } },
					'metric'
				),
				{ values: { level: 2 } },
				'metric'
			)
		).toBe( '2.' );
	} );

	it( 'keeps an emptied field empty while it’s typed in, and lets it go once the box is done', () => {
		const typed = typedAfter(
			{ sky: 'fog' },
			'air_temperature',
			'',
			FOUND,
			'imperial'
		);

		expect( typed ).toEqual( { sky: 'fog', air_temperature: '' } );
		expect( settled( typed ) ).toEqual( { sky: 'fog' } );
	} );

	it( 'puts creel’s value back for every condition of a field', () => {
		expect(
			withoutCorrection(
				{ wind_speed: '3', wind_direction: 'e', sky: 'fog' },
				'wind'
			)
		).toEqual( { sky: 'fog' } );
	} );

	it( 'says which fields hold what isn’t a number', () => {
		expect(
			badCorrections( {
				air_temperature: 'warm',
				wind_speed: '4,5',
				pressure: '-',
				flow: '',
				water_temperature: '-1.5',
			} )
		).toEqual( [ 'air', 'pressure' ] );
	} );

	it( 'marks each field typed in, with creel’s value or why it has none', () => {
		const creek = without( { water_temperature: 'not_measured' } );

		expect(
			correctFields(
				creek,
				{ sky: 'fog', water_temperature: '55' },
				IMPERIAL
			).map( ( field ) => [
				field.field,
				field.typed,
				field.creel,
				field.why,
			] )
		).toEqual( [
			[ 'sky', true, 'Partly cloudy', '' ],
			[ 'air', false, '58°F', '' ],
			[ 'wind', false, '12 mph from the N', '' ],
			[ 'pressure', false, '30.09 inHg, steady', '' ],
			[ 'flow', false, '1,049 ft³/s', '' ],
			[ 'level', false, '2.49 ft', '' ],
			[ 'water', true, '', 'Its gauge doesn’t measure it.' ],
		] );
	} );
} );

describe( 'corrections sent', () => {
	it( 'reads the catch’s corrections into the fields, in the unit system', () => {
		expect(
			typedOf(
				{
					...FOUND,
					corrections: {
						sky: 'fog',
						air_temperature: 7.222222,
						wind_direction: 90,
						pressure: 1022.6,
						level: 0.9,
					},
				},
				'imperial'
			)
		).toEqual( {
			sky: 'fog',
			air_temperature: '45',
			wind_direction: 'e',
			pressure: '30.2',
			level: '2.95',
		} );
		expect( typedOf( undefined, 'metric' ) ).toEqual( {} );
	} );

	it( 'sends each correction changed, in metric, and null for one put back', () => {
		expect(
			correctionChanges(
				{ sky: 'fog', level: '2.95', flow: '1000' },
				{
					level: '2.95',
					flow: '1000',
					air_temperature: '45',
					wind_direction: 'se',
					pressure: '30',
					water_temperature: '',
				},
				'imperial'
			)
		).toEqual( {
			sky: null,
			air_temperature: 7.2222,
			wind_direction: 135,
			pressure: 1015.9166,
		} );
	} );

	it( 'sends nothing when nothing changed', () => {
		expect(
			correctionChanges( { sky: 'fog' }, { sky: 'fog' }, 'metric' )
		).toEqual( {} );
		expect(
			correctionChanges( {}, { air_temperature: '' }, 'metric' )
		).toEqual( {} );
	} );
} );

describe( 'sourceLines', () => {
	it( 'says where each source’s values came from', () => {
		expect( plain( sourceLines( FOUND, {}, IMPERIAL ) ) ).toEqual( [
			'Weather from <a>Open-Meteo.com</a>, looked up Oct 17 at 11:48 AM.',
			'Water from gauge USGS-99990001 · EXAMPLE RIVER NEAR MILLBROOK, set on Upper river.',
		] );
	} );

	it( 'says a gauge doesn’t measure water temperature', () => {
		expect(
			plain(
				sourceLines(
					without( { water_temperature: 'not_measured' } ),
					{},
					IMPERIAL
				)
			)[ 1 ]
		).toBe(
			'Water from gauge USGS-99990001 · EXAMPLE RIVER NEAR MILLBROOK, set on Upper river. It doesn’t measure water temperature.'
		);
	} );

	it( 'says the catch has no time or position', () => {
		expect(
			plain(
				sourceLines(
					without( {
						sun_stage: 'no_time_or_position',
						...each( WEATHER, 'no_time_or_position' ),
						...each( WATER, 'no_location' ),
					} ),
					{},
					IMPERIAL
				)
			)
		).toEqual( [
			'No weather or sun stage: they need the catch’s time and position.',
			'No water conditions: the catch has no location.',
		] );
	} );

	it( 'says the location has no gauge, with a link to pick one', () => {
		const lines = sourceLines(
			without( each( WATER, 'no_gauge' ), {
				water: { gauge: null, looked_up: null },
			} ),
			{},
			IMPERIAL
		);

		expect( lines[ 1 ] ).toEqual( {
			text: 'No water conditions: Upper river has no gauge. <a>Pick one on its screen</a> if it’s on a river.',
			url: 'https://example.com/loc',
		} );
	} );

	it( 'says the service didn’t answer and creel will try again', () => {
		expect(
			plain(
				sourceLines(
					without(
						{
							...each( WEATHER, 'no_answer' ),
							...each( WATER, 'not_yet' ),
						},
						{
							weather: {
								looked_up: null,
								last_tried: '2026-10-17T11:48:00-04:00',
							},
							water: {
								looked_up: null,
								last_tried: '2026-10-17T12:03:00-04:00',
							},
						}
					),
					{},
					IMPERIAL
				)
			)
		).toEqual( [
			'No weather: Open-Meteo didn’t answer (last tried Oct 17 at 11:48 AM). creel will try again.',
			'No water conditions yet: the gauge hadn’t sent its readings (last tried Oct 17 at 12:03 PM). creel will try again.',
		] );
	} );

	it( 'promises no other try once creel stopped trying', () => {
		const line = plain(
			sourceLines(
				without( each( WEATHER, 'gave_up' ), {
					weather: {
						looked_up: null,
						last_tried: '2026-10-24T11:48:00-04:00',
					},
				} ),
				{},
				IMPERIAL
			)
		)[ 0 ];

		expect( line ).toBe(
			'No weather: creel stopped trying after a week of failed lookups (last tried Oct 24 at 11:48 AM).'
		);
		expect( line ).not.toContain( 'will try again' );
	} );

	it( 'says when a service is off or waits to look them up', () => {
		const lines = sourceLines(
			without(
				{ ...each( WEATHER, 'off' ), ...each( WATER, 'waiting' ) },
				{
					weather: { looked_up: null },
					water: { looked_up: null },
				}
			),
			{},
			IMPERIAL
		);

		expect( lines ).toEqual( [
			{
				text: 'No weather: looking it up is off in <a>Settings › creel</a>.',
				url: NAMES.settingsUrl,
			},
			{ text: 'No water conditions yet: creel will look them up soon.' },
		] );
	} );

	it( 'says a Hidden catch’s water isn’t seen, while water shows', () => {
		expect(
			sourceLines( FOUND, {}, { ...IMPERIAL, hidden: true } ).at( -1 )
		).toEqual( {
			text: 'Visitors don’t see the water conditions: this catch is Hidden.',
			hidden: true,
		} );

		const noGauge = without( each( WATER, 'no_gauge' ) );
		expect(
			sourceLines( noGauge, {}, { ...IMPERIAL, hidden: true } )
		).toHaveLength( 2 );
		expect(
			sourceLines(
				noGauge,
				{ water_temperature: '55' },
				{ ...IMPERIAL, hidden: true }
			).at( -1 ).hidden
		).toBe( true );
	} );
} );

describe( 'waterHidden', () => {
	const SITE = {
		locations: [
			{ id: 1, name: 'Upper river', hidden: false },
			{ id: 2, name: 'Secret spring', hidden: true },
		],
		newLocationsHidden: false,
	};
	const OPENED = { privacy: '', location: 'Upper river' };

	it( 'goes by the site’s answer while the privacy level and location are as opened', () => {
		expect(
			waterHidden( OPENED, OPENED, { water_hidden: true }, SITE )
		).toBe( true );
		expect(
			waterHidden( OPENED, OPENED, { water_hidden: false }, SITE )
		).toBe( false );
	} );

	it( 'goes by the form once either changes', () => {
		expect(
			waterHidden(
				{ ...OPENED, privacy: 'hidden' },
				OPENED,
				{ water_hidden: false },
				SITE
			)
		).toBe( true );
		expect(
			waterHidden(
				{ ...OPENED, location: 'Secret spring' },
				OPENED,
				{ water_hidden: false },
				SITE
			)
		).toBe( true );
		expect(
			waterHidden(
				{ privacy: '', location: 'Upper river' },
				{ privacy: 'hidden', location: 'Upper river' },
				{ water_hidden: true },
				SITE
			)
		).toBe( false );
	} );

	it( 'takes a catch with no location as Hidden where the site’s default is Hidden', () => {
		expect(
			waterHidden(
				{ privacy: '', location: '' },
				OPENED,
				{ water_hidden: false },
				{ ...SITE, newLocationsHidden: true }
			)
		).toBe( true );
	} );
} );
