/**
 * A video the browser can't play shows its poster with "This browser can't play this video."
 * over it, in place of the browser's controls, wherever creel plays videos: the Photos & videos
 * block, a story, the photo viewer. The page gives each such video the words, as its
 * data-creel-cant-play (Photos_Html::cant_play()).
 *
 * The browser says so at once if it can't play the video's type. Otherwise it finds out once play
 * is pressed, as nothing downloads before: the video fails to load or decode, or loads with no
 * picture it can show, as a browser lacking HEVC plays an iPhone clip's sound alone.
 *
 * License: GPL-2.0-or-later
 */

/**
 * The class a video the browser can't play takes, which a copy of it in the viewer keeps.
 */
const CANT_PLAY_CLASS = 'creel-cant-play';

/**
 * The class of the words over its poster.
 */
const LINE_CLASS = 'creel-cant-play-line';

/**
 * The types a video names, for the browser to say whether it plays them: its sources', or else
 * an MP4's, as creel stores every clip.
 *
 * @param {HTMLVideoElement} video The video.
 * @return {string[]} The types, such as video/mp4.
 */
function typesOf( video ) {
	const types = [ ...video.querySelectorAll( 'source' ) ]
		.map( ( source ) => source.type )
		.filter( Boolean );

	return types.length ? types : [ 'video/mp4' ];
}

/**
 * Shows a video's poster with the words saying the browser can't play it, in place of its
 * controls.
 *
 * @param {HTMLVideoElement} video The video.
 */
function showCantPlay( video ) {
	video.pause();
	video.removeAttribute( 'controls' );
	video.classList.add( CANT_PLAY_CLASS );
	if ( video.nextElementSibling?.classList.contains( LINE_CLASS ) ) {
		return;
	}
	const line = document.createElement( 'p' );
	line.className = LINE_CLASS;
	line.textContent = video.dataset.creelCantPlay;
	video.after( line );
}

/**
 * Watches a video the page gave the words to, so that it says so if the browser can't play it.
 * It must be in the page, or in a slide of the viewer.
 *
 * @param {HTMLVideoElement} video The video.
 */
export function watchVideo( video ) {
	if ( ! video.dataset.creelCantPlay ) {
		return;
	}
	if (
		video.classList.contains( CANT_PLAY_CLASS ) ||
		! typesOf( video ).some( ( type ) => video.canPlayType( type ) )
	) {
		showCantPlay( video );
		return;
	}

	// A source's error doesn't bubble, so the video hears it on its way down: once its last
	// source has failed, nothing is left to play.
	video.addEventListener(
		'error',
		( { target } ) => {
			const sources = video.querySelectorAll( 'source' );
			if (
				target === video ||
				target === sources[ sources.length - 1 ]
			) {
				showCantPlay( video );
			}
		},
		{ capture: true }
	);
	video.addEventListener( 'loadeddata', () => {
		if ( ! video.videoWidth ) {
			showCantPlay( video );
		}
	} );
}
