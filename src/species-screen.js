/**
 * Catches › Species. On the list, "Add species" is the species picker (species-picker.js): picking
 * a fish on the species list, or "Add "…" as a new species", adds the species, and the list loads
 * again, saying so; picking one of the angler's own species says it's already there, with a link
 * to it. On a species' edit screen, Set photo opens WordPress's Media Library window, to upload a
 * photo or pick one, and Remove photo takes it off. The form saves the photo picked. Uploads there
 * carry the row's data-upload-arg field, which marks them as species photos, private until a
 * species the public sees has them.
 *
 * License: GPL-2.0-or-later
 */
import { __, sprintf } from '@wordpress/i18n';
import './species-screen.css';

const picker = document.querySelector( '.creel-add-species .creel-species' );
if ( picker ) {
	picker.addEventListener( 'creel-species-picked', ( event ) => {
		const { id, name, added, say } = event.detail;
		if ( added ) {
			// The list again, with the argument that names the species added.
			const list = new URL( picker.dataset.added );
			list.searchParams.set( picker.dataset.addedArg, String( id ) );
			window.location.assign( list.href );
			return;
		}

		const edit = new URL( picker.dataset.edit );
		edit.searchParams.set( 'tag_ID', String( id ) );
		const text = sprintf(
			/* translators: %s: the name of one of the angler's species. */
			__( '%s is already one of your species.', 'creel' ),
			name
		);
		say( text, { name, link: edit.href } );
	} );

	// Once the picker is set up, it adds species itself: Enter picks a suggestion instead.
	picker.closest( 'form' )?.addEventListener( 'submit', ( event ) => {
		const field = document.getElementById( 'creel-species' );
		if ( 'combobox' === field?.getAttribute( 'role' ) ) {
			event.preventDefault();
		}
	} );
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
