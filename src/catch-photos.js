/**
 * The Photos & videos box on a catch's edit screen. Files dropped or chosen go through creel's
 * uploader straight onto the catch, and a photo's or video's time and position fill in the When
 * and Where fields still empty. Photos and videos are dragged into order by their Move button, or
 * moved with its arrow keys, and removed, and a paused video's frame becomes its poster with Use
 * this frame; each change is saved at once, not with the form.
 *
 * While a video's web version is being made, its tile says so and plays the upload, where the
 * browser can, and WordPress's Heartbeat brings word of it: the tile then plays the web version,
 * or says creel couldn't make it, with Try again.
 *
 * License: GPL-2.0-or-later
 */
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import { createUploader, isUnderway, mayCancel } from './uploader/uploader';
import { createRestServer } from './uploader/rest-server';
import { fieldsToFill } from './catch-photos/fields-to-fill';
import { coverIndex } from './catch-photos/cover';
import {
	HEARTBEAT_KEY,
	changes,
	heartbeatAsk,
} from './catch-photos/web-versions';
import './catch-photos.css';

/**
 * The When and Where fields a photo fills in when they're empty, by name.
 */
const FORM_FIELDS = {
	local_date: 'creel-local-date',
	local_time: 'creel-local-time',
	utc_offset: 'creel-utc-offset',
	latitude: 'creel-latitude',
	longitude: 'creel-longitude',
};

/**
 * How long after the last move the new order is saved, so moving a photo several places with the
 * arrow keys saves once.
 */
const SAVE_AFTER = 600;

/**
 * How often the Heartbeat asks, in seconds, while a video's web version is being made, rather than
 * its usual minute.
 */
const ASKING_EVERY = 15;

const box = document.querySelector( '.creel-photos' );
if ( box ) {
	setUpPhotos( box );
}

/**
 * Sets up the box.
 *
 * @param {HTMLElement} element The box.
 */
