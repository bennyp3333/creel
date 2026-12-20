/**
 * The Conditions box in More (decided in #115, moved in #169): a catch's conditions as text, in the
 * journal's unit system, each with a small label; the angler's corrections, typed in fields that
 * Correct opens; and a line per source saying where the values came from or why one is missing.
 *
 * The catches route gives the conditions in metric (see Catch_Rest): creel's values, the
 * corrections, why each value creel has none for is missing, and the sources. The form holds the
 * corrections as typed: numbers in the unit system, the sky and trend by their keys and the wind's
 * direction by its compass point. A value typed back to creel's own is no correction.
 *
 * It knows nothing of the page or of HTTP, so it's tested on its own.
 *
 * License: GPL-2.0-or-later
 */
import { __, _x, sprintf } from '@wordpress/i18n';
import { locationHidden } from './new-session';

/**
 * The fields Correct opens, in order, each with the conditions it holds: its label is for the
 * first.
 */
export const FIELDS = {
	sky: [ 'sky' ],
	air: [ 'air_temperature' ],
	wind: [ 'wind_speed', 'wind_direction' ],
	pressure: [ 'pressure', 'pressure_trend' ],
	flow: [ 'flow' ],
	level: [ 'level' ],
	water: [ 'water_temperature' ],
};

/**
 * The box's rows, in order, each with the conditions it shows.
 */
const ROWS = {
	sky: FIELDS.sky,
	air: FIELDS.air,
	wind: FIELDS.wind,
	pressure: FIELDS.pressure,
	sun: [ 'sun_stage' ],
	moon: [ 'moon_phase' ],
	flow: FIELDS.flow,
	level: FIELDS.level,
	water: FIELDS.water,
};

/**
 * The conditions that are numbers, each with its quantity (see UNITS).
 */
const QUANTITIES = {
	air_temperature: 'temperature',
	wind_speed: 'speed',
	pressure: 'pressure',
	flow: 'flow',
	level: 'level',
	water_temperature: 'temperature',
};

/**
 * The compass points, clockwise from north, as Weather::POINTS.
 */
const POINTS = [ 'n', 'ne', 'e', 'se', 's', 'sw', 'w', 'nw' ];

/**
 * The water's conditions, which a Hidden catch's visitors don't see.
 */
const WATER = [ 'flow', 'level', 'water_temperature' ];

/**
 * Each quantity in each unit system, as Units shows it: from metric, to metric, and how many
 * decimals it's shown with.
 */
const UNITS = {
	imperial: {
		temperature: [
			( c ) => ( c * 9 ) / 5 + 32,
			( f ) => ( ( f - 32 ) * 5 ) / 9,
			0,
		],
		speed: [ ( kmh ) => kmh / 1.609344, ( mph ) => mph * 1.609344, 0 ],
		pressure: [
			( hpa ) => hpa / 33.8638866667,
			( inhg ) => inhg * 33.8638866667,
			2,
		],
		flow: [
			( m3s ) => m3s / 0.028316846592,
			( ft3s ) => ft3s * 0.028316846592,
			0,
		],
		level: [ ( m ) => m / 0.3048, ( ft ) => ft * 0.3048, 2 ],
	},
	metric: {
		temperature: [ ( c ) => c, ( c ) => c, 0 ],
		speed: [ ( kmh ) => kmh, ( kmh ) => kmh, 0 ],
		pressure: [ ( hpa ) => hpa, ( hpa ) => hpa, 0 ],
		flow: [ ( m3s ) => m3s, ( m3s ) => m3s, 1 ],
		level: [ ( m ) => m, ( m ) => m, 2 ],
	},
};

/**
 * The conditions a catch's corrections are read from or checked against, as the route gives them.
 *
 * @typedef {Object} Conditions
 * @property {Object<string, string|number>} values       creel's own values, by condition.
 * @property {Object<string, string|number>} corrections  The angler's, by condition.
 * @property {Object<string, string>}        missing      Why creel has no value, by condition.
 * @property {Object}                        sources      Where the weather and water came from.
 * @property {boolean}                       water_hidden Whether visitors don't see the water.
 */

/**
 * What the box shows the conditions with.
 *
 * @typedef {Object} Site
 * @property {string}  units    The journal's unit system: imperial or metric.
 * @property {Object}  names    The values' names, as Photo_Import_Screen prints them.
 * @property {string}  [locale] The language they're written in.
 * @property {boolean} [hidden] Whether visitors don't see the water (see waterHidden()).
 */

