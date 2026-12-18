/**
 * Photo import's Fill in step: one catch per screen, its whole photos over its date, time and
 * session, and its fields beside them on a PC or below them on a phone. Species, size, kept or
 * released, location and gear are on the screen; the rest is behind "More", which stays open or
 * closed as the angler last left it, and a missing date or position comes out of it. Next saves
 * the catch and opens the next; Publish saves and publishes it by the publish rule, and its fishing
 * session too while that's a draft, unless the angler unticks "Also publish its fishing session",
 * which then stays unticked for that session's catches.
 * Each catch is read and saved through WordPress's catches route with creel's fields (see
 * fill-in.js).
 *
 * The shortcuts: a catch opens with its fishing session's carried-over gear and the suggested
 * location (see the prefill route), a combo used earlier in the session brings back its gear,
 * recent species are chips, and "Same as previous" copies the species, gear and kept or released
 * of the catch before. On a PC, Enter in the species box picks the top match and moves to Length,
 * and Enter in another field means Next.
 *
 * Whoever opens it gives the catches and the top row: photo import an upload's, under the step
 * bar, and Finish catches its list, under "‹ Finish catches · 3 of 14". Next goes down the
 * catches, and the last catch's Next goes on to Finish catches.
 *
 * License: GPL-2.0-or-later
 */