function setUpPhotos( element ) {
	const catchId = Number( element.dataset.catch );
	const tiles = element.querySelector( '.creel-photos-tiles' );
	const status = element.querySelector( '.creel-photos-status' );
	const buttons = element.querySelector( '.creel-photo-buttons-template' );
	let saveTimer = null;

	/**
	 * Says something to screen reader users.
	 *
	 * @param {string} text What to say.
	 */
	const announce = ( text ) => {
		status.textContent = text;
	};

	const webVersions = setUpWebVersions( tiles, announce );

	/**
	 * The photos' tiles, in order.
	 *
	 * @return {HTMLElement[]} The tiles.
	 */
	const allTiles = () => [ ...tiles.querySelectorAll( '.creel-photo' ) ];

	/**
	 * Names each photo's and video's buttons by its place, and labels the catch's cover: its first
	 * photo, or else its first video's poster.
	 */
	const relabel = () => {
		const all = allTiles();
		const cover = coverIndex(
			all.map( ( tile ) => ( {
				video: isVideo( tile ),
				poster: Boolean(
					tile.querySelector( 'video' )?.getAttribute( 'poster' )
				),
			} ) )
		);
		all.forEach( ( tile, index ) => {
			const which = isVideo( tile )
				? sprintf(
						/* translators: 1: a video's place in the catch's order, such as 2. 2: how many photos and videos the catch has. */
						__( 'video %1$d of %2$d', 'creel' ),
						index + 1,
						all.length
					)
				: sprintf(
						/* translators: 1: a photo's place in the catch's order, such as 2. 2: how many photos and videos the catch has. */
						__( 'photo %1$d of %2$d', 'creel' ),
						index + 1,
						all.length
					);
			tile.querySelector( '.creel-photo-move' )?.setAttribute(
				'aria-label',
				/* translators: %s: which photo or video, such as "photo 2 of 3". */
				sprintf( __( 'Move %s', 'creel' ), which )
			);
			tile.querySelector( '.creel-photo-remove' )?.setAttribute(
				'aria-label',
				/* translators: %s: which photo or video, such as "photo 2 of 3". */
				sprintf( __( 'Remove %s', 'creel' ), which )
			);
			const label = tile.querySelector( '.creel-photo-cover' );
			if ( cover === index && ! label ) {
				const added = document.createElement( 'span' );
				added.className = 'creel-photo-cover';
				added.textContent = __( 'Cover', 'creel' );
				tile.querySelector( 'img, video' )?.after( added );
			} else if ( cover !== index ) {
				label?.remove();
			}
		} );
	};

	/**
	 * Saves the photos' order soon, once the moving stops.
	 */
	const saveOrderSoon = () => {
		clearTimeout( saveTimer );
		saveTimer = setTimeout( saveOrder, SAVE_AFTER );
	};

	/**
	 * Saves the photos' order.
	 */
	const saveOrder = async () => {
		saveTimer = null;
		try {
			await apiFetch( {
				path: `/wp/v2/catches/${ catchId }`,
				method: 'POST',
				data: {
					media: allTiles().map( ( tile ) =>
						Number( tile.dataset.attachment )
					),
				},
			} );
		} catch ( error ) {
			showError(
				sprintf(
					/* translators: %s: why, as the site says it. */
					__( 'The new order couldn’t be saved: %s', 'creel' ),
					error?.message ?? ''
				)
			);
		}
	};

	/**
	 * Shows an error in the box, and says it.
	 *
	 * @param {string} text The error.
	 */
	const showError = ( text ) => {
		let notice = element.querySelector( '.creel-photos-error' );
		if ( ! notice ) {
			notice = document.createElement( 'div' );
			notice.className = 'notice notice-error inline creel-photos-error';
			notice.append( document.createElement( 'p' ) );
			tiles.before( notice );
		}
		notice.querySelector( 'p' ).textContent = text;
		announce( text );
	};

	/**
	 * Moves a photo to another place, and saves the order.
	 *
	 * @param {HTMLElement} tile  The photo's tile.
	 * @param {number}      place Its new place, from 0.
	 */
	const moveTo = ( tile, place ) => {
		const others = allTiles().filter( ( other ) => other !== tile );
		const at = Math.max( 0, Math.min( place, others.length ) );
		if ( at === allTiles().indexOf( tile ) ) {
			return;
		}
		tiles.insertBefore( tile, others[ at ] ?? null );
		relabel();
		tile.querySelector( '.creel-photo-move' )?.focus();
		announce(
			sprintf(
				/* translators: 1: a photo's new place, such as 2. 2: how many photos the catch has. */
				__( 'Moved to place %1$d of %2$d.', 'creel' ),
				at + 1,
				others.length + 1
			)
		);
		saveOrderSoon();
	};

	/**
	 * Removes a photo or video for good, once the angler confirms.
	 *
	 * @param {HTMLElement} tile The photo's or video's tile.
	 */
	const remove = async ( tile ) => {
		const video = isVideo( tile );
		const message = video
			? __(
					'Remove this video from the catch? It will be deleted for good.',
					'creel'
				)
			: __(
					'Remove this photo from the catch? It will be deleted for good.',
					'creel'
				);
		// eslint-disable-next-line no-alert -- A plain confirmation before deleting for good, as wp-admin asks.
		if ( ! window.confirm( message ) ) {
			return;
		}
		try {
			await apiFetch( {
				path: `/wp/v2/media/${ tile.dataset.attachment }?force=true`,
				method: 'DELETE',
			} );
		} catch ( error ) {
			const why = error?.message ?? '';
			if ( video ) {
				showError(
					sprintf(
						/* translators: %s: why, as the site says it. */
						__( 'The video couldn’t be removed: %s', 'creel' ),
						why
					)
				);
			} else {
				showError(
					sprintf(
						/* translators: %s: why, as the site says it. */
						__( 'The photo couldn’t be removed: %s', 'creel' ),
						why
					)
				);
			}

			return;
		}
		const next = tile.nextElementSibling ?? tile.previousElementSibling;
		tile.remove();
		relabel();
		(
			next?.querySelector( '.creel-photo-move' ) ??
			element.querySelector( '#creel-photos-pick' )
		)?.focus();
		announce(
			video
				? __( 'Video removed.', 'creel' )
				: __( 'Photo removed.', 'creel' )
		);
	};

	/**
	 * Makes the frame a video is paused at its poster, and the catch's cover if the poster is.
	 *
	 * @param {HTMLElement} tile The video's tile.
	 */
	const useThisFrame = async ( tile ) => {
		const video = tile.querySelector( 'video' );
		const button = tile.querySelector( '.creel-video-poster' );
		button.disabled = true;
		try {
			const answer = await apiFetch( {
				path: `/creel/v1/videos/${ tile.dataset.attachment }/poster`,
				method: 'POST',
				data: { time: video.currentTime },
			} );
			video.setAttribute( 'poster', answer.url );
			relabel();
			announce( __( 'This frame is now the video’s poster.', 'creel' ) );
		} catch ( error ) {
			showError(
				sprintf(
					/* translators: %s: why, as the site says it. */
					__( 'The poster couldn’t be set: %s', 'creel' ),
					error?.message ?? ''
				)
			);
		} finally {
			button.disabled = false;
		}
	};

	/**
	 * Adds a photo's or video's tile at the end, unless it's shown already.
	 *
	 * @param {number} attachmentId The photo's or video's attachment ID.
	 * @param {string} [poster]     A video's poster's address, if the server gave it.
	 * @param {string} [webVersion] Where a video's web version stands, if the server said.
	 */
	const addTile = async (
		attachmentId,
		poster = '',
		webVersion = 'unknown'
	) => {
		if ( tiles.querySelector( `[data-attachment="${ attachmentId }"]` ) ) {
			return;
		}
		const tile = document.createElement( 'li' );
		tile.className = 'creel-photo';
		tile.dataset.attachment = String( attachmentId );
		const image = document.createElement( 'img' );
		tile.append( image, buttons.content.cloneNode( true ) );
		tiles.append( tile );
		relabel();

		try {
			const media = await apiFetch( {
				path: `/wp/v2/media/${ attachmentId }?context=edit`,
			} );
			if ( media.mime_type?.startsWith( 'video/' ) ) {
				showAsVideo( tile, media, poster );
				showWebVersion( tile, webVersion );
				webVersions.watch();
				relabel();
			} else {
				image.src =
					media.media_details?.sizes?.thumbnail?.source_url ??
					media.source_url;
				image.alt = media.title?.raw ?? '';
			}
		} catch {
			// The tile stays without its picture until the page is loaded again.
		}
	};

	tiles.addEventListener( 'click', ( event ) => {
		const removeButton = event.target.closest( '.creel-photo-remove' );
		if ( removeButton ) {
			remove( removeButton.closest( '.creel-photo' ) );
		}
		const posterButton = event.target.closest( '.creel-video-poster' );
		if ( posterButton ) {
			useThisFrame( posterButton.closest( '.creel-photo' ) );
		}
	} );

	tiles.addEventListener( 'keydown', ( event ) => {
		const move = event.target.closest( '.creel-photo-move' );
		if ( ! move ) {
			return;
		}
		const tile = move.closest( '.creel-photo' );
		const place = allTiles().indexOf( tile );
		const to = {
			ArrowLeft: place - 1,
			ArrowUp: place - 1,
			ArrowRight: place + 1,
			ArrowDown: place + 1,
			Home: 0,
			End: allTiles().length - 1,
		}[ event.key ];
		if ( undefined === to ) {
			return;
		}
		event.preventDefault();
		moveTo( tile, to );
	} );

	setUpDragging( tiles, allTiles, () => {
		relabel();
		saveOrderSoon();
	} );

	const picker = element.querySelector( '#creel-photos-pick' );
	if ( picker ) {
		setUpUploads( element, catchId, { addTile, announce } );
	}
}