/**
 * A catch's corrections as the fields show them.
 *
 * @param {Conditions|undefined} conditions The catch's conditions.
 * @param {string}               units      The unit system.
 * @return {Object<string, string>} Each correction as typed, by condition.
 */
export function typedOf( conditions, units ) {
	return Object.fromEntries(
		Object.entries( conditions?.corrections ?? {} ).map(
			( [ condition, value ] ) => [
				condition,
				asTyped( condition, value, units ),
			]
		)
	);
}

/**
 * The unit a number field is typed in, in a unit system.
 *
 * @param {string} condition The condition, such as flow.
 * @param {string} units     The unit system.
 * @return {string} The unit, such as ft³/s.
 */
export function unitOf( condition, units ) {
	const imperial = 'imperial' === units;

	switch ( QUANTITIES[ condition ] ) {
		case 'temperature':
			return imperial
				? _x( '°F', 'degrees Fahrenheit', 'creel' )
				: _x( '°C', 'degrees Celsius', 'creel' );
		case 'speed':
			return imperial
				? _x( 'mph', 'miles an hour', 'creel' )
				: _x( 'km/h', 'kilometres an hour', 'creel' );
		case 'pressure':
			return imperial
				? _x( 'inHg', 'inches of mercury', 'creel' )
				: _x( 'hPa', 'hectopascals', 'creel' );
		case 'flow':
			return imperial
				? _x( 'ft³/s', 'cubic feet a second', 'creel' )
				: _x( 'm³/s', 'cubic metres a second', 'creel' );
	}

	return imperial
		? _x( 'ft', 'feet', 'creel' )
		: _x( 'm', 'metres', 'creel' );
}

/**
 * A field's label.
 *
 * @param {string} field The field, such as air.
 * @return {string} Its label, such as Air temperature.
 */
export function fieldLabel( field ) {
	return labels()[ field ];
}

/**
 * What a field shows: what was typed in it, else creel's own value.
 *
 * @param {string}                 condition  The condition, such as air_temperature.
 * @param {Object<string, string>} typed      The corrections as typed.
 * @param {Conditions}             conditions The catch's conditions.
 * @param {string}                 units      The unit system.
 * @return {string} The field's value, or '' for none.
 */
export function fieldText( condition, typed, conditions, units ) {
	if ( condition in typed ) {
		return typed[ condition ];
	}
	const value = conditions.values?.[ condition ];

	return undefined === value ? '' : asTyped( condition, value, units );
}

/**
 * The corrections once something is typed in a field. A field typed back to just what it showed of
 * creel's value is no correction; one typed on from it, such as with a decimal point, stays as
 * typed. An emptied field stays empty while it's typed in (see settled()).
 *
 * @param {Object<string, string>} typed      The corrections as typed.
 * @param {string}                 condition  The condition typed in.
 * @param {string}                 text       What it holds now.
 * @param {Conditions}             conditions The catch's conditions.
 * @param {string}                 units      The unit system.
 * @return {Object<string, string>} The corrections as typed.
 */
export function typedAfter( typed, condition, text, conditions, units ) {
	const rest = { ...typed };
	delete rest[ condition ];
	const creel = conditions.values?.[ condition ];
	if ( undefined !== creel && text === asTyped( condition, creel, units ) ) {
		return rest;
	}

	return { ...rest, [ condition ]: text };
}

/**
 * The corrections once the box is done: emptied fields go, giving creel's value back.
 *
 * @param {Object<string, string>} typed The corrections as typed.
 * @return {Object<string, string>} The corrections as typed.
 */
export function settled( typed ) {
	return Object.fromEntries(
		Object.entries( typed ).filter( ( [ , text ] ) => '' !== text.trim() )
	);
}

/**
 * The corrections once a field's are taken away, by "Use creel's value" or Remove.
 *
 * @param {Object<string, string>} typed The corrections as typed.
 * @param {string}                 field The field, such as wind.
 * @return {Object<string, string>} The corrections as typed.
 */
export function withoutCorrection( typed, field ) {
	return Object.fromEntries(
		Object.entries( typed ).filter(
			( [ condition ] ) => ! FIELDS[ field ].includes( condition )
		)
	);
}