import { Button, Notice, Spinner } from '@wordpress/components';
import {
	useEffect,
	useId,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';
import { listUnder } from '../location-picker/dropdown';
import { suggestionNote } from '../location-picker/listing';
import { fetchMine, markedUsed } from '../species-picker/sources';
import {
	badSizes,
	changesOf,
	comboChanges,
	formOf,
	holdsGear,
	missingToPublish,
	outOfMore,
	prefilled,
	rebased,
	sameAsPrevious,
} from './fill-in';
import {
	DateAndTime,
	GearFields,
	KeptOrReleased,
	PositionField,
} from './fill-in-fields';
import { Photos, useWebVersions } from './fill-in-photos';
import { dayName, timeOfDay } from './groups-screen';
import { SpeciesField } from './species-field';

/**
 * Where the browser keeps whether "More" was left open.
 */
const MORE_KEY = 'creel-import-more-open';

/**
 * The kinds of input where Enter keeps its own use, rather than meaning Next: all but those that
 * take text, a number, a date or a time.
 */
const NOT_TYPED_IN = [
	'button',
	'checkbox',
	'color',
	'file',
	'image',
	'radio',
	'range',
	'reset',
	'submit',
];

/**
 * What to type in a size that isn't a number.
 *
 * @param {'length'|'weight'} field The size.
 * @return {string} The help.
 */
function sizeHelp( field ) {
	return 'length' === field
		? __( 'Type the length as a number, such as 18.5.', 'creel' )
		: __( 'Type the weight as a number, such as 3.3.', 'creel' );
}

/**
 * A set of IDs with an ID in it or out of it.
 *
 * @param {Set<number>} set   The set, left as it is.
 * @param {number}      value The ID.
 * @param {boolean}     isIn  Whether the ID is to be in it.
 * @return {Set<number>} A new set.
 */
function toggled( set, value, isIn ) {
	const result = new Set( set );
	if ( isIn ) {
		result.add( value );
	} else {
		result.delete( value );
	}

	return result;
}

/**
 * What the top row is given.
 *
 * @typedef {Object} TopRow
 * @property {number}                                                place Where the catch shown is in the catches, from 1, or 0 for none.
 * @property {number}                                                count How many catches there are.
 * @property {(step: string, options?: {catchKey?: string}) => void} leave Saves the catch, then opens another step.
 * @property {boolean}                                               busy  Whether the catch is being saved.
 */

/**
 * The Fill in step.
 *
 * @param {Object}                                                props
 * @param {Array<{key: string, catch: number}>}                   props.catches  The catches to fill in, in order, each by its key and ID.
 * @param {Object|null}                                           props.upload   The import, or null on Finish catches.
 * @param {Object}                                                props.server   Photo import's routes (see routes.js).
 * @param {Object}                                                props.settings What the site takes and offers, as Photo_Import_Screen prints it.
 * @param {Object}                                                props.sessions What Groups keeps of the sessions (see groups-screen.js).
 * @param {Set<number>}                                           props.visited  The catches Fill in has shown with gear, which no longer take carried-over gear.
 * @param {string}                                                [props.at]     The key of the catch to open at, or the first.
 * @param {(step: string, options?: {catchKey?: string}) => void} props.go       Opens another step, at a catch: upload, groups, or finish for Finish catches.
 * @param {(row: TopRow) => Element}                              props.topBar   The top row's way back and the catch's place, beside Publish.
 * @return {Element} The step.
 */
export function FillInScreen( {
	catches,
	upload,
	server,
	settings,
	sessions,
	visited,
	at,
	go,
	topBar,
} ) {
	const [ key, setKey ] = useState( at ?? catches[ 0 ]?.key );
	const index = Math.max(
		0,
		catches.findIndex( ( each ) => each.key === key )
	);
	const current = catches[ index ];
	const catchId = current?.catch ?? 0;

	const [ answer, setAnswer ] = useState( null );
	const [ form, setForm ] = useState( null );
	// The catch as it was opened, which says what comes out of More while it's shown.
	const [ opened, setOpened ] = useState( null );
	// The form as it was shown when opened or last saved, pre-fills included, which says whether
	// the angler has changed something.
	const [ start, setStart ] = useState( null );
	// What the prefill route gave for the catch: its combos' gear, and the location suggested.
	const [ prefill, setPrefill ] = useState( null );
	const [ copying, setCopying ] = useState( false );
	const [ loadFailure, setLoadFailure ] = useState( '' );
	const [ attempt, setAttempt ] = useState( 0 );
	const [ busy, setBusy ] = useState( false );
	const [ failure, setFailure ] = useState( '' );
	// The draft fishing sessions the angler unticked "Also publish its fishing session" for, which
	// their catches are published without while Fill in is open. For any other, it's ticked.
	const [ keptDrafts, setKeptDrafts ] = useState( () => new Set() );
	// Why the catch's fishing session stayed a draft as the catch was published, if it did.
	const [ sessionRefusal, setSessionRefusal ] = useState( '' );
	const [ mine, setMine ] = useState( null );
	const [ gearNames, setGearNames ] = useState( {} );
	const [ sessionTitles, setSessionTitles ] = useState( {} );
	const [ moreOpen, setMoreOpen ] = useState( wasMoreOpen );
	const leaving = useRef( false );
	const saving = useRef( false );
	// Whether the catch opening was asked for from the keyboard, so its species box takes the focus.
	const focusSpecies = useRef( false );
	const speciesBox = useRef();
	const lengthBox = useRef();
	// The catch shown now, for what finishes after the angler has moved on.
	const shownCatch = useRef( catchId );
	shownCatch.current = catchId;
	const noteId = useId();
	const sessionBoxId = useId();

	// The catch shown, read from the route each time it opens.
	useEffect( () => {
		if ( ! catchId ) {
			return;
		}
		let alive = true;
		setAnswer( null );
		setForm( null );
		setPrefill( null );
		setLoadFailure( '' );
		setFailure( '' );
		setSessionRefusal( '' );
		Promise.all( [
			server.readCatch( catchId ),
			// Without it, the catch opens as it is.
			server.prefill( catchId ).catch( () => null ),
		] ).then(
			( [ read, given ] ) => {
				if ( alive ) {
					const loadedForm = formOf( read, settings );
					const shown = prefilled( loadedForm, given, {
						carryOver: ! visited.has( catchId ),
					} );
					// Gear the angler takes off isn't carried over again on their way back. A catch
					// shown with none may still take its session's, once the catch before has some.
					if ( holdsGear( shown ) ) {
						visited.add( catchId );
					}
					setAnswer( read );
					setPrefill( given );
					setForm( shown );
					setStart( shown );
					setOpened( loadedForm );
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
	}, [ catchId, attempt ] ); // eslint-disable-line react-hooks/exhaustive-deps -- Read again only for another catch, or Try again.

	// The angler's species, once.
	useEffect( () => {
		fetchMine().then( setMine, () => setMine( [] ) );
	}, [] );

	// The names of gear the form holds that isn't offered: retired gear, which may also come from
	// another catch.
	const gearHeld = form ? [ form.combo, form.bait, ...form.tackle ] : [];
	useEffect( () => {
		const offered = new Set(
			Object.values( settings.gear )
				.flat()
				.map( ( item ) => item.id )
		);
		gearHeld
			.filter( ( id ) => id && ! offered.has( id ) && ! gearNames[ id ] )
			.forEach( ( id ) =>
				server.gearName( id ).then(
					( name ) =>
						setGearNames( ( now ) => ( { ...now, [ id ]: name } ) ),
					() => {}
				)
			);
	}, [ gearHeld.join() ] ); // eslint-disable-line react-hooks/exhaustive-deps -- Asked for the gear the form holds.

	// The session's title, if Groups didn't have it.
	const sessionId = answer?.session ?? 0;
	const sessionTitle =
		sessions.existing.find( ( session ) => session.id === sessionId )
			?.title ?? sessionTitles[ sessionId ];
	useEffect( () => {
		if ( sessionId && undefined === sessionTitle ) {
			server.sessionTitle( sessionId ).then(
				( title ) =>
					setSessionTitles( ( now ) => ( {
						...now,
						[ sessionId ]: title,
					} ) ),
				() => {}
			);
		}
	}, [ sessionId ] ); // eslint-disable-line react-hooks/exhaustive-deps -- Asked once per session.

	const loaded = useMemo(
		() => ( answer ? formOf( answer, settings ) : null ),
		[ answer, settings ]
	);
	const changes = loaded && form ? changesOf( loaded, form, settings ) : {};
	const dirty = Object.keys( changes ).length > 0;
	// What Fill in filled in is saved with the catch, but losing it loses nothing of the angler's.
	const edited =
		dirty &&
		start &&
		Object.keys( changesOf( start, form, settings ) ).length > 0;
	const videos = useWebVersions( answer?.files ?? [] );

	// The species box of a catch opened from the keyboard takes the focus, once that catch is read:
	// until then, the catch before is still shown.
	const shownIsOpened = Boolean( form ) && answer?.id === catchId;
	useEffect( () => {
		if ( shownIsOpened && focusSpecies.current ) {
			focusSpecies.current = false;
			speciesBox.current?.focus();
		}
	}, [ shownIsOpened ] );

	// Leaving the page with changes not saved asks first.
	useEffect( () => {
		if ( ! edited ) {
			return;
		}
		const warn = ( event ) => {
			if ( ! leaving.current ) {
				event.preventDefault();
				event.returnValue = '';
			}
		};
		window.addEventListener( 'beforeunload', warn );

		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ edited ] );

	// A change that comes in while the catch opens again has no form to change.
	const set = ( change ) =>
		setForm( ( now ) => now && { ...now, ...change } );

	/**
	 * Saves the changes, with more fields if given, such as a status.
	 *
	 * @param {Object} [more] More fields to send.
	 * @return {Promise<boolean>} Whether the catch is saved.
	 */
	const save = async ( more = {} ) => {
		// One save at a time: a second waits for the angler to ask again.
		if ( saving.current ) {
			return false;
		}
		// A catch that didn't open has nothing to save, and the angler can still move on.
		if ( ! answer ) {
			return true;
		}
		const [ notANumber ] = badSizes( form );
		if ( notANumber ) {
			setFailure( sizeHelp( notANumber ) );
			return false;
		}
		if ( ! dirty && ! Object.keys( more ).length ) {
			return true;
		}
		saving.current = true;
		setBusy( true );
		setFailure( '' );
		const sent = form;
		try {
			const saved = await server.saveCatch( catchId, {
				...changes,
				...more,
			} );
			const savedForm = formOf( saved, settings );
			setAnswer( saved );
			setStart( savedForm );
			setForm( ( now ) => rebased( sent, now, savedForm ) );
			if ( changes.species && savedForm.species ) {
				// The site notes the species as used, so it leads the chips from now on.
				setMine(
					( now ) =>
						now && markedUsed( now, savedForm.species, new Date() )
				);
			}
			return true;
		} catch ( error ) {
			setFailure(
				error?.message || __( 'The site didn’t answer.', 'creel' )
			);
			return false;
		} finally {
			saving.current = false;
			setBusy( false );
		}
	};

	/**
	 * Saves and publishes the catch, then its fishing session, if that's a draft and "Also publish
	 * its fishing session" is ticked. A session that can't be published stays a draft, and the
	 * screen says why; the catch is published all the same.
	 */
	const publish = async () => {
		const session =
			answer.session_draft && ! keptDrafts.has( answer.session )
				? answer.session
				: 0;
		if ( ! ( await save( { status: 'publish' } ) ) || ! session ) {
			return;
		}
		// Held like a save, so the angler stays on the catch until the session is done.
		saving.current = true;
		setBusy( true );
		try {
			await server.publishSession( session );
			setAnswer( ( now ) => ( { ...now, session_draft: false } ) );
		} catch ( error ) {
			setSessionRefusal(
				error?.message || __( 'The site didn’t answer.', 'creel' )
			);
		} finally {
			saving.current = false;
			setBusy( false );
		}
	};

	/**
	 * Saves the catch and opens another.
	 *
	 * @param {number}  to           The other's place.
	 * @param {boolean} fromKeyboard Whether it was asked for from the keyboard.
	 */
	const open = async ( to, fromKeyboard = false ) => {
		if ( await save() ) {
			focusSpecies.current = fromKeyboard;
			setKey( catches[ to ].key );
			window.scrollTo( 0, 0 );
		}
	};
	const next = async ( fromKeyboard = false ) => {
		if ( index + 1 < catches.length ) {
			await open( index + 1, fromKeyboard );
		} else if ( await save() ) {
			// There's no end screen: Finish catches shows what's still waiting.
			leaving.current = true;
			go( 'finish', { catchKey: current?.key } );
		}
	};
	const leaveFor = async ( step ) => {
		if ( await save() ) {
			go( step, { catchKey: current?.key } );
		}
	};

	// Enter in a field that's typed in or chosen from means Next, unless the field used it.
	const nextOnEnter = ( event ) => {
		const { target } = event;
		const isField =
			'SELECT' === target.tagName ||
			( 'INPUT' === target.tagName &&
				! NOT_TYPED_IN.includes( target.type ) );
		if (
			'Enter' !== event.key ||
			! isField ||
			event.isDefaultPrevented() ||
			event.nativeEvent.isComposing ||
			event.shiftKey ||
			event.ctrlKey ||
			event.altKey ||
			event.metaKey
		) {
			return;
		}
		event.preventDefault();
		if ( ! busy ) {
			next( true );
		}
	};

	// "Same as previous": the catch before, read as it's saved now.
	const copyPrevious = async () => {
		const before = catches[ index - 1 ]?.catch;
		if ( ! before || copying ) {
			return;
		}
		setCopying( true );
		setFailure( '' );
		const copyingTo = catchId;
		try {
			const read = await server.readCatch( before );
			if ( shownCatch.current === copyingTo ) {
				set( sameAsPrevious( formOf( read, settings ) ) );
			}
		} catch ( error ) {
			setFailure(
				sprintf(
					/* translators: %s: why, as the site says it. */
					__( 'The catch before couldn’t be read: %s', 'creel' ),
					error?.message || __( 'The site didn’t answer.', 'creel' )
				)
			);
		} finally {
			setCopying( false );
		}
	};

	const removeFile = async ( file ) => {
		if (
			// eslint-disable-next-line no-alert -- A plain confirmation before deleting for good, as wp-admin asks.
			! window.confirm(
				__(
					'Remove this video from the catch? It will be deleted for good.',
					'creel'
				)
			)
		) {
			return;
		}
		setFailure( '' );
		try {
			const imported = upload?.files.find(
				( each ) => each.attachment === file.id
			);
			if ( imported ) {
				// The import's own files go through its groups, which keep its catches right.
				upload.remove( imported );
				await upload.settled();
				if ( upload.problem ) {
					throw new Error( upload.problem );
				}
			} else {
				await server.deleteFile( file.id );
			}
			const keep = ( ids ) => ids.filter( ( id ) => id !== file.id );
			setAnswer( ( now ) => ( {
				...now,
				media: keep( now.media ),
				files: now.files.filter( ( each ) => each.id !== file.id ),
			} ) );
			setForm( ( now ) => ( { ...now, media: keep( now.media ) } ) );
		} catch ( error ) {
			setFailure(
				sprintf(
					/* translators: %s: why, as the site says it. */
					__( 'The video couldn’t be removed: %s', 'creel' ),
					error?.message ?? ''
				)
			);
		}
	};
	const makePoster = async ( file, time ) => {
		const made = await server.makePoster( file.id, time );
		// The poster's address may stay the same, so the new frame is asked for by its own.
		const poster = `${ made.url }${
			made.url.includes( '?' ) ? '&' : '?'
		}frame=${ Date.now() }`;
		setAnswer( ( now ) => ( {
			...now,
			files: now.files.map( ( each ) =>
				each.id === file.id ? { ...each, poster } : each
			),
		} ) );
	};

	const toggleMore = ( isOpen ) => {
		setMoreOpen( isOpen );
		try {
			window.localStorage.setItem( MORE_KEY, isOpen ? '1' : '0' );
		} catch {
			// Without storage, More is as the angler left it until the page closes.
		}
	};

	if ( ! current ) {
		return (
			<div className="creel-import-fill-in">
				{ topBar( { place: 0, count: 0, leave: leaveFor, busy } ) }
				<p>{ __( 'There are no catches to fill in.', 'creel' ) }</p>
			</div>
		);
	}

	const missing = form ? missingToPublish( form ) : [];
	const bad = form ? badSizes( form ) : [];
	const published = [ 'publish', 'future' ].includes( answer?.status );
	const broughtOut = opened
		? outOfMore( opened, settings )
		: { date: false, position: false };
	const imperial = 'imperial' === settings.units;
	const inMore = [
		__( 'Notes', 'creel' ),
		__( 'private note', 'creel' ),
		__( 'privacy level', 'creel' ),
		__( 'title', 'creel' ),
		...( broughtOut.date ? [] : [ __( 'date and time', 'creel' ) ] ),
		...( broughtOut.position || ! settings.seesPositions
			? []
			: [ __( 'position', 'creel' ) ] ),
	];

	return (
		<div className="creel-import-fill-in">
			<div className="creel-import-top">
				{ topBar( {
					place: index + 1,
					count: catches.length,
					leave: leaveFor,
					busy,
				} ) }
				{ answer && published && (
					<span className="creel-import-published">
						{ __( '✓ Published', 'creel' ) }
					</span>
				) }
				{ answer && ! published && (
					<span className="creel-import-publish">
						{ missing.length > 0 && (
							<span id={ noteId } className="creel-import-needs">
								{ 'species' === missing[ 0 ]
									? __( 'Needs a species', 'creel' )
									: __( 'Needs a date', 'creel' ) }
							</span>
						) }
						{ answer.session_draft && (
							<span className="creel-import-with-session">
								<input
									type="checkbox"
									id={ sessionBoxId }
									checked={
										! keptDrafts.has( answer.session )
									}
									disabled={ busy }
									onChange={ ( event ) =>
										setKeptDrafts(
											toggled(
												keptDrafts,
												answer.session,
												! event.target.checked
											)
										)
									}
								/>
								<label htmlFor={ sessionBoxId }>
									{ __(
										'Also publish its fishing session',
										'creel'
									) }
								</label>
							</span>
						) }
						<Button
							variant="primary"
							disabled={ missing.length > 0 || busy }
							accessibleWhenDisabled
							aria-describedby={
								missing.length ? noteId : undefined
							}
							onClick={ publish }
						>
							{ __( 'Publish', 'creel' ) }
						</Button>
					</span>
				) }
			</div>
			{ failure && (
				<Notice status="error" isDismissible={ false }>
					{ failure }
				</Notice>
			) }
			{ sessionRefusal && (
				<Notice status="warning" isDismissible={ false }>
					{ sprintf(
						/* translators: %s: why, as the site says it, such as "A fishing session needs a date to be published." */
						__(
							'The catch is published, but its fishing session stays a draft: %s',
							'creel'
						),
						sessionRefusal
					) }
				</Notice>
			) }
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
						__( 'The catch couldn’t be opened: %s', 'creel' ),
						loadFailure
					) }
				</Notice>
			) }
			{ ! form && ! loadFailure && (
				<p className="creel-import-loading">
					<Spinner /> { __( 'Opening the catch…', 'creel' ) }
				</p>
			) }
			{ form && (
				<div className="creel-import-fill-columns">
					<div className="creel-import-fill-media">
						<Photos
							files={ answer.files ?? [] }
							order={ form.media }
							onReorder={ ( media ) => set( { media } ) }
							videos={ videos }
							onRemove={ removeFile }
							onMakePoster={ makePoster }
						/>
						<p className="creel-import-when">
							{ form.date
								? [
										dayName( form.date ),
										form.time && timeOfDay( form.time ),
									]
										.filter( Boolean )
										.join( ', ' )
								: __( 'No date yet', 'creel' ) }
							{ ' · ' }
							{ sessionId
								? ( sessionTitle ?? '…' )
								: __( 'No fishing session', 'creel' ) }
						</p>
					</div>
					{ /* eslint-disable-next-line jsx-a11y/no-static-element-interactions -- Enter in its fields means Next. */ }
					<div
						className="creel-import-fill-form"
						onKeyDown={ nextOnEnter }
					>
						<SpeciesField
							key={ catchId }
							value={ form.species }
							onChange={ ( species ) => set( { species } ) }
							mine={ mine }
							setMine={ setMine }
							listUrl={ settings.speciesList }
							inputRef={ speciesBox }
							onDone={ () => lengthBox.current?.focus() }
						/>
						<div className="creel-import-pair">
							<NumberField
								inputRef={ lengthBox }
								label={ sprintf(
									/* translators: %s: a unit of length, such as in or cm. */
									__( 'Length (%s)', 'creel' ),
									imperial
										? _x( 'in', 'inches', 'creel' )
										: _x( 'cm', 'centimetres', 'creel' )
								) }
								value={ form.length }
								invalid={ bad.includes( 'length' ) }
								onChange={ ( length ) => set( { length } ) }
							/>
							<NumberField
								label={ sprintf(
									/* translators: %s: a unit of weight, such as lb or kg. */
									__( 'Weight (%s)', 'creel' ),
									imperial
										? _x( 'lb', 'pounds', 'creel' )
										: _x( 'kg', 'kilograms', 'creel' )
								) }
								value={ form.weight }
								invalid={ bad.includes( 'weight' ) }
								onChange={ ( weight ) => set( { weight } ) }
								help={
									imperial
										? __(
												'In pounds, with decimals: 3.3 is 3 lb 5 oz.',
												'creel'
											)
										: ''
								}
							/>
						</div>
						<KeptOrReleased
							value={ form.keptOrReleased }
							choices={ settings.keptOrReleased }
							onChange={ ( keptOrReleased ) =>
								set( { keptOrReleased } )
							}
						/>
						<LocationField
							value={ form.location }
							locations={ settings.locations }
							onChange={ ( location ) => set( { location } ) }
							suggested={
								! opened?.location &&
								prefill?.location?.name === form.location
									? prefill.location
									: null
							}
						/>
						<GearFields
							form={ form }
							set={ set }
							onCombo={ ( combo ) =>
								set(
									comboChanges(
										combo,
										prefill?.recalled ?? []
									)
								)
							}
							gear={ settings.gear }
							names={ gearNames }
						/>
						{ broughtOut.date && (
							<DateAndTime form={ form } set={ set } broughtOut />
						) }
						{ broughtOut.position && (
							<PositionField
								form={ form }
								set={ set }
								broughtOut
								look={ settings.mapLook }
							/>
						) }
						<details
							className="creel-import-more"
							open={ moreOpen }
							onToggle={ ( event ) =>
								toggleMore( event.currentTarget.open )
							}
						>
							<summary>
								{ __( 'More', 'creel' ) }
								<span>{ inMore.join( ', ' ) }</span>
							</summary>
							<TextField
								label={ __( 'Notes', 'creel' ) }
								help={ __(
									'Shown on the catch’s page. A blank line starts a paragraph.',
									'creel'
								) }
								value={ form.notes }
								onChange={ ( notes ) => set( { notes } ) }
							/>
							<TextField
								label={ __( 'Private note', 'creel' ) }
								help={ __(
									'Only you see it, never on the site.',
									'creel'
								) }
								value={ form.privateNote }
								onChange={ ( privateNote ) =>
									set( { privateNote } )
								}
							/>
							<PrivacyField
								value={ form.privacy }
								levels={ settings.privacyLevels }
								onChange={ ( privacy ) => set( { privacy } ) }
							/>
							<TitleField
								value={ form.title }
								made={
									answer.title_given ? '' : answer.title.raw
								}
								onChange={ ( title ) => set( { title } ) }
							/>
							{ ! broughtOut.date && (
								<DateAndTime
									form={ form }
									set={ set }
									broughtOut={ false }
								/>
							) }
							{ ! broughtOut.position &&
								settings.seesPositions &&
								moreOpen && (
									<PositionField
										form={ form }
										set={ set }
										broughtOut={ false }
										look={ settings.mapLook }
									/>
								) }
						</details>
					</div>
				</div>
			) }
			<div className="creel-import-bar creel-import-fill-bar">
				<Button
					variant="secondary"
					label={ __( 'Previous catch', 'creel' ) }
					showTooltip={ false }
					disabled={ 0 === index || busy }
					accessibleWhenDisabled
					onClick={ () => open( index - 1 ) }
				>
					‹
				</Button>
				<Button
					variant="secondary"
					disabled={ 0 === index || ! form || busy || copying }
					accessibleWhenDisabled
					isBusy={ copying }
					onClick={ copyPrevious }
				>
					{ __( '↺ Same as previous', 'creel' ) }
				</Button>
				<span className="creel-import-bar-note" aria-live="polite">
					{ busy ? __( 'Saving…', 'creel' ) : '' }
				</span>
				<Button
					variant="primary"
					isBusy={ busy }
					disabled={ busy || ( ! form && ! loadFailure ) }
					accessibleWhenDisabled
					onClick={ () => next() }
				>
					{ __( 'Next ›', 'creel' ) }
				</Button>
			</div>
		</div>
	);
}