/**
 * Keeps each video's tile up to date with its web version through WordPress's Heartbeat, more
 * often while one is being made, and asks for a failed one to be made again with Try again. A
 * browser that can't play the upload meanwhile shows its poster until the web version is ready.
 *
 * @param {HTMLElement}            tiles    The list of tiles.
 * @param {(text: string) => void} announce Says something to screen reader users.
 * @return {{watch: () => void}} Starts asking more often if a video is being made, as after one is added.
 */
function setUpWebVersions( tiles, announce ) {
	const heartbeat = window.wp?.heartbeat;
	if ( ! heartbeat || ! window.jQuery ) {
		return { watch: () => {} };
	}
	const usualInterval = heartbeat.interval();
	const tryAgain = new Set();

	const videosShown = () =>
		[ ...tiles.querySelectorAll( '.creel-video' ) ].map( ( tile ) => ( {
			id: Number( tile.dataset.attachment ),
			state: tile.dataset.webVersion ?? 'unknown',
		} ) );

	const watch = () =>
		heartbeat.interval(
			heartbeatAsk( videosShown(), [ ...tryAgain ] )
				? ASKING_EVERY
				: usualInterval
		);

	// Heartbeat's events are jQuery's, and Heartbeat (this script's dependency) loads WordPress's jQuery.
	window
		.jQuery( document )
		.on( 'heartbeat-send', ( event, data ) => {
			const ask = heartbeatAsk( videosShown(), [ ...tryAgain ] );
			tryAgain.clear();
			if ( ask ) {
				data[ HEARTBEAT_KEY ] = ask;
			}
		} )
		.on( 'heartbeat-tick', ( event, data ) => {
			for ( const change of changes(
				videosShown(),
				data[ HEARTBEAT_KEY ]
			) ) {
				const tile = tiles.querySelector(
					`.creel-video[data-attachment="${ change.id }"]`
				);
				if ( ! tile ) {
					continue;
				}
				showWebVersion( tile, change.state, change.url );
				if ( 'ready' === change.state ) {
					announce(
						__( 'A video’s web version is ready.', 'creel' )
					);
				} else if ( 'failed' === change.state ) {
					announce( __( 'Couldn’t make web version', 'creel' ) );
				}
			}
			watch();
		} );

	tiles.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( '.creel-video-try-again' );
		if ( ! button ) {
			return;
		}
		const tile = button.closest( '.creel-video' );
		tryAgain.add( Number( tile.dataset.attachment ) );
		showWebVersion( tile, 'waiting' );
		tile.querySelector( '.creel-photo-move' )?.focus();
		announce( __( 'Making web version…', 'creel' ) );
		watch();
		heartbeat.connectNow();
	} );

	// A media error doesn't bubble, so it's caught on its way down.
	tiles.addEventListener(
		'error',
		( event ) => {
			const tile = event.target.closest?.( '.creel-video' );
			if (
				'VIDEO' === event.target.tagName &&
				tile &&
				'ready' !== tile.dataset.webVersion
			) {
				event.target.controls = false;
				tile.classList.add( 'creel-video-cannot-play' );
			}
		},
		true
	);

	watch();

	return { watch };
}