/**
 * The fields holding what isn't a number where one is asked for.
 *
 * @param {Object<string, string>} typed The corrections as typed.
 * @return {string[]} The fields, such as air, in order.
 */
export function badCorrections( typed ) {
	return Object.keys( FIELDS ).filter( ( field ) =>
		FIELDS[ field ].some(
			( condition ) =>
				undefined ===
				metricOf( condition, typed[ condition ], 'metric' )
		)
	);
}

/**
 * What the catches route is to save of the corrections: each one changed since they were loaded,
 * in metric, or null for one taken away.
 *
 * @param {Object<string, string>} loaded The corrections as typed when the catch was loaded.
 * @param {Object<string, string>} typed  The corrections as typed now.
 * @param {string}                 units  The unit system.
 * @return {Object<string, string|number|null>} The changes, by condition, or {} for none.
 */
export function correctionChanges( loaded, typed, units ) {
	const changes = {};
	for ( const condition of Object.values( FIELDS ).flat() ) {
		const now = metricOf( condition, typed[ condition ], units );
		if (
			undefined !== now &&
			now !== metricOf( condition, loaded[ condition ], units )
		) {
			changes[ condition ] = now;
		}
	}

	return changes;
}

/**
 * The box's rows: each condition shown, as text under its label. A condition with neither a
 * correction nor a value of creel's has none.
 *
 * @param {Conditions}             conditions The catch's conditions.
 * @param {Object<string, string>} typed      The corrections as typed.
 * @param {Site}                   site       What it's shown with.
 * @return {Array<{field: string, label: string, text: string, typed: boolean, creel: string}>}
 *         The rows: typed if a correction shows, and creel's own value as text, or '' for none.
 */
export function boxRows( conditions, typed, site ) {
	const shown = shownValues( conditions, typed, site.units );

	return Object.entries( ROWS )
		.map( ( [ field, held ] ) => ( {
			field,
			label: labels()[ field ],
			text: rowText( field, shown, site ),
			typed: held.some( ( condition ) =>
				isCorrected( condition, typed, site.units )
			),
			creel: rowText( field, conditions.values ?? {}, site ),
		} ) )
		.filter( ( row ) => '' !== row.text );
}

/**
 * The fields Correct opens, each marked if it's typed in, with creel's own value as text, or why
 * creel has none.
 *
 * @param {Conditions}             conditions The catch's conditions.
 * @param {Object<string, string>} typed      The corrections as typed.
 * @param {Site}                   site       What it's shown with.
 * @return {Array<{field: string, label: string, typed: boolean, creel: string, why: string}>}
 *         The fields, in order.
 */
export function correctFields( conditions, typed, site ) {
	const values = conditions.values ?? {};

	return Object.entries( FIELDS ).map( ( [ field, held ] ) => {
		const creel = rowText( field, values, site );
		const reason = conditions.missing?.[ held[ 0 ] ];

		return {
			field,
			label: labels()[ field ],
			typed: held.some( ( condition ) =>
				isCorrected( condition, typed, site.units )
			),
			creel,
			why: '' === creel && reason ? whyShort( reason, conditions ) : '',
		};
	} );
}

/**
 * The line per source: where its values came from, or why they're missing, and on a Hidden catch
 * whose water shows, that visitors don't see it. A link's text is between <a> and </a>.
 *
 * @param {Conditions}             conditions The catch's conditions.
 * @param {Object<string, string>} typed      The corrections as typed.
 * @param {Site}                   site       What it's shown with.
 * @return {Array<{text: string, url?: string, hidden?: boolean}>} The lines.
 */
