/**
 * Fill in's form: a catch as the catches route (/wp/v2/catches) gives it in the edit context,
 * turned into the fields the screen shows, and the changes the screen sends back to it. Sizes are
 * shown in the site's unit system and sent in metric, as creel stores them. It also says what a
 * catch lacks to be published (the publish rule: a species and a date) and which missing fields
 * come out of "More".
 *
 * It knows nothing of the page or of HTTP, so it's tested on its own.
 *
 * License: GPL-2.0-or-later
 */
import { correctionChanges, typedOf } from './conditions';

/**
 * How many centimetres and kilograms make one of a unit system's lengths and weights (see Units).
 */
const PER_UNIT = {
	imperial: { length: 2.54, weight: 0.45359237 },
	metric: { length: 1, weight: 1 },
};

/**
 * The sizes, by the form's field and the route's.
 */
const SIZES = { length: 'length_cm', weight: 'weight_kg' };

/**
 * A combo's parts, as the route names them, which the catch holds its own copy of, each with the
 * kind of gear it's picked from (see Gear::PARTS).
 */
export const PART_KINDS = {
	rod: 'rod',
	reel: 'reel',
	main_line: 'line',
	leader: 'line',
};

/**
 * The parts, in order.
 */
const PARTS = Object.keys( PART_KINDS );

/**
 * The form's fields that the route takes as they are, by the route's name.
 */
const AS_THEY_ARE = {
	keptOrReleased: 'kept_or_released',
	location: 'location_name',
	combo: 'combo',
	bait: 'bait',
	notes: 'notes',
	privateNote: 'private_note',
	privacy: 'privacy_level',
	date: 'local_date',
	time: 'local_time',
	session: 'session',
};

/**
 * A catch's fields as Fill in shows them.
 *
 * @typedef {Object} Form
 * @property {number}                 species        The species' term ID, or 0 for none.
 * @property {string}                 length         The length as typed, in the site's units, or ''.
 * @property {string}                 weight         The weight as typed, in the site's units, or ''.
 * @property {string}                 keptOrReleased released, kept, or ''.
 * @property {string}                 location       The location's name, or ''.
 * @property {number}                 combo          The combo's gear ID, or 0.
 * @property {Parts|null}             parts          The combo's parts as the catch is to hold them, or null
 *                                                   to leave them to the site, which takes them off with the
 *                                                   combo.
 * @property {number}                 bait           The bait's gear ID, or 0.
 * @property {number[]}               tackle         The terminal tackle's gear IDs, in order.
 * @property {string}                 notes          The public notes.
 * @property {string}                 privateNote    The private note.
 * @property {string}                 privacy        The catch's own privacy level, or ''.
 * @property {string}                 title          The angler's own title, or '' for the made title.
 * @property {string}                 date           The local date, as YYYY-MM-DD, or ''.
 * @property {string}                 time           The local time, as HH:MM, or ''.
 * @property {number|null}            latitude       The position's latitude, or null for none.
 * @property {number|null}            longitude      Its longitude.
 * @property {number[]}               media          The photos and videos, by attachment ID, in order.
 * @property {number}                 session        The fishing session's ID, or 0 for none.
 * @property {boolean}                allowComments  Whether visitors may comment on it.
 * @property {Object<string, string>} corrections    The corrections to its conditions, as typed (see
 *                                                   conditions.js).
 * @property {boolean}                personalBest   Whether the angler picked it by hand as its
 *                                                   species' personal best (see personal-best.js).
 */

/**
 * A combo's parts on a catch: each a gear ID, or 0, by the route's name.
 *
 * @typedef {{rod: number, reel: number, main_line: number, leader: number}} Parts
 */

/**
 * The form for a catch.
 *
 * @param {Object} answer     The catches route's answer, in the edit context.
 * @param {Object} site
 * @param {string} site.units The site's unit system: imperial or metric.
 * @return {Form} The form.
 */
