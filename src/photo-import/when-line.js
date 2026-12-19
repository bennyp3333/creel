/**
 * The when line under a catch's photos, such as "Fri, Dec 11, 7:42 AM · Dec 11 · Mill Pond
 * (draft)": its day, its time and its fishing session. The year shows only for a catch from
 * another year. A fishing session is named as the Fishing session field names it, a draft one
 * marked.
 *
 * It knows nothing of the page, so it's tested on its own.
 *
 * License: GPL-2.0-or-later
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * A fishing session as the editor offers it.
 *
 * @typedef {Object} SessionShown
 * @property {string}  title Its title, or '' for none.
 * @property {boolean} draft Whether it's yet to be published.
 */

/**
 * The when line.
 *
 * @param {Object}                      when             The catch's day and time.
 * @param {string}                      when.date        The local date, as YYYY-MM-DD, or ''.
 * @param {string}                      when.time        The local time, as HH:MM, or ''.
 * @param {SessionShown|null|undefined} session          Its fishing session, null for none, or
 *                                                       undefined while it's being read.
 * @param {Object}                      options
 * @param {string}                      [options.locale] The language it's written in.
 * @param {number}                      options.thisYear This year, which the day leaves out.
 * @return {string} The line.
 */
export function whenLine( { date, time }, session, { locale, thisYear } ) {
	let sessionPart = '…';
	if ( null === session ) {
		sessionPart = __( 'No fishing session', 'creel' );
	} else if ( session ) {
		sessionPart = sessionLabel( session );
	}

	return sprintf(
		/* translators: 1: when a catch was made, such as "Fri, Dec 11, 7:42 AM". 2: its fishing session, such as "Dec 11 · Mill Pond (draft)". */
		__( '%1$s · %2$s', 'creel' ),
		date
			? dayAndTime( date, time, locale, thisYear )
			: __( 'No date yet', 'creel' ),
		sessionPart
	);
}

/**
 * A fishing session as the editor names it: its title, and "(draft)" while it's a draft.
 *
 * @param {SessionShown} session The session.
 * @return {string} Its name.
 */
export function sessionLabel( { title, draft } ) {
	const named = title || __( '(no title)', 'creel' );

	if ( ! draft ) {
		return named;
	}

	return sprintf(
		/* translators: %s: a fishing session's title, such as "Dec 11 · Mill Pond". */
		__( '%s (draft)', 'creel' ),
		named
	);
}

/**
 * A day and time, short, in the language given, such as "Fri, Dec 11, 7:42 AM".
 *
 * @param {string} date     The date, as YYYY-MM-DD.
 * @param {string} time     The time, as HH:MM, or ''.
 * @param {string} locale   The language, or undefined for the browser's.
 * @param {number} thisYear This year, which is left out.
 * @return {string} The day and time.
 */
function dayAndTime( date, time, locale, thisYear ) {
	const [ year, month, day ] = date.split( '-' ).map( Number );
	const [ hour, minute ] = time ? time.split( ':' ).map( Number ) : [];

	// Written as it is, wherever the browser is: the date and time are already the catch's own.
	return new Intl.DateTimeFormat( locale, {
		weekday: 'short',
		month: 'short',
		day: 'numeric',
		...( year === thisYear ? {} : { year: 'numeric' } ),
		...( time ? { hour: 'numeric', minute: '2-digit' } : {} ),
		timeZone: 'UTC',
	} ).format( Date.UTC( year, month - 1, day, hour ?? 0, minute ?? 0 ) );
}