/**
 * Shows where a video's web version stands on its tile: being made, or failed with Try again, or
 * nothing once it's ready, when the tile plays it from its address.
 *
 * @param {HTMLElement} tile  The video's tile.
 * @param {string}      state waiting, ready or failed, or unknown or '' to say nothing.
 * @param {string}      [url] The address to play a ready web version from.
 */
function showWebVersion( tile, state, url = '' ) {
	tile.dataset.webVersion = state;
	let stateLine = tile.querySelector( '.creel-video-state' );
	if ( ! stateLine ) {
		stateLine = document.createElement( 'p' );
		stateLine.className = 'creel-video-state';
		const text = document.createElement( 'span' );
		text.className = 'creel-video-state-text';
		stateLine.append( text );
		tile.querySelector( '.creel-video-poster' )?.before( stateLine );
	}
	const text = stateLine.querySelector( '.creel-video-state-text' );
	stateLine.querySelector( '.creel-video-try-again' )?.remove();

	if ( 'waiting' === state ) {
		text.textContent = __( 'Making web version…', 'creel' );
	} else if ( 'failed' === state ) {
		text.textContent = __( 'Couldn’t make web version', 'creel' );
		const button = document.createElement( 'button' );
		button.type = 'button';
		button.className = 'button button-small creel-video-try-again';
		button.textContent = __( 'Try again', 'creel' );
		stateLine.append( ' ', button );
	} else {
		text.textContent = '';
	}
	stateLine.hidden = ! [ 'waiting', 'failed' ].includes( state );

	const video = tile.querySelector( 'video' );
	if ( 'ready' === state && url && video ) {
		const swap = () => {
			video.src = url;
			video.controls = true;
			tile.classList.remove( 'creel-video-cannot-play' );
		};
		// The upload playing isn't cut short: the web version comes in when it stops.
		if ( video.paused ) {
			swap();
		} else {
			video.addEventListener( 'pause', swap, { once: true } );
		}
	}
}

