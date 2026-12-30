/**
 * Photo import's Fill in step: one catch per screen, its whole photos over the when line (its date,
 * time and session, with Change and New…: see fill-in-when.js), and its fields beside them on a
 * PC or below them on a phone. Species; length, weight and kept or released on one row, with the
 * Personal best tick under them; location and gear, with the combo's parts in a line to change for
 * this catch, are on the screen. The rest is behind "More", which stays open or closed as the
 * angler last left it, and a missing position comes out of it. Next saves the catch and opens the
 * next; Publish saves and publishes it by the publish rule, and its fishing session too while
 * that's a draft, unless the angler unticks "Also publish its fishing session", which then stays
 * unticked for that session's catches.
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
 * The catch editor (Add New and Edit catch) opens one catch here under its own bar instead (see
 * record-editor/catch-bar.js), with Save draft, Publish or Update, Feature, Switch to draft and
 * Move to Trash, and no Next. Photos and videos added with the + tile or dropped go straight onto
 * the catch, wherever the screen is.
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
import { Combobox } from '../combobox/combobox';
import { matching } from '../combobox/options';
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
	withFilesAdded,
} from './fill-in';
import { useEditAddress, useLeaveWarning } from './editor-page';
import { badCorrections, fieldLabel, waterHidden } from './conditions';
import { ConditionsBox } from './conditions-box';
import {
	GearFields,
	KeptOrReleased,
	PersonalBestTick,
	PositionField,
} from './fill-in-fields';
import { Photos, useWebVersions } from './fill-in-photos';
import { useUploads } from './fill-in-uploads';
import { WhenLine } from './fill-in-when';
import { locationHidden } from './new-session';
import { tickShown, withSpecies } from './personal-best';
import { estimatesShown } from './size-estimate';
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
 * What the catch editor's bar is given.
 *
 * @typedef {Object} EditorBar
 * @property {Object|null}                         answer      The catch, as the route last gave it, or null while it opens.
 * @property {import('./fill-in').Form|null}       form        The form, or null while the catch opens.
 * @property {string}                              speciesName The picked species' name, or ''.
 * @property {boolean}                             busy        Whether the catch is being saved, or files sent.
 * @property {Element|null}                        sessionTick The "Also publish its fishing session" tick, if its session is a draft.
 * @property {Object<string, () => Promise<void>>} actions     saveDraft, publish, feature, switchToDraft and trash.
 */