export function sourceLines( conditions, typed, site ) {
	const values = conditions.values ?? {};
	const missing = conditions.missing ?? {};
	const weather = conditions.sources?.weather ?? {};
	const water = conditions.sources?.water ?? {};
	const when = ( moment ) => lookedUp( moment, site.locale );
	const lines = [];

	if ( 'no_date' === missing.moon_phase ) {
		lines.push( {
			text: __( 'No conditions: they need the catch’s date.', 'creel' ),
		} );
	} else if (
		FIELDS.sky
			.concat( FIELDS.air, FIELDS.wind, FIELDS.pressure )
			.some( ( condition ) => undefined !== values[ condition ] )
	) {
		lines.push( {
			text: sprintf(
				/* translators: %s: when, such as "Oct 17 at 11:48 AM". */
				__(
					'Weather from <a>Open-Meteo.com</a>, looked up %s.',
					'creel'
				),
				when( weather.looked_up )
			),
			url: 'https://open-meteo.com/',
		} );
	} else {
		lines.push(
			weatherMissing( missing.sky, when( weather.last_tried ), site )
		);
	}

	if ( 'no_date' === missing.moon_phase ) {
		// Said already.
	} else if (
		WATER.some( ( condition ) => undefined !== values[ condition ] )
	) {
		const from = sprintf(
			/* translators: 1: a gauge's ID, such as USGS-01646500. 2: its name. 3: the location it's set on. */
			__( 'Water from gauge %1$s · %2$s, set on %3$s.', 'creel' ),
			water.gauge?.id ?? '',
			water.gauge?.name ?? '',
			water.location?.name ?? ''
		);
		lines.push( {
			text:
				'not_measured' === missing.water_temperature
					? sprintf(
							/* translators: %s: where the water came from, such as "Water from gauge USGS-01646500 · …, set on Upper river." */
							__(
								'%s It doesn’t measure water temperature.',
								'creel'
							),
							from
						)
					: from,
		} );
	} else {
		lines.push(
			waterMissing(
				missing.flow,
				when( water.last_tried ),
				water.location,
				site
			)
		);
	}

	const shown = shownValues( conditions, typed, site.units );
	if (
		site.hidden &&
		WATER.some( ( condition ) => undefined !== shown[ condition ] )
	) {
		lines.push( {
			text: __(
				'Visitors don’t see the water conditions: this catch is Hidden.',
				'creel'
			),
			hidden: true,
		} );
	}

	return lines;
}

/**
 * Whether visitors don't see a catch's water conditions: whether it's Hidden. While its privacy
 * level and location are as opened, the site says, as only it knows when a catch fades to Hidden.
 * Once either changes, the form does.
 *
 * @param {{privacy: string, location: string}}    form                    The form now.
 * @param {{privacy: string, location: string}}    opened                  The form as the catch was read.
 * @param {Conditions|undefined}                   conditions              The catch's conditions, as read.
 * @param {Object}                                 site
 * @param {Array<{name: string, hidden: boolean}>} site.locations          The angler's locations.
 * @param {boolean}                                site.newLocationsHidden Whether a new one is Hidden.
 * @return {boolean} Whether it's Hidden.
 */
export function waterHidden( form, opened, conditions, site ) {
	if (
		form.privacy === opened.privacy &&
		form.location === opened.location
	) {
		return Boolean( conditions?.water_hidden );
	}

	return locationHidden( form, site );
}

/**
 * The line saying why the weather is missing.
 *
 * @param {string|undefined} reason Why the sky is, as the route says it.
 * @param {string}           tried  When the lookup was last tried, as shown.
 * @param {Site}             site   What it's shown with.
 * @return {{text: string, url?: string}} The line.
 */
function weatherMissing( reason, tried, site ) {
	switch ( reason ) {
		case 'no_time_or_position':
			return {
				text: __(
					'No weather or sun stage: they need the catch’s time and position.',
					'creel'
				),
			};
		case 'off':
			return {
				text: __(
					'No weather: looking it up is off in <a>Settings › creel</a>.',
					'creel'
				),
				url: site.names.settingsUrl,
			};
		case 'no_answer':
			return {
				text: sprintf(
					/* translators: %s: when, such as "Oct 17 at 11:48 AM". */
					__(
						'No weather: Open-Meteo didn’t answer (last tried %s). creel will try again.',
						'creel'
					),
					tried
				),
			};
		case 'not_yet':
			return {
				text: sprintf(
					/* translators: %s: when, such as "Oct 17 at 11:48 AM". */
					__(
						'No weather yet: Open-Meteo had none for that hour (last tried %s). creel will try again.',
						'creel'
					),
					tried
				),
			};
		case 'gave_up':
			return {
				text: sprintf(
					/* translators: %s: when, such as "Oct 17 at 11:48 AM". */
					__(
						'No weather: creel stopped trying after a week of failed lookups (last tried %s).',
						'creel'
					),
					tried
				),
			};
		case 'none_found':
			return {
				text: __(
					'No weather: Open-Meteo had none for that hour.',
					'creel'
				),
			};
	}

	return {
		text: __( 'No weather yet: creel will look it up soon.', 'creel' ),
	};
}

