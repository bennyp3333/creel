/**
 * Finish catches (Catches › Finish catches): every unpublished catch, whether photo import or Add
 * New made it, oldest first, so a back-fill can be finished over many evenings. Each row shows the
 * catch's cover, species, date and time, and "Ready" or what it's missing to be published.
 *
 * A catch opened from the list is filled in on Fill in's screen (see fill-in-screen.js), whose Next
 * goes down the list; "Go through all" opens the first. "Publish all ready" asks once, then
 * publishes every catch that has a species and a date (see finish.js), and their draft fishing
 * sessions unless the angler unticks "Also publish their fishing sessions". The list is read again
 * each time it's shown, so a published catch leaves it, and the menu's count bubble follows it.
 *
 * License: GPL-2.0-or-later
 */
import { Button, Flex, Modal, Notice, Spinner } from '@wordpress/components';
import {
	useEffect,
	useId,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { fetchMine } from '../species-picker/sources';
import { FillInScreen } from './fill-in-screen';
import { draftSessionsOf, publishAll, readAll } from './finish';
import { dayName, timeOfDay } from './groups-screen';
import { createImportRoutes } from './routes';

/**
 * What Fill in keeps of an upload's sessions, of which Finish catches has none: it asks for each
 * catch's session title.
 */
const NO_SESSIONS = Object.freeze( { existing: [] } );

/**
 * Finish catches.
 *
 * @param {Object} props
 * @param {Object} props.settings What the site takes and offers, as Photo_Import_Screen prints it.
 * @return {Element} The screen.
 */
export function FinishScreen( { settings } ) {
	const server = useMemo( () => createImportRoutes(), [] );
	// The unpublished catches, or null while they're read.
	const [ list, setList ] = useState( null );
	// The species' names, by ID.
	const [ names, setNames ] = useState( {} );
	const [ loadFailure, setLoadFailure ] = useState( '' );
	const [ attempt, setAttempt ] = useState( 0 );
	// What Fill in goes through, while it's open: the list as it stood, and the catch opened.
	const [ fillingIn, setFillingIn ] = useState( null );
	// The catch Fill in showed last, whose row the list scrolls to.
	const [ lastShown, setLastShown ] = useState( undefined );
	// How far Publish all ready is: through the catches, then through their fishing sessions.
	const [ progress, setProgress ] = useState( null );
	const [ outcome, setOutcome ] = useState( null );
	// Whether Publish all ready is asking first.
	const [ asking, setAsking ] = useState( false );
	const visited = useRef( new Set() ).current;
	const rows = useRef( new Map() ).current;

	// The list, read each time it's shown, with the species' names, which Fill in may have added to.
	useEffect( () => {
		if ( fillingIn ) {
			return;
		}
		let alive = true;
		setLoadFailure( '' );
		Promise.all( [
			readAll( ( page ) =>
				server.unpublishedPage( page, settings.unpublished )
			),
			// Without them, rows say only whether the catch has a species.
			fetchMine().catch( () => [] ),
		] ).then(
			( [ read, species ] ) => {
				if ( alive ) {
					setNames(
						Object.fromEntries(
							species.map( ( each ) => [ each.id, each.name ] )
						)
					);
					setList( read );
					showWaiting( read.length );
				}
			},
			( error ) =>
				alive &&
				setLoadFailure(
					error?.message || __( 'The site didn’t answer.', 'creel' )
				)
		);

		return () => {
			alive = false;
		};
	}, [ fillingIn, attempt ] ); // eslint-disable-line react-hooks/exhaustive-deps -- Read again each time the list is shown, or on Try again.

	// Back from Fill in, the list opens at the catch shown last, if it's still waiting.
	useEffect( () => {
		const row = list && lastShown && rows.get( lastShown );
		if ( row ) {
			row.scrollIntoView( { block: 'center' } );
			row.focus( { preventScroll: true } );
		}
	}, [ list ] ); // eslint-disable-line react-hooks/exhaustive-deps -- Once the list is read.

	// Leaving the page while catches are published stops those not yet done.
	useEffect( () => {
		if ( ! progress ) {
			return;
		}
		const warn = ( event ) => {
			event.preventDefault();
			event.returnValue = '';
		};
		window.addEventListener( 'beforeunload', warn );

		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ progress ] );

	const open = ( catchId ) => {
		setOutcome( null );
		setFillingIn( {
			catches: list.map( ( each ) => ( {
				key: String( each.id ),
				catch: each.id,
			} ) ),
			at: String( catchId ),
		} );
		window.scrollTo( 0, 0 );
	};

	if ( fillingIn ) {
		return (
			<div className="creel-import is-filling-in">
				<FillInScreen
					catches={ fillingIn.catches }
					upload={ null }
					server={ server }
					settings={ settings }
					sessions={ NO_SESSIONS }
					visited={ visited }
					at={ fillingIn.at }
					// Fill in leaves only for the list, at the catch it showed last.
					go={ ( step, { catchKey } = {} ) => {
						setLastShown( catchKey );
						setList( null );
						setFillingIn( null );
					} }
					topBar={ ( { place, count, leave, busy } ) => (
						<FinishBar
							place={ place }
							count={ count }
							back={ () => leave( 'finish' ) }
							busy={ busy }
						/>
					) }
				/>
			</div>
		);
	}

	const ready = ( list ?? [] ).filter( ( each ) => ! each.missing.length );
	/**
	 * Publishes the ready catches, then, if asked, their draft fishing sessions.
	 *
	 * @param {boolean} withSessions Whether to publish their draft sessions too.
	 */
	const publishReady = async ( withSessions ) => {
		setAsking( false );
		const catchIds = ready.map( ( each ) => each.id );
		setOutcome( null );
		setProgress( { done: 0, total: catchIds.length } );
		const result = await publishAll(
			catchIds,
			( catchId ) => server.publishCatch( catchId ),
			( done ) => setProgress( { done, total: catchIds.length } )
		);
		const sessionIds = withSessions
			? draftSessionsOf( ready, result.published )
			: [];
		const sessionProgress = ( done ) =>
			setProgress( { done, total: sessionIds.length, sessions: true } );
		if ( sessionIds.length ) {
			sessionProgress( 0 );
		}
		const sessions = await publishAll(
			sessionIds,
			( sessionId ) => server.publishSession( sessionId ),
			sessionProgress
		);
		setProgress( null );
		setOutcome( { ...result, sessions } );
		setLastShown( undefined );
		setList( null );
		setAttempt( ( now ) => now + 1 );
	};

	return (
		<div className="creel-import creel-import-finish">
			{ outcome && <Outcome outcome={ outcome } /> }
			{ loadFailure && (
				<Notice
					status="error"
					isDismissible={ false }
					actions={ [
						{
							label: __( 'Try again', 'creel' ),
							onClick: () => setAttempt( attempt + 1 ),
						},
					] }
				>
					{ sprintf(
						/* translators: %s: the site's answer, such as "The connection to the site was lost." */
						__( 'The catches couldn’t be read: %s', 'creel' ),
						loadFailure
					) }
				</Notice>
			) }
			{ ! list && ! loadFailure && (
				<p className="creel-import-loading">
					<Spinner /> { __( 'Reading the catches…', 'creel' ) }
				</p>
			) }
			{ list && 0 === list.length && (
				<p className="creel-import-finish-summary">
					{ __(
						'No catches are waiting: every catch is published.',
						'creel'
					) }
				</p>
			) }
			{ list && list.length > 0 && (
				<>
					<p className="creel-import-finish-summary">
						{ sprintf(
							/* translators: 1: how many catches are unpublished, such as 14. 2: how many of them are ready, such as 9. */
							_n(
								'%1$d catch isn’t published yet. Ready to publish: %2$d.',
								'%1$d catches aren’t published yet. Ready to publish: %2$d.',
								list.length,
								'creel'
							),
							list.length,
							ready.length
						) }
					</p>
					<div className="creel-import-finish-actions">
						<Button
							variant="primary"
							disabled={ Boolean( progress ) }
							accessibleWhenDisabled
							onClick={ () => open( list[ 0 ].id ) }
						>
							{ sprintf(
								/* translators: %d: how many catches are unpublished, such as 14. */
								__( 'Go through all %d', 'creel' ),
								list.length
							) }
						</Button>
						<Button
							variant="secondary"
							disabled={ ! ready.length || Boolean( progress ) }
							accessibleWhenDisabled
							isBusy={ Boolean( progress ) }
							onClick={ () => setAsking( true ) }
						>
							{ sprintf(
								/* translators: %d: how many catches have a species and a date, such as 9. */
								__( 'Publish all ready (%d)', 'creel' ),
								ready.length
							) }
						</Button>
						<span
							className="creel-import-bar-note"
							aria-live="polite"
						>
							{ progress && howFar( progress ) }
						</span>
					</div>
					{ asking && (
						<PublishDialog
							count={ ready.length }
							offerSessions={ ready.some(
								( each ) => each.session_draft
							) }
							onPublish={ publishReady }
							onCancel={ () => setAsking( false ) }
						/>
					) }
					<ul
						className="creel-import-finish-list"
						aria-label={ __( 'Unpublished catches', 'creel' ) }
					>
						{ list.map( ( each ) => (
							<li key={ each.id }>
								<Row
									listed={ each }
									species={ names[ each.species?.[ 0 ] ] }
									disabled={ Boolean( progress ) }
									onOpen={ () => open( each.id ) }
									rowRef={ ( element ) =>
										element
											? rows.set(
													String( each.id ),
													element
												)
											: rows.delete( String( each.id ) )
									}
								/>
							</li>
						) ) }
					</ul>
				</>
			) }
		</div>
	);
}

/**
 * The top row of a catch opened from the list, in place of photo import's step bar: the way back
 * to the list, and where the catch is in it.
 *
 * @param {Object}     props
 * @param {number}     props.place Where the catch is in the list, from 1.
 * @param {number}     props.count How many the list holds.
 * @param {() => void} props.back  Saves the catch and goes back to the list.
 * @param {boolean}    props.busy  Whether the catch is being saved.
 * @return {Element} The row.
 */
function FinishBar( { place, count, back, busy } ) {
	return (
		<nav
			className="creel-import-finish-bar"
			aria-label={ __( 'Finish catches', 'creel' ) }
		>
			<Button
				variant="tertiary"
				className="creel-import-finish-back"
				disabled={ busy }
				accessibleWhenDisabled
				onClick={ back }
			>
				{ __( '‹ Finish catches', 'creel' ) }
			</Button>
			<span aria-hidden="true">·</span>
			<span className="creel-import-finish-place" aria-current="step">
				{ sprintf(
					/* translators: 1: the catch's place in the list, such as 3. 2: how many catches the list holds, such as 14. */
					__( '%1$d of %2$d', 'creel' ),
					place,
					count
				) }
			</span>
		</nav>
	);
}

/**
 * A catch's row, which opens it on Fill in.
 *
 * @param {Object}                      props
 * @param {Object}                      props.listed    The catch as the list reads it.
 * @param {string}                      [props.species] Its species' name, if it has one and it's known.
 * @param {boolean}                     props.disabled  Whether catches are being published.
 * @param {() => void}                  props.onOpen    Opens the catch.
 * @param {(element: ?Element) => void} props.rowRef    Takes the row's button.
 * @return {Element} The row.
 */
function Row( { listed, species, disabled, onOpen, rowRef } ) {
	const { cover, missing } = listed;
	const date = listed.local_date ?? '';
	const time = ( listed.local_time ?? '' ).slice( 0, 5 );
	const hasSpecies = listed.species?.length > 0;

	return (
		<button
			type="button"
			ref={ rowRef }
			className="creel-import-finish-row"
			disabled={ disabled }
			onClick={ onOpen }
		>
			<span className="creel-import-finish-cover">
				{ cover && (
					<img src={ cover } alt="" loading="lazy" decoding="async" />
				) }
			</span>
			<span className="creel-import-finish-what">
				<span className="creel-import-finish-species">
					{ hasSpecies
						? ( species ?? __( 'A species', 'creel' ) )
						: __( 'No species yet', 'creel' ) }
				</span>
				<span className="creel-import-finish-when">
					{ date
						? [ dayName( date ), time && timeOfDay( time ) ]
								.filter( Boolean )
								.join( ', ' )
						: __( 'No date yet', 'creel' ) }
				</span>
			</span>
			<span
				className={ `creel-import-finish-status${
					missing.length ? '' : ' is-ready'
				}` }
			>
				{ whatsMissing( missing ) }
			</span>
		</button>
	);
}

/**
 * "Ready", or what a catch is missing to be published.
 *
 * @param {string[]} missing What the route says it's missing: species, local_date, both or none.
 * @return {string} What its row says.
 */
function whatsMissing( missing ) {
	const species = missing.includes( 'species' );
	const date = missing.includes( 'local_date' );
	if ( species && date ) {
		return __( 'Needs a species and a date', 'creel' );
	}
	if ( species ) {
		return __( 'Needs a species', 'creel' );
	}

	return date ? __( 'Needs a date', 'creel' ) : __( 'Ready', 'creel' );
}

/**
 * How far "Publish all ready" is.
 *
 * @param {{done: number, total: number, sessions?: boolean}} progress How many are done of how
 *                                                                     many, and whether they're
 *                                                                     the fishing sessions.
 * @return {string} What the bar says.
 */
function howFar( { done, total, sessions } ) {
	return sessions
		? sprintf(
				/* translators: 1: how many fishing sessions are published so far, such as 1. 2: how many are to be, such as 2. */
				__(
					'Publishing their fishing sessions: %1$d of %2$d…',
					'creel'
				),
				done,
				total
			)
		: sprintf(
				/* translators: 1: how many catches are published so far, such as 3. 2: how many are to be, such as 9. */
				__( 'Publishing: %1$d of %2$d…', 'creel' ),
				done,
				total
			);
}

/**
 * The question "Publish all ready" asks first, with "Also publish their fishing sessions", ticked,
 * when any of the catches is in a draft session.
 *
 * @param {Object}                          props
 * @param {number}                          props.count         How many catches are ready.
 * @param {boolean}                         props.offerSessions Whether any of them is in a draft session.
 * @param {(withSessions: boolean) => void} props.onPublish     Publishes them, and their draft sessions if asked.
 * @param {() => void}                      props.onCancel      Publishes nothing.
 * @return {Element} The dialog.
 */
function PublishDialog( { count, offerSessions, onPublish, onCancel } ) {
	const [ withSessions, setWithSessions ] = useState( true );
	const boxId = useId();

	return (
		<Modal
			title={ __( 'Publish all ready', 'creel' ) }
			onRequestClose={ onCancel }
			size="small"
		>
			<p>
				{ sprintf(
					/* translators: %d: how many catches are ready, such as 9. */
					_n(
						'Publish %d catch? Visitors will see it on your site.',
						'Publish %d catches? Visitors will see them on your site.',
						count,
						'creel'
					),
					count
				) }
			</p>
			{ offerSessions && (
				<p>
					<span className="creel-import-with-session">
						<input
							type="checkbox"
							id={ boxId }
							checked={ withSessions }
							onChange={ ( event ) =>
								setWithSessions( event.target.checked )
							}
						/>
						<label htmlFor={ boxId }>
							{ 1 === count
								? __(
										'Also publish its fishing session',
										'creel'
									)
								: __(
										'Also publish their fishing sessions',
										'creel'
									) }
						</label>
					</span>
				</p>
			) }
			<Flex justify="flex-end">
				<Button variant="tertiary" onClick={ onCancel }>
					{ __( 'Cancel', 'creel' ) }
				</Button>
				<Button
					variant="primary"
					onClick={ () => onPublish( offerSessions && withSessions ) }
				>
					{ __( 'Publish', 'creel' ) }
				</Button>
			</Flex>
		</Modal>
	);
}

/**
 * Why some of those published couldn't be, each reason once.
 *
 * @param {Array<{message: string}>} failed Those that couldn't be.
 * @return {string} The reasons.
 */
function reasonsFor( failed ) {
	return [
		...new Set(
			failed.map(
				( each ) =>
					each.message || __( 'The site didn’t answer.', 'creel' )
			)
		),
	].join( ' ' );
}

/**
 * What "Publish all ready" came to: the catches, then their fishing sessions, if it published any.
 *
 * @param {Object}                                                                  props
 * @param {import('./finish').Published & {sessions: import('./finish').Published}} props.outcome What it came to.
 * @return {Element} A notice.
 */
function Outcome( { outcome } ) {
	const { published, failed, sessions } = outcome;
	const said = [
		sprintf(
			/* translators: %d: how many catches were published, such as 9. */
			_n(
				'%d catch published.',
				'%d catches published.',
				published.length,
				'creel'
			),
			published.length
		),
	];
	if ( failed.length ) {
		said.push(
			sprintf(
				/* translators: 1: how many catches couldn't be published, such as 2. 2: why, as the site says it. */
				_n(
					'%1$d couldn’t be: %2$s',
					'%1$d couldn’t be: %2$s',
					failed.length,
					'creel'
				),
				failed.length,
				reasonsFor( failed )
			)
		);
	}
	if ( sessions.published.length ) {
		said.push(
			sprintf(
				/* translators: %d: how many fishing sessions were published, such as 2. */
				_n(
					'%d fishing session published.',
					'%d fishing sessions published.',
					sessions.published.length,
					'creel'
				),
				sessions.published.length
			)
		);
	}
	if ( sessions.failed.length ) {
		said.push(
			sprintf(
				/* translators: 1: how many fishing sessions couldn't be published, such as 1. 2: why, as the site says it. */
				_n(
					'%1$d fishing session stays a draft: %2$s',
					'%1$d fishing sessions stay drafts: %2$s',
					sessions.failed.length,
					'creel'
				),
				sessions.failed.length,
				reasonsFor( sessions.failed )
			)
		);
	}

	return (
		<Notice
			status={
				failed.length || sessions.failed.length ? 'warning' : 'success'
			}
			isDismissible={ false }
		>
			{ said.join( ' ' ) }
		</Notice>
	);
}

/**
 * Brings the menu's count bubbles in line with the list: the Catches menu's and Finish catches'.
 * The server printed them as the page opened; with none waiting, they go.
 *
 * @param {number} count How many catches are unpublished.
 */
function showWaiting( count ) {
	const shown = count.toLocaleString(
		document.documentElement.lang || undefined
	);
	document
		.querySelectorAll( '#adminmenu .awaiting-mod.creel-waiting' )
		.forEach( ( bubble ) => {
			if ( ! count ) {
				bubble.remove();
				return;
			}
			bubble.className = `awaiting-mod creel-waiting count-${ count }`;
			bubble.querySelector( '.pending-count' ).textContent = shown;
			bubble.querySelector( '.screen-reader-text' ).textContent = sprintf(
				/* translators: %s: how many catches are unpublished, such as 14. */
				_n(
					'%s unpublished catch',
					'%s unpublished catches',
					count,
					'creel'
				),
				shown
			);
		} );
}