/**
 * The Fill in step.
 *
 * @param {Object}                                                props
 * @param {Array<{key: string, catch: number}>}                   props.catches   The catches to fill in, in order, each by its key and ID.
 * @param {Object|null}                                           props.upload    The import, or null on Finish catches.
 * @param {Object}                                                props.server    Photo import's routes (see routes.js).
 * @param {Object}                                                props.settings  What the site takes and offers, as Photo_Import_Screen prints it.
 * @param {Object}                                                props.sessions  What Groups keeps of the sessions (see groups-screen.js).
 * @param {Set<number>}                                           props.visited   The catches Fill in has shown with gear, which no longer take carried-over gear.
 * @param {string}                                                [props.at]      The key of the catch to open at, or the first.
 * @param {(step: string, options?: {catchKey?: string}) => void} props.go        Opens another step, at a catch: upload, groups, or finish for Finish catches.
 * @param {(row: TopRow) => Element}                              [props.topBar]  The top row's way back and the catch's place, beside Publish.
 * @param {(bar: EditorBar) => Element}                           [props.bar]     The catch editor's bar, in place of the top row, Publish and the bottom bar.
 * @param {Object|null}                                           [props.startIn] The fishing session a new catch starts in: its id, title, draft and date.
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
	bar,
	startIn = null,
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
	const [ unofferedGear, setUnofferedGear ] = useState( {} );
	const [ sessionTitles, setSessionTitles ] = useState( {} );
	// Every fishing session, for the when line's Fishing session field, read once it first opens.
	const [ sessionChoices, setSessionChoices ] = useState( null );
	const choicesAsked = useRef( false );
	// The sessions New… made, newest first, offered whether or not the list read has them yet.
	const [ madeSessions, setMadeSessions ] = useState( [] );
	// The session New… last made, and for which catch, which the when line says was just made.
	const [ justMade, setJustMade ] = useState( null );
	const [ moreOpen, setMoreOpen ] = useState( wasMoreOpen );
	// What the catch editor says of what it just did, such as "Draft saved."
	const [ notice, setNotice ] = useState( '' );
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
	const sizeHintId = useId();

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
					const shown = {
						...prefilled( loadedForm, given, {
							carryOver: ! visited.has( catchId ),
						} ),
						// A new catch opened from its fishing session starts in it, on its date.
						...( startIn && 'auto-draft' === read.status
							? {
									session: startIn.id,
									date: loadedForm.date || startIn.date,
								}
							: {} ),
					};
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

	// The gear the form holds that isn't offered: retired gear, which may also come from another
	// catch.
	const gearHeld = form
		? [
				form.combo,
				...Object.values( form.parts ?? {} ),
				form.bait,
				...form.tackle,
			]
		: [];
	useEffect( () => {
		const offered = new Set(
			Object.values( settings.gear )
				.flat()
				.map( ( item ) => item.id )
		);
		gearHeld
			.filter(
				( id ) => id && ! offered.has( id ) && ! unofferedGear[ id ]
			)
			.forEach( ( id ) =>
				server.gearItem( id ).then(
					( item ) =>
						setUnofferedGear( ( now ) => ( {
							...now,
							[ id ]: item,
						} ) ),
					() => {}
				)
			);
	}, [ gearHeld.join() ] ); // eslint-disable-line react-hooks/exhaustive-deps -- Asked for the gear the form holds.

	// The sessions to pick from: those New… made, then the list read, or null until it's read.
	const sessionsOffered =
		null === sessionChoices && ! madeSessions.length
			? null
			: [
					...madeSessions,
					...( sessionChoices ?? [] ).filter(
						( listed ) =>
							! madeSessions.some(
								( made ) => made.id === listed.id
							)
					),
				];
	// The catch's fishing session, as the form holds it, and its title, if Groups didn't have it.
	const sessionId = form?.session ?? 0;
	const sessionPicked = sessionsOffered?.find(
		( session ) => session.id === sessionId
	);
	const sessionTitle =
		sessions.existing.find( ( session ) => session.id === sessionId )
			?.title ??
		sessionTitles[ sessionId ] ??
		( sessionId === startIn?.id ? startIn.title : undefined ) ??
		sessionPicked?.title;
	// Whether it's a draft, which publishing the catch may publish too.
	let sessionDraft = Boolean( sessionPicked?.draft );
	if ( sessionId === answer?.session ) {
		sessionDraft = Boolean( answer?.session_draft );
	} else if ( sessionId === startIn?.id ) {
		sessionDraft = startIn.draft;
	}
	// As the when line names it: none, or not yet read.
	let shownSession = null;
	if ( sessionId ) {
		shownSession =
			undefined === sessionTitle
				? undefined
				: { title: sessionTitle, draft: sessionDraft };
	}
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

	// Files added with the + tile or dropped: once one is in, the catch is read again for it and
	// for what a photo filled in, keeping what the angler typed.
	const answerNow = useRef( answer );
	answerNow.current = answer;
	const reads = useRef( 0 );
	const uploads = useUploads(
		catchId,
		settings.uploadsUrl,
		async ( item, forCatch ) => {
			const asked = ++reads.current;
			try {
				const read = await server.readCatch( forCatch );
				const before = answerNow.current;
				if (
					asked !== reads.current ||
					forCatch !== shownCatch.current ||
					before?.id !== forCatch
				) {
					return;
				}
				const was = formOf( before, settings );
				const is = formOf( read, settings );
				answerNow.current = read;
				setAnswer( read );
				setForm( ( now ) => now && withFilesAdded( was, now, is ) );
				setStart( ( now ) => now && withFilesAdded( was, now, is ) );
			} catch ( error ) {
				setFailure(
					sprintf(
						/* translators: %s: why, as the site says it. */
						__( 'The catch couldn’t be read again: %s', 'creel' ),
						error?.message ||
							__( 'The site didn’t answer.', 'creel' )
					)
				);
			}
		}
	);
	// The catch isn't saved while files are on their way, as its order would leave them out.
	const held = busy || uploads.underway;
	// The species box of a catch opened from the keyboard takes the focus, once that catch is read:
	// until then, the catch before is still shown.
	const shownIsOpened = Boolean( form ) && answer?.id === catchId;
	useEffect( () => {
		if ( shownIsOpened && focusSpecies.current ) {
			focusSpecies.current = false;
			speciesBox.current?.focus();
		}
	}, [ shownIsOpened ] );

	// In the catch editor, the catch Add New made takes its own address once it's saved.
	useEditAddress( {
		status: answer?.status,
		editUrl: settings.editUrl,
		id: catchId,
		on: Boolean( bar ),
	} );
	useLeaveWarning( edited || uploads.underway, leaving );

	// A change that comes in while the catch opens again has no form to change. Another species
	// unticks Personal best (see withSpecies()).
	const set = ( change ) =>
		setForm(
			( now ) =>
				now && {
					...( 'species' in change
						? withSpecies( now, change.species )
						: now ),
					...change,
				}
		);

	/**
	 * Saves the changes, with more fields if given, such as a status.
	 *
	 * @param {Object} [more] More fields to send.
	 * @return {Promise<boolean>} Whether the catch is saved.
	 */
	const save = async ( more = {} ) => {
		// One save at a time: a second waits for the angler to ask again. Files on their way come first.
		if ( saving.current || uploads.underway ) {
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
		const [ notACondition ] = badCorrections( form.corrections );
		if ( notACondition ) {
			// The Conditions box is in More, so More opens to show the field.
			toggleMore( true );
			setFailure(
				sprintf(
					/* translators: %s: a condition, such as Air temperature. */
					__(
						'%s: type a number, or empty the field to keep creel’s value.',
						'creel'
					),
					fieldLabel( notACondition )
				)
			);
			return false;
		}
		if ( ! dirty && ! Object.keys( more ).length ) {
			return true;
		}
		saving.current = true;
		setBusy( true );
		setFailure( '' );
		setNotice( '' );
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
			sessionDraft && ! keptDrafts.has( sessionId ) ? sessionId : 0;
		const saved = await save( { status: 'publish' } );
		if ( saved && bar ) {
			setNotice( __( 'Catch published.', 'creel' ) );
		}
		if ( ! saved || ! session ) {
			return;
		}
		// Held like a save, so the angler stays on the catch until the session is done.
		saving.current = true;
		setBusy( true );
		try {
			await server.publishSession( session );
			setAnswer( ( now ) => ( { ...now, session_draft: false } ) );
			// The Fishing session list no longer marks it a draft.
			const unmarked = ( listed ) =>
				listed?.map( ( each ) =>
					each.id === session ? { ...each, draft: false } : each
				);
			setMadeSessions( unmarked );
			setSessionChoices( unmarked );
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
	 * The catch editor's actions, besides Publish: Save draft, Update, Switch to draft, Feature and
	 * Move to Trash.
	 */
	const saveDraft = async () => {
		if ( await save( { status: 'draft' } ) ) {
			setNotice( __( 'Draft saved.', 'creel' ) );
		}
	};
	const update = async () => {
		if ( await save() ) {
			setNotice( __( 'Catch updated.', 'creel' ) );
		}
	};
	const switchToDraft = async () => {
		if ( await save( { status: 'draft' } ) ) {
			setNotice(
				__( 'Switched to draft: visitors no longer see it.', 'creel' )
			);
		}
	};
	/**
	 * Makes one of the catch editor's own calls to the site, held like a save.
	 *
	 * @param {() => Promise<void>} call The call.
	 */
	const holding = async ( call ) => {
		if ( saving.current ) {
			return;
		}
		saving.current = true;
		setBusy( true );
		setFailure( '' );
		setNotice( '' );
		try {
			await call();
		} catch ( error ) {
			setFailure(
				error?.message || __( 'The site didn’t answer.', 'creel' )
			);
		} finally {
			saving.current = false;
			setBusy( false );
		}
	};
	// Featuring is saved at once, apart from what else is still to be saved.
	const feature = () =>
		holding( async () => {
			const saved = await server.saveCatch( catchId, {
				featured: ! answer.featured,
			} );
			setAnswer( ( now ) => ( { ...now, featured: saved.featured } ) );
			setNotice(
				saved.featured
					? __(
							'Featured: it’s shown wherever featured catches are.',
							'creel'
						)
					: __( 'No longer featured.', 'creel' )
			);
		} );
	// The catch goes to the Trash, changes not saved and all, and All Catches says so, with Undo.
	const trash = () =>
		holding( async () => {
			await server.trashCatch( catchId );
			leaving.current = true;
			window.location.assign(
				`${ settings.listUrl }&trashed=1&ids=${ catchId }`
			);
		} );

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
				'video' === file.kind
					? __(
							'Remove this video from the catch? It will be deleted for good.',
							'creel'
						)
					: __(
							'Remove this photo from the catch? It will be deleted for good.',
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
				'video' === file.kind
					? sprintf(
							/* translators: %s: why, as the site says it. */
							__( 'The video couldn’t be removed: %s', 'creel' ),
							error?.message ?? ''
						)
					: sprintf(
							/* translators: %s: why, as the site says it. */
							__( 'The photo couldn’t be removed: %s', 'creel' ),
							error?.message ?? ''
						)
			);
		}
	};
	const makePoster = async ( file, time, frame ) => {
		const made = await server.makePoster( file.id, time, frame );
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

	// Reads every fishing session for the Fishing session field, once; again only if that failed.
	const readSessionChoices = () => {
		if ( choicesAsked.current ) {
			return;
		}
		choicesAsked.current = true;
		server.sessionsToPick().then( setSessionChoices, () => {
			// Without them, only the catch's own session is offered, until the fields open again.
			choicesAsked.current = false;
		} );
	};

	/**
	 * New…: makes a draft fishing session at once, and picks it for the catch, which joins it once
	 * saved. A session whose catch is never saved stays an empty draft.
	 *
	 * @param {import('./new-session').NewSession} typed What New… was typed.
	 */
	const makeSession = async ( typed ) => {
		const forCatch = catchId;
		const made = await server.makeSession( typed );
		setMadeSessions( ( now ) => [
			{ id: made.id, title: made.title, draft: true },
			...now,
		] );
		if ( shownCatch.current === forCatch ) {
			set( { session: made.id } );
			setJustMade( { catch: forCatch, session: made.id } );
		}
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
		: { position: false };
	const imperial = 'imperial' === settings.units;
	const speciesName =
		( mine ?? [] ).find( ( species ) => species.id === form?.species )
			?.name ?? '';
	// The species' formula's estimate of the size not typed, greyed in its empty field.
	const estimates = form
		? estimatesShown(
				( mine ?? [] ).find(
					( species ) => species.id === form.species
				)?.size_formula ?? null,
				form,
				settings.units
			)
		: { length: '', weight: '' };
	const inMore = [
		__( 'Notes', 'creel' ),
		__( 'private note', 'creel' ),
		__( 'privacy level', 'creel' ),
		__( 'title', 'creel' ),
		__( 'conditions', 'creel' ),
		...( broughtOut.position || ! settings.seesPositions
			? []
			: [ __( 'position', 'creel' ) ] ),
		__( 'comments', 'creel' ),
	];

	// Publishing the catch offers to publish its fishing session too while that's a draft.
	const sessionTick =
		answer && ! published && sessionDraft ? (
			<span className="creel-import-with-session">
				<input
					type="checkbox"
					id={ sessionBoxId }
					checked={ ! keptDrafts.has( sessionId ) }
					disabled={ held }
					onChange={ ( event ) =>
						setKeptDrafts(
							toggled(
								keptDrafts,
								sessionId,
								! event.target.checked
							)
						)
					}
				/>
				<label htmlFor={ sessionBoxId }>
					{ sessionTitle
						? sprintf(
								/* translators: %s: the fishing session's title, such as "Dec 11 · Mill Pond". */
								__(
									'Also publish its fishing session, %s',
									'creel'
								),
								sessionTitle
							)
						: __( 'Also publish its fishing session', 'creel' ) }
				</label>
			</span>
		) : null;

	return (
		<div className="creel-import-fill-in">
			{ bar &&
				bar( {
					answer,
					form,
					speciesName,
					busy: held,
					sessionTick,
					actions: {
						saveDraft,
						publish: published ? update : publish,
						feature,
						switchToDraft,
						trash,
					},
				} ) }
			{ ! bar && (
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
								<span
									id={ noteId }
									className="creel-import-needs"
								>
									{ 'species' === missing[ 0 ]
										? __( 'Needs a species', 'creel' )
										: __( 'Needs a date', 'creel' ) }
								</span>
							) }
							{ sessionTick }
							<Button
								variant="primary"
								disabled={ missing.length > 0 || held }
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
			) }
			{ notice && (
				<Notice
					status="success"
					onRemove={ () => setNotice( '' ) }
					politeness="polite"
				>
					{ notice }
				</Notice>
			) }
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
							postersInBrowser={ Boolean(
								settings.postersInBrowser
							) }
							uploads={ uploads }
						/>
						<WhenLine
							key={ catchId }
							form={ form }
							set={ set }
							session={ shownSession }
							choices={ sessionsOffered }
							onOpen={ readSessionChoices }
							startsOpen={ ! start?.date }
							hasFiles={ ( answer.files ?? [] ).length > 0 }
							locationHidden={ locationHidden( form, settings ) }
							onMakeSession={ makeSession }
							made={
								justMade?.catch === catchId &&
								justMade.session === sessionId &&
								sessionDraft
							}
							onKeyDown={ bar ? undefined : nextOnEnter }
						/>
					</div>
					<div
						className="creel-import-fill-form"
						onKeyDown={ bar ? undefined : nextOnEnter }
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
						<div className="creel-import-size-row">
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
								estimate={ estimates.length }
								invalid={ bad.includes( 'length' ) }
								onChange={ ( length ) => set( { length } ) }
								helpId={ `${ sizeHintId }-length` }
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
								estimate={ estimates.weight }
								invalid={ bad.includes( 'weight' ) }
								onChange={ ( weight ) => set( { weight } ) }
								helpId={
									imperial
										? `${ sizeHintId }-weight`
										: undefined
								}
							/>
							<KeptOrReleased
								value={ form.keptOrReleased }
								choices={ settings.keptOrReleased }
								onChange={ ( keptOrReleased ) =>
									set( { keptOrReleased } )
								}
							/>
						</div>
						<div className="creel-import-size-hints">
							<p
								id={ `${ sizeHintId }-length` }
								className="creel-import-hint"
							>
								{ __(
									'Length is total length: nose to the tip of the tail, with the lobes pinched together.',
									'creel'
								) }
							</p>
							{ imperial && (
								<p
									id={ `${ sizeHintId }-weight` }
									className="creel-import-hint"
								>
									{ __(
										'Weight in pounds, with decimals: 3.3 is 3 lb 5 oz.',
										'creel'
									) }
								</p>
							) }
						</div>
						<PersonalBestTick
							key={ `personal-best-${ catchId }` }
							shown={ tickShown(
								form,
								loaded,
								answer.personal_best
							) }
							speciesName={ speciesName }
							trophy={ settings.trophy ?? '' }
							disabled={ ! form.species }
							onChange={ ( personalBest ) =>
								set( { personalBest } )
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
							// Each catch's combo line starts shut.
							key={ catchId }
							form={ form }
							set={ set }
							onCombo={ ( combo ) =>
								set(
									comboChanges(
										combo,
										prefill?.recalled ?? [],
										settings.gear.combo
									)
								)
							}
							gear={ settings.gear }
							unoffered={ unofferedGear }
						/>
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
							<ConditionsBox
								// Each catch's box opens as text.
								key={ `conditions-${ catchId }` }
								conditions={ answer.conditions ?? {} }
								typed={ form.corrections }
								onChange={ ( corrections ) =>
									set( { corrections } )
								}
								site={ {
									units: settings.units,
									names: settings.conditionNames,
									locale:
										document.documentElement.lang ||
										undefined,
									hidden: waterHidden(
										form,
										loaded,
										answer.conditions,
										settings
									),
								} }
							/>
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
							<AllowComments
								value={ form.allowComments }
								onChange={ ( allowComments ) =>
									set( { allowComments } )
								}
							/>
						</details>
					</div>
				</div>
			) }
			{ ! bar && (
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
						disabled={ held || ( ! form && ! loadFailure ) }
						accessibleWhenDisabled
						onClick={ () => next() }
					>
						{ __( 'Next ›', 'creel' ) }
					</Button>
				</div>
			) }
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
 * @param {string}                  [props.estimate] The estimate it shows greyed while it's empty, such as ~3.25, or ''.
 * @param {(value: string) => void} props.onChange   Takes what's typed.
 * @param {string}                  [props.helpId]   The ID of what to type, if it needs saying, under the row.
 * @param {boolean}                 [props.invalid]  Whether what's typed isn't a number.
 * @param {Object}                  [props.inputRef] Takes the input, for the screen to focus.
 * @return {Element} The field.
 */
function NumberField( {
	label,
	value,
	estimate = '',
	onChange,
	helpId,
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
				placeholder={ estimate || undefined }
				aria-invalid={ invalid || undefined }
				aria-describedby={ helpId }
				onChange={ ( event ) => onChange( event.target.value ) }
			/>
		</div>
	);
}

/**
 * The location: one of the angler's, listed under the field as they type (combobox/), or a new
 * name, which adds a location. Pressing the field lists them all while it holds one of their
 * names. Enter with none chosen leaves the name as typed and means Next. A location filled in for
 * the catch says why.
 *
 * @param {Object}                                            props
 * @param {string}                                            props.value       The location's name, or ''.
 * @param {Array<{id: number, name: string}>}                 props.locations   The angler's locations.
 * @param {(name: string) => void}                            props.onChange    Takes the name typed.
 * @param {import('../location-picker/listing').Located|null} [props.suggested] The suggested location while it's shown, or null.
 * @return {Element} The field.
 */
export function LocationField( { value, locations, onChange, suggested } ) {
	const id = useId();

	return (
		<div className="creel-import-field">
			<label htmlFor={ id }>{ __( 'Location', 'creel' ) }</label>
			<Combobox
				id={ id }
				value={ value }
				onChange={ onChange }
				options={ ( browsing ) =>
					matching(
						locations,
						browsing &&
							locations.some(
								( located ) => located.name === value
							)
							? ''
							: value
					).map( ( located ) => ( {
						key: String( located.id ),
						name: located.name,
						label: located.name,
					} ) )
				}
				onPick={ ( option ) => onChange( option.name ) }
				// Not "Locations": the field is the one labelled Location.
				listLabel={ __( 'Suggestions', 'creel' ) }
				enterKeyHint="next"
				aria-describedby={ `${ id }-help ${ id }-suggestion` }
			/>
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
export function TextField( { label, help, value, onChange } ) {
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
 * Allow comments: whether visitors may comment on the catch, or the fishing session. Settings ›
 * Discussion still closes comments on old posts, whatever this says.
 *
 * @param {Object}                   props
 * @param {boolean}                  props.value    Whether they may.
 * @param {(value: boolean) => void} props.onChange Takes the tick.
 * @return {Element} The field.
 */
export function AllowComments( { value, onChange } ) {
	const id = useId();

	return (
		<div className="creel-import-field creel-import-tick">
			<input
				id={ id }
				type="checkbox"
				checked={ value }
				onChange={ ( event ) => onChange( event.target.checked ) }
			/>
			<label htmlFor={ id }>{ __( 'Allow comments', 'creel' ) }</label>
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
