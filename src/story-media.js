/**
 * Keeps the session's files first in the Add Media window on a fishing session's edit screen,
 * where the angler places photos and videos in the story and picks its cover. The server lists
 * them first and gives each its place (Story_Media_Window); WordPress's window would sort them
 * again by date, so its order is wrapped (see ./story-media/first).
 *
 * License: GPL-2.0-or-later
 */
import { ORDER, storyFirst } from './story-media/first';

const { Attachments } = window.wp.media.model;

// Each list of files takes WordPress's comparator as it's made, so this runs before any is.
Attachments.comparator = storyFirst( Attachments.comparator );

// A file uploaded here becomes the session's newest, so it's listed first as soon as it starts.
window.wp.Uploader.queue.on( 'add', ( attachment ) =>
	attachment.set( ORDER, -1 )
);
