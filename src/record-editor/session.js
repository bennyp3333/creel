/**
 * What the session editor works out from its fields: the session's title as the bar shows it,
 * whether it can be published and what it needs, its fields as the form holds them and what a save
 * sends of them, and what the Cover box shows as the story is written.
 *
 * It knows nothing of the page, so it's tested on its own.
 *
 * License: GPL-2.0-or-later
 */
import { __, _x, sprintf } from '@wordpress/i18n';
import { locationHidden } from '../photo-import/new-session';
import { PUBLISHED } from './bar';

/**
 * The session's fields as the session editor's form holds them.
 *
 * @typedef {Object} SessionForm
 * @property {string}  title         The angler's own title, or '' for the one made from the location and date.
 * @property {string}  date          The date it started, as YYYY-MM-DD, or ''.
 * @property {string}  from          When it started, as HH:MM, or ''.
 * @property {string}  to            When it ended, as HH:MM, or ''. An end before the start is on the next day.
 * @property {string}  offset        The clock's offset from UTC, such as -05:00, or '' for the time zone's.
 * @property {string}  location      The location's name, or ''.
 * @property {string}  story         The story, as the classic editor keeps it.
 * @property {number}  cover         The photo picked as its cover, or 0 for automatic.
 * @property {string}  privateNote   The angler's private note.
 * @property {boolean} allowComments Whether visitors may comment on it.
 */

/**
 * The form's fields by the names the sessions route gives them, with how each is sent.
 */
const ROUTE_FIELDS = {
	title: [ 'title' ],
	date: [ 'local_date' ],
	from: [ 'start_time' ],
	to: [ 'end_time' ],
	offset: [ 'utc_offset' ],
	location: [ 'location_name' ],
	story: [ 'content' ],
	cover: [ 'featured_media' ],
	privateNote: [ 'private_note' ],
	allowComments: [
		'comment_status',
		( allow ) => ( allow ? 'open' : 'closed' ),
	],
};

/**
 * A photo placed in a story: an image whose wp-image-N class names its attachment, or a [gallery]
 * naming its photos (see Story_Files::photos()).
 */