/**
 * Whether a tile is a video's.
 *
 * @param {HTMLElement} tile The tile.
 * @return {boolean} Whether it's a video's.
 */
function isVideo( tile ) {
	return tile.classList.contains( 'creel-video' );
}

/**
 * Turns a new tile into a video's: a player with its poster, and Use this frame.
 *
 * @param {HTMLElement} tile   The tile, holding an empty image.
 * @param {Object}      media  The video, as WordPress's media route gives it.
 * @param {string}      poster Its poster's address, or ''.
 */
function showAsVideo( tile, media, poster ) {
	const video = document.createElement( 'video' );
	video.src = media.source_url;
	video.preload = 'metadata';
	video.controls = true;
	video.playsInline = true;
	video.setAttribute( 'aria-label', media.title?.raw ?? '' );
	if ( poster ) {
		video.setAttribute( 'poster', poster );
	}
	const button = document.createElement( 'button' );
	button.type = 'button';
	button.className = 'button button-small creel-video-poster';
	button.textContent = __( 'Use this frame', 'creel' );
	tile.classList.add( 'creel-video' );
	tile.querySelector( 'img' ).replaceWith( video );
	tile.querySelector( '.creel-photo-buttons' ).before( button );
}

/**
 * Lets photos be dragged into order by their Move button, with a mouse, pen or finger.
 *
 * @param {HTMLElement}         tiles    The list of tiles.
 * @param {() => HTMLElement[]} allTiles Gives the tiles in order.
 * @param {() => void}          moved    Called once a photo is dropped somewhere new.
 */
function setUpDragging( tiles, allTiles, moved ) {
	let dragged = null;
	let startOrder = [];

	tiles.addEventListener( 'pointerdown', ( event ) => {
		const move = event.target.closest( '.creel-photo-move' );
		if (
			! move ||
			( 'mouse' === event.pointerType && 0 !== event.button )
		) {
			return;
		}
		dragged = move.closest( '.creel-photo' );
		startOrder = allTiles();
		move.setPointerCapture( event.pointerId );
		dragged.classList.add( 'is-dragging' );
	} );

	tiles.addEventListener( 'pointermove', ( event ) => {
		if ( ! dragged ) {
			return;
		}
		const over = event.target.ownerDocument
			.elementsFromPoint( event.clientX, event.clientY )
			.find(
				( found ) =>
					found.classList.contains( 'creel-photo' ) &&
					found !== dragged
			);
		if ( ! over || ! tiles.contains( over ) ) {
			return;
		}
		const bounds = over.getBoundingClientRect();
		const after = event.clientX > bounds.left + bounds.width / 2;
		tiles.insertBefore( dragged, after ? over.nextElementSibling : over );
	} );

	const drop = () => {
		if ( ! dragged ) {
			return;
		}
		dragged.classList.remove( 'is-dragging' );
		dragged = null;
		const order = allTiles();
		if ( order.some( ( tile, index ) => tile !== startOrder[ index ] ) ) {
			moved();
		}
	};
	tiles.addEventListener( 'pointerup', drop );
	tiles.addEventListener( 'pointercancel', drop );
}