/**
 * The line saying why the water is missing.
 *
 * @param {string|undefined}                  reason   Why the flow is, as the route says it.
 * @param {string}                            tried    When the lookup was last tried, as shown.
 * @param {{name: string, link: string}|null} location The catch's location, or null.
 * @param {Site}                              site     What it's shown with.
 * @return {{text: string, url?: string}} The line.
 */
function waterMissing( reason, tried, location, site ) {
	switch ( reason ) {
		case 'no_location':
			return {
				text: __(
					'No water conditions: the catch has no location.',
					'creel'
				),
			};
		case 'no_gauge':
			return {
				text: sprintf(
					/* translators: %s: a location, such as Upper river. */
					__(
						'No water conditions: %s has no gauge. <a>Pick one on its screen</a> if it’s on a river.',
						'creel'
					),
					location?.name ?? ''
				),
				url: location?.link ?? '',
			};
		case 'no_time':
			return {
				text: __(
					'No water conditions: they need the catch’s time.',
					'creel'
				),
			};
		case 'off':
			return {
				text: __(
					'No water conditions: looking up river gauges is off in <a>Settings › creel</a>.',
					'creel'
				),
				url: site.names.settingsUrl,
			};
		case 'no_answer':
			return {
				text: sprintf(
					/* translators: %s: when, such as "Oct 17 at 11:48 AM". */
					__(
						'No water conditions: the USGS didn’t answer (last tried %s). creel will try again.',
						'creel'
					),
					tried
				),
			};
		case 'not_yet':
			return {
				text: sprintf(
					/* translators: %s: when, such as "Oct 17 at 11:48 AM". */
					__(
						'No water conditions yet: the gauge hadn’t sent its readings (last tried %s). creel will try again.',
						'creel'
					),
					tried
				),
			};
		case 'gave_up':
			return {
				text: sprintf(
					/* translators: %s: when, such as "Oct 17 at 11:48 AM". */
					__(
						'No water conditions: creel stopped trying after a week of failed lookups (last tried %s).',
						'creel'
					),
					tried
				),
			};
		case 'none_found':
			return {
				text: __(
					'No water conditions: the gauge had no readings then.',
					'creel'
				),
			};
	}

	return {
		text: __(
			'No water conditions yet: creel will look them up soon.',
			'creel'
		),
	};
}

/**
 * Why a field has no value of creel's, short, under it in Correct.
 *
 * @param {string}     reason     Why, as the route says it.
 * @param {Conditions} conditions The catch's conditions.
 * @return {string} Why.
 */
function whyShort( reason, conditions ) {
	switch ( reason ) {
		case 'no_date':
			return __( 'Needs the catch’s date.', 'creel' );
		case 'no_time_or_position':
			return __( 'Needs the catch’s time and position.', 'creel' );
		case 'no_location':
			return __( 'Needs a location with a gauge.', 'creel' );
		case 'no_gauge':
			return sprintf(
				/* translators: %s: a location, such as Upper river. */
				__( '%s has no gauge.', 'creel' ),
				conditions.sources?.water?.location?.name ?? ''
			);
		case 'no_time':
			return __( 'Needs the catch’s time.', 'creel' );
		case 'off':
			return __( 'Looking it up is off.', 'creel' );
		case 'waiting':
			return __( 'Not looked up yet.', 'creel' );
		case 'no_answer':
		case 'not_yet':
			return __( 'Not found yet. creel will try again.', 'creel' );
		case 'gave_up':
			return __( 'creel stopped trying.', 'creel' );
		case 'not_measured':
			return __( 'Its gauge doesn’t measure it.', 'creel' );
	}

	return __( 'None found.', 'creel' );
}

/**
 * The fields' and rows' labels.
 *
 * @return {Object<string, string>} Each label, by field.
 */
function labels() {
	return {
		sky: __( 'Sky', 'creel' ),
		air: __( 'Air temperature', 'creel' ),
		wind: __( 'Wind', 'creel' ),
		pressure: __( 'Pressure', 'creel' ),
		sun: __( 'Sun stage', 'creel' ),
		moon: __( 'Moon', 'creel' ),
		flow: __( 'Flow', 'creel' ),
		level: __( 'Level', 'creel' ),
		water: __( 'Water temperature', 'creel' ),
	};
}

