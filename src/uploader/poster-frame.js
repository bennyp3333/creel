/**
 * A video's poster drawn in the browser, as a site without ffmpeg takes posters: the frame a video
 * shows, as a JPEG, once it's checked that a real frame arrived. A browser that can't show a clip,
 * such as an iPhone's HEVC clip where it lacks HEVC, draws nothing on a canvas, with no error: the
 * canvas stays blank, and there's no frame.
 *
 * A browser can also say a seek is done before the frame it went to is there to draw, so a clip
 * that drew nothing is drawn once more when it shows a frame (found in #220).
 *
 * isRealFrame(), drawnAgainWhenShown() and nextFrameShown() know nothing of the page, so they're
 * tested on their own; the rest needs a browser.
 *
 * License: GPL-2.0-or-later
 */

/**
 * The JPEG's quality, as canvas.toBlob() takes it.
 */
const QUALITY = 0.9;

/**
 * How wide and tall a copy of the frame is checked at, in pixels, so a big frame's pixels aren't
 * all read.
 */
const CHECKED_SIZE = 16;

/**
 * How long to wait for a clip to load and seek before giving up on its frame, in milliseconds.
 */
const GIVE_UP_AFTER = 10000;

/**
 * How long to wait, once drawing a clip's frame at once has found none, for the clip to show the
 * frame it has gone to before drawing it once more, in milliseconds: a clip the browser can't
 * show never does.
 */
const WAIT_FOR_FRAME = 1000;

/**
 * Whether a canvas holds a frame: a canvas starts with every pixel see-through, and a frame drawn
 * on it, a dark one too, is opaque.
 *
 * @param {Uint8ClampedArray} pixels The canvas's pixels, as getImageData() gives them: red, green,
 *                                   blue and alpha for each.
 * @return {boolean} Whether anything was drawn on it.
 */
export function isRealFrame( pixels ) {
	for ( let alpha = 3; alpha < pixels.length; alpha += 4 ) {
		if ( pixels[ alpha ] > 0 ) {
			return true;
		}
	}

	return false;
}

/**
 * A frame drawn at once, or, where that found none, drawn again once the video shows a frame or a
 * time has gone by, whichever comes first: a browser can say a seek is done before the frame it
 * went to is there to draw.
 *
 * @param {() => Promise<Blob|null>} draw   Draws the frame, as frameOf() does.
 * @param {Promise<void>}            shown  Resolves once the video shows a frame (see nextFrameShown()).
 * @param {number}                   within How long to wait for it at most, in milliseconds, from when
 *                                          the first draw found none.
 * @return {Promise<Blob|null>} The frame, or null if neither draw found one.
 */
export async function drawnAgainWhenShown( draw, shown, within ) {
	const frame = await draw();
	if ( frame ) {
		return frame;
	}
	let timer;
	await Promise.race( [
		shown,
		new Promise( ( resolve ) => ( timer = setTimeout( resolve, within ) ) ),
	] );
	clearTimeout( timer );

	return draw();
}

/**
 * The next frame a video shows.
 *
 * @param {HTMLVideoElement} video The video.
 * @return {Promise<void>} Resolves once it shows one; never, in a browser that can't tell, as
 *                         Firefox before 132.
 */
export function nextFrameShown( video ) {
	return new Promise( ( resolve ) =>
		video.requestVideoFrameCallback?.( () => resolve() )
	);
}

/**
 * The frame a video shows, at its own size, as a JPEG: once it has got there, if it's on its way
 * to another frame.
 *
 * @param {HTMLVideoElement} video The video, showing the frame.
 * @return {Promise<Blob|null>} The JPEG, or null if the browser couldn't draw the frame.
 */
export async function frameOf( video ) {
	try {
		if ( video.seeking ) {
			await until( video, 'seeked', Date.now() + GIVE_UP_AFTER );
		}
		const { videoWidth: width, videoHeight: height } = video;
		if ( ! width || ! height ) {
			return null;
		}
		const canvas = document.createElement( 'canvas' );
		canvas.width = width;
		canvas.height = height;
		canvas.getContext( '2d' ).drawImage( video, 0, 0, width, height );
		const smallCopy = document.createElement( 'canvas' );
		smallCopy.width = CHECKED_SIZE;
		smallCopy.height = CHECKED_SIZE;
		const context = smallCopy.getContext( '2d', {
			willReadFrequently: true,
		} );
		context.drawImage( canvas, 0, 0, CHECKED_SIZE, CHECKED_SIZE );
		if (
			! isRealFrame(
				context.getImageData( 0, 0, CHECKED_SIZE, CHECKED_SIZE ).data
			)
		) {
			return null;
		}

		return await new Promise( ( resolve ) =>
			canvas.toBlob( resolve, 'image/jpeg', QUALITY )
		);
	} catch {
		// A video from another site, which a canvas can't copy, or one that never got there.
		return null;
	}
}

/**
 * A clip's frame at a time, drawn from the file in the browser, as creel's uploader takes a clip's
 * poster as it uploads it. A clip shorter than that gives its first frame.
 *
 * @param {File}   file The clip.
 * @param {number} at   Where the frame is, in seconds from the start.
 * @return {Promise<Blob|null>} The frame as a JPEG, or null if the browser can't show the clip.
 */
export async function frameOfFile( file, at ) {
	const video = document.createElement( 'video' );
	const url = URL.createObjectURL( file );
	video.muted = true;
	video.playsInline = true;
	video.preload = 'auto';

	try {
		const deadline = Date.now() + GIVE_UP_AFTER;
		const loaded = until( video, 'loadedmetadata', deadline );
		video.src = url;
		await loaded;
		const seeked = until( video, 'seeked', deadline );
		// Watched for from the seek on, as the frame it goes to can show just after it's done.
		const shown = nextFrameShown( video );
		video.currentTime = at < video.duration ? at : 0;
		await seeked;

		return await drawnAgainWhenShown(
			() => frameOf( video ),
			shown,
			WAIT_FOR_FRAME
		);
	} catch {
		return null;
	} finally {
		video.removeAttribute( 'src' );
		video.load();
		URL.revokeObjectURL( url );
	}
}

/**
 * Waits for a video's event, failing if it gives an error first or doesn't come in time.
 *
 * @param {HTMLVideoElement} video    The video.
 * @param {string}           name     The event, such as seeked.
 * @param {number}           deadline When to give up, as Date.now() says it.
 * @return {Promise<void>} Resolves once it's come.
 */
function until( video, name, deadline ) {
	return new Promise( ( resolve, reject ) => {
		const timer = setTimeout(
			() => reject( new Error( `No ${ name } event.` ) ),
			Math.max( deadline - Date.now(), 0 )
		);
		video.addEventListener(
			name,
			() => {
				clearTimeout( timer );
				resolve();
			},
			{ once: true }
		);
		video.addEventListener(
			'error',
			() => {
				clearTimeout( timer );
				reject( video.error );
			},
			{ once: true }
		);
	} );
}
