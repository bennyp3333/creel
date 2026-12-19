/**
 * A catch's photos and videos on its page. The Photos & videos block's strip swaps a photo or
 * video into the big frame without moving the page, and the big photo opens the photo viewer (see
 * photo-viewer/viewer.js). A video plays where it sits, and one swapped out pauses.
 *
 * The page prints every photo and video in the frame, all but the cover hidden, and the viewer
 * closed (Photos_Html). Without this script, the cover shows in the frame and every photo
 * and video's poster in the strip.
 *
 * Plain JavaScript with no WordPress scripts, as the site's visitors load it: every word it shows
 * comes from the page.
 *
 * License: GPL-2.0-or-later
 */
import { countOf } from './photo-viewer/steps';
import { openViewer } from './photo-viewer/viewer';
import './photo-viewer.css';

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
