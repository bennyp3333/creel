/**
 * Tests for Fill in's form: a catch as the catches route gives it, the changes to send back, what
 * it lacks to be published, and moving a file in its order.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import {
	badSizes,
	changesOf,
	comboChanges,
	formOf,
	holdsGear,
	missingToPublish,
	moved,
	outOfMore,
	prefilled,
	rebased,
	sameAsPrevious,
	withFilesAdded,
} from './fill-in';

/**
 * A made-up catch, as the catches route gives it in the edit context.
 *
 * @param {Object} [fields] Fields that differ from an empty draft's.
 * @return {Object} The route's answer.
 */
const answer = ( fields = {} ) => ( {
	id: 7,
	status: 'draft',
	title: { raw: 'Catch' },
	title_given: false,
	species: [],
	local_date: '',
	local_time: '',
	length_cm: null,
	weight_kg: null,
	kept_or_released: '',
	location_name: '',
	combo: 0,
	rod: 0,
	reel: 0,
	main_line: 0,
	leader: 0,
	bait: 0,
	tackle: [],
	notes: '',
	private_note: '',
	privacy_level: '',
	latitude: null,
	longitude: null,
	media: [ 11, 12 ],
	session: 0,
	comment_status: 'open',
	...fields,
} );

describe( 'formOf', () => {
	it( "shows sizes in the site's units, to two decimals at most", () => {
		const form = formOf(
			answer( { length_cm: 46.99, weight_kg: 1.4968548 } ),
			{ units: 'imperial' }
		);

		expect( form.length ).toBe( '18.5' );
		expect( form.weight ).toBe( '3.3' );
		expect(
			formOf( answer( { length_cm: 47 } ), { units: 'metric' } ).length
		).toBe( '47' );
	} );

	it( 'leaves a size not measured empty', () => {
		expect( formOf( answer(), { units: 'imperial' } ).length ).toBe( '' );
	} );

	it( "takes the species picked, the time to the minute, and only the angler's own title", () => {
		const form = formOf(
			answer( {
				species: [ 31 ],
				local_date: '2026-06-14',
				local_time: '06:30:00',
				title: { raw: 'Smallmouth Bass · 18.5 in' },
			} ),
			{ units: 'imperial' }
		);

		expect( form.species ).toBe( 31 );
		expect( form.date ).toBe( '2026-06-14' );
		expect( form.time ).toBe( '06:30' );
		expect( form.title ).toBe( '' );
		expect(
			formOf(
				answer( { title: { raw: 'By the pier' }, title_given: true } ),
				{ units: 'imperial' }
			).title
		).toBe( 'By the pier' );
	} );
} );

