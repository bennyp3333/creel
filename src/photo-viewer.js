/**
 * A catch's photos and videos on its page, and a fishing session's story. The Photos & videos
 * block's big photo steps through them in place, by its edges, a swipe, ← and → or the strip
 * under it, without moving the page (see photo-viewer/big-photo.js), and its middle opens the
 * photo viewer (see photo-viewer/viewer.js), as does the strip's "+N" square, at its own photo or
 * video. A video plays where it sits, and one stepped away from pauses. In a story, every photo,
 * placed on its own or in a grid, opens the viewer on every photo and video in the story, in the
 * order they appear.
 *
 * The page prints every photo and video in the frame, all but the cover hidden, and the viewer
 * closed (Photos_Html); a story's photos as buttons, its grids' photos past nine hidden, and the
 * viewer closed (Story_Html). Without this script, the cover shows in the frame and the photos
 * and videos' posters in the strip, and a story's photos where they were placed.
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

for ( const block of document.querySelectorAll(
	'.wp-block-creel-photos-and-videos'
) ) {
	const items = [ ...block.querySelectorAll( '.creel-media-item' ) ];
	const strip = block.querySelector( '.creel-media-strip' );
	const viewer = block.querySelector( '.creel-viewer' );
	wireBigPhoto( block.querySelector( '.creel-media-frame' ), strip );

	// A browser too old for dialogs keeps the photos where they are.
	if ( typeof viewer?.showModal !== 'function' ) {
		continue;
	}
	/**
	 * Opens the viewer at a photo or video.
	 *
	 * @param {number}      at     Which, from 0.
	 * @param {HTMLElement} opener What opened it, which takes the focus back.
	 */
	const open = ( at, opener ) =>
		openViewer(
			viewer,
			items.map( ( item ) => item.querySelector( 'img, video' ) ),
			at,
			opener
		);
	for ( const opener of block.querySelectorAll( '.creel-media-open' ) ) {
		opener.addEventListener( 'click', () =>
			open(
				items.indexOf( opener.closest( '.creel-media-item' ) ),
				opener
			)
		);
	}
	// A "+N" square, at its own photo or video.
	for ( const more of strip?.querySelectorAll( '.creel-media-more' ) ?? [] ) {
		more.addEventListener( 'click', () =>
			open( [ ...strip.children ].indexOf( more.parentElement ), more )
		);
	}
}

for ( const story of document.querySelectorAll( '.creel-story' ) ) {
	const viewer = story.querySelector( '.creel-viewer' );
	if ( typeof viewer?.showModal !== 'function' ) {
		continue;
	}
	// Every photo and video in the story, in the order they appear.
	const media = [
		...story.querySelectorAll( '.creel-story-open img, video' ),
	];
	for ( const opener of story.querySelectorAll( '.creel-story-open' ) ) {
		opener.addEventListener( 'click', () =>
			openViewer(
				viewer,
				media,
				media.indexOf( opener.querySelector( 'img' ) ),
				opener
			)
		);
	}
}
