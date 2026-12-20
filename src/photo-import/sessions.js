/**
 * Photo import's fishing sessions, as Groups shows them: a session suggested per day of the upload
 * (the day's session creel has, or else a new one if the upload has two or more catches that day,
 * or else None), a switch to another of the day's sessions, New or None, and "Second session
 * starts here" between two catches. Moving on to Fill in sends the plan, which makes or adds to
 * the sessions shown.
 *
 * License: GPL-2.0-or-later
 */

/**
 * A day of the upload.
 *
 * @typedef {Object} Day
 * @property {string}   date     Its date, as YYYY-MM-DD, or '' for the catches with no date.
 * @property {Object[]} catches  Its catches, in order.
 * @property {Object[]} sessions The sessions creel has on it, by start.
 * @property {Object[]} parts    Its sessions as shown: one, or two once the angler starts a second.
 *                               Each holds its catches, the choice (a session's ID, 'new' or
 *                               'none') and the options the angler switches between. A day with no
 *                               date has none.
 */

/**
 * The days of an upload's catches, in order, each with its sessions as shown.
 *
 * @param {Object[]} catches  The upload's catches, in order: each with its group's key, its
 *                            catch (or 0 until it has one) and its date (or '').
 * @param {Object[]} existing The sessions creel has on those days: id, title, local_date and
 *                            start_time.
 * @param {Object}   [chosen] The angler's switches by date: first (the first session's choice)
 *                            and second (from: the key of the catch it starts at, and its choice).
 * @param {Object}   [made]   The sessions made by an earlier plan, as planOf() takes them: a day
 *                            whose first was made keeps it, as a session creel has.
 * @return {Day[]} The days.
 */
export function daysOf( catches, existing, chosen = {}, made = {} ) {
	const byDate = new Map();
	for ( const each of catches ) {
		byDate.set( each.date, [ ...( byDate.get( each.date ) ?? [] ), each ] );
	}
	const dates = [ ...byDate.keys() ].filter( Boolean );
	if ( byDate.has( '' ) ) {
		dates.push( '' );
	}

	return dates.map( ( date ) => {
		const dayCatches = byDate.get( date );
		const sessions = existing
			.filter( ( session ) => session.local_date === date )
			.sort( ( a, b ) => a.start_time.localeCompare( b.start_time ) );
		const ids = sessions.map( ( session ) => session.id );
		const { first, second } = chosen[ date ] ?? {};
		// A day creel has no session on gets a new one only for two or more catches to group, or
		// if an earlier plan made it.
		const firstChoice =
			first ??
			ids[ 0 ] ??
			( dayCatches.length > 1 || made[ `${ date }:0` ] ? 'new' : 'none' );
		const from = dayCatches.findIndex(
			( each ) => each.key === second?.from
		);
		const parts = [
			{
				catches:
					-1 === from || 'none' === firstChoice
						? dayCatches
						: dayCatches.slice( 0, from ),
				choice: firstChoice,
				options: [ ...ids, 'new', 'none' ],
			},
		];
		if ( from > 0 && 'none' !== firstChoice ) {
			parts.push( {
				catches: dayCatches.slice( from ),
				choice:
					second.choice ??
					ids.find( ( id ) => id !== firstChoice ) ??
					'new',
				options: [ ...ids, 'new' ],
			} );
		}

		return {
			date,
			catches: dayCatches,
			sessions,
			parts: date ? parts : [],
		};
	} );
}

/**
 * The plan that makes or adds to the sessions shown, as photo import's sessions route takes it.
 * Catches with no catch on the server yet are left out.
 *
 * @param {Day[]}  days   The days, as daysOf() gives them.
 * @param {Object} [made] The sessions made by an earlier plan, by the key of the session shown,
 *                        which are added to rather than made again.
 * @return {Object} sessions (each with its key, the session's ID or 0 for a new one, and its
 *                  catches) and none (the catches in no session).
 */
export function planOf( days, made = {} ) {
	const sessions = [];
	const none = [];
	for ( const day of days ) {
		if ( ! day.parts.length ) {
			none.push( ...records( day.catches ) );
		}
		day.parts.forEach( ( part, i ) => {
			const catches = records( part.catches );
			if ( ! catches.length ) {
				return;
			}
			if ( 'none' === part.choice ) {
				none.push( ...catches );
				return;
			}
			const key = `${ day.date }:${ i }`;
			sessions.push( {
				key,
				session:
					'new' === part.choice ? ( made[ key ] ?? 0 ) : part.choice,
				catches,
			} );
		} );
	}

	return { sessions, none };
}

/**
 * The catches on the server of some of the upload's catches.
 *
 * @param {Object[]} catches The upload's catches.
 * @return {number[]} Their catches' IDs, leaving out those with none yet.
 */
function records( catches ) {
	return catches.map( ( each ) => each.catch ).filter( Boolean );
}