describe( 'changesOf', () => {
	const units = { units: 'imperial' };
	const loaded = formOf( answer(), units );

	it( 'sends nothing for a form left as it was', () => {
		expect( changesOf( loaded, { ...loaded }, units ) ).toEqual( {} );
	} );

	it( 'sends only the fields changed, as the route takes them', () => {
		expect(
			changesOf(
				loaded,
				{
					...loaded,
					species: 31,
					keptOrReleased: 'released',
					location: 'North Breakwater',
					combo: 4,
					tackle: [ 6, 7 ],
					privateNote: 'Under the bridge',
				},
				units
			)
		).toEqual( {
			species: [ 31 ],
			kept_or_released: 'released',
			location_name: 'North Breakwater',
			combo: 4,
			tackle: [ 6, 7 ],
			private_note: 'Under the bridge',
		} );
	} );

	it( 'sends a fishing session picked, by its ID', () => {
		expect( formOf( answer( { session: 5 } ), units ).session ).toBe( 5 );
		expect( changesOf( loaded, { ...loaded, session: 5 }, units ) ).toEqual(
			{ session: 5 }
		);
	} );

	it( 'sends Allow comments as the comment status', () => {
		expect( loaded.allowComments ).toBe( true );
		expect(
			formOf( answer( { comment_status: 'closed' } ), units )
				.allowComments
		).toBe( false );
		expect(
			changesOf( loaded, { ...loaded, allowComments: false }, units )
		).toEqual( { comment_status: 'closed' } );
		const closed = formOf( answer( { comment_status: 'closed' } ), units );
		expect(
			changesOf( closed, { ...closed, allowComments: true }, units )
		).toEqual( { comment_status: 'open' } );
	} );

	it( 'sends sizes in metric, as creel stores them', () => {
		const changes = changesOf(
			loaded,
			{ ...loaded, length: '18.5', weight: '3.3' },
			units
		);

		expect( changes.length_cm ).toBeCloseTo( 46.99, 6 );
		expect( changes.weight_kg ).toBeCloseTo( 1.49685482, 6 );
		expect(
			changesOf(
				loaded,
				{ ...loaded, length: '47' },
				{ units: 'metric' }
			)
		).toEqual( { length_cm: 47 } );
	} );

	it( 'sends a size emptied as not measured, and leaves one that is no number as it was', () => {
		const measured = formOf( answer( { length_cm: 46.99 } ), units );

		expect(
			changesOf( measured, { ...measured, length: '' }, units )
		).toEqual( { length_cm: null } );
		expect(
			changesOf( measured, { ...measured, length: '18.50' }, units )
		).toEqual( {} );
		expect(
			changesOf( measured, { ...measured, length: '-3' }, units )
		).toEqual( {} );
	} );

	it( 'sends no species as none', () => {
		const picked = formOf( answer( { species: [ 31 ] } ), units );

		expect( changesOf( picked, { ...picked, species: 0 }, units ) ).toEqual(
			{ species: [] }
		);
	} );

	it( 'sends the date and time typed', () => {
		expect(
			changesOf(
				loaded,
				{ ...loaded, date: '2026-06-14', time: '06:30' },
				units
			)
		).toEqual( {
			local_date: '2026-06-14',
			local_time: '06:30',
		} );
	} );

	it( 'sends a position as its latitude and longitude together', () => {
		expect(
			changesOf(
				loaded,
				{ ...loaded, latitude: 12.3471789, longitude: -45.6801123 },
				units
			)
		).toEqual( { latitude: 12.3471789, longitude: -45.6801123 } );
	} );

	it( "sends a combo's parts only when they're given: else the site copies the combo's own", () => {
		const rigged = formOf(
			answer( { combo: 4, rod: 1, reel: 2, main_line: 3, leader: 0 } ),
			units
		);

		expect( rigged.parts ).toEqual( {
			rod: 1,
			reel: 2,
			main_line: 3,
			leader: 0,
		} );
		expect(
			changesOf( rigged, { ...rigged, combo: 9, parts: null }, units )
		).toEqual( { combo: 9 } );
		expect(
			changesOf(
				loaded,
				{
					...loaded,
					combo: 4,
					parts: { rod: 1, reel: 8, main_line: 3, leader: 0 },
				},
				units
			)
		).toEqual( { combo: 4, rod: 1, reel: 8, main_line: 3, leader: 0 } );
	} );

	it( 'sends the order of the files, and a title cleared as empty', () => {
		const titled = formOf(
			answer( { title: { raw: 'By the pier' }, title_given: true } ),
			units
		);

		expect(
			changesOf(
				titled,
				{ ...titled, media: [ 12, 11 ], title: '  ' },
				units
			)
		).toEqual( { media: [ 12, 11 ], title: '' } );
	} );

	it( 'sends the corrections changed as the conditions’ corrections, in metric', () => {
		const corrected = formOf(
			answer( {
				conditions: {
					values: { sky: 'fog' },
					corrections: { sky: 'rain', air_temperature: 10 },
				},
			} ),
			units
		);
		expect( corrected.corrections ).toEqual( {
			sky: 'rain',
			air_temperature: '50',
		} );

		expect(
			changesOf(
				corrected,
				{ ...corrected, corrections: { air_temperature: '41' } },
				units
			)
		).toEqual( {
			conditions: { corrections: { sky: null, air_temperature: 5 } },
		} );
		expect( changesOf( corrected, { ...corrected }, units ) ).toEqual( {} );
	} );

	it( 'sends the Personal best tick as whether the angler picked the fish', () => {
		const picked = formOf(
			answer( {
				personal_best: {
					hand_picked: true,
					creels_pick: false,
					standing_pick: null,
				},
			} ),
			units
		);
		expect( picked.personalBest ).toBe( true );
		expect( loaded.personalBest ).toBe( false );

		expect(
			changesOf( picked, { ...picked, personalBest: false }, units )
		).toEqual( { personal_best: { hand_picked: false } } );
		expect(
			changesOf( loaded, { ...loaded, personalBest: true }, units )
		).toEqual( { personal_best: { hand_picked: true } } );
	} );

	it( 'sends the tick with another species, as the new species’ pick: saving the species alone clears it', () => {
		const picked = formOf(
			answer( {
				species: [ 31 ],
				personal_best: { hand_picked: true },
			} ),
			units
		);

		expect(
			changesOf( picked, { ...picked, species: 40 }, units )
		).toEqual( {
			species: [ 40 ],
			personal_best: { hand_picked: true },
		} );
		expect(
			changesOf(
				picked,
				{ ...picked, species: 40, personalBest: false },
				units
			)
		).toEqual( {
			species: [ 40 ],
			personal_best: { hand_picked: false },
		} );
	} );
} );

