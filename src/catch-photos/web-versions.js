/**
 * What the Photos & videos box asks WordPress's Heartbeat about its videos' web versions, and what
 * creel's answer changes (see Video_Screens::heartbeat()).
 *
 * A video's state is creel's: waiting, ready or failed, or '' for a video creel didn't make a web
 * version of. A video added to the box without one known yet is unknown until the answer comes.
 *
 * License: GPL-2.0-or-later
 */

/**
 * What the box's Heartbeat sends about its videos, and what creel's answer comes under.
 */
export const HEARTBEAT_KEY = 'creel_web_versions';

/**
 * How often the Heartbeat asks, in seconds, while a video's web version is being made, rather than
 * its usual minute.
 */
export const ASKING_EVERY = 15;

/**
 * The states the box asks about: those that change by themselves.
 */
const ASKING = [ 'waiting', 'unknown' ];

/**
 * What the box sends with a Heartbeat about its videos.
 *
 * @param {Array<{id: number, state: string}>} videos   The videos shown, and where each stands.
 * @param {number[]}                           tryAgain The failed videos the angler asked to try again.
 * @return {{ask: number[], try_again: number[]}|null} What to send, or null if nothing need be asked.
 */
export function heartbeatAsk( videos, tryAgain ) {
	const ask = [
		...new Set( [
			...videos
				.filter( ( video ) => ASKING.includes( video.state ) )
				.map( ( video ) => video.id ),
			...tryAgain,
		] ),
	];

	return ask.length ? { ask, try_again: [ ...tryAgain ] } : null;
}

/**
 * The changes creel's answer makes to the videos shown.
 *
 * @param {Array<{id: number, state: string}>}                      videos The videos shown, and where each stands.
 * @param {Object<string, {state: string, url?: string}>|undefined} answer What creel answered, by video.
 * @return {Array<{id: number, state: string, url: string}>} Each video whose state changed, with the
 *                                                          address to play it from once it's ready.
 */
export function changes( videos, answer ) {
	return videos.flatMap( ( video ) => {
		const told = answer?.[ video.id ];

		return told && told.state !== video.state
			? [ { id: video.id, state: told.state, url: told.url ?? '' } ]
			: [];
	} );
}
