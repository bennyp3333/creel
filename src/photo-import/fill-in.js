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
};

/**
 * A catch's fields as Fill in shows them.
 *
 * @typedef {Object} Form
 * @property {number}      species        The species' term ID, or 0 for none.
 * @property {string}      length         The length as typed, in the site's units, or ''.
 * @property {string}      weight         The weight as typed, in the site's units, or ''.
 * @property {string}      keptOrReleased released, kept, or ''.
 * @property {string}      location       The location's name, or ''.
 * @property {number}      combo          The combo's gear ID, or 0.
 * @property {number}      bait           The bait's gear ID, or 0.
 * @property {number[]}    tackle         The terminal tackle's gear IDs, in order.
 * @property {string}      notes          The public notes.
 * @property {string}      privateNote    The private note.
 * @property {string}      privacy        The catch's own privacy level, or ''.
 * @property {string}      title          The angler's own title, or '' for the made title.
 * @property {string}      date           The local date, as YYYY-MM-DD, or ''.
 * @property {string}      time           The local time, as HH:MM, or ''.
 * @property {number|null} latitude       The position's latitude, or null for none.
 * @property {number|null} longitude      Its longitude.
 * @property {number[]}    media          The photos and videos, by attachment ID, in order.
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
	if ( ! sameList( form.tackle, loaded.tackle ) ) {
		changes.tackle = form.tackle;
	}
	if ( ! sameList( form.media, loaded.media ) ) {
		changes.media = form.media;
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

	return changes;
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
 * Which fields come out of "More" onto the screen: a missing date, and a missing position for
 * those who may see positions. It goes by the catch as loaded, so a field stays where it is while
 * it's filled in.
 *
 * @param {Form}    loaded             The form as it was loaded.
 * @param {Object}  user
 * @param {boolean} user.seesPositions Whether the user may see exact positions.
 * @return {{date: boolean, position: boolean}} Whether each comes out.
 */
export function outOfMore( loaded, { seesPositions } ) {
	return {
		date: ! loaded.date,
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
 * A stored size as the form shows it: in the site's units, with at most two decimals and no
 * trailing zeros, as Units::length_for_input() writes it.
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
function typedNumber( typed ) {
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
