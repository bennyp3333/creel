/**
 * Which of a catch's photos and videos is its cover, as the server picks it
 * (Catches::save_media()): the first photo, skipping videos, or else the first video with a
 * poster.
 *
 * License: GPL-2.0-or-later
 */

/**
 * The place of the catch's cover among its photos and videos.
 *
 * @param {{video: boolean, poster: boolean}[]} media The photos and videos in order: whether each
 *                                                    is a video, and whether it has a poster.
 * @return {number} The cover's place from 0, or -1 if the catch has none.
 */
export function coverIndex( media ) {
	const photo = media.findIndex( ( item ) => ! item.video );

	return -1 !== photo
		? photo
		: media.findIndex( ( item ) => item.video && item.poster );
}