describe( 'missingToPublish', () => {
	const units = { units: 'imperial' };

	it( 'needs a species and a date, as the publish rule does', () => {
		const form = formOf( answer(), units );

		expect( missingToPublish( form ) ).toEqual( [ 'species', 'date' ] );
		expect( missingToPublish( { ...form, species: 31 } ) ).toEqual( [
			'date',
		] );
		expect(
			missingToPublish( { ...form, species: 31, date: '2026-06-14' } )
		).toEqual( [] );
	} );
} );

describe( 'outOfMore', () => {
	const units = { units: 'imperial' };

	it( 'brings a missing position out of More for those who see positions', () => {
		const form = formOf( answer(), units );

		expect( outOfMore( form, { seesPositions: true } ) ).toEqual( {
			position: true,
		} );
		expect( outOfMore( form, { seesPositions: false } ) ).toEqual( {
			position: false,
		} );
		expect(
			outOfMore(
				formOf( answer( { latitude: 12.3, longitude: -45.6 } ), units ),
				{ seesPositions: true }
			)
		).toEqual( { position: false } );
	} );
} );

describe( 'moved', () => {
	it( 'moves an item to a new place, the others keeping their order', () => {
		expect( moved( [ 1, 2, 3, 4 ], 0, 2 ) ).toEqual( [ 2, 3, 1, 4 ] );
		expect( moved( [ 1, 2, 3, 4 ], 3, 0 ) ).toEqual( [ 4, 1, 2, 3 ] );
	} );

	it( 'leaves the list as it was for a place outside it', () => {
		expect( moved( [ 1, 2, 3 ], 2, 3 ) ).toEqual( [ 1, 2, 3 ] );
		expect( moved( [ 1, 2, 3 ], 0, -1 ) ).toEqual( [ 1, 2, 3 ] );
	} );
} );

describe( 'badSizes', () => {
	const form = formOf( answer(), { units: 'imperial' } );

	it( 'names the sizes typed that are no number, or below nothing', () => {
		expect( badSizes( { ...form, length: '18in', weight: '-3' } ) ).toEqual(
			[ 'length', 'weight' ]
		);
	} );

	it( 'takes empty sizes, and decimals with a point or a comma', () => {
		expect( badSizes( { ...form, length: '', weight: '3,3' } ) ).toEqual(
			[]
		);
		expect( badSizes( { ...form, length: ' 18.5 ' } ) ).toEqual( [] );
	} );
} );

describe( 'rebased', () => {
	const units = { units: 'imperial' };
	const sent = { ...formOf( answer(), units ), length: '18.5', notes: 'A' };

	it( 'takes the saved catch where the form is as it was sent', () => {
		const saved = { ...sent, title: '' };

		expect( rebased( sent, sent, saved ) ).toEqual( saved );
	} );

	it( 'keeps what was typed while the catch was saving', () => {
		const now = { ...sent, notes: 'AB', tackle: [ 6 ] };
		const saved = { ...sent, length: '18.5', notes: 'A' };

		expect( rebased( sent, now, saved ) ).toEqual( {
			...saved,
			notes: 'AB',
			tackle: [ 6 ],
		} );
	} );
} );

describe( 'withFilesAdded', () => {
	const units = { units: 'imperial' };
	const before = formOf( answer(), units );
	// A photo arrived: the site put it last and filled in the empty date, time and position.
	const after = formOf(
		answer( {
			media: [ 11, 12, 13 ],
			local_date: '2026-06-14',
			local_time: '06:32:00',
			latitude: 12.3456,
			longitude: -45.6789,
		} ),
		units
	);

	it( 'takes what the photo filled in where the form is as the catch was', () => {
		expect( withFilesAdded( before, { ...before }, after ) ).toEqual(
			after
		);
	} );

	it( 'keeps what the angler typed or moved, and puts the new file at the end of their order', () => {
		const now = { ...before, species: 31, media: [ 12, 11 ] };

		expect( withFilesAdded( before, now, after ) ).toEqual( {
			...after,
			species: 31,
			media: [ 12, 11, 13 ],
		} );
	} );

	it( 'never pairs the photo’s time with another date the angler typed', () => {
		const now = { ...before, date: '2026-06-15' };
		const shown = withFilesAdded( before, now, after );

		expect( shown.date ).toBe( '2026-06-15' );
		expect( shown.time ).toBe( '' );
	} );
} );

