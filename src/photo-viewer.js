/**
 * A catch's photos and videos on its page, and a fishing session's story. The Photos & videos
 * block's big photo steps through them in place, by its edges, a swipe, ← and → or the strip
 * under it, without moving the page (see photo-viewer/big-photo.js), and its middle opens the
 * photo viewer (see photo-viewer/viewer.js), as does the strip's "+N" square, at its own photo or
 * video. A video plays where it sits, and one stepped away from pauses. In a story, each gallery
 * is such a big photo and strip, stepping through its own photos, and every photo, placed on its
 * own or in a gallery, opens the viewer on every photo and video in the story, in the order they
 * appear.
 *
 * The page prints every photo and video in the frame, all but the cover hidden, and the viewer
 * closed (Photos_Html); a story's placed photos as buttons, its galleries as big photos and
 * strips, and the viewer closed (Story_Html). Without this script, the cover shows in the frame
 * and the photos and videos' posters in the strip, and a story's photos where they were placed.
 *
 * Wherever it plays a video, in the frame, a story or the viewer, a browser that can't play it
 * shows its poster saying so (see photo-viewer/cant-play.js).
 *
 * Plain JavaScript with no WordPress scripts, as the site's visitors load it: every word it shows
 * comes from the page.
 *
 * License: GPL-2.0-or-later
 */
import { watchVideo } from './photo-viewer/cant-play';
import { wireBigPhoto } from './photo-viewer/big-photo';
import { openViewer } from './photo-viewer/viewer';
import './photo-viewer.css';

document
	.querySelectorAll( 'video[data-creel-cant-play]' )
	.forEach( watchVideo );

/**
 * What opens a photo viewer on photos and videos at one of them: the viewer at that one, from what
 * opened it, which takes the focus back. A browser too old for dialogs gets none, and keeps the
 * photos where they are.
 *
 * @param {HTMLDialogElement|null}                   viewer The viewer, if the page printed one.
 * @param {Array<HTMLImageElement|HTMLVideoElement>} media  The photos and videos, in the page's order.
 * @return {?function(HTMLImageElement|HTMLVideoElement, HTMLElement): void} What opens it, or null.
 */
const opensOn = ( viewer, media ) =>
	typeof viewer?.showModal === 'function'
		? ( shown, opener ) =>
				openViewer( viewer, media, media.indexOf( shown ), opener )
		: null;

/**
 * Wires a big photo and its strip (Photos_Html::big_photo()) to step, and its middle and "+N"
 * squares to open the photo viewer at their own photo or video.
 *
 * @param {HTMLElement}                                                     media The big photo and strip (.creel-media).
 * @param {?function(HTMLImageElement|HTMLVideoElement, HTMLElement): void} opens What opens the viewer (see opensOn()), or
 *                                                                                null where none can open.
 */
function wireMedia( media, opens ) {
	const frame = media.querySelector( '.creel-media-frame' );
	const strip = media.querySelector( '.creel-media-strip' );
	wireBigPhoto( frame, strip );
	if ( ! opens ) {
		return;
	}
	const items = [ ...frame.querySelectorAll( '.creel-media-item' ) ];
	for ( const opener of frame.querySelectorAll( '.creel-media-open' ) ) {
		opener.addEventListener( 'click', () =>
			opens( opener.querySelector( 'img' ), opener )
		);
	}
	// A "+N" square, at its own photo or video.
	for ( const more of strip?.querySelectorAll( '.creel-media-more' ) ?? [] ) {
		more.addEventListener( 'click', () =>
			opens(
				items[
					[ ...strip.children ].indexOf( more.parentElement )
				].querySelector( 'img, video' ),
				more
			)
		);
	}
}

for ( const block of document.querySelectorAll(
	'.wp-block-creel-photos-and-videos'
) ) {
	wireMedia(
		block.querySelector( '.creel-media' ),
		opensOn( block.querySelector( '.creel-viewer' ), [
			...block.querySelectorAll(
				'.creel-media-item img, .creel-media-item video'
			),
		] )
	);
}

for ( const story of document.querySelectorAll( '.creel-story' ) ) {
	// Every photo and video in the story, in the order they appear: a gallery's as its frame holds them.
	const opens = opensOn( story.querySelector( '.creel-viewer' ), [
		...story.querySelectorAll(
			'.creel-story-open img, .creel-media-item img, video'
		),
	] );
	// Each gallery steps through its own photos.
	for ( const gallery of story.querySelectorAll( '.creel-media' ) ) {
		wireMedia( gallery, opens );
	}
	if ( ! opens ) {
		continue;
	}
	for ( const opener of story.querySelectorAll( '.creel-story-open' ) ) {
		opener.addEventListener( 'click', () =>
			opens( opener.querySelector( 'img' ), opener )
		);
	}
}