/**
 * Sets up adding files: the drop area, the Choose button, and a row for each file sent.
 *
 * @param {HTMLElement}                  element         The box.
 * @param {number}                       catchId         The catch.
 * @param {Object}                       photos          What the box does with photos.
 * @param {(attachment: number) => void} photos.addTile  Adds a photo's tile.
 * @param {(text: string) => void}       photos.announce Says something to screen reader users.
 */
function setUpUploads( element, catchId, { addTile, announce } ) {
	const picker = element.querySelector( '#creel-photos-pick' );
	const area = element.querySelector( '.creel-photos-drop' );
	const list = element.querySelector( '.creel-photos-uploads' );
	const rows = new Map();
	const fillForm = formFiller();

	const uploader = createUploader( {
		server: createRestServer( { uploadsUrl: element.dataset.uploads } ),
		target: { record: catchId },
		onChange: ( item ) => {
			showRow( item );
			if ( 'done' === item.state ) {
				addTile(
					item.added.attachment,
					item.added.poster,
					item.added.web_version
				);
				fillForm( item.added.filled ?? {} );
				announce(
					/* translators: %s: a file's name. */
					sprintf( __( '%s added.', 'creel' ), item.name )
				);
			} else if ( 'skipped' === item.state ) {
				// The file may have arrived on an earlier try whose answer was lost.
				addTile( item.existing.attachment );
			}
		},
	} );

	/**
	 * Shows a file's row: its name, progress, where it is, and Retry or Cancel.
	 *
	 * @param {Object} item The file's item.
	 */
	const showRow = ( item ) => {
		let row = rows.get( item );
		if ( ! row ) {
			row = document.createElement( 'li' );
			row.className = 'creel-photos-upload';
			row.innerHTML =
				'<span class="creel-photos-upload-name"></span>' +
				'<progress max="100" value="0"></progress>' +
				'<span class="creel-photos-upload-state"></span>' +
				'<button type="button" class="button button-small creel-photos-retry"></button>' +
				'<button type="button" class="button-link creel-photos-cancel"></button>';
			row.querySelector( '.creel-photos-upload-name' ).textContent =
				item.name;
			const retry = row.querySelector( '.creel-photos-retry' );
			retry.textContent = __( 'Retry', 'creel' );
			retry.addEventListener( 'click', () => uploader.retry( item ) );
			const cancel = row.querySelector( '.creel-photos-cancel' );
			cancel.textContent = __( 'Cancel', 'creel' );
			cancel.addEventListener( 'click', () => uploader.cancel( item ) );
			for ( const button of [ retry, cancel ] ) {
				button.setAttribute(
					'aria-label',
					sprintf(
						/* translators: 1: Retry or Cancel. 2: a file's name. */
						__( '%1$s %2$s', 'creel' ),
						button.textContent,
						item.name
					)
				);
			}
			list.append( row );
			rows.set( item, row );
		}

		const progress = row.querySelector( 'progress' );
		progress.value = item.size
			? Math.round( ( 100 * item.received ) / item.size )
			: 0;
		// Shown from the file's first check until it's added, skipped, refused or cancelled.
		progress.hidden = 'waiting' === item.state || ! mayCancel( item );
		row.querySelector( '.creel-photos-upload-state' ).textContent =
			stateText( item );
		row.querySelector( '.creel-photos-retry' ).hidden =
			'failed' !== item.state;
		row.querySelector( '.creel-photos-cancel' ).hidden =
			! mayCancel( item );
		row.dataset.state = item.state;
	};

	picker.addEventListener( 'change', () => {
		uploader.add( picker.files );
		picker.value = '';
	} );

	area.addEventListener( 'dragover', ( event ) => {
		if ( event.dataTransfer?.types.includes( 'Files' ) ) {
			event.preventDefault();
			area.classList.add( 'is-over' );
		}
	} );
	area.addEventListener( 'dragleave', () =>
		area.classList.remove( 'is-over' )
	);
	area.addEventListener( 'drop', ( event ) => {
		event.preventDefault();
		area.classList.remove( 'is-over' );
		uploader.add( event.dataTransfer.files );
	} );

	// Leaving the page stops the files being sent; they can be picked again to resume.
	window.addEventListener( 'beforeunload', ( event ) => {
		if ( uploader.items.some( isUnderway ) ) {
			event.preventDefault();
			event.returnValue = '';
		}
	} );
}