/**
 * The values shown: each correction typed, else creel's own.
 *
 * @param {Conditions}             conditions The catch's conditions.
 * @param {Object<string, string>} typed      The corrections as typed.
 * @param {string}                 units      The unit system.
 * @return {Object<string, string|number>} Each value, in metric, by condition.
 */
function shownValues( conditions, typed, units ) {
	const shown = { ...( conditions.values ?? {} ) };
	for ( const condition of Object.keys( typed ) ) {
		const value = metricOf( condition, typed[ condition ], units );
		if ( null !== value && undefined !== value ) {
			shown[ condition ] = value;
		}
	}

	return shown;
}

/**
 * Whether a condition has a correction: something typed that isn't empty or not a number.
 *
 * @param {string}                 condition The condition.
 * @param {Object<string, string>} typed     The corrections as typed.
 * @param {string}                 units     The unit system.
 * @return {boolean} Whether it has.
 */
function isCorrected( condition, typed, units ) {
	const value = metricOf( condition, typed[ condition ], units );

	return null !== value && undefined !== value;
}

/**
 * A row's text, from some values.
 *
 * @param {string}                        field  The row, such as wind.
 * @param {Object<string, string|number>} values The values, in metric, by condition.
 * @param {Site}                          site   What it's shown with.
 * @return {string} The text, or '' if none of its conditions has a value.
 */
function rowText( field, values, site ) {
	const { names } = site;
	const shown = ( condition ) =>
		undefined === values[ condition ]
			? ''
			: measured( condition, values[ condition ], site );

	switch ( field ) {
		case 'sky': {
			const sky =
				'sunny' === values.sky && 'night' === values.sun_stage
					? 'clear'
					: values.sky;
			return names.skies[ sky ] ?? '';
		}
		case 'wind': {
			const point =
				undefined === values.wind_direction
					? ''
					: sprintf(
							/* translators: %s: a compass point, such as NW. */
							__( 'from the %s', 'creel' ),
							names.points[ pointOf( values.wind_direction ) ]
						);
			return [ shown( 'wind_speed' ), point ]
				.filter( Boolean )
				.join( ' ' );
		}
		case 'pressure':
			return [
				shown( 'pressure' ),
				names.trends[ values.pressure_trend ] ?? '',
			]
				.filter( Boolean )
				.join( ', ' );
		case 'sun':
			return names.sunStages[ values.sun_stage ] ?? '';
		case 'moon':
			return names.moonPhases[ values.moon_phase ] ?? '';
	}

	return shown( FIELDS[ field ][ 0 ] );
}

/**
 * A number condition as the box shows it, with its unit, as Units does.
 *
 * @param {string} condition The condition, such as flow.
 * @param {number} metric    Its value, in metric.
 * @param {Site}   site      What it's shown with.
 * @return {string} The value.
 */
function measured( condition, metric, site ) {
	const quantity = QUANTITIES[ condition ];
	const [ from, , decimals ] = inUnits( site.units, condition );
	const number = new Intl.NumberFormat( site.locale, {
		minimumFractionDigits: decimals,
		maximumFractionDigits: decimals,
		// Weather reports write hectopascals with no thousands separator.
		useGrouping: ! ( 'pressure' === quantity && 'metric' === site.units ),
	} ).format( from( metric ) );
	const imperial = 'imperial' === site.units;

	switch ( quantity ) {
		case 'temperature':
			return imperial
				? /* translators: %s: a temperature in degrees Fahrenheit, such as 58. */
					sprintf( __( '%s°F', 'creel' ), number )
				: /* translators: %s: a temperature in degrees Celsius, such as 14. */
					sprintf( __( '%s°C', 'creel' ), number );
		case 'speed':
			return imperial
				? /* translators: %s: a speed in miles an hour, such as 12. */
					sprintf( __( '%s mph', 'creel' ), number )
				: /* translators: %s: a speed in kilometres an hour, such as 20. */
					sprintf( __( '%s km/h', 'creel' ), number );
		case 'pressure':
			return imperial
				? /* translators: %s: an air pressure in inches of mercury, such as 30.09. */
					sprintf( __( '%s inHg', 'creel' ), number )
				: /* translators: %s: an air pressure in hectopascals, such as 1019. */
					sprintf( __( '%s hPa', 'creel' ), number );
		case 'flow':
			return imperial
				? /* translators: %s: a river's flow in cubic feet a second, such as 1,046. */
					sprintf( __( '%s ft³/s', 'creel' ), number )
				: /* translators: %s: a river's flow in cubic metres a second, such as 29.6. */
					sprintf( __( '%s m³/s', 'creel' ), number );
	}

	return imperial
		? /* translators: %s: a river's level in feet, such as 2.46. */
			sprintf( __( '%s ft', 'creel' ), number )
		: /* translators: %s: a river's level in metres, such as 0.75. */
			sprintf( __( '%s m', 'creel' ), number );
}