/**
 * Whether the angler last left "More" open, as the browser keeps it.
 *
 * @return {boolean} Whether they did.
 */
function wasMoreOpen() {
	try {
		return '1' === window.localStorage.getItem( MORE_KEY );
	} catch {
		return false;
	}
}

/**
 * A size field: a number typed with a point or a comma.
 *
 * @param {Object}                  props
 * @param {string}                  props.label      Its label.
 * @param {string}                  props.value      What it holds.
 * @param {(value: string) => void} props.onChange   Takes what's typed.
 * @param {string}                  [props.help]     What to type, if it needs saying.
 * @param {boolean}                 [props.invalid]  Whether what's typed isn't a number.
 * @param {Object}                  [props.inputRef] Takes the input, for the screen to focus.
 * @return {Element} The field.
 */
function NumberField( {
	label,
	value,
	onChange,
	help = '',
	invalid = false,
	inputRef,
} ) {
	const id = useId();

	return (
		<div className="creel-import-field">
			<label htmlFor={ id }>{ label }</label>
			<input
				ref={ inputRef }
				id={ id }
				type="text"
				inputMode="decimal"
				autoComplete="off"
				enterKeyHint="next"
				value={ value }
				aria-invalid={ invalid || undefined }
				aria-describedby={ help ? `${ id }-help` : undefined }
				onChange={ ( event ) => onChange( event.target.value ) }
			/>
			{ help && (
				<p id={ `${ id }-help` } className="creel-import-hint">
					{ help }
				</p>
			) }
		</div>
	);
}

