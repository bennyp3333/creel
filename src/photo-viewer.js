/**
 * A catch's photos and videos on its page, and a fishing session's story. The Photos & videos
 * block's strip swaps a photo or video into the big frame without moving the page, and the big
 * photo opens the photo viewer (see photo-viewer/viewer.js). A video plays where it sits, and one
 * swapped out pauses. In a story, every photo, placed on its own or in a grid, opens the viewer on
 * every photo and video in the story, in the order they appear.
 *
 * The page prints every photo and video in the frame, all but the cover hidden, and the viewer
 * closed (Photos_Html); a story's photos as buttons, its grids' photos past nine hidden, and the
 * viewer closed (Story_Html). Without this script, the cover shows in the frame and every photo
 * and video's poster in the strip, and a story's photos where they were placed.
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
import { countOf } from './photo-viewer/steps';
import { openViewer } from './photo-viewer/viewer';
import './photo-viewer.css';

document
	.querySelectorAll( 'video[data-creel-cant-play]' )
	.forEach( watchVideo );

for ( const block of document.querySelectorAll(
	'.wp-block-creel-photos-and-videos'
) ) {
	const items = [ ...block.querySelectorAll( '.creel-media-item' ) ];
	const squares = [ ...block.querySelectorAll( '.creel-media-pick' ) ];
	const count = block.querySelector( '.creel-media-count' );
	const viewer = block.querySelector( '.creel-viewer' );

	squares.forEach( ( square, index ) =>
		square.addEventListener( 'click', () => {
			items.forEach( ( item, at ) => {
				item.hidden = at !== index;
				if ( item.hidden ) {
					item.querySelector( 'video' )?.pause();
				}
			} );
			squares.forEach( ( other, at ) =>
				other.setAttribute( 'aria-current', String( at === index ) )
			);
			count.textContent = countOf( index, items.length );
		} )
	);

	// A browser too old for dialogs keeps the photos where they are.
	if ( typeof viewer?.showModal !== 'function' ) {
		continue;
	}
	for ( const opener of block.querySelectorAll( '.creel-media-open' ) ) {
		opener.addEventListener( 'click', () =>
			openViewer(
				viewer,
				items.map( ( item ) => item.querySelector( 'img, video' ) ),
				items.indexOf( opener.closest( '.creel-media-item' ) ),
				opener
			)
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