/**
 * What a file's row says about where it is.
 *
 * @param {Object} item The file's item.
 * @return {string} The text.
 */
function stateText( item ) {
	if ( item.retrying && isUnderway( item ) ) {
		return __( 'Connection lost. Trying again…', 'creel' );
	}

	switch ( item.state ) {
		case 'waiting':
			return __( 'Waiting…', 'creel' );
		case 'checking':
			return __( 'Checking…', 'creel' );
		case 'uploading':
			return sprintf(
				/* translators: %d: how much of the file has been sent, in percent. */
				__( 'Uploading: %d%%', 'creel' ),
				item.size
					? Math.floor( ( 100 * item.received ) / item.size )
					: 0
			);
		case 'done':
			return item.added?.duplicate
				? alreadyThere( item )
				: __( 'Added.', 'creel' );
		case 'skipped':
			return alreadyThere( item );
		case 'refused':
			/* translators: %s: why, as the site says it. */
			return sprintf( __( 'Not added: %s', 'creel' ), item.message );
		case 'failed':
			return sprintf(
				/* translators: %s: why, as the site says it. */
				__( 'Couldn’t upload: %s', 'creel' ),
				item.message
			);
		case 'cancelled':
			return __( 'Cancelled.', 'creel' );
	}

	return '';
}

/**
 * What a file's row says when the catch already has the file.
 *
 * @param {Object} item The file's item.
 * @return {string} The text.
 */
function alreadyThere( item ) {
	return item.file?.type?.startsWith( 'video/' )
		? __( 'The catch already has this video.', 'creel' )
		: __( 'The catch already has this photo.', 'creel' );
}

/**
 * Makes what fills the When and Where fields still empty with what a photo filled in on the server
 * (see fieldsToFill).
 *
 * @return {(filled: Object) => void} Fills the fields from what a photo filled in.
 */
function formFiller() {
	const inputs = Object.fromEntries(
		Object.entries( FORM_FIELDS ).map( ( [ field, id ] ) => [
			field,
			document.getElementById( id ),
		] )
	);
	// The date the catch holds on the server: as the page drew it, then as photos fill it.
	let heldDate = inputs.local_date?.defaultValue ?? '';

	return ( filled ) => {
		const form = Object.fromEntries(
			Object.entries( inputs ).map( ( [ field, input ] ) => [
				field,
				input?.value ?? '',
			] )
		);
		const fill = fieldsToFill( form, heldDate, filled );
		heldDate = filled.local_date || heldDate;

		for ( const [ field, value ] of Object.entries( fill ) ) {
			if ( inputs[ field ] ) {
				inputs[ field ].value = value;
				// The pin map follows the position fields when they change.
				inputs[ field ].dispatchEvent(
					new Event( 'change', { bubbles: true } )
				);
			}
		}
	};
}
