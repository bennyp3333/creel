/**
 * The session editor, on Add New and Edit fishing session, under the session's bar (see
 * session-bar.js): the title and the story in a wide column, and the When, Where, Cover, Catches
 * and More boxes down the side, under them on a phone. It reads and saves the session through the
 * sessions route with creel's fields, and uploads a cover through creel's uploader.
 *
 * License: GPL-2.0-or-later
 */
import apiFetch from '@wordpress/api-fetch';
import { Notice, Spinner } from '@wordpress/components';
import {
	useEffect,
	useId,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { rebased } from '../photo-import/fill-in';
import { useEditAddress, useLeaveWarning } from '../photo-import/editor-page';
import { useUploads } from '../photo-import/fill-in-uploads';
import { PUBLISHED } from './bar';
import { SessionBar } from './session-bar';
import {
	CatchesBox,
	CoverBox,
	MoreBox,
	WhenBox,
	WhereBox,
} from './session-boxes';
import {
	madeTitle,
	sessionChangesOf,
	sessionFormOf,
	sessionTitle,
} from './session';
import { StoryEditor } from './story-editor';

/**
 * The story editor's text area.
 */
const STORY = 'creel-session-story';

/**
 * The session's address on the sessions route, in the edit context.
 *
 * @param {number} sessionId The session's ID.
 * @return {string} The path.
 */
const sessionPath = ( sessionId ) =>
	`/wp/v2/sessions/${ sessionId }?context=edit`;

/**
 * What the site said went wrong, or that it didn't answer.
 *
 * @param {Error} error The error.
 * @return {string} The message.
 */
const why = ( error ) =>
	error?.message || __( 'The site didn’t answer.', 'creel' );

/**
 * The session editor.
 *
 * @param {Object} props
 * @param {Object} props.settings What it needs to know, as Record_Editor_Screen prints it.
 * @return {Element} The editor.
 */
export function SessionEditor( { settings } ) {
	const sessionId = settings.session;
	const [ answer, setAnswer ] = useState( null );
	const [ form, setForm ] = useState( null );
	// The form as it was opened or last saved, which leaving the page is checked against.
	const [ start, setStart ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( '' );
	const [ failure, setFailure ] = useState( '' );
	const [ loadFailure, setLoadFailure ] = useState( '' );
	const [ attempt, setAttempt ] = useState( 0 );
	const saving = useRef( false );
	const leaving = useRef( false );
	const story = useRef();
	const site = {
		locations: settings.locations,
		newLocationsHidden: settings.newLocationsHidden,
		locale: document.documentElement.lang || undefined,
	};

	useEffect( () => {
		let current = true;
		setLoadFailure( '' );
		apiFetch( { path: sessionPath( sessionId ) } ).then(
			( read ) => {
				if ( current ) {
					const opened = sessionFormOf( read );
					setAnswer( read );
					setForm( opened );
					setStart( opened );
				}
			},
			( error ) => current && setLoadFailure( why( error ) )
		);

		return () => {
			current = false;
		};
	}, [ sessionId, attempt ] );

	// The cover is picked in its own box, so the story's Add Media window offers none.
	useEffect( () => {
		delete window.wp?.media?.view?.settings?.post?.featuredImageId;
	}, [] );

	const loaded = useMemo(
		() => ( answer ? sessionFormOf( answer ) : null ),
		[ answer ]
	);

	// A photo uploaded as the cover is picked once the session holds it, which is read again for
	// its picture, keeping what the angler typed.
	const uploads = useUploads(
		sessionId,
		settings.uploadsUrl,
		async ( item ) => {
			const photo = item.added?.attachment ?? item.existing?.attachment;
			try {
				const read = await apiFetch( {
					path: sessionPath( sessionId ),
				} );
				setAnswer( read );
				if ( photo ) {
					setForm( ( now ) => now && { ...now, cover: photo } );
				}
			} catch ( error ) {
				setFailure(
					sprintf(
						/* translators: %s: why, as the site says it. */
						__(
							'The fishing session couldn’t be read again: %s',
							'creel'
						),
						why( error )
					)
				);
			}
		}
	);
	const held = busy || uploads.underway;

	// The session Add New made takes its own address once it's saved, as WordPress gives it, so
	// going back to it, or reloading, opens it again.
	const status = answer?.status;
	useEditAddress( { status, editUrl: settings.editUrl, id: sessionId } );

	// Leaving the page with changes not saved, or a photo on its way, asks first.
	useLeaveWarning(
		( start &&
			form &&
			Object.keys( sessionChangesOf( start, form ) ).length > 0 ) ||
			uploads.underway,
		leaving
	);

	const set = ( change ) =>
		setForm( ( now ) => now && { ...now, ...change } );

	/**
	 * Saves the changes, with more fields if given, such as a status. The story is taken from its
	 * editor as it is now.
	 *
	 * @param {Object} [more] More fields to send.
	 * @return {Promise<boolean>} Whether the session is saved.
	 */
	const save = async ( more = {} ) => {
		// One save at a time: a second waits for the angler to ask again. A photo on its way comes first.
		if ( saving.current || uploads.underway || ! answer ) {
			return false;
		}
		const typed = story.current?.read();
		const sent =
			undefined === typed || typed === form.story
				? form
				: { ...form, story: typed };
		if ( sent !== form ) {
			set( { story: typed } );
		}
		const changes = { ...sessionChangesOf( loaded, sent ), ...more };
		if ( ! Object.keys( changes ).length ) {
			return true;
		}
		saving.current = true;
		setBusy( true );
		setFailure( '' );
		setNotice( '' );
		try {
			const saved = await apiFetch( {
				path: sessionPath( sessionId ),
				method: 'POST',
				data: changes,
			} );
			const savedForm = sessionFormOf( saved );
			setAnswer( saved );
			setStart( savedForm );
			setForm( ( now ) => rebased( sent, now, savedForm ) );

			return true;
		} catch ( error ) {
			setFailure( why( error ) );

			return false;
		} finally {
			saving.current = false;
			setBusy( false );
		}
	};

	/**
	 * Saves, then says so.
	 *
	 * @param {Object} more   More fields to send, such as a status.
	 * @param {string} saying What to say once it's saved.
	 */
	const saveSaying = async ( more, saying ) => {
		if ( await save( more ) ) {
			setNotice( saying );
		}
	};
	const published = PUBLISHED.includes( status );

	// The session goes to the Trash, changes not saved and all, and All Sessions says so, with Undo.
	const trash = async () => {
		if ( saving.current ) {
			return;
		}
		saving.current = true;
		setBusy( true );
		setFailure( '' );
		setNotice( '' );
		try {
			await apiFetch( {
				path: `/wp/v2/sessions/${ sessionId }?_fields=id,status`,
				method: 'DELETE',
			} );
			leaving.current = true;
			window.location.assign(
				`${ settings.listUrl }&trashed=1&ids=${ sessionId }`
			);
		} catch ( error ) {
			setFailure( why( error ) );
		} finally {
			saving.current = false;
			setBusy( false );
		}
	};

	// Add a catch opens Add New Catch in this session, which must be saved for that: a session not
	// saved yet is saved as a draft first.
	const addCatch = async ( event ) => {
		if ( 'auto-draft' !== status ) {
			return;
		}
		event.preventDefault();
		if ( await save( { status: 'draft' } ) ) {
			leaving.current = true;
			window.location.assign( settings.addCatchUrl );
		}
	};

	return (
		<div className="creel-session-editor">
			<SessionBar
				heading={
					// Add New's session, once saved, is at its Edit address.
					status && 'auto-draft' !== status
						? settings.editHeading
						: settings.heading
				}
				title={ form ? sessionTitle( form, site ) : '' }
				answer={ answer }
				form={ form }
				busy={ held }
				addNewUrl={ settings.addNewUrl }
				onSaveDraft={ () =>
					saveSaying(
						{ status: 'draft' },
						__( 'Draft saved.', 'creel' )
					)
				}
				onPublish={ () =>
					published
						? saveSaying(
								{},
								__( 'Fishing session updated.', 'creel' )
							)
						: saveSaying(
								{ status: 'publish' },
								__( 'Fishing session published.', 'creel' )
							)
				}
				onSwitchToDraft={ () =>
					saveSaying(
						{ status: 'draft' },
						__(
							'Switched to draft: visitors no longer see it.',
							'creel'
						)
					)
				}
				onTrash={ trash }
			/>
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
						__(
							'The fishing session couldn’t be opened: %s',
							'creel'
						),
						loadFailure
					) }
				</Notice>
			) }
			{ ! form && ! loadFailure && (
				<p className="creel-import-loading">
					<Spinner />{ ' ' }
					{ __( 'Opening the fishing session…', 'creel' ) }
				</p>
			) }
			{ form && (
				<div className="creel-session-columns">
					<div className="creel-session-main">
						<TitleField
							value={ form.title }
							made={ madeTitle( form, site ) }
							onChange={ ( title ) => set( { title } ) }
						/>
						<StoryEditor
							id={ STORY }
							initial={ form.story }
							height={
								window.matchMedia?.( '(min-width: 783px)' )
									.matches
									? 480
									: 320
							}
							onChange={ ( typed ) => set( { story: typed } ) }
							editorRef={ story }
						/>
					</div>
					<div className="creel-session-side">
						<WhenBox
							form={ form }
							set={ set }
							timeZone={ answer.time_zone }
							offsets={ settings.offsets }
						/>
						<WhereBox
							form={ form }
							set={ set }
							locations={ settings.locations }
						/>
						<CoverBox
							form={ form }
							set={ set }
							answer={ answer }
							uploads={ uploads }
						/>
						<CatchesBox
							catches={ answer.catches }
							addCatchUrl={ settings.addCatchUrl }
							onAddCatch={ addCatch }
						/>
						<MoreBox form={ form } set={ set } />
					</div>
				</div>
			) }
		</div>
	);
}

/**
 * The title: the angler's own, or empty for the one made from the location and date, which it
 * shows while it's empty.
 *
 * @param {Object}                  props
 * @param {string}                  props.value    The angler's title, or ''.
 * @param {string}                  props.made     The made title, or ''.
 * @param {(value: string) => void} props.onChange Takes what's typed.
 * @return {Element} The field.
 */
function TitleField( { value, made, onChange } ) {
	const id = useId();

	return (
		<div className="creel-import-field creel-session-title">
			<label htmlFor={ id } className="screen-reader-text">
				{ __( 'Title', 'creel' ) }
			</label>
			<input
				id={ id }
				type="text"
				autoComplete="off"
				value={ value }
				placeholder={
					made || __( 'Made from the location and date', 'creel' )
				}
				aria-describedby={ `${ id }-help` }
				onChange={ ( event ) => onChange( event.target.value ) }
			/>
			<p id={ `${ id }-help` } className="creel-import-hint">
				{ __(
					'Made from the location and date, and follows them. Type your own to keep it.',
					'creel'
				) }
			</p>
		</div>
	);
}