export function formOf( answer, { units } ) {
	const per = PER_UNIT[ units ] ?? PER_UNIT.metric;

	return {
		species: answer.species?.[ 0 ] ?? 0,
		length: shown( answer.length_cm, per.length ),
		weight: shown( answer.weight_kg, per.weight ),
		keptOrReleased: answer.kept_or_released ?? '',
		location: answer.location_name ?? '',
		combo: answer.combo ?? 0,
		parts: partsOf( answer ),
		bait: answer.bait ?? 0,
		tackle: [ ...( answer.tackle ?? [] ) ],
		notes: answer.notes ?? '',
		privateNote: answer.private_note ?? '',
		privacy: answer.privacy_level ?? '',
		title: answer.title_given ? ( answer.title?.raw ?? '' ) : '',
		date: answer.local_date ?? '',
		time: ( answer.local_time ?? '' ).slice( 0, 5 ),
		latitude: answer.latitude ?? null,
		longitude: answer.longitude ?? null,
		media: [ ...( answer.media ?? [] ) ],
		session: answer.session ?? 0,
		allowComments: 'open' === answer.comment_status,
		corrections: typedOf( answer.conditions, units ),
		personalBest: answer.personal_best?.hand_picked ?? false,
	};
}

/**
 * What the route is to save of a form: the fields changed since it was loaded, as the route
 * takes them.
 *
 * @param {Form}   loaded     The form as it was loaded.
 * @param {Form}   form       The form now.
 * @param {Object} site
 * @param {string} site.units The site's unit system.
 * @return {Object} The changes, or {} for none.
 */
export function changesOf( loaded, form, { units } ) {
	const changes = {};
	const per = PER_UNIT[ units ] ?? PER_UNIT.metric;

	if ( form.species !== loaded.species ) {
		changes.species = form.species ? [ form.species ] : [];
	}
	for ( const [ field, route ] of Object.entries( AS_THEY_ARE ) ) {
		if ( form[ field ] !== loaded[ field ] ) {
			changes[ route ] = form[ field ];
		}
	}
	for ( const [ field, route ] of Object.entries( SIZES ) ) {
		const typed = typedNumber( form[ field ] );
		if ( undefined !== typed && typed !== typedNumber( loaded[ field ] ) ) {
			changes[ route ] = null === typed ? null : typed * per[ field ];
		}
	}
	if (
		null !== form.parts &&
		PARTS.some( ( part ) => form.parts[ part ] !== loaded.parts?.[ part ] )
	) {
		Object.assign( changes, form.parts );
	}
	if ( ! sameList( form.tackle, loaded.tackle ) ) {
		changes.tackle = form.tackle;
	}
	if ( ! sameList( form.media, loaded.media ) ) {
		changes.media = form.media;
	}
	if ( form.allowComments !== loaded.allowComments ) {
		changes.comment_status = form.allowComments ? 'open' : 'closed';
	}
	if ( form.title.trim() !== loaded.title.trim() ) {
		changes.title = form.title.trim();
	}
	if (
		form.latitude !== loaded.latitude ||
		form.longitude !== loaded.longitude
	) {
		changes.latitude = form.latitude;
		changes.longitude = form.longitude;
	}
	const corrections = correctionChanges(
		loaded.corrections,
		form.corrections,
		units
	);
	if ( Object.keys( corrections ).length ) {
		changes.conditions = { corrections };
	}
	// Saving another species clears the pick, so a tick with it is sent: it picks this fish anew.
	if (
		form.personalBest !== loaded.personalBest ||
		( form.personalBest && form.species !== loaded.species )
	) {
		changes.personal_best = { hand_picked: form.personalBest };
	}

	return changes;
}

/**
 * What Fill in fills in on a catch as it opens, as the prefill route gives it (see
 * Import_Routes::prefill()).
 *
 * @typedef {Object} Prefill
 * @property {Gear|null}                                         gear     The gear carried over from the fishing session's previous catch, or null for none.
 * @property {Gear[]}                                            recalled The gear of each combo's latest catch earlier in the session.
 * @property {import('../location-picker/listing').Located|null} location The suggested location, with how far its nearest catch is in metres (null for the session's), or null for none.
 */

/**
 * A catch's gear as the prefill route gives it (see Import_Routes::prefill()): a combo, its parts,
 * a bait and terminal tackle, by the route's names.
 *
 * @typedef {Object} Gear
 * @property {number}   combo     The combo's gear ID, or 0.
 * @property {number}   rod       The rod's, or 0.
 * @property {number}   reel      The reel's, or 0.
 * @property {number}   main_line The main line's, or 0.
 * @property {number}   leader    The leader's, or 0.
 * @property {number}   bait      The bait's, or 0.
 * @property {number[]} tackle    The terminal tackle's, in order.
 */

