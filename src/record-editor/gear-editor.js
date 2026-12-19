/**
 * The gear editor, on Add New and Edit gear item, under the item's bar (see gear-bar.js), in one
 * column: the kind, the photo beside the name and note, a bait's or tackle's type or a combo's
 * parts, and the shop links. It reads and saves the item through the gear route with creel's
 * fields; its photo is picked in WordPress's media window.
 *
 * License: GPL-2.0-or-later
 */
import apiFetch from '@wordpress/api-fetch';
import { Notice, Spinner } from '@wordpress/components';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { rebased } from '../photo-import/fill-in';
import { useEditAddress, useLeaveWarning } from '../photo-import/editor-page';
import { TextField } from '../photo-import/fill-in-screen';
import { PUBLISHED } from './bar';
import { GearBar } from './gear-bar';
import { gearChangesOf, gearFormOf, TYPED_KINDS } from './gear';
import {
	KindTiles,
	PartsFields,
	PhotoAndName,
	ShopLinks,
	TypeField,
} from './gear-sections';

/**
 * The item's address on the gear route, in the edit context.
 *
 * @param {number} gearId The item's ID.
 * @return {string} The path.
 */
const gearPath = ( gearId ) => `/wp/v2/gear/${ gearId }?context=edit`;

/**
 * What the site said went wrong, or that it didn't answer.
 *
 * @param {Error} error The error.
 * @return {string} The message.
 */
const why = ( error ) =>
	error?.message || __( 'The site didn’t answer.', 'creel' );

/**
 * The gear editor.
 *
 * @param {Object} props
 * @param {Object} props.settings What it needs to know, as Record_Editor_Screen prints it.
 * @return {Element} The editor.
 */
export function GearEditor( { settings } ) {
	const gearId = settings.gear;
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

	useEffect( () => {
		let current = true;
		setLoadFailure( '' );
		apiFetch( { path: gearPath( gearId ) } ).then(
			( read ) => {
				if ( current ) {
					const opened = gearFormOf( read );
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
	}, [ gearId, attempt ] );

	const loaded = useMemo(
		() => ( answer ? gearFormOf( answer ) : null ),
		[ answer ]
	);

	// The item Add New made takes its own address once it's saved, as WordPress gives it, so going
	// back to it, or reloading, opens it again.
	const status = answer?.status;
	useEditAddress( { status, editUrl: settings.editUrl, id: gearId } );

	// Leaving the page with changes not saved asks first.
	useLeaveWarning(
		Boolean(
			start &&
			form &&
			Object.keys( gearChangesOf( start, form ) ).length > 0
		),
		leaving
	);

	const set = ( change ) =>
		setForm( ( now ) => now && { ...now, ...change } );

	/**
	 * Saves the changes, with more fields if given, such as a status.
	 *
	 * @param {Object} [more] More fields to send.
	 * @return {Promise<boolean>} Whether the item is saved.
	 */
	const save = async ( more = {} ) => {
		// One save at a time: a second waits for the angler to ask again.
		if ( saving.current || ! answer ) {
			return false;
		}
		const sent = form;
		const changes = { ...gearChangesOf( loaded, sent ), ...more };
		if ( ! Object.keys( changes ).length ) {
			return true;
		}
		saving.current = true;
		setBusy( true );
		setFailure( '' );
		setNotice( '' );
		try {
			const saved = await apiFetch( {
				path: gearPath( gearId ),
				method: 'POST',
				data: changes,
			} );
			const savedForm = gearFormOf( saved );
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

	// The item goes to the Trash, changes not saved and all, and All Gear says so, with Undo.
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
				path: `/wp/v2/gear/${ gearId }?_fields=id,status`,
				method: 'DELETE',
			} );
			leaving.current = true;
			window.location.assign(
				`${ settings.listUrl }&trashed=1&ids=${ gearId }`
			);
		} catch ( error ) {
			setFailure( why( error ) );
		} finally {
			saving.current = false;
			setBusy( false );
		}
	};

	return (
		<div className="creel-gear-editor">
			<GearBar
				heading={
					// Add New's item, once saved, is at its Edit address.
					status && 'auto-draft' !== status
						? settings.editHeading
						: settings.heading
				}
				answer={ answer }
				form={ form }
				busy={ busy }
				addNewUrl={ settings.addNewUrl }
				gearPageUrl={ settings.gearPageUrl }
				onSaveDraft={ () =>
					saveSaying(
						{ status: 'draft' },
						__( 'Draft saved.', 'creel' )
					)
				}
				onPublish={ () =>
					published
						? saveSaying( {}, __( 'Gear item updated.', 'creel' ) )
						: saveSaying(
								{ status: 'publish' },
								__( 'Gear item published.', 'creel' )
							)
				}
				onRetire={ () =>
					answer.retired
						? saveSaying(
								{ retired: false },
								published
									? __(
											'Active again: it’s on the Gear page and in the pick lists.',
											'creel'
										)
									: __(
											'Active again: it’s in the pick lists.',
											'creel'
										)
							)
						: saveSaying(
								{ retired: true },
								__(
									'Retired: it’s gone from the Gear page and the pick lists, and stays on the catches made with it.',
									'creel'
								)
							)
				}
				onSwitchToDraft={ () =>
					saveSaying(
						{ status: 'draft' },
						__(
							'Switched to draft: it’s gone from the Gear page.',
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
						__( 'The gear item couldn’t be opened: %s', 'creel' ),
						loadFailure
					) }
				</Notice>
			) }
			{ ! form && ! loadFailure && (
				<p className="creel-import-loading">
					<Spinner /> { __( 'Opening the gear item…', 'creel' ) }
				</p>
			) }
			{ form && (
				<div className="creel-gear-column">
					<KindTiles
						kinds={ settings.kinds }
						value={ form.kind }
						onChange={ ( kind ) => set( { kind } ) }
					/>
					<PhotoAndName
						form={ form }
						set={ set }
						note={
							<TextField
								label={ __( 'Note', 'creel' ) }
								help={ __(
									'Shown with it on the Gear page, as plain text.',
									'creel'
								) }
								value={ form.note }
								onChange={ ( note ) => set( { note } ) }
							/>
						}
					/>
					{ TYPED_KINDS.includes( form.kind ) && (
						<TypeField
							kind={ form.kind }
							value={ form.types[ form.kind ] }
							types={ settings.types[ form.kind ] }
							onChange={ ( type ) =>
								set( {
									types: {
										...form.types,
										[ form.kind ]: type,
									},
								} )
							}
						/>
					) }
					{ 'combo' === form.kind && (
						<PartsFields
							value={ form.parts }
							parts={ settings.parts }
							onChange={ ( parts ) => set( { parts } ) }
						/>
					) }
					<ShopLinks
						links={ form.links }
						shops={ settings.shops }
						onChange={ ( links ) => set( { links } ) }
					/>
				</div>
			) }
		</div>
	);
}