/**
 * The location: one of the angler's, listed under the field as they type (dropdown.js), or a new
 * name, which adds a location. A location filled in for the catch says why.
 *
 * @param {Object}                                            props
 * @param {string}                                            props.value     The location's name, or ''.
 * @param {Array<{id: number, name: string}>}                 props.locations The angler's locations.
 * @param {(name: string) => void}                            props.onChange  Takes the name typed.
 * @param {import('../location-picker/listing').Located|null} props.suggested The suggested location while it's shown, or null.
 * @return {Element} The field.
 */
function LocationField( { value, locations, onChange, suggested } ) {
	const id = useId();
	const field = useRef();
	const holder = useRef();
	// The list asks for these as it opens, so it always has the latest.
	const latest = useRef();
	latest.current = { locations, onChange };

	useEffect(
		() =>
			listUnder( field.current, holder.current, {
				listed: () => latest.current.locations,
				onPick: ( name ) => latest.current.onChange( name ),
			} ),
		[]
	);

	return (
		<div className="creel-import-field">
			<label htmlFor={ id }>{ __( 'Location', 'creel' ) }</label>
			<div className="creel-dropdown">
				<input
					ref={ field }
					id={ id }
					type="text"
					autoComplete="off"
					enterKeyHint="next"
					value={ value }
					aria-describedby={ `${ id }-help ${ id }-suggestion` }
					onChange={ ( event ) => onChange( event.target.value ) }
				/>
				{ /* The list of locations, which dropdown.js draws. */ }
				<div ref={ holder } />
			</div>
			<p id={ `${ id }-help` } className="creel-import-hint">
				{ __(
					'Pick one as you type, or type a new name to add it.',
					'creel'
				) }
			</p>
			<p id={ `${ id }-suggestion` } className="creel-import-hint">
				{ suggestionNote(
					suggested,
					document.documentElement.lang || undefined
				) }
			</p>
		</div>
	);
}