/**
 * The form of a catch as it opens, with what Fill in fills in without a tap: the gear carried over
 * from its fishing session's previous catch (carry-over), onto a catch opened for the first time
 * that holds none, and the suggested location, onto one with no location. Nothing else is filled in.
 *
 * @param {Form}         form              The form as the catch was loaded.
 * @param {Prefill|null} prefill           What the route gives to fill in, or null for nothing.
 * @param {Object}       options
 * @param {boolean}      options.carryOver Whether the catch is opened for the first time, so its gear may be carried over.
 * @return {Form} The form to show.
 */
export function prefilled( form, prefill, { carryOver } ) {
	return {
		...form,
		...( carryOver && ! holdsGear( form ) && prefill?.gear
			? gearFields( prefill.gear )
			: {} ),
		...( ! form.location && prefill?.location
			? { location: prefill.location.name }
			: {} ),
	};
}

/**
 * What picking a combo changes on the form (combo recall): a combo used earlier in the catch's
 * fishing session brings back the parts, bait and tackle of its latest catch there; another comes
 * with its own parts, and leaves the bait and tackle as they are. The parts are sent with it, so
 * the combo held picked again takes back its own parts in place of those changed for the catch.
 *
 * @param {number}                                           combo    The combo picked, or 0 for none.
 * @param {Gear[]}                                           recalled The gear of each combo's latest catch earlier in the session.
 * @param {Array<{id: number, name: string, parts: Object}>} combos   The combos offered, each with its own parts.
 * @return {Partial<Form>} The changes.
 */
export function comboChanges( combo, recalled, combos ) {
	if ( ! combo ) {
		return { combo, parts: null };
	}
	const latest = recalled.find( ( gear ) => gear.combo === combo );
	if ( latest ) {
		return gearFields( latest );
	}
	const own = combos.find( ( item ) => item.id === combo )?.parts;

	return { combo, parts: own ? partsOf( own ) : null };
}

/**
 * Whether a catch's form holds any gear: a combo, a part, a bait or tackle.
 *
 * @param {Form} form The form.
 * @return {boolean} Whether it does.
 */
export function holdsGear( form ) {
	return Boolean(
		form.combo ||
		form.bait ||
		form.tackle.length ||
		PARTS.some( ( part ) => form.parts?.[ part ] )
	);
}

/**
 * What "Same as previous" changes on the form: the species, the gear (with the combo's parts as
 * they were on it) and kept or released of the catch before.
 *
 * @param {Form} previous The form of the catch before.
 * @return {Partial<Form>} The changes.
 */
export function sameAsPrevious( previous ) {
	return {
		species: previous.species,
		keptOrReleased: previous.keptOrReleased,
		combo: previous.combo,
		parts: { ...previous.parts },
		bait: previous.bait,
		tackle: [ ...previous.tackle ],
	};
}

/**
 * The sizes typed that aren't sizes, which the screen asks to be typed again rather than saved.
 *
 * @param {Form} form The form.
 * @return {Array<'length'|'weight'>} Those fields.
 */
export function badSizes( form ) {
	return Object.keys( SIZES ).filter(
		( field ) => undefined === typedNumber( form[ field ] )
	);
}

/**
 * The form once the catch is saved: the saved catch's fields, but what the angler typed while it
 * was saving.
 *
 * @param {Form} sent  The form as it was sent.
 * @param {Form} now   The form now.
 * @param {Form} saved The form of the catch the route saved.
 * @return {Form} The form to show.
 */
export function rebased( sent, now, saved ) {
	const same = ( a, b ) => JSON.stringify( a ) === JSON.stringify( b );

	return Object.fromEntries(
		Object.keys( saved ).map( ( field ) => [
			field,
			same( now[ field ], sent[ field ] ) ? saved[ field ] : now[ field ],
		] )
	);
}