/**
 * A value as a field holds it: a number in the unit system, rounded as it's shown, with no
 * trailing zeros; the wind's direction as its compass point; the rest as they are.
 *
 * @param {string}        condition The condition.
 * @param {string|number} value     Its value, in metric.
 * @param {string}        units     The unit system.
 * @return {string} The value as typed.
 */
function asTyped( condition, value, units ) {
	if ( 'wind_direction' === condition ) {
		return pointOf( value );
	}
	if ( ! ( condition in QUANTITIES ) ) {
		return String( value );
	}
	const [ from, , decimals ] = inUnits( units, condition );

	return String( Number( from( value ).toFixed( decimals ) ) );
}

/**
 * A correction as typed, in metric, as the route takes it.
 *
 * @param {string}           condition The condition.
 * @param {string|undefined} text      What's typed, or undefined for nothing.
 * @param {string}           units     The unit system.
 * @return {string|number|null|undefined} The value; null for none; undefined for what isn't a
 *                                        number where one is asked for.
 */
function metricOf( condition, text, units ) {
	if ( undefined === text || '' === text.trim() ) {
		return null;
	}
	if ( 'wind_direction' === condition ) {
		return POINTS.includes( text ) ? POINTS.indexOf( text ) * 45 : null;
	}
	if ( ! ( condition in QUANTITIES ) ) {
		return text;
	}
	const number = typedNumber( text );

	return undefined === number
		? undefined
		: Number( inUnits( units, condition )[ 1 ]( number ).toFixed( 4 ) );
}

/**
 * A number condition's quantity in a unit system (see UNITS); metric for one not known.
 *
 * @param {string} units     The unit system.
 * @param {string} condition The condition, such as flow.
 * @return {Array} From metric, to metric, and how many decimals it's shown with.
 */
function inUnits( units, condition ) {
	return ( UNITS[ units ] ?? UNITS.metric )[ QUANTITIES[ condition ] ];
}

/**
 * A number as typed: a comma may stand for the decimal point.
 *
 * @param {string} text What's typed.
 * @return {number|undefined} The number, or undefined if it isn't one.
 */
function typedNumber( text ) {
	const plain = text.trim().replace( ',', '.' );
	const number = Number( plain );

	return '' !== plain && Number.isFinite( number ) ? number : undefined;
}

/**
 * The compass point nearest a direction, as Weather::compass_point().
 *
 * @param {number} degrees The direction, clockwise from north.
 * @return {string} The point, such as nw.
 */
function pointOf( degrees ) {
	const turned = ( ( degrees % 360 ) + 360 ) % 360;

	return POINTS[ Math.round( turned / 45 ) % 8 ];
}

/**
 * When a lookup was made, as the lines say it, such as "Oct 17 at 11:48 AM", by the site's clock.
 *
 * @param {string|null|undefined} moment When, in ISO 8601 with the site's offset.
 * @param {string}                locale The language.
 * @return {string} When.
 */
function lookedUp( moment, locale ) {
	if ( ! moment ) {
		return '';
	}
	const [ year, month, day ] = moment
		.slice( 0, 10 )
		.split( '-' )
		.map( Number );
	const [ hour, minute ] = moment.slice( 11, 16 ).split( ':' ).map( Number );
	const at = Date.UTC( year, month - 1, day, hour, minute );

	return sprintf(
		/* translators: 1: a day, such as Oct 17. 2: a time, such as 11:48 AM. */
		__( '%1$s at %2$s', 'creel' ),
		new Intl.DateTimeFormat( locale, {
			month: 'short',
			day: 'numeric',
			timeZone: 'UTC',
		} ).format( at ),
		new Intl.DateTimeFormat( locale, {
			hour: 'numeric',
			minute: '2-digit',
			timeZone: 'UTC',
		} ).format( at )
	);
}
