/**
 * Catches › Species. On the list, "Add species" is Fill in's species field
 * (photo-import/species-field.js): picking a fish on the species list, or "Add "…" as a new
 * species", adds the species, and the list loads again, saying so; picking one of the angler's own
 * species says it's already there, with a link to it. Without this script the form adds a species
 * by the name typed. On a species' edit screen, Set photo opens WordPress's Media Library window,
 * to upload a photo or pick one, and Remove photo takes it off. The form saves the photo picked.
 * Uploads there carry the row's data-upload-arg field, which marks them as species photos, private
 * until a species the public sees has them.
 *
 * License: GPL-2.0-or-later
 */
import { createRoot, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { SpeciesField } from './photo-import/species-field';
import { fetchMine } from './species-picker/sources';
import './species-screen.css';

const adding = document.querySelector( '.creel-add-species .creel-species' );
const field = adding?.querySelector( '.creel-species-field' );
if ( adding && field ) {
	createRoot( field ).render(
		<AddSpecies
			listUrl={ adding.dataset.list }
			addedUrl={ adding.dataset.added }
			addedArg={ adding.dataset.addedArg }
			editUrl={ adding.dataset.edit }
		/>
	);
	// The field adds species itself: Enter picks a suggestion instead of sending the form.
	adding
		.closest( 'form' )
		?.addEventListener( 'submit', ( event ) => event.preventDefault() );
}

/**
 * Add species: the species field, and what it says of one of the angler's own species picked.
 *
 * @param {Object} props
 * @param {string} props.listUrl  The species list's address.
 * @param {string} props.addedUrl The list's address, to load again once a species is added.
 * @param {string} props.addedArg The argument that names the species added there.
 * @param {string} props.editUrl  A species' edit screen, wanting its tag_ID.
 * @return {Element} The field.
 */
function AddSpecies( { listUrl, addedUrl, addedArg, editUrl } ) {
	const [ mine, setMine ] = useState( null );
	const [ picked, setPicked ] = useState( 0 );

	useEffect( () => {
		fetchMine().then( setMine, () => setMine( [] ) );
	}, [] );

	const pick = ( id, { added = false } = {} ) => {
		if ( added ) {
			// The list again, with the argument that names the species added.
			const list = new URL( addedUrl );
			list.searchParams.set( addedArg, String( id ) );
			window.location.assign( list.href );
			return;
		}
		setPicked( id );
	};

	const name =
		( mine ?? [] ).find( ( species ) => species.id === picked )?.name ?? '';
	const edit = new URL( editUrl );
	edit.searchParams.set( 'tag_ID', String( picked ) );
	const said = sprintf(
		/* translators: %s: the name of one of the angler's species. */
		__( '%s is already one of your species.', 'creel' ),
		name
	);
	const at = said.indexOf( name );

	return (
		<>
			<SpeciesField
				value={ picked }
				onChange={ pick }
				mine={ mine }
				setMine={ setMine }
				listUrl={ listUrl }
				onDone={ () => {} }
				helpId="creel-species-help"
			/>
			<p className="creel-species-message" role="status">
				{ picked > 0 && name && (
					<>
						{ said.slice( 0, at ) }
						<a href={ edit.href }>{ name }</a>
						{ said.slice( at + name.length ) }
					</>
				) }
			</p>
		</>
	);
}

const photo = document.querySelector( '.creel-species-photo' );
if ( photo ) {
	const input = photo.querySelector( 'input[type="hidden"]' );
	const preview = photo.querySelector( '.creel-species-photo-preview' );
	const set = photo.querySelector( '.creel-set-photo' );
	const remove = photo.querySelector( '.creel-remove-photo' );
	let frame = null;

	/**
	 * Shows a photo as the one picked, or none.
	 *
	 * @param {Object|null} picked The photo, as the Media Library gives it, or null for none.
	 */
	const show = ( picked ) => {
		input.value = picked ? String( picked.id ) : '0';
		if ( picked ) {
			const image = document.createElement( 'img' );
			image.src = picked.sizes?.medium?.url ?? picked.url;
			image.alt = '';
			preview.replaceChildren( image );
		} else {
			preview.replaceChildren();
		}
		set.textContent = picked
			? __( 'Replace photo', 'creel' )
			: __( 'Set photo', 'creel' );
		remove.hidden = ! picked;
	};

	set.addEventListener( 'click', () => {
		if ( ! frame ) {
			frame = window.wp.media( {
				title: __( 'Species photo', 'creel' ),
				library: { type: 'image' },
				button: { text: __( 'Use as photo', 'creel' ) },
				multiple: false,
			} );
			// Set before the window first opens, which is when its uploader starts.
			frame.uploader.options.uploader.params[ photo.dataset.uploadArg ] =
				'1';
			frame.on( 'select', () =>
				show( frame.state().get( 'selection' ).first().toJSON() )
			);
		}
		frame.open();
	} );
	remove.addEventListener( 'click', () => show( null ) );
	// The page renders them disabled, so no press goes unanswered before now.
	set.disabled = false;
	remove.disabled = false;
}
