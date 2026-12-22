/**
 * The poster dialog: a video as big as the window allows, on a dark ground, with a row of ten
 * frames to tap, a scrubber, one-frame steps (‹ › and the ← → keys), Cancel and Use this frame.
 * Esc cancels.
 *
 * The browser says which frame it shows (requestVideoFrameCallback), so the steps, the time shown
 * and the frame saved are that frame's, whatever the video's frame rate; a browser that doesn't
 * say is taken to play 30 frames a second. The frames to tap are drawn in the browser from the
 * copy the video plays from: its web version, once that's made.
 *
 * Without ffmpeg, the frame saved is drawn in the browser too, as it shows, and sent to creel. A
 * browser that can't show the video can't draw it: the poster stays as it was.
 *
 * It's the browser's own dialog rather than WordPress's Modal, whose white frame and header don't
 * suit a video filling the window on a dark ground (ADR 0002: creel's own controls where
 * WordPress's look wrong).
 *
 * License: GPL-2.0-or-later
 */
import { Button } from '@wordpress/components';
import {
	useEffect,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { frameOf } from '../uploader/poster-frame';
import {
	frameTimes,
	guessedStart,
	isKnown,
	stepped,
	tappedFrame,
	timeText,
} from './poster-frames';

/**
 * How tall a frame to tap is drawn, in pixels: twice as tall as it's shown, for sharp screens.
 */
const DRAWN_HEIGHT = 128;

/**
 * The poster dialog.
 *
 * @param {Object}                                         props
 * @param {string}                                         props.url       The address the video plays from.
 * @param {number}                                         props.startAt   Where the frame it opens at starts, in seconds.
 * @param {boolean}                                        props.inBrowser Whether the poster is the frame drawn in the browser, as without ffmpeg.
 * @param {(start: number, frame?: Blob) => Promise<void>} props.onUse     Makes the frame that starts at a time the poster, given as a JPEG
 *                                                                         if it was drawn in the browser, then shuts the dialog.
 * @param {() => void}                                     props.onCancel  Shuts the dialog.
 * @return {Element} The dialog.
 */
export function PosterDialog( { url, startAt, inBrowser, onUse, onCancel } ) {
	const dialog = useRef();
	const video = useRef();
	const scrubber = useRef();
	// A step on that's under way, from the frame shown: { from, to }.
	const steppingOn = useRef( null );
	const [ duration, setDuration ] = useState( NaN );
	const [ ratio, setRatio ] = useState( 0 );
	// Where the video was sent, and where the frame it shows starts, as the browser says.
	const [ time, setTime ] = useState( startAt );
	const [ shown, setShown ] = useState( null );
	const [ unplayable, setUnplayable ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ failure, setFailure ] = useState( '' );
	const known = isKnown( duration );
	const start = shown ?? ( known ? guessedStart( time, duration ) : time );
	const times = frameTimes( duration );
	const pictures = useDrawnFrames( url, duration );
	const tapped = tappedFrame( start, duration );

	useLayoutEffect( () => {
		const element = dialog.current;
		const opener = element.ownerDocument.activeElement;
		element.showModal();
		scrubber.current.focus();

		return () => {
			element.close();
			opener?.focus?.();
		};
	}, [] );

	// Each frame the video shows. A step on that's still on the frame it stepped from, in a video
	// under 20 frames a second, goes on a little more.
	useEffect( () => {
		const element = video.current;
		if ( ! element.requestVideoFrameCallback ) {
			return;
		}
		let handle;
		const presented = ( now, { mediaTime } ) => {
			const step = steppingOn.current;
			if (
				step &&
				mediaTime <= step.from &&
				step.to < element.duration
			) {
				step.to = stepped( step.to, 1, element.duration );
				element.currentTime = step.to;
				setTime( step.to );
			} else {
				steppingOn.current = null;
				setShown( mediaTime );
			}
			handle = element.requestVideoFrameCallback( presented );
		};
		handle = element.requestVideoFrameCallback( presented );

		return () => element.cancelVideoFrameCallback( handle );
	}, [] );

	const seek = ( to ) => {
		steppingOn.current = null;
		setTime( to );
		if ( video.current ) {
			video.current.currentTime = to;
		}
	};
	const step = ( by ) => {
		if ( ! known ) {
			return;
		}
		const to = stepped( start, by, duration );
		seek( to );
		if ( by > 0 && null !== shown ) {
			steppingOn.current = { from: shown, to };
		}
	};
	const saveFrame = async () => {
		setBusy( true );
		setFailure( '' );
		try {
			const frame = inBrowser
				? await frameOf( video.current )
				: undefined;
			if ( null === frame ) {
				setFailure(
					__(
						'This browser couldn’t draw this frame. Pick the poster in a browser that plays this video.',
						'creel'
					)
				);
				setBusy( false );
				return;
			}
			await onUse( start, frame );
		} catch ( error ) {
			setFailure(
				error?.message ?? __( 'The poster couldn’t be set.', 'creel' )
			);
			setBusy( false );
		}
	};

	return (
		// The ← → keys step a frame wherever the focus is in the dialog, the scrubber included.
		<dialog
			ref={ dialog }
			className="creel-poster-dialog"
			aria-label={ __( 'Pick the poster', 'creel' ) }
			onCancel={ ( event ) => {
				event.preventDefault();
				if ( ! busy ) {
					onCancel();
				}
			} }
			// Chrome shuts it on a second Esc while saving, whatever: it's done with then too.
			onClose={ onCancel }
			onKeyDown={ ( event ) => {
				const by = { ArrowLeft: -1, ArrowRight: 1 }[ event.key ];
				if (
					by &&
					! event.altKey &&
					! event.ctrlKey &&
					! event.metaKey &&
					! event.shiftKey
				) {
					event.preventDefault();
					step( by );
				}
			} }
		>
			<div className="creel-poster-stage">
				<video
					ref={ video }
					src={ url }
					muted
					playsInline
					preload="auto"
					// Again if the web version is made while the dialog is open: it keeps its place.
					onLoadedMetadata={ ( event ) => {
						const element = event.currentTarget;
						const at = Math.min( time, element.duration );
						setUnplayable( false );
						setDuration( element.duration );
						setRatio(
							element.videoWidth / element.videoHeight || 0
						);
						setTime( at );
						element.currentTime = at;
					} }
					onError={ () => setUnplayable( true ) }
				/>
				{ unplayable && (
					<p className="creel-poster-unplayable">
						{ inBrowser
							? __(
									'This browser can’t play this video. Pick its poster in a browser that can.',
									'creel'
								)
							: __(
									'This browser can’t play the video until its web version is made.',
									'creel'
								) }
					</p>
				) }
			</div>
			<div className="creel-poster-tools">
				<p className="creel-poster-title">
					<b>{ __( 'Pick the poster', 'creel' ) }</b>{ ' ' }
					<span>
						{ __(
							'the frame visitors see before the video plays',
							'creel'
						) }
					</span>
				</p>
				<div
					className="creel-poster-frames"
					role="group"
					aria-label={ __( 'Frames to pick from', 'creel' ) }
				>
					{ times.map( ( at, index ) => (
						<button
							key={ index }
							type="button"
							className="creel-poster-frame"
							aria-label={ sprintf(
								/* translators: %s: where a frame is in a video, such as 0:01.5. */
								__( 'The frame at %s', 'creel' ),
								timeText( at )
							) }
							aria-pressed={ index === tapped }
							style={
								ratio
									? { aspectRatio: String( ratio ) }
									: undefined
							}
							onClick={ () => seek( at ) }
						>
							{ pictures[ index ] && (
								<img src={ pictures[ index ] } alt="" />
							) }
						</button>
					) ) }
				</div>
				<div className="creel-poster-scrub">
					<Button
						variant="secondary"
						size="compact"
						label={ __( 'One frame back', 'creel' ) }
						showTooltip={ false }
						disabled={ ! known }
						accessibleWhenDisabled
						onClick={ () => step( -1 ) }
					>
						‹
					</Button>
					<input
						ref={ scrubber }
						type="range"
						min="0"
						max={ known ? duration : 1 }
						step="any"
						value={ known ? Math.min( time, duration ) : 0 }
						aria-label={ __( 'Where in the video', 'creel' ) }
						aria-valuetext={ timeText( start ) }
						onChange={ ( event ) =>
							seek( Number( event.target.value ) )
						}
					/>
					<Button
						variant="secondary"
						size="compact"
						label={ __( 'One frame on', 'creel' ) }
						showTooltip={ false }
						disabled={ ! known }
						accessibleWhenDisabled
						onClick={ () => step( 1 ) }
					>
						›
					</Button>
					<span className="creel-poster-time">
						{ timeText( start ) }
					</span>
				</div>
				{ failure && (
					<p className="creel-poster-failure" role="alert">
						{ failure }
					</p>
				) }
				<p className="creel-poster-buttons">
					<Button
						variant="secondary"
						disabled={ busy }
						accessibleWhenDisabled
						onClick={ onCancel }
					>
						{ __( 'Cancel', 'creel' ) }
					</Button>
					<Button
						variant="primary"
						isBusy={ busy }
						disabled={ busy || ! known }
						accessibleWhenDisabled
						onClick={ saveFrame }
					>
						{ __( 'Use this frame', 'creel' ) }
					</Button>
				</p>
			</div>
		</dialog>
	);
}

/**
 * The frames to tap, drawn from a second copy of the video, out of sight, so the one shown
 * stays where the angler left it. A video this browser can't play leaves them blank.
 *
 * @param {string} url      The address the video plays from.
 * @param {number} duration How long the video is, in seconds: NaN while that isn't known.
 * @return {string[]} Each frame's picture as a data: address, by its place: none until drawn.
 */
function useDrawnFrames( url, duration ) {
	const [ pictures, setPictures ] = useState( [] );

	useEffect( () => {
		const times = frameTimes( duration );
		setPictures( [] );
		if ( ! url || ! times.length ) {
			return;
		}
		const source = document.createElement( 'video' );
		let stopped = false;
		const until = ( name ) =>
			new Promise( ( resolve, reject ) => {
				source.addEventListener( name, resolve, { once: true } );
				source.addEventListener( 'error', reject, { once: true } );
			} );
		source.muted = true;
		source.playsInline = true;
		source.preload = 'auto';
		source.src = url;

		( async () => {
			await until( 'loadedmetadata' );
			const canvas = document.createElement( 'canvas' );
			canvas.height = DRAWN_HEIGHT;
			canvas.width =
				Math.round(
					( DRAWN_HEIGHT * source.videoWidth ) / source.videoHeight
				) || DRAWN_HEIGHT;
			const context = canvas.getContext( '2d' );
			for ( const [ index, at ] of times.entries() ) {
				const seeked = until( 'seeked' );
				source.currentTime = at;
				await seeked;
				if ( stopped ) {
					break;
				}
				context.drawImage( source, 0, 0, canvas.width, canvas.height );
				const picture = canvas.toDataURL( 'image/jpeg', 0.8 );
				setPictures( ( now ) => {
					const drawn = [ ...now ];
					drawn[ index ] = picture;
					return drawn;
				} );
			}
		} )().catch( () => {
			// A video this browser can't play, or one from another site, which a canvas can't
			// copy: its frames stay blank, and the scrubber still picks.
		} );

		return () => {
			stopped = true;
			source.removeAttribute( 'src' );
			source.load();
		};
	}, [ url, duration ] );

	return pictures;
}