/**
 * A field of text over several lines.
 *
 * @param {Object}                  props
 * @param {string}                  props.label    Its label.
 * @param {string}                  props.help     What it's for.
 * @param {string}                  props.value    What it holds.
 * @param {(value: string) => void} props.onChange Takes what's typed.
 * @return {Element} The field.
 */
function TextField( { label, help, value, onChange } ) {
	const id = useId();

	return (
		<div className="creel-import-field">
			<label htmlFor={ id }>{ label }</label>
			<textarea
				id={ id }
				rows="3"
				value={ value }
				aria-describedby={ `${ id }-help` }
				onChange={ ( event ) => onChange( event.target.value ) }
			/>
			<p id={ `${ id }-help` } className="creel-import-hint">
				{ help }
			</p>
		</div>
	);
}

/**
 * The catch's own privacy level.
 *
 * @param {Object}                                props
 * @param {string}                                props.value    The level, or ''.
 * @param {Array<{value: string, label: string}>} props.levels   The levels it can have.
 * @param {(value: string) => void}               props.onChange Takes the level chosen.
 * @return {Element} The field.
 */
function PrivacyField( { value, levels, onChange } ) {
	const id = useId();

	return (
		<div className="creel-import-field">
			<label htmlFor={ id }>{ __( 'Privacy level', 'creel' ) }</label>
			<select
				id={ id }
				value={ value }
				aria-describedby={ `${ id }-help` }
				onChange={ ( event ) => onChange( event.target.value ) }
			>
				{ levels.map( ( level ) => (
					<option key={ level.value } value={ level.value }>
						{ level.label }
					</option>
				) ) }
			</select>
			<p id={ `${ id }-help` } className="creel-import-hint">
				{ __(
					'A catch’s own level can only make it more private.',
					'creel'
				) }
			</p>
		</div>
	);
}

/**
 * The title: the angler's own, or empty for the one made from the species and size.
 *
 * @param {Object}                  props
 * @param {string}                  props.value    The angler's title, or ''.
 * @param {string}                  props.made     The made title, shown while the field is empty.
 * @param {(value: string) => void} props.onChange Takes what's typed.
 * @return {Element} The field.
 */
function TitleField( { value, made, onChange } ) {
	const id = useId();

	return (
		<div className="creel-import-field">
			<label htmlFor={ id }>{ __( 'Title', 'creel' ) }</label>
			<input
				id={ id }
				type="text"
				autoComplete="off"
				value={ value }
				placeholder={ made }
				aria-describedby={ `${ id }-help` }
				onChange={ ( event ) => onChange( event.target.value ) }
			/>
			<p id={ `${ id }-help` } className="creel-import-hint">
				{ __(
					'Leave it empty to use the title made from the species and size.',
					'creel'
				) }
			</p>
		</div>
	);
}
