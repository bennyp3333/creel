/**
 * Photo import's Fill in step: one catch per screen, its whole photos over its date, time and
 * session, and its fields beside them on a PC or below them on a phone. Species, size, kept or
 * released, location and gear are on the screen; the rest is behind "More", which stays open or
 * closed as the angler last left it, and a missing date or position comes out of it. Next saves
 * the catch and opens the next; Publish saves and publishes it by the publish rule. Each catch is
 * read and saved through WordPress's catches route with creel's fields (see fill-in.js).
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
import { fetchMine } from '../species-picker/sources';
import {
	badSizes,
	changesOf,
	formOf,
	missingToPublish,
	outOfMore,
	rebased,
} from './fill-in';
import {
	DateAndTime,
	GearFields,
	KeptOrReleased,
	PositionField,
} from './fill-in-fields';
import { Photos, useWebVersions } from './fill-in-photos';
import { catchesOf, dayName, timeOfDay } from './groups-screen';
import { SpeciesField } from './species-field';
import { StepBar } from './step-bar';

/**
 * Where the browser keeps whether "More" was left open.
 */
const MORE_KEY = 'creel-import-more-open';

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
 * The Fill in step.
 *
 * @param {Object}                                                props
 * @param {Object}                                                props.upload   The import.
 * @param {Object}                                                props.server   Photo import's routes (see routes.js).
 * @param {Object}                                                props.settings What the site takes and offers, as Photo_Import_Screen prints it.
 * @param {Object}                                                props.sessions What Groups keeps of the sessions (see groups-screen.js).
 * @param {string}                                                [props.at]     The key of the catch to open at, or the first.
 * @param {(step: string, options?: {catchKey?: string}) => void} props.go       Opens another step, at a catch.
 * @return {Element} The step.
 */
export function FillInScreen( { upload, server, settings, sessions, at, go } ) {
	const catches = catchesOf( upload ).filter( ( each ) => each.catch );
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
	const [ loadFailure, setLoadFailure ] = useState( '' );
	const [ attempt, setAttempt ] = useState( 0 );
	const [ busy, setBusy ] = useState( false );
	const [ failure, setFailure ] = useState( '' );
	const [ mine, setMine ] = useState( null );
	const [ gearNames, setGearNames ] = useState( {} );
	const [ sessionTitles, setSessionTitles ] = useState( {} );
	const [ moreOpen, setMoreOpen ] = useState( wasMoreOpen );
	const leaving = useRef( false );
	const saving = useRef( false );
	const noteId = useId();

	// The catch shown, read from the route each time it opens.
	useEffect( () => {
		if ( ! catchId ) {
			return;
		}
		let alive = true;
		setAnswer( null );
		setForm( null );
		setLoadFailure( '' );
		setFailure( '' );
		server.readCatch( catchId ).then(
			( read ) => {
				if ( alive ) {
					setAnswer( read );
					setForm( formOf( read, settings ) );
					setOpened( formOf( read, settings ) );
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

	// The names of gear the catch holds that isn't offered: retired gear.
	useEffect( () => {
		if ( ! answer ) {
			return;
		}
		const offered = new Set(
			Object.values( settings.gear )
				.flat()
				.map( ( item ) => item.id )
		);
		[ answer.combo, answer.bait, ...answer.tackle ]
			.filter( ( id ) => id && ! offered.has( id ) && ! gearNames[ id ] )
			.forEach( ( id ) =>
				server.gearName( id ).then(
					( name ) =>
						setGearNames( ( now ) => ( { ...now, [ id ]: name } ) ),
					() => {}
				)
			);
	}, [ answer ] ); // eslint-disable-line react-hooks/exhaustive-deps -- Asked for the gear a catch holds.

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
	const videos = useWebVersions( answer?.files ?? [] );

	// Leaving the page with changes not saved asks first.
	useEffect( () => {
		if ( ! dirty ) {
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
	}, [ dirty ] );

	const set = ( change ) => setForm( ( now ) => ( { ...now, ...change } ) );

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
			setAnswer( saved );
			setForm( ( now ) =>
				rebased( sent, now, formOf( saved, settings ) )
			);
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

	const open = async ( to ) => {
		if ( await save() ) {
			setKey( catches[ to ].key );
			window.scrollTo( 0, 0 );
		}
	};
	const next = async () => {
		if ( index + 1 < catches.length ) {
			await open( index + 1 );
		} else if ( await save() ) {
			leaving.current = true;
			window.location.assign( settings.catchesUrl );
		}
	};
	const leaveFor = async ( step ) => {
		if ( await save() ) {
			go( step, { catchKey: current?.key } );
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
			const imported = upload.files.find(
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
				<StepBar step="fill" started go={ go } />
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
				<StepBar
					step="fill"
					started
					go={ leaveFor }
					current={ sprintf(
						/* translators: 1: the catch's number in this upload, such as 3. 2: how many catches it made, such as 12. */
						__( 'Fill in: catch %1$d of %2$d', 'creel' ),
						index + 1,
						catches.length
					) }
				/>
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
						<Button
							variant="primary"
							disabled={ missing.length > 0 || busy }
							accessibleWhenDisabled
							aria-describedby={
								missing.length ? noteId : undefined
							}
							onClick={ () => save( { status: 'publish' } ) }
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
					<div className="creel-import-fill-form">
						<SpeciesField
							key={ catchId }
							value={ form.species }
							onChange={ ( species ) => set( { species } ) }
							mine={ mine }
							setMine={ setMine }
							listUrl={ settings.speciesList }
						/>
						<div className="creel-import-pair">
							<NumberField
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
						/>
						<GearFields
							form={ form }
							set={ set }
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
				<span className="creel-import-bar-note" aria-live="polite">
					{ busy ? __( 'Saving…', 'creel' ) : '' }
				</span>
				<Button
					variant="primary"
					isBusy={ busy }
					disabled={ busy || ( ! form && ! loadFailure ) }
					accessibleWhenDisabled
					onClick={ next }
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
 * @param {string}                  props.label     Its label.
 * @param {string}                  props.value     What it holds.
 * @param {(value: string) => void} props.onChange  Takes what's typed.
 * @param {string}                  [props.help]    What to type, if it needs saying.
 * @param {boolean}                 [props.invalid] Whether what's typed isn't a number.
 * @return {Element} The field.
 */
function NumberField( { label, value, onChange, help = '', invalid = false } ) {
	const id = useId();

	return (
		<div className="creel-import-field">
			<label htmlFor={ id }>{ label }</label>
			<input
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
 * The location: one of the angler's as they type, or a new name, which adds a location.
 *
 * @param {Object}                            props
 * @param {string}                            props.value     The location's name, or ''.
 * @param {Array<{id: number, name: string}>} props.locations The angler's locations.
 * @param {(name: string) => void}            props.onChange  Takes the name typed.
 * @return {Element} The field.
 */
function LocationField( { value, locations, onChange } ) {
	const id = useId();

	return (
		<div className="creel-import-field">
			<label htmlFor={ id }>{ __( 'Location', 'creel' ) }</label>
			<input
				id={ id }
				type="text"
				list={ `${ id }-list` }
				autoComplete="off"
				enterKeyHint="next"
				value={ value }
				aria-describedby={ `${ id }-help` }
				onChange={ ( event ) => onChange( event.target.value ) }
			/>
			<datalist id={ `${ id }-list` }>
				{ locations.map( ( location ) => (
					<option key={ location.id } value={ location.name } />
				) ) }
			</datalist>
			<p id={ `${ id }-help` } className="creel-import-hint">
				{ __(
					'Pick one as you type, or type a new name to add it.',
					'creel'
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