const PLACED = /<img\b[^>]*>|\[gallery\b[^\]]*?\bids=(["'])([0-9,\s]*)\1/gi;

/**
 * The session's fields as the form holds them, from the session as the route gives it in the edit
 * context: a title made from the location and date, and an offset taken from the time zone, are
 * shown as empty fields.
 *
 * @param {Object} answer The session, as the route gives it.
 * @return {SessionForm} The form.
 */
export function sessionFormOf( answer ) {
	return {
		title: answer.title_given ? answer.title.raw : '',
		date: answer.local_date,
		from: answer.start_time,
		to: answer.end_time,
		offset: answer.utc_offset_given ? answer.utc_offset : '',
		location: answer.location_name,
		story: answer.content.raw,
		cover: answer.featured_media,
		privateNote: answer.private_note,
		allowComments: 'open' === answer.comment_status,
	};
}

/**
 * What a save sends: the fields changed since the session was read, by the route's names. An
 * emptied title brings back the made one.
 *
 * @param {SessionForm} loaded The form as the session was read.
 * @param {SessionForm} form   The form now.
 * @return {Object} The changes.
 */
export function sessionChangesOf( loaded, form ) {
	const changes = {};
	for ( const [
		field,
		[ name, sent = ( value ) => value ],
	] of Object.entries( ROUTE_FIELDS ) ) {
		if ( form[ field ] !== loaded[ field ] ) {
			changes[ name ] = sent( form[ field ] );
		}
	}

	return changes;
}

/**
 * The title creel makes from the session's location and date, such as "Mill Pond · 11 Dec 2026",
 * as Sessions::made_title() does: a Hidden location, or a new one while new ones are Hidden, is
 * never named.
 *
 * @param {SessionForm}                                        form                    The form.
 * @param {Object}                                             site
 * @param {Array<{id: number, name: string, hidden: boolean}>} site.locations          The locations, each with whether it's Hidden.
 * @param {boolean}                                            site.newLocationsHidden Whether a new location is Hidden, by the site's default.
 * @param {string}                                             [site.locale]           The language it's written in.
 * @return {string} The title, or '' with neither.
 */
export function madeTitle( form, { locations, newLocationsHidden, locale } ) {
	const hidden = locationHidden(
		{ location: form.location, privacy: '' },
		{ locations, newLocationsHidden }
	);
	const place = hidden ? '' : form.location.trim();
	const date = form.date ? titleDate( form.date, locale ) : '';

	if ( ! place || ! date ) {
		return place || date;
	}

	return sprintf(
		/* translators: 1: a location, such as Milwaukee River. 2: the session's date, such as 11 Dec 2026. */
		__( '%1$s · %2$s', 'creel' ),
		place,
		date
	);
}

/**
 * The session's title as the bar shows it while the fields are typed in: the angler's own, else
 * the made one, else "New fishing session".
 *
 * @param {SessionForm} form The form.
 * @param {Object}      site The site (see madeTitle()).
 * @return {string} The title.
 */
export function sessionTitle( form, site ) {
	return (
		form.title.trim() ||
		madeTitle( form, site ) ||
		__( 'New fishing session', 'creel' )
	);
}

/**
 * Where publishing the session stands: whether it's published, which the bar's main button is
 * (Publish, or Update once it's published), and what it needs before that button works: a date.
 * The site won't save a published session without one either.
 *
 * @param {SessionForm} form   The form.
 * @param {string}      status The session's status, as the route gives it.
 * @return {{published: boolean, button: string, needs: string}} Where it stands; needs is '' when
 *                                                               the button works.
 */
export function sessionPublishing( form, status ) {
	const published = PUBLISHED.includes( status );

	return {
		published,
		button: published ? __( 'Update', 'creel' ) : __( 'Publish', 'creel' ),
		needs: form.date ? '' : __( 'Needs a date', 'creel' ),
	};
}

/**
 * The photos placed in a story, in the order placed, as Story_Files::photos() reads them.
 *
 * @param {string} story The story.
 * @return {number[]} Their attachment IDs, once for each time a photo is placed.
 */
export function storyPhotos( story ) {
	return placed( story ).map( ( photo ) => photo.id );
}

/**
 * A photo the session editor shows: small in the strip, wider in the Cover box.
 *
 * @typedef {Object} Photo
 * @property {number} id    Its attachment ID.
 * @property {string} thumb Its address, small.
 * @property {string} url   Its address, wider.
 */

/**
 * The cover the session has when none is picked: the first photo placed in the story as it's
 * written, else what the route says it falls back to (the first catch visitors see's cover, or
 * the first video's poster).
 *
 * @param {Object}                        from
 * @param {string}                        from.story    The story.
 * @param {Photo[]}                       from.photos   The photos the route says it can name.
 * @param {(Photo & {from: string})|null} from.fallback What it falls back to past the story's photos.
 * @return {{id: number, url: string, from: string}|null} The cover, its address (or '' if there's
 *                                                         no picture of it) and where it's from:
 *                                                         story, catch or video. Null for none.
 */
export function automaticCover( { story, photos, fallback } ) {
	const [ first ] = placed( story );
	if ( first ) {
		const known = photos.find( ( photo ) => photo.id === first.id );

		return { id: first.id, url: known?.url ?? first.src, from: 'story' };
	}

	return fallback
		? { id: fallback.id, url: fallback.url, from: fallback.from }
		: null;
}

/**
 * The line under the Cover box's picture, saying where the cover comes from.
 *
 * @param {number}              picked    The photo picked, or 0 for automatic.
 * @param {{from: string}|null} automatic The cover when none is picked (see automaticCover()).
 * @return {string} The line.
 */
export function coverLine( picked, automatic ) {
	if ( picked ) {
		return __( 'Cover: picked by you', 'creel' );
	}

	switch ( automatic?.from ) {
		case 'story':
			return __(
				'Cover: automatic, the first photo in the story',
				'creel'
			);
		case 'catch':
			return __(
				'Cover: automatic, the cover of its first catch visitors see',
				'creel'
			);
		case 'video':
			return __(
				'Cover: automatic, the poster of the first video in the story',
				'creel'
			);
	}

	return __(
		'No cover yet. It comes from the story or the catches once they have photos, unless you pick one.',
		'creel'
	);
}

/**
 * The photos Change cover offers, after Automatic: the story's, as it's written, then the
 * catches' covers, then the photo picked if it's neither, each once. A gallery's photo the route
 * has no picture of is left out.
 *
 * @param {Object}                                 from
 * @param {string}                                 from.story   The story.
 * @param {Array<{id: number, cover: Photo|null}>} from.catches The session's catches, with their covers.
 * @param {Photo[]}                                from.photos  The photos the route says it can name.
 * @param {number}                                 from.picked  The photo picked, or 0.
 * @return {Photo[]} The photos.
 */
export function coverStrip( { story, catches, photos, picked } ) {
	const known = ( id ) => photos.find( ( photo ) => photo.id === id );
	const strip = [
		...placed( story ).map(
			( { id, src } ) =>
				known( id ) ?? ( src ? { id, thumb: src, url: src } : null )
		),
		...catches.map( ( each ) => each.cover ),
		picked ? known( picked ) : null,
	];

	return strip.filter(
		( photo, place ) =>
			photo &&
			strip.findIndex( ( other ) => other?.id === photo.id ) === place
	);
}

/**
 * The photos placed in a story, in order, each with the address its image shows, if it's placed on
 * its own.
 *
 * @param {string} story The story.
 * @return {Array<{id: number, src: string}>} The photos; src is '' for a gallery's.
 */
function placed( story ) {
	const photos = [];
	for ( const [ found, , gallery ] of story.matchAll( PLACED ) ) {
		if ( undefined !== gallery ) {
			photos.push(
				...gallery
					.split( /[\s,]+/ )
					.filter( Boolean )
					.map( ( id ) => ( { id: Number( id ), src: '' } ) )
			);
			continue;
		}
		const image = found.match( /\bwp-image-([0-9]+)\b/ );
		if ( image ) {
			photos.push( {
				id: Number( image[ 1 ] ),
				src: found.match( /\bsrc=(["'])(.*?)\1/i )?.[ 2 ] ?? '',
			} );
		}
	}

	return photos;
}

/**
 * A session's date as its made title writes it, such as 11 Dec 2026 (Sessions::made_title()'s
 * j M Y).
 *
 * @param {string} date     The date, as YYYY-MM-DD.
 * @param {string} [locale] The language, or undefined for the browser's.
 * @return {string} The date.
 */
function titleDate( date, locale ) {
	const [ year, month, day ] = date.split( '-' ).map( Number );
	// Written as it is, wherever the browser is: the date is already the session's own.
	const parts = new Intl.DateTimeFormat( locale, {
		day: 'numeric',
		month: 'short',
		year: 'numeric',
		timeZone: 'UTC',
	} ).formatToParts( Date.UTC( year, month - 1, day ) );
	const part = ( type ) =>
		parts.find( ( each ) => each.type === type )?.value ?? '';

	return sprintf(
		/* translators: How a fishing session's date is written in the title made for it, such as 11 Dec 2026. 1: the day. 2: the month, short. 3: the year. */
		_x( '%1$s %2$s %3$s', 'session title date', 'creel' ),
		part( 'day' ),
		part( 'month' ),
		part( 'year' )
	);
}
