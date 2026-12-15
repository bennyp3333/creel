/**
 * Photo import's Groups step: the upload's catches as a timeline, day by day. Each catch is a box
 * of its files, a row each with its time and kind, and the gaps between files show the time.
 * "✂ Split here" on a gap cuts a catch in two, "Join" on the gap between two catches merges them,
 * and ⋯ on a file moves it to the previous or next catch, splits it off or deletes it. Each day
 * has a session switch, and "Second session starts here" between two catches. Moving on to Fill
 * in, by Next or by a catch's name, makes or adds to the sessions shown.
 *
 * License: GPL-2.0-or-later
 */
import { Button, DropdownMenu, Notice } from '@wordpress/components';
import { Fragment, useEffect, useId, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { inImport } from './groups';
import { typeOf } from './metadata';
import { daysOf, planOf } from './sessions';
import { summarise } from './summary';
import { dateOf, gapBefore, gapBetween } from './timeline';

/**
 * Photo types every browser shows as a preview.
 */
const SHOWN_TYPES = [ 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ];

/**
 * The Groups step.
 *
 * @param {Object}                      props
 * @param {Object}                      props.upload     The import.
 * @param {Object}                      props.server     Photo import's routes, for the sessions.
 * @param {Object}                      props.sessions   What Groups keeps of the sessions while the import lasts:
 *                                                       existing (those creel has on the upload's days), asked (the
 *                                                       days asked about), chosen (the angler's switches by day) and
 *                                                       made (the sessions made by moving on, by the session shown).
 * @param {() => void}                  props.changed    Tells that the sessions changed.
 * @param {string}                      [props.scrollTo] The key of a catch to scroll to, as Fill in
 *                                                       goes back to it.
 * @param {(catchKey?: string) => void} props.onMoveOn   Opens Fill in, at a catch or the first,
 *                                                       once the sessions are made.
 * @return {Element} The step.
 */
export function GroupsScreen( {
	upload,
	server,
	sessions,
	changed,
	scrollTo,
	onMoveOn,
} ) {
	const [ asking, setAsking ] = useState( 0 );
	const [ movingOn, setMovingOn ] = useState( false );
	const [ failure, setFailure ] = useState( '' );
	const catches = catchesOf( upload );
	const days = daysOf( catches, sessions.existing, sessions.chosen );
	const dates = days.map( ( day ) => day.date ).filter( Boolean );

	// Back from Fill in, the timeline opens at the catch that was shown.
	useEffect( () => {
		if ( scrollTo ) {
			document
				.querySelector( `[data-catch-key="${ scrollTo }"]` )
				?.scrollIntoView( { block: 'center' } );
		}
	}, [ scrollTo ] );

	// The sessions creel has on each day, asked once per day.
	useEffect( () => {
		const fresh = dates.filter( ( date ) => ! sessions.asked.has( date ) );
		if ( ! fresh.length ) {
			return;
		}
		fresh.forEach( ( date ) => sessions.asked.add( date ) );
		setAsking( ( count ) => count + 1 );
		server
			.sessionsOn( fresh )
			.then( ( answer ) => {
				sessions.existing.push( ...answer.sessions );
				changed();
			} )
			.catch( () =>
				fresh.forEach( ( date ) => sessions.asked.delete( date ) )
			)
			.finally( () => setAsking( ( count ) => count - 1 ) );
	}, [ dates.join( ',' ) ] ); // eslint-disable-line react-hooks/exhaustive-deps -- Asked again only for new days.

	const choose = ( date, change ) => {
		sessions.chosen[ date ] = { ...sessions.chosen[ date ], ...change };
		changed();
	};
	const underway = summarise( upload.files ).underway.length > 0;
	const ready =
		catches.length > 0 &&
		! underway &&
		! upload.syncing &&
		! upload.problem &&
		! asking &&
		! movingOn;

	const moveOn = async ( catchKey ) => {
		setMovingOn( true );
		setFailure( '' );
		try {
			await upload.settled();
			const plan = planOf(
				daysOf(
					catchesOf( upload ),
					sessions.existing,
					sessions.chosen
				),
				sessions.made
			);
			const answer = await server.linkSessions( plan );
			plan.sessions.forEach( ( entry, i ) => {
				sessions.made[ entry.key ] = answer.sessions[ i ];
			} );
			onMoveOn( catchKey );
		} catch ( error ) {
			setFailure(
				error?.message || __( 'The site didn’t answer.', 'creel' )
			);
		} finally {
			setMovingOn( false );
		}
	};

	let number = 0;
	const order = catches.map( ( each ) => each.key );

	return (
		<div className="creel-import-groups">
			{ upload.problem && (
				<Notice
					status="warning"
					isDismissible={ false }
					actions={ [
						{
							label: __( 'Try again', 'creel' ),
							onClick: () => upload.tryAgain(),
						},
					] }
				>
					{ sprintf(
						/* translators: %s: the site's answer, such as "The connection to the site was lost." */
						__( 'A change didn’t reach the site: %s', 'creel' ),
						upload.problem
					) }
				</Notice>
			) }
			{ ! catches.length && (
				<p>
					{ __(
						'Reading when and where each file was taken…',
						'creel'
					) }
				</p>
			) }
			{ days.map( ( day ) => (
				<section
					key={ day.date || 'no-date' }
					className="creel-import-day"
					aria-label={ dayName( day.date ) }
				>
					<h2>{ dayName( day.date ) }</h2>
					{ day.parts.length ? (
						<SessionSwitch
							legend={ __( 'Fishing session', 'creel' ) }
							part={ day.parts[ 0 ] }
							sessions={ day.sessions }
							onChoose={ ( choice ) =>
								choose(
									day.date,
									'none' === choice
										? { first: choice, second: undefined }
										: { first: choice }
								)
							}
						/>
					) : (
						<p className="creel-import-hint">
							{ __(
								'These have no date yet. Give each one its date when you fill it in; its session comes after that.',
								'creel'
							) }
						</p>
					) }
					{ day.catches.map( ( each, i ) => {
						number++;
						const second = day.parts[ 1 ];
						const startsSecond = second?.catches[ 0 ] === each;

						return (
							<Fragment key={ each.key }>
								{ i > 0 && (
									<div className="creel-import-between">
										<span className="creel-import-gap-text">
											{ gapLabel(
												gapBetween(
													day.catches[ i - 1 ].files,
													each.files
												)
											) }
										</span>
										<Button
											variant="secondary"
											size="compact"
											onClick={ () =>
												upload.join(
													day.catches[ i - 1 ].group
												)
											}
										>
											{ __( 'Join', 'creel' ) }
										</Button>
										{ ! second &&
											'none' !==
												day.parts[ 0 ]?.choice && (
												<Button
													variant="link"
													onClick={ () =>
														choose( day.date, {
															second: {
																from: each.key,
															},
														} )
													}
												>
													{ __(
														'Second session starts here',
														'creel'
													) }
												</Button>
											) }
									</div>
								) }
								{ startsSecond && (
									<div className="creel-import-second">
										<SessionSwitch
											legend={ __(
												'Second fishing session starts here',
												'creel'
											) }
											part={ second }
											sessions={ day.sessions }
											onChoose={ ( choice ) =>
												choose( day.date, {
													second: {
														from: each.key,
														choice,
													},
												} )
											}
										/>
										<Button
											variant="link"
											onClick={ () =>
												choose( day.date, {
													second: undefined,
												} )
											}
										>
											{ __(
												'Make it one session',
												'creel'
											) }
										</Button>
									</div>
								) }
								<CatchBox
									number={ number }
									each={ each }
									first={ order[ 0 ] === each.key }
									last={
										order[ order.length - 1 ] === each.key
									}
									upload={ upload }
									onOpen={
										ready
											? () => moveOn( each.key )
											: undefined
									}
								/>
							</Fragment>
						);
					} ) }
				</section>
			) ) }
			{ failure && (
				<Notice status="error" isDismissible={ false }>
					{ sprintf(
						/* translators: %s: the site's answer, such as "The connection to the site was lost." */
						__(
							'The fishing sessions couldn’t be made: %s',
							'creel'
						),
						failure
					) }
				</Notice>
			) }
			<div className="creel-import-bar">
				<span className="creel-import-bar-note">
					{ underway
						? __( 'Fill in opens once every file is in.', 'creel' )
						: __( 'Moving on keeps these sessions.', 'creel' ) }
				</span>
				<Button
					variant="primary"
					disabled={ ! ready }
					accessibleWhenDisabled
					isBusy={ movingOn }
					onClick={ () => moveOn( scrollTo ) }
				>
					{ sprintf(
						/* translators: %d: how many catches there are to fill in, such as 12. */
						_n(
							'Next: fill in %d catch ›',
							'Next: fill in %d catches ›',
							catches.length,
							'creel'
						),
						catches.length
					) }
				</Button>
			</div>
		</div>
	);
}

/**
 * The upload's catches as Groups shows them.
 *
 * @param {Object} upload The import.
 * @return {Object[]} Each group's key and catch, its files in the import, its date and the group.
 */
export function catchesOf( upload ) {
	return upload.groups.map( ( group ) => {
		const files = group.files.filter( inImport );

		return {
			key: group.key,
			catch: group.catch,
			date: dateOf( files ),
			group,
			files,
		};
	} );
}

/**
 * A day's session switch: one of the day's sessions creel has, New, or None.
 *
 * @param {Object}                            props
 * @param {string}                            props.legend   What the switch is for.
 * @param {Object}                            props.part     The session shown (see sessions.js).
 * @param {Object[]}                          props.sessions The day's sessions creel has.
 * @param {(choice: (number|string)) => void} props.onChoose Takes the angler's choice.
 * @return {Element} The switch.
 */
function SessionSwitch( { legend, part, sessions, onChoose } ) {
	const name = useId();

	return (
		<fieldset className="creel-import-session">
			<legend>{ legend }</legend>
			<div className="creel-import-segments">
				{ part.options.map( ( option ) => (
					<span key={ option } className="creel-import-segment">
						<input
							type="radio"
							id={ `${ name }-${ option }` }
							name={ name }
							value={ String( option ) }
							checked={ option === part.choice }
							onChange={ () => onChoose( option ) }
						/>
						<label htmlFor={ `${ name }-${ option }` }>
							{ choiceLabel( option, sessions ) }
						</label>
					</span>
				) ) }
			</div>
		</fieldset>
	);
}

/**
 * A catch's box: a row for each of its files, with the gaps between them.
 *
 * @param {Object}        props
 * @param {number}        props.number Its number in the upload.
 * @param {Object}        props.each   The catch: its group and its files.
 * @param {boolean}       props.first  Whether it's the upload's first catch.
 * @param {boolean}       props.last   Whether it's the last.
 * @param {Object}        props.upload The import.
 * @param {?(() => void)} props.onOpen Opens the catch in Fill in, or undefined while it can't be.
 * @return {Element} The box.
 */
function CatchBox( { number, each, first, last, upload, onOpen } ) {
	const { files } = each;
	/* translators: %d: the catch's number in this upload, such as 3. */
	const title = sprintf( __( 'Catch %d', 'creel' ), number );

	return (
		<div
			className="creel-import-catch"
			role="group"
			aria-label={ title }
			data-catch-key={ each.key }
		>
			<h3>
				<button
					type="button"
					className="creel-import-catch-open"
					disabled={ ! onOpen }
					onClick={ onOpen }
					aria-label={ sprintf(
						/* translators: %d: the catch's number in this upload, such as 3. */
						__( 'Fill in catch %d', 'creel' ),
						number
					) }
				>
					{ title }
					<span aria-hidden="true"> ›</span>
				</button>{ ' ' }
				<span className="creel-import-count">
					{ sprintf(
						/* translators: %d: how many files a catch has, such as 3. */
						_n( '%d file', '%d files', files.length, 'creel' ),
						files.length
					) }
				</span>
			</h3>
			{ files.map( ( file, at ) => {
				const gap = at > 0 ? gapBefore( files, at ) : null;

				return (
					<Fragment key={ file.key }>
						{ gap && (
							<div className="creel-import-within">
								{ gap.fromVideoAbove ? (
									<span className="creel-import-gap-text">
										{ __(
											'from the video above',
											'creel'
										) }
									</span>
								) : (
									<>
										<span className="creel-import-gap-text">
											{ gapLabel( gap.ms ) }
										</span>
										<Button
											variant="link"
											onClick={ () =>
												upload.split( file )
											}
										>
											{ __( '✂ Split here', 'creel' ) }
										</Button>
									</>
								) }
							</div>
						) }
						<FileRow
							file={ file }
							still={ Boolean( gap?.fromVideoAbove ) }
							upload={ upload }
							controls={ [
								{
									title: __(
										'Move to previous catch',
										'creel'
									),
									isDisabled: first,
									onClick: () => upload.move( file, -1 ),
								},
								{
									title: __( 'Move to next catch', 'creel' ),
									isDisabled: last,
									onClick: () => upload.move( file, 1 ),
								},
								{
									title: __(
										'Split off as a new catch',
										'creel'
									),
									isDisabled: files.length < 2,
									onClick: () => upload.splitOff( file ),
								},
								{
									title: __( 'Delete file', 'creel' ),
									onClick: () => upload.remove( file ),
								},
							] }
						/>
					</Fragment>
				);
			} ) }
		</div>
	);
}

/**
 * A file's row: its preview, time and kind, how its upload stands if it isn't in, and ⋯.
 *
 * @param {Object}   props
 * @param {Object}   props.file     The import's file.
 * @param {boolean}  props.still    Whether it's a still from the video above.
 * @param {Object}   props.upload   The import.
 * @param {Object[]} props.controls ⋯'s actions.
 * @return {Element} The row.
 */
function FileRow( { file, still, upload, controls } ) {
	const moment = file.metadata?.capture_moment ?? '';
	let kind = still
		? __( 'Still from the video', 'creel' )
		: __( 'Photo', 'creel' );
	if ( 'video' === file.kind ) {
		kind = sprintf(
			/* translators: %s: how long a video runs, such as 0:42. */
			__( 'Video, %s', 'creel' ),
			minutesAndSeconds( file.metadata?.length ?? 0 )
		);
	}

	return (
		<div className={ `creel-import-row is-${ file.status }` }>
			<Preview file={ file } />
			<div className="creel-import-row-text">
				<b>{ moment ? clock( moment ) : __( 'No time', 'creel' ) }</b>
				<span>{ kind }</span>
				<UploadState file={ file } upload={ upload } />
			</div>
			<DropdownMenu
				icon="ellipsis"
				label={ sprintf(
					/* translators: %s: a file's name, such as 20260614_063000.jpg. */
					__( 'Move or delete %s', 'creel' ),
					file.name
				) }
				controls={ controls }
			/>
		</div>
	);
}

/**
 * How a file's upload stands, while it isn't in: waiting, on its way, or failed with Retry.
 *
 * @param {Object} props
 * @param {Object} props.file   The import's file.
 * @param {Object} props.upload The import.
 * @return {?Element} Its state, or nothing once it's in.
 */
function UploadState( { file, upload } ) {
	if ( 'failed' === file.status ) {
		return (
			<span className="creel-import-row-state">
				{ __( 'Upload failed.', 'creel' ) }{ ' ' }
				<Button
					variant="secondary"
					size="compact"
					onClick={ () => upload.retry( file ) }
				>
					{ __( 'Retry', 'creel' ) }
				</Button>
			</span>
		);
	}
	if ( 'uploading' === file.status ) {
		return (
			<span className="creel-import-row-state">
				{ sprintf(
					/* translators: %d: how much of the file was sent, in percent, such as 45. */
					__( 'Uploading: %d%%', 'creel' ),
					Math.floor( ( 100 * file.received ) / ( file.size || 1 ) )
				) }
			</span>
		);
	}
	if ( [ 'waiting', 'checking', 'reading' ].includes( file.status ) ) {
		return (
			<span className="creel-import-row-state">
				{ __( 'Waiting to upload', 'creel' ) }
			</span>
		);
	}

	return null;
}

/**
 * A file's preview, from the file the angler picked: a photo the browser can show, or a sign for
 * a video or another photo.
 *
 * @param {Object} props
 * @param {Object} props.file The import's file.
 * @return {Element} The preview.
 */
function Preview( { file } ) {
	const [ url, setUrl ] = useState( '' );
	const shown =
		'photo' === file.kind && SHOWN_TYPES.includes( typeOf( file.file ) );

	useEffect( () => {
		if ( ! shown ) {
			return;
		}
		const made = URL.createObjectURL( file.file );
		setUrl( made );

		return () => URL.revokeObjectURL( made );
	}, [ file.file, shown ] );

	return (
		<span className="creel-import-preview" aria-hidden="true">
			{ url ? (
				<img src={ url } alt="" loading="lazy" decoding="async" />
			) : (
				<span>{ 'video' === file.kind ? '▶' : '◻' }</span>
			) }
		</span>
	);
}

/**
 * What a switch's choice reads.
 *
 * @param {(number|string)} choice   A session's ID, 'new' or 'none'.
 * @param {Object[]}        sessions The day's sessions creel has.
 * @return {string} Its label.
 */
function choiceLabel( choice, sessions ) {
	if ( 'new' === choice ) {
		return __( 'New', 'creel' );
	}
	if ( 'none' === choice ) {
		return __( 'None', 'creel' );
	}

	return sprintf(
		/* translators: %s: a fishing session's title, such as "Milwaukee River · 11 Dec 2026". */
		__( 'Add to “%s”', 'creel' ),
		sessions.find( ( session ) => session.id === choice )?.title ?? ''
	);
}

/**
 * A gap's time, as the timeline reads it.
 *
 * @param {?number} ms The gap in milliseconds, or null if it isn't known.
 * @return {string} Such as "6 min later", or '' if it isn't known.
 */
function gapLabel( ms ) {
	if ( null === ms ) {
		return '';
	}
	const minutes = Math.round( ms / 60000 );
	if ( minutes < 1 ) {
		return __( 'Under a minute later', 'creel' );
	}
	if ( minutes < 60 ) {
		/* translators: %d: minutes, such as 6. */
		return sprintf( __( '%d min later', 'creel' ), minutes );
	}

	return sprintf(
		/* translators: 1: hours, such as 2. 2: minutes, such as 15. */
		__( '%1$d h %2$d min later', 'creel' ),
		Math.floor( minutes / 60 ),
		minutes % 60
	);
}

/**
 * A day's heading, in the page's language, such as "Saturday, June 14, 2026".
 *
 * @param {string} date The date, as YYYY-MM-DD, or '' for the catches with no date.
 * @return {string} The heading.
 */
export function dayName( date ) {
	if ( ! date ) {
		return __( 'No date', 'creel' );
	}
	const [ year, month, day ] = date.split( '-' ).map( Number );

	return new Intl.DateTimeFormat( pageLanguage(), {
		weekday: 'long',
		day: 'numeric',
		month: 'long',
		year: 'numeric',
		timeZone: 'UTC',
	} ).format( Date.UTC( year, month - 1, day ) );
}

/**
 * A capture moment's time of day, in the page's language, such as "6:30 AM".
 *
 * @param {string} moment The moment, as YYYY-MM-DD HH:MM:SS.hh.
 * @return {string} The time.
 */
function clock( moment ) {
	return timeOfDay( moment.slice( 11, 16 ) );
}

/**
 * A time of day, in the page's language, such as "6:30 AM".
 *
 * @param {string} time The time, as HH:MM.
 * @return {string} The time.
 */
export function timeOfDay( time ) {
	const [ hour, minute ] = time.split( ':' ).map( Number );

	return new Intl.DateTimeFormat( pageLanguage(), {
		hour: 'numeric',
		minute: '2-digit',
		timeZone: 'UTC',
	} ).format( Date.UTC( 2000, 0, 1, hour, minute ) );
}

/**
 * How long a video runs, as M:SS.
 *
 * @param {number} seconds The length in seconds.
 * @return {string} Such as 0:42.
 */
function minutesAndSeconds( seconds ) {
	const whole = Math.round( seconds );

	return `${ Math.floor( whole / 60 ) }:${ String( whole % 60 ).padStart( 2, '0' ) }`;
}

/**
 * The page's language, as wp-admin gives it.
 *
 * @return {string|undefined} Such as en-US, or undefined for the browser's.
 */
function pageLanguage() {
	return document.documentElement.lang || undefined;
}