/**
 * The form once files uploaded onto the catch are in: the catch as the site now holds it, with
 * the files added and what a photo filled in of its empty date, time and position, but what the
 * angler typed or moved since the catch was read. Added files go at the end of the angler's order,
 * and a time a photo filled in is taken only beside its own date.
 *
 * @param {Form} before The form of the catch as it was read before the files.
 * @param {Form} now    The form now.
 * @param {Form} after  The form of the catch as it's read now.
 * @return {Form} The form to show.
 */
export function withFilesAdded( before, now, after ) {
	const form = rebased( before, now, after );
	if ( form.date !== after.date ) {
		form.time = now.time;
	}
	form.media = [
		...form.media,
		...after.media.filter( ( id ) => ! form.media.includes( id ) ),
	];

	return form;
}

/**
 * What a catch lacks to be published, by the publish rule: a species and a date.
 *
 * @param {Form} form The form.
 * @return {Array<'species'|'date'>} What it lacks, or [] if it can be published.
 */
export function missingToPublish( form ) {
	return [
		...( form.species ? [] : [ 'species' ] ),
		...( form.date ? [] : [ 'date' ] ),
	];
}

/**
 * Which fields come out of "More" onto the screen: a missing position, for those who may see
 * positions. It goes by the catch as loaded, so the field stays where it is while it's filled in.
 * (A missing date opens the when line's fields instead.)
 *
 * @param {Form}    loaded             The form as it was loaded.
 * @param {Object}  user
 * @param {boolean} user.seesPositions Whether the user may see exact positions.
 * @return {{position: boolean}} Whether each comes out.
 */
export function outOfMore( loaded, { seesPositions } ) {
	return {
		position: seesPositions && null === loaded.latitude,
	};
}

/**
 * A list with one item moved to another place, the others keeping their order.
 *
 * @param {Array}  list The list.
 * @param {number} from The item's place.
 * @param {number} to   Its new place.
 * @return {Array} The new list, or the list as it was for a place outside it.
 */
export function moved( list, from, to ) {
	const inside = ( at ) => at >= 0 && at < list.length;
	if ( ! inside( from ) || ! inside( to ) ) {
		return list;
	}
	const rest = list.filter( ( item, at ) => at !== from );
	rest.splice( to, 0, list[ from ] );

	return rest;
}

/**
 * Gear as the form holds it.
 *
 * @param {Gear} gear The gear.
 * @return {Pick<Form, 'combo'|'parts'|'bait'|'tackle'>} The form's gear fields.
 */
function gearFields( gear ) {
	return {
		combo: gear.combo,
		parts: partsOf( gear ),
		bait: gear.bait,
		tackle: [ ...gear.tackle ],
	};
}

/**
 * A combo's parts as the form holds them.
 *
 * @param {Object} from The route's answer, gear, or a combo's own parts, with the parts by the route's names.
 * @return {Parts} The parts, 0 for each it lacks.
 */
export function partsOf( from ) {
	return Object.fromEntries(
		PARTS.map( ( part ) => [ part, from[ part ] ?? 0 ] )
	);
}

/**
 * A stored size as the form shows it: in the site's units, with at most two decimals and no
 * trailing zeros.
 *
 * @param {number|null} metric The size in centimetres or kilograms, or null for none.
 * @param {number}      per    How many of those make one of the site's units.
 * @return {string} The size, or '' for none.
 */
function shown( metric, per ) {
	return null === metric || undefined === metric
		? ''
		: String( Number( ( metric / per ).toFixed( 2 ) ) );
}

/**
 * A size as typed.
 *
 * @param {string} typed What the field holds.
 * @return {number|null|undefined} The number, null for an empty field, or undefined for one that
 *                                 isn't a size.
 */
export function typedNumber( typed ) {
	const text = String( typed ?? '' )
		.trim()
		.replace( ',', '.' );
	if ( '' === text ) {
		return null;
	}
	const number = Number( text );

	return Number.isFinite( number ) && number >= 0 ? number : undefined;
}

/**
 * Whether two lists hold the same items in the same order.
 *
 * @param {Array} a A list.
 * @param {Array} b Another.
 * @return {boolean} Whether they do.
 */
function sameList( a, b ) {
	return a.length === b.length && a.every( ( item, at ) => item === b[ at ] );
}
