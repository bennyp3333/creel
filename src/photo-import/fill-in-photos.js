/**
 * Fill in's photos and videos: each whole, never cropped, in a portrait 3:4 box the angler swipes
 * through, with a strip of thumbnails under it whose order is changed by hold and drag (or the
 * arrow keys): the first photo is the catch's cover, or the first video's poster when it has no
 * photo. Under the box, ‹ and › move the file shown, Make cover puts a photo first, and Remove
 * deletes it; the strip's + tile adds more, and a catch with none shows a drop area. A video's
 * slide carries its own controls: where its
 * web version stands (Try again and Remove if creel couldn't make it), play and a scrubber, and
 * its poster with Use this frame. WordPress's Heartbeat brings word of web versions being made.
 *
 * License: GPL-2.0-or-later
 */
import { Button } from '@wordpress/components';
import {
	useEffect,
	useId,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { coverIndex } from '../catch-photos/cover';
import {
	ASKING_EVERY,
	HEARTBEAT_KEY,
	changes,
	heartbeatAsk,
} from '../catch-photos/web-versions';
import { mayCancel } from '../uploader/uploader';
import { stateText } from '../uploader/state-text';
import { moved } from './fill-in';

/**
 * The kinds of file the browser's file picker offers, here and on photo import's first screen.
 */
export const ACCEPTED = 'image/*,video/*,.heic,.heif';

/**
 * How long a finger holds a thumbnail before it can be dragged, in milliseconds.
 */
const HOLD = 300;

/**
 * How far a finger may move while holding before it scrolls the strip instead, and how far the
 * mouse moves before it drags, in pixels.
 */
const FINGER_SLIP = 8;
const MOUSE_SLIP = 4;

/**
 * The photos and videos.
 *
 * @param {Object}                                        props
 * @param {Object[]}                                      props.files        The catch's files, as the route gives them.
 * @param {number[]}                                      props.order        Their order in the form, by attachment ID.
 * @param {(order: number[]) => void}                     props.onReorder    Takes a new order.
 * @param {Object}                                        props.videos       The web versions (see useWebVersions()).
 * @param {(file: Object) => void}                        props.onRemove     Removes a photo or video.
 * @param {(file: Object, time: number) => Promise<void>} props.onMakePoster Makes a frame a video's poster.
 * @param {Object}                                        props.uploads      The files being added (see useUploads()).
 * @return {Element} The photos.
 */
export function Photos( {
	files,
	order,
	onReorder,
	videos,
	onRemove,
	onMakePoster,
	uploads,
} ) {
	const shown = order
		.map( ( id ) => files.find( ( file ) => file.id === id ) )
		.filter( Boolean );
	const cover = coverOf( shown );
	const carousel = useRef();
	const [ at, setAt ] = useState( 0 );
	const [ dropping, setDropping ] = useState( false );
	const showing = Math.min( at, shown.length - 1 );
	const current = shown[ showing ];

	const goTo = ( index ) => {
		const box = carousel.current;
		box?.scrollTo( {
			left: index * box.clientWidth,
			behavior: 'smooth',
		} );
	};
	const moveTo = ( to ) => {
		onReorder( moved( order, showing, to ) );
		goTo( to );
	};

	return (
		<div
			className={ `creel-import-photos${
				dropping ? ' is-dropping' : ''
			}` }
			onDragOver={ ( event ) => {
				if ( event.dataTransfer?.types.includes( 'Files' ) ) {
					event.preventDefault();
					setDropping( true );
				}
			} }
			onDragLeave={ () => setDropping( false ) }
			onDrop={ ( event ) => {
				if ( event.dataTransfer?.files.length ) {
					event.preventDefault();
					setDropping( false );
					uploads.add( event.dataTransfer.files );
				}
			} }
		>
			{ ! shown.length && <DropArea onAdd={ uploads.add } /> }
			<div
				className="creel-import-carousel-wrap"
				hidden={ ! shown.length }
			>
				<div
					ref={ carousel }
					className="creel-import-carousel"
					aria-label={ __( 'Photos and videos', 'creel' ) }
					role="region"
					onScroll={ ( event ) => {
						const box = event.currentTarget;
						setAt( Math.round( box.scrollLeft / box.clientWidth ) );
					} }
				>
					{ shown.map( ( file, index ) => (
						<div
							key={ file.id }
							className="creel-import-slide"
							role="group"
							aria-label={ sprintf(
								/* translators: 1: a file's place, such as 2. 2: how many files the catch has, such as 3. */
								__( '%1$d of %2$d', 'creel' ),
								index + 1,
								shown.length
							) }
						>
							{ 'video' === file.kind ? (
								<VideoSlide
									file={ file }
									state={ videos.stateOf( file ) }
									url={ videos.urlOf( file ) }
									onTryAgain={ () => videos.tryAgain( file ) }
									onRemove={ () => onRemove( file ) }
									onMakePoster={ ( time ) =>
										onMakePoster( file, time )
									}
								/>
							) : (
								<img
									src={ file.url }
									alt={ __( 'Photo', 'creel' ) }
									decoding="async"
								/>
							) }
							{ cover === index && (
								<span className="creel-import-cover-tag">
									{ __( 'Cover', 'creel' ) }
								</span>
							) }
						</div>
					) ) }
				</div>
				{ shown.length > 1 && (
					<>
						<button
							type="button"
							className="creel-import-slide-nav is-previous"
							aria-label={ __( 'Previous photo', 'creel' ) }
							disabled={ at <= 0 }
							onClick={ () => goTo( at - 1 ) }
						>
							‹
						</button>
						<button
							type="button"
							className="creel-import-slide-nav is-next"
							aria-label={ __( 'Next photo', 'creel' ) }
							disabled={ at >= shown.length - 1 }
							onClick={ () => goTo( at + 1 ) }
						>
							›
						</button>
					</>
				) }
			</div>
			{ current && (
				<div className="creel-import-photo-tools">
					<Button
						variant="secondary"
						size="compact"
						label={ __( 'Move earlier', 'creel' ) }
						showTooltip={ false }
						disabled={ 0 === showing }
						accessibleWhenDisabled
						onClick={ () => moveTo( showing - 1 ) }
					>
						‹
					</Button>
					<Button
						variant="secondary"
						size="compact"
						label={ __( 'Move later', 'creel' ) }
						showTooltip={ false }
						disabled={ showing === shown.length - 1 }
						accessibleWhenDisabled
						onClick={ () => moveTo( showing + 1 ) }
					>
						›
					</Button>
					{ 'video' !== current.kind && cover !== showing && (
						<Button
							variant="secondary"
							size="compact"
							onClick={ () => moveTo( 0 ) }
						>
							{ __( 'Make cover', 'creel' ) }
						</Button>
					) }
					<Button
						variant="tertiary"
						size="compact"
						isDestructive
						onClick={ () => onRemove( current ) }
					>
						{ __( 'Remove', 'creel' ) }
					</Button>
				</div>
			) }
			{ shown.length > 0 && (
				<Strip
					files={ shown }
					at={ at }
					goTo={ goTo }
					onReorder={ ( from, to ) =>
						onReorder( moved( order, from, to ) )
					}
					addTile={ <AddTile onAdd={ uploads.add } /> }
				/>
			) }
			<Uploads uploads={ uploads } />
		</div>
	);
}

/**
 * Where a catch with no photos or videos takes them: dropped, or picked with Choose files.
 *
 * @param {Object}                    props
 * @param {(files: FileList) => void} props.onAdd Adds the files.
 * @return {Element} The drop area.
 */
function DropArea( { onAdd } ) {
	const id = useId();

	return (
		<div className="creel-import-drop">
			<p className="creel-import-drop-title">
				{ __( 'Photos and videos', 'creel' ) }
			</p>
			<p>
				{ __( 'Drop them here, or', 'creel' ) }{ ' ' }
				<label
					htmlFor={ id }
					className="components-button is-secondary"
				>
					{ __( 'Choose files', 'creel' ) }
				</label>
				<FilesInput id={ id } onAdd={ onAdd } />
			</p>
			<p className="creel-import-hint">
				{ __(
					'A photo that says when and where it was taken fills in the catch’s empty date, time and position.',
					'creel'
				) }
			</p>
		</div>
	);
}

/**
 * The + tile at the end of the strip, which adds more photos and videos.
 *
 * @param {Object}                    props
 * @param {(files: FileList) => void} props.onAdd Adds the files.
 * @return {Element} The tile.
 */
function AddTile( { onAdd } ) {
	const id = useId();

	return (
		<>
			<FilesInput id={ id } onAdd={ onAdd } />
			<label htmlFor={ id } className="creel-import-add-tile">
				<span aria-hidden="true">+</span>
				<span className="screen-reader-text">
					{ __( 'Add more photos and videos', 'creel' ) }
				</span>
			</label>
		</>
	);
}

/**
 * The hidden file input a label opens: photos and videos, several at once. It's emptied after
 * each pick, so the same files can be picked again.
 *
 * @param {Object}                    props
 * @param {string}                    props.id    The input's ID, for its label.
 * @param {(files: FileList) => void} props.onAdd Adds the files.
 * @return {Element} The input.
 */
function FilesInput( { id, onAdd } ) {
	return (
		<input
			id={ id }
			type="file"
			className="screen-reader-text"
			accept={ ACCEPTED }
			multiple
			onChange={ ( event ) => {
				onAdd( event.target.files );
				event.target.value = '';
			} }
		/>
	);
}

/**
 * The files on their way to the catch, and those it didn't take: each file's name, how far it is,
 * and Retry or Cancel. A file in, or one the catch already had, leaves the list.
 *
 * @param {Object} props
 * @param {Object} props.uploads The uploads (see useUploads()).
 * @return {Element|null} The list, or nothing.
 */
function Uploads( { uploads } ) {
	const listed = uploads.items.filter(
		( item ) => ! [ 'done', 'skipped', 'cancelled' ].includes( item.state )
	);
	if ( ! listed.length ) {
		return null;
	}

	return (
		<ul
			className="creel-import-uploads"
			aria-label={ __( 'Files being added', 'creel' ) }
		>
			{ listed.map( ( item ) => (
				<li
					// The uploader only ever adds to its items, so each keeps its place.
					key={ uploads.items.indexOf( item ) }
					className="creel-import-upload"
				>
					<span className="creel-import-upload-name">
						{ item.name }
					</span>
					{ mayCancel( item ) && 'waiting' !== item.state && (
						<progress
							max="100"
							value={
								item.size
									? Math.round(
											( 100 * item.sent ) / item.size
										)
									: 0
							}
							aria-label={ __( 'How much is sent', 'creel' ) }
						/>
					) }
					<span className="creel-import-upload-state">
						{ stateText( item ) }
					</span>
					{ 'failed' === item.state && (
						<Button
							variant="secondary"
							size="compact"
							onClick={ () => uploads.retry( item ) }
						>
							{ __( 'Retry', 'creel' ) }
						</Button>
					) }
					{ mayCancel( item ) && (
						<Button
							variant="tertiary"
							size="compact"
							onClick={ () => uploads.cancel( item ) }
						>
							{ __( 'Cancel', 'creel' ) }
						</Button>
					) }
				</li>
			) ) }
		</ul>
	);
}

/**
 * The strip of thumbnails: a press shows its file, and hold and drag, or the arrow keys, move it.
 *
 * @param {Object}                             props
 * @param {Object[]}                           props.files     The files, in order.
 * @param {number}                             props.at        The file shown.
 * @param {(index: number) => void}            props.goTo      Shows a file.
 * @param {(from: number, to: number) => void} props.onReorder Moves a file.
 * @param {Element}                            props.addTile   The + tile, after the thumbnails.
 * @return {Element} The strip.
 */
function Strip( { files, at, goTo, onReorder, addTile } ) {
	const strip = useRef();
	const [ drag, setDrag ] = useState( null );
	const dragRef = useRef( null );
	dragRef.current = drag;
	const reorderRef = useRef( onReorder );
	reorderRef.current = onReorder;
	const [ focusAt, setFocusAt ] = useState( -1 );
	// With one file there's no order to change, and no hint on how.
	const ordered = files.length > 1;

	// After a move by the arrow keys, the thumbnail moved keeps the focus.
	useLayoutEffect( () => {
		if ( focusAt >= 0 ) {
			strip.current?.children[ focusAt ]?.focus();
			setFocusAt( -1 );
		}
	}, [ focusAt ] );

	useEffect( () => {
		const element = strip.current;
		let start = null;
		let timer = 0;
		let dragged = false;

		/**
		 * The place the thumbnail being dragged would drop at, for a point across the strip.
		 *
		 * @param {number} x The point's distance from the window's left, in pixels.
		 * @return {number} The place.
		 */
		const placeAt = ( x ) => {
			const thumbs = [ ...element.children ];
			const first = thumbs[ 0 ].getBoundingClientRect();
			const pitch =
				thumbs.length > 1
					? thumbs[ 1 ].getBoundingClientRect().left - first.left
					: first.width;

			return Math.min(
				thumbs.length - 1,
				Math.max( 0, Math.floor( ( x - first.left ) / pitch ) )
			);
		};
		const begin = ( from ) => {
			dragged = true;
			setDrag( { from, to: from } );
		};
		const follow = ( x ) =>
			setDrag( ( now ) => now && { ...now, to: placeAt( x ) } );
		const drop = () => {
			const done = dragRef.current;
			setDrag( null );
			if ( done && done.from !== done.to ) {
				reorderRef.current( done.from, done.to );
			}
		};
		const thumbOf = ( target ) => {
			const thumb = target.closest?.( '.creel-import-thumb' );

			return thumb ? [ ...element.children ].indexOf( thumb ) : -1;
		};

		// A finger holds, then drags: until the hold, a move scrolls the strip.
		const onTouchStart = ( event ) => {
			const from = thumbOf( event.target );
			if ( from < 0 || event.touches.length > 1 ) {
				return;
			}
			const touch = event.touches[ 0 ];
			start = { x: touch.clientX, y: touch.clientY };
			timer = window.setTimeout( () => begin( from ), HOLD );
		};
		const onTouchMove = ( event ) => {
			const touch = event.touches[ 0 ];
			if ( dragRef.current || dragged ) {
				event.preventDefault();
				follow( touch.clientX );
			} else if (
				start &&
				Math.hypot( touch.clientX - start.x, touch.clientY - start.y ) >
					FINGER_SLIP
			) {
				window.clearTimeout( timer );
				start = null;
			}
		};
		const onTouchEnd = ( event ) => {
			window.clearTimeout( timer );
			start = null;
			if ( dragged ) {
				// The tap that ends a drag doesn't also show the file.
				event.preventDefault();
				dragged = false;
				drop();
			}
		};

		// The mouse drags once it moves.
		const onPointerDown = ( event ) => {
			if ( 'touch' === event.pointerType || 0 !== event.button ) {
				return;
			}
			const from = thumbOf( event.target );
			if ( from >= 0 ) {
				start = { x: event.clientX, from, pointer: event.pointerId };
			}
		};
		const onPointerMove = ( event ) => {
			if ( ! start || 'touch' === event.pointerType ) {
				return;
			}
			if (
				! dragged &&
				Math.abs( event.clientX - start.x ) > MOUSE_SLIP
			) {
				element.setPointerCapture( start.pointer );
				begin( start.from );
			}
			if ( dragged ) {
				follow( event.clientX );
			}
		};
		const onPointerUp = ( event ) => {
			if ( 'touch' === event.pointerType ) {
				return;
			}
			start = null;
			if ( dragged ) {
				drop();
				// The click that ends a drag doesn't also show the file.
				element.addEventListener(
					'click',
					( click ) => click.stopPropagation(),
					{ capture: true, once: true }
				);
				window.setTimeout( () => {
					dragged = false;
				} );
			}
		};

		element.addEventListener( 'touchstart', onTouchStart, {
			passive: true,
		} );
		// Not passive, so a drag can keep the page from scrolling.
		element.addEventListener( 'touchmove', onTouchMove, {
			passive: false,
		} );
		element.addEventListener( 'touchend', onTouchEnd );
		element.addEventListener( 'touchcancel', onTouchEnd );
		element.addEventListener( 'pointerdown', onPointerDown );
		element.addEventListener( 'pointermove', onPointerMove );
		element.addEventListener( 'pointerup', onPointerUp );
		element.addEventListener( 'pointercancel', onPointerUp );

		return () => {
			window.clearTimeout( timer );
			element.removeEventListener( 'touchstart', onTouchStart );
			element.removeEventListener( 'touchmove', onTouchMove );
			element.removeEventListener( 'touchend', onTouchEnd );
			element.removeEventListener( 'touchcancel', onTouchEnd );
			element.removeEventListener( 'pointerdown', onPointerDown );
			element.removeEventListener( 'pointermove', onPointerMove );
			element.removeEventListener( 'pointerup', onPointerUp );
			element.removeEventListener( 'pointercancel', onPointerUp );
		};
	}, [] );

	const order = drag
		? moved(
				files.map( ( file, index ) => index ),
				drag.from,
				drag.to
			)
		: files.map( ( file, index ) => index );
	const cover = coverOf( order.map( ( index ) => files[ index ] ) );

	return (
		<div className="creel-import-strip-wrap">
			<div className="creel-import-strip-row">
				<div
					ref={ strip }
					className={ `creel-import-strip${
						drag ? ' is-dragging' : ''
					}` }
					role="group"
					aria-label={ __(
						'Order of the photos and videos',
						'creel'
					) }
					onContextMenu={ ( event ) => event.preventDefault() }
				>
					{ order.map( ( index, place ) => {
						const file = files[ index ];

						return (
							<button
								key={ file.id }
								type="button"
								className={ `creel-import-thumb${
									index === at ? ' is-shown' : ''
								}${ drag?.from === index ? ' is-held' : '' }` }
								aria-label={ thumbLabel(
									file,
									place,
									files.length
								) }
								aria-describedby={
									ordered
										? 'creel-import-strip-help'
										: undefined
								}
								aria-current={
									index === at ? 'true' : undefined
								}
								onClick={ () => goTo( index ) }
								onKeyDown={ ( event ) => {
									const step =
										{ ArrowLeft: -1, ArrowRight: 1 }[
											event.key
										] ?? 0;
									const to = place + step;
									if (
										step &&
										to >= 0 &&
										to < files.length
									) {
										event.preventDefault();
										onReorder( place, to );
										setFocusAt( to );
									}
								} }
							>
								<Thumb file={ file } />
								{ cover === place && (
									<span className="creel-import-cover-tag">
										{ __( 'Cover', 'creel' ) }
									</span>
								) }
							</button>
						);
					} ) }
				</div>
				{ addTile }
			</div>
			{ ordered && (
				<p id="creel-import-strip-help" className="creel-import-hint">
					{ __(
						'Hold and drag to change the order, or use the arrow keys. The first photo is the cover, or the first video’s poster when there’s no photo.',
						'creel'
					) }
				</p>
			) }
		</div>
	);
}

/**
 * Which file is the catch's cover, as the server picks it.
 *
 * @param {Object[]} files The files, in order.
 * @return {number} The cover's place from 0, or -1 if none is.
 */
function coverOf( files ) {
	return coverIndex(
		files.map( ( file ) => ( {
			video: 'video' === file.kind,
			poster: Boolean( file.poster ),
		} ) )
	);
}

/**
 * What a thumbnail is called: the kind of file and its place.
 *
 * @param {Object} file  The file.
 * @param {number} place Its place, from 0.
 * @param {number} count How many files the catch has.
 * @return {string} Such as "Photo 2 of 3".
 */
function thumbLabel( file, place, count ) {
	return 'video' === file.kind
		? sprintf(
				/* translators: 1: a video's place among a catch's files, such as 2. 2: how many files the catch has, such as 3. */
				__( 'Video %1$d of %2$d', 'creel' ),
				place + 1,
				count
			)
		: sprintf(
				/* translators: 1: a photo's place among a catch's files, such as 2. 2: how many files the catch has, such as 3. */
				__( 'Photo %1$d of %2$d', 'creel' ),
				place + 1,
				count
			);
}

/**
 * A thumbnail's picture: the photo, or a video's poster.
 *
 * @param {Object} props
 * @param {Object} props.file The file.
 * @return {Element} The picture.
 */
function Thumb( { file } ) {
	const picture = 'video' === file.kind ? file.poster : file.url;

	return (
		<>
			{ picture ? (
				<img src={ picture } alt="" draggable="false" />
			) : (
				<span className="creel-import-thumb-sign" aria-hidden="true">
					▶
				</span>
			) }
			{ 'video' === file.kind && (
				<span className="creel-import-thumb-video" aria-hidden="true">
					▶
				</span>
			) }
		</>
	);
}

/**
 * A video's slide: the video, where its web version stands, play and a scrubber, and its poster.
 *
 * @param {Object}                          props
 * @param {Object}                          props.file         The video, as the route gives it.
 * @param {string}                          props.state        Where its web version stands.
 * @param {string}                          props.url          The address to play it from.
 * @param {() => void}                      props.onTryAgain   Asks for the web version again.
 * @param {() => void}                      props.onRemove     Removes the video.
 * @param {(time: number) => Promise<void>} props.onMakePoster Makes the frame shown its poster.
 * @return {Element} The slide.
 */
function VideoSlide( {
	file,
	state,
	url,
	onTryAgain,
	onRemove,
	onMakePoster,
} ) {
	const video = useRef();
	const [ playing, setPlaying ] = useState( false );
	const [ time, setTime ] = useState( 0 );
	const [ length, setLength ] = useState( 0 );
	const [ posterAt, setPosterAt ] = useState( null );
	const [ posterBusy, setPosterBusy ] = useState( false );
	const [ posterFailure, setPosterFailure ] = useState( '' );

	const makePoster = async () => {
		const at = video.current?.currentTime ?? 0;
		setPosterBusy( true );
		setPosterFailure( '' );
		try {
			await onMakePoster( at );
			setPosterAt( at );
		} catch ( error ) {
			setPosterFailure(
				error?.message ?? __( 'The poster couldn’t be set.', 'creel' )
			);
		} finally {
			setPosterBusy( false );
		}
	};

	return (
		<div className="creel-import-video">
			{  }
			<video
				ref={ video }
				src={ url }
				poster={ file.poster || undefined }
				preload="metadata"
				playsInline
				onLoadedMetadata={ ( event ) =>
					setLength( event.currentTarget.duration || 0 )
				}
				onTimeUpdate={ ( event ) =>
					setTime( event.currentTarget.currentTime )
				}
				onPlay={ () => setPlaying( true ) }
				onPause={ () => setPlaying( false ) }
				onEnded={ () => setPlaying( false ) }
			/>
			<div className="creel-import-video-controls">
				{ 'waiting' === state && (
					<p className="creel-import-video-state">
						<b>{ __( 'Making web version…', 'creel' ) }</b>{ ' ' }
						{ __(
							'Plays from the uploaded copy if this browser can.',
							'creel'
						) }
					</p>
				) }
				{ 'failed' === state && (
					<p className="creel-import-video-state">
						<b>{ __( 'Couldn’t make web version', 'creel' ) }</b>{ ' ' }
						<Button
							variant="secondary"
							size="compact"
							onClick={ onTryAgain }
						>
							{ __( 'Try again', 'creel' ) }
						</Button>{ ' ' }
						<Button
							variant="secondary"
							size="compact"
							isDestructive
							onClick={ onRemove }
						>
							{ __( 'Remove', 'creel' ) }
						</Button>
					</p>
				) }
				<div className="creel-import-video-play">
					<button
						type="button"
						className="creel-import-video-button"
						aria-label={
							playing
								? __( 'Pause', 'creel' )
								: __( 'Play', 'creel' )
						}
						onClick={ () =>
							playing
								? video.current.pause()
								: video.current.play().catch( () => {} )
						}
					>
						<span aria-hidden="true">{ playing ? '❚❚' : '▶' }</span>
					</button>
					<input
						type="range"
						min="0"
						max={ length || 1 }
						step="0.01"
						value={ Math.min( time, length || 1 ) }
						aria-label={ __( 'Where in the video', 'creel' ) }
						aria-valuetext={ minutesAndSeconds( time ) }
						onChange={ ( event ) => {
							video.current.currentTime = Number(
								event.target.value
							);
							setTime( Number( event.target.value ) );
						} }
					/>
					<span className="creel-import-video-time">
						{ minutesAndSeconds( time ) } /{ ' ' }
						{ minutesAndSeconds( length ) }
					</span>
				</div>
				<div className="creel-import-video-poster">
					<span>
						{ sprintf(
							/* translators: %s: where a video's poster frame is, such as 0:01. */
							__( 'Poster: the frame at %s', 'creel' ),
							minutesAndSeconds( posterAt ?? 1 )
						) }
					</span>
					<Button
						variant="secondary"
						size="compact"
						isBusy={ posterBusy }
						disabled={ posterBusy }
						accessibleWhenDisabled
						onClick={ makePoster }
					>
						{ __( 'Use this frame', 'creel' ) }
					</Button>
				</div>
				{ posterFailure && (
					<p className="creel-import-video-state" role="alert">
						{ posterFailure }
					</p>
				) }
			</div>
		</div>
	);
}

/**
 * Where each of a catch's videos' web version stands, kept up to date through WordPress's
 * Heartbeat: more often while one is being made. Try again asks for a failed one to be made again.
 *
 * @param {Object[]} files The catch's files, as the route gives them.
 * @return {{stateOf: (file: Object) => string, urlOf: (file: Object) => string, tryAgain: (file: Object) => void}}
 *         Each video's state and the address to play it from, and Try again.
 */
export function useWebVersions( files ) {
	const [ told, setTold ] = useState( {} );
	const asked = useRef( new Set() );
	const videos = files
		.filter( ( file ) => 'video' === file.kind )
		.map( ( file ) => ( {
			id: file.id,
			state: told[ file.id ]?.state ?? file.web_version,
		} ) );
	const videosRef = useRef( videos );
	videosRef.current = videos;
	const heartbeat = window.wp?.heartbeat;
	const asking = Boolean( heartbeatAsk( videos, [ ...asked.current ] ) );

	useEffect( () => {
		const jQuery = window.jQuery;
		if ( ! heartbeat || ! jQuery ) {
			return;
		}
		const send = ( event, data ) => {
			const ask = heartbeatAsk( videosRef.current, [ ...asked.current ] );
			asked.current.clear();
			if ( ask ) {
				data[ HEARTBEAT_KEY ] = ask;
			}
		};
		const tick = ( event, data ) => {
			const changed = changes( videosRef.current, data[ HEARTBEAT_KEY ] );
			if ( changed.length ) {
				setTold( ( now ) => ( {
					...now,
					...Object.fromEntries(
						changed.map( ( change ) => [ change.id, change ] )
					),
				} ) );
			}
		};
		// Heartbeat's events are jQuery's.
		jQuery( document )
			.on( 'heartbeat-send', send )
			.on( 'heartbeat-tick', tick );

		return () =>
			jQuery( document )
				.off( 'heartbeat-send', send )
				.off( 'heartbeat-tick', tick );
	}, [ heartbeat ] );

	// More often while a web version is being made.
	useEffect( () => {
		if ( ! heartbeat ) {
			return;
		}
		const usual = heartbeat.interval();
		if ( asking ) {
			heartbeat.interval( ASKING_EVERY );
		}

		return () => heartbeat.interval( usual );
	}, [ heartbeat, asking ] );

	return {
		stateOf: ( file ) => told[ file.id ]?.state ?? file.web_version,
		urlOf: ( file ) => told[ file.id ]?.url || file.url,
		tryAgain: ( file ) => {
			asked.current.add( file.id );
			setTold( ( now ) => ( {
				...now,
				[ file.id ]: { id: file.id, state: 'waiting', url: '' },
			} ) );
			heartbeat?.connectNow();
		},
	};
}

/**
 * A time in a video, as M:SS.
 *
 * @param {number} seconds The time in seconds.
 * @return {string} Such as 0:42.
 */
function minutesAndSeconds( seconds ) {
	const whole = Math.floor( seconds );

	return `${ Math.floor( whole / 60 ) }:${ String( whole % 60 ).padStart(
		2,
		'0'
	) }`;
}