describe( 'comboChanges', () => {
	// The gear each combo had on its latest catch earlier in the fishing session, as the prefill
	// route gives it.
	const recalled = [
		{
			combo: 4,
			rod: 1,
			reel: 8,
			main_line: 3,
			leader: 0,
			bait: 5,
			tackle: [ 6 ],
		},
	];

	it( 'brings back the parts, bait and tackle of a combo used earlier in the session', () => {
		expect( comboChanges( 4, recalled ) ).toEqual( {
			combo: 4,
			parts: { rod: 1, reel: 8, main_line: 3, leader: 0 },
			bait: 5,
			tackle: [ 6 ],
		} );
	} );

	// The combos offered, each with its own parts.
	const combos = [
		{
			id: 9,
			name: 'Combo 9',
			parts: { rod: 1, reel: 2, main_line: 3, leader: 7 },
		},
	];

	it( 'takes another combo with its own parts, and leaves the bait and tackle as they are', () => {
		expect( comboChanges( 9, recalled, combos ) ).toEqual( {
			combo: 9,
			parts: { rod: 1, reel: 2, main_line: 3, leader: 7 },
		} );
		expect( comboChanges( 0, recalled, combos ) ).toEqual( {
			combo: 0,
			parts: null,
		} );
	} );

	it( 'puts back the combo’s own parts, to be saved, when the combo held is picked again', () => {
		const units = { units: 'imperial' };
		const changed = formOf(
			answer( { combo: 9, rod: 1, reel: 2, main_line: 3, leader: 5 } ),
			units
		);

		expect(
			changesOf(
				changed,
				{ ...changed, ...comboChanges( 9, [], combos ) },
				units
			)
		).toEqual( { rod: 1, reel: 2, main_line: 3, leader: 7 } );
	} );
} );

describe( 'prefilled', () => {
	const units = { units: 'imperial' };
	// What the prefill route gives for a catch in a fishing session, with no gear or location yet.
	const prefill = {
		gear: {
			combo: 4,
			rod: 1,
			reel: 8,
			main_line: 3,
			leader: 0,
			bait: 5,
			tackle: [ 6 ],
		},
		recalled: [],
		location: { id: 2, name: 'Sample Jetty', distance: 155 },
	};

	it( "starts a catch opened for the first time with its session's carried-over gear and the suggested location", () => {
		const form = formOf( answer( { session: 3 } ), units );

		expect( prefilled( form, prefill, { carryOver: true } ) ).toEqual( {
			...form,
			combo: 4,
			parts: { rod: 1, reel: 8, main_line: 3, leader: 0 },
			bait: 5,
			tackle: [ 6 ],
			location: 'Sample Jetty',
		} );
	} );

	it( 'carries no gear over onto a catch opened before, whose gear the angler may have taken off', () => {
		const form = formOf( answer( { session: 3 } ), units );

		expect( prefilled( form, prefill, { carryOver: false } ) ).toEqual( {
			...form,
			location: 'Sample Jetty',
		} );
	} );

	it( 'keeps the gear and location a catch holds', () => {
		const form = formOf(
			answer( { session: 3, bait: 9, location_name: 'Pier' } ),
			units
		);

		expect( prefilled( form, prefill, { carryOver: true } ) ).toEqual(
			form
		);
	} );

	it( 'fills in nothing without a prefill', () => {
		const form = formOf( answer(), units );

		expect( prefilled( form, null, { carryOver: true } ) ).toEqual( form );
		expect(
			prefilled(
				form,
				{ gear: null, recalled: [], location: null },
				{ carryOver: true }
			)
		).toEqual( form );
	} );
} );

describe( 'sameAsPrevious', () => {
	const units = { units: 'imperial' };

	it( "copies the species, the gear with the combo's parts as they were, and kept or released", () => {
		const before = formOf(
			answer( {
				id: 6,
				species: [ 31 ],
				length_cm: 46.99,
				kept_or_released: 'released',
				location_name: 'Sample Jetty',
				combo: 4,
				rod: 1,
				reel: 8,
				main_line: 3,
				bait: 5,
				tackle: [ 6, 7 ],
				notes: 'A good one',
			} ),
			units
		);

		expect( sameAsPrevious( before ) ).toEqual( {
			species: 31,
			keptOrReleased: 'released',
			combo: 4,
			parts: { rod: 1, reel: 8, main_line: 3, leader: 0 },
			bait: 5,
			tackle: [ 6, 7 ],
		} );
	} );
} );

describe( 'holdsGear', () => {
	const units = { units: 'imperial' };

	it( 'says whether a catch holds any gear, a part on its own included', () => {
		expect( holdsGear( formOf( answer(), units ) ) ).toBe( false );
		expect( holdsGear( formOf( answer( { reel: 2 } ), units ) ) ).toBe(
			true
		);
		expect(
			holdsGear( formOf( answer( { tackle: [ 6 ] } ), units ) )
		).toBe( true );
	} );
} );
