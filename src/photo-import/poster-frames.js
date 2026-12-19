/**
 * The poster dialog's frames: the ten frames to tap, one from the middle of each tenth of the
 * video; the one-frame steps, from where the frame shown starts, whatever the video's frame rate;
 * where a frame starts when the browser doesn't say; the time creel's poster route is asked for,
 * so it takes the frame shown; and a time as the dialog writes it, such as 0:01.5.
 *
 * It knows nothing of the page, so it's tested on its own.
 *
 * License: GPL-2.0-or-later
 */

/**
 * How many frames the dialog offers to tap.
 */
const FRAMES_TO_TAP = 10;

/**
 * Where in a video creel takes its first poster, in seconds (Videos::POSTER_AT).
 */
export const FIRST_POSTER_AT = 1;

/**
 * How far one frame on goes from where the frame shown starts, in seconds: into the next frame
 * of a video of 20 to 40 frames a second, as web versions are, bar a slow one.
 */
const ONE_FRAME_ON = 0.05;

/**
 * How far one frame back goes from where the frame shown starts, in seconds: into the frame
 * before, whatever the frame rate.
 */
const ONE_FRAME_BACK = 0.001;

/**
 * The frame rate a browser that doesn't say which frame it shows is taken to play at: the most a
 * web version has (Video_Quality::MOST_FRAMES_A_SECOND).
 */
const GUESSED_FRAMES_A_SECOND = 30;

/**
 * Leeway for times that come out a hair under a whole number, such as 0.7 × 30.
 */
const LEEWAY = 1e-6;

/**
 * Half a millisecond, in seconds: the poster route rounds its time to the millisecond.
 */
const HALF_MILLISECOND = 0.0005;

/**
 * Whether a video's length is known: a browser says NaN before it has read the video, and
 * Infinity for a stream.
 *
 * @param {number} duration How long the video is, in seconds.
 * @return {boolean} Whether it's known.
 */
export function isKnown( duration ) {
	return Number.isFinite( duration ) && duration > 0;
}

/**
 * The times of the frames to tap.
 *
 * @param {number} duration How long the video is, in seconds: NaN or Infinity while that isn't
 *                          known.
 * @return {number[]} Their times in seconds, from the first: none while its length isn't known.
 */
export function frameTimes( duration ) {
	return Array.from(
		{ length: isKnown( duration ) ? FRAMES_TO_TAP : 0 },
		( unused, index ) => ( ( index + 0.5 ) * duration ) / FRAMES_TO_TAP
	);
}

/**
 * Which of the frames to tap a time is with: the one whose tenth of the video it's in.
 *
 * @param {number} time     The time, in seconds.
 * @param {number} duration How long the video is, in seconds.
 * @return {number} The frame's place, from 0, or -1 while the video's length isn't known.
 */
export function tappedFrame( time, duration ) {
	if ( ! isKnown( duration ) ) {
		return -1;
	}

	return Math.min(
		Math.max( Math.floor( ( time / duration ) * FRAMES_TO_TAP ), 0 ),
		FRAMES_TO_TAP - 1
	);
}

/**
 * The time to show for one frame on from the frame shown, or one frame back.
 *
 * @param {number} start    Where the frame shown starts, in seconds.
 * @param {number} by       1 for the next frame, -1 for the one before.
 * @param {number} duration How long the video is, in seconds.
 * @return {number} The time, in seconds, within the video.
 */
export function stepped( start, by, duration ) {
	const time = by > 0 ? start + ONE_FRAME_ON : start - ONE_FRAME_BACK;

	return Math.min( Math.max( time, 0 ), duration );
}

/**
 * Where the frame a time is in starts, for a browser that doesn't say which frame it shows: as if
 * the video had 30 frames a second, within the video.
 *
 * @param {number} time     The time, in seconds.
 * @param {number} duration How long the video is, in seconds.
 * @return {number} Where the frame starts, in seconds.
 */
export function guessedStart( time, duration ) {
	const last = Math.ceil( duration * GUESSED_FRAMES_A_SECOND - LEEWAY ) - 1;
	const frame = Math.min(
		Math.floor( time * GUESSED_FRAMES_A_SECOND + LEEWAY ),
		last
	);

	return Math.max( frame, 0 ) / GUESSED_FRAMES_A_SECOND;
}

/**
 * The time to ask creel's poster route for, so it takes the frame that starts at a time: ffmpeg
 * takes the first frame at or after the time it's given, to the millisecond, so it's given a hair
 * before the frame starts.
 *
 * @param {number} start Where the frame starts, in seconds.
 * @return {number} The time to ask for, in seconds.
 */
export function takenAt( start ) {
	return Math.max( start - HALF_MILLISECOND, 0 );
}

/**
 * A time in a video as the poster dialog writes it, in the tenth of a second it has begun.
 *
 * @param {number} seconds The time, in seconds.
 * @return {string} Such as 0:01.5.
 */
export function timeText( seconds ) {
	const tenths = Math.floor( seconds * 10 + LEEWAY );
	const minutes = Math.floor( tenths / 600 );
	const rest = tenths - minutes * 600;

	return `${ minutes }:${ String( Math.floor( rest / 10 ) ).padStart(
		2,
		'0'
	) }.${ rest % 10 }`;
}
