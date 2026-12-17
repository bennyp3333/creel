/**
 * The list of locations under a location field, in place of the browser's own suggestions for a
 * <datalist>, which phones show as autofill hints over the keyboard: the catch edit screen's Where
 * box (location-picker.js) and photo import's Fill in (photo-import/fill-in-screen.js) both use it.
 * Typing lists the locations whose name holds what's typed; pressing the field, or the down arrow,
 * lists them all while it holds one of their names. A location is picked with a click, a tap, or
 * the arrow keys and Enter. Enter with none chosen leaves the name as typed, a new location, and
 * keeps its own use (Next, in Fill in).
 *
 * License: GPL-2.0-or-later
 */
import { __ } from '@wordpress/i18n';
import { distanceLabel, listedLabel, matching } from './listing';
import './dropdown.css';

let made = 0;

/**
 * Lists locations under a field as it's typed in.
 *
 * @param {HTMLInputElement}                    field          The location field.
 * @param {HTMLElement}                         holder         Where the list goes: an empty element after the field,
 *                                                             inside an element of the creel-dropdown class around it.
 * @param {Object}                              options
 * @param {() => import('./listing').Located[]} options.listed The locations to offer, in order, as they are now.
 * @param {(name: string) => void}              options.onPick Takes the name of the location picked.
 * @return {() => void} Takes the list away, leaving the field as it was.
 */
export function listUnder( field, holder, { listed, onPick } ) {
	const locale = document.documentElement.lang || undefined;
	const listbox = document.createElement( 'ul' );
	listbox.id = `creel-dropdown-${ ++made }`;
	listbox.className = 'creel-dropdown-list';
	listbox.setAttribute( 'role', 'listbox' );
	// Not "Locations": the field is the one labelled Location.
	listbox.setAttribute( 'aria-label', __( 'Suggestions', 'creel' ) );
	listbox.hidden = true;
	holder.append( listbox );

	const list = field.getAttribute( 'list' );
	field.removeAttribute( 'list' );
	field.setAttribute( 'role', 'combobox' );
	field.setAttribute( 'aria-autocomplete', 'list' );
	field.setAttribute( 'aria-expanded', 'false' );
	field.setAttribute( 'aria-controls', listbox.id );

	let shown = [];
	let active = -1;

	const close = () => {
		listbox.hidden = true;
		field.setAttribute( 'aria-expanded', 'false' );
		field.removeAttribute( 'aria-activedescendant' );
		active = -1;
	};

	/**
	 * Marks a location as the one Enter picks.
	 *
	 * @param {number} index Its place, or -1 for none.
	 */
	const activate = ( index ) => {
		active = index;
		[ ...listbox.children ].forEach( ( option, at ) =>
			option.setAttribute( 'aria-selected', String( at === index ) )
		);
		if ( index < 0 ) {
			field.removeAttribute( 'aria-activedescendant' );
			return;
		}
		field.setAttribute(
			'aria-activedescendant',
			listbox.children[ index ].id
		);
		listbox.children[ index ].scrollIntoView( { block: 'nearest' } );
	};

	const pick = ( located ) => {
		onPick( located.name );
		close();
	};

	/**
	 * Lists the locations that match the field, or all of them.
	 *
	 * @param {boolean} all Whether to list them all while the field holds one of their names.
	 */
	const open = ( all ) => {
		const locations = listed();
		const typed =
			all && locations.some( ( located ) => located.name === field.value )
				? ''
				: field.value;
		shown = matching( locations, typed );
		if ( ! shown.length ) {
			close();
			return;
		}
		listbox.replaceChildren(
			...shown.map( ( located, index ) => {
				const option = document.createElement( 'li' );
				option.id = `${ listbox.id }-${ index }`;
				option.className = 'creel-dropdown-option';
				option.setAttribute( 'role', 'option' );
				option.setAttribute( 'aria-selected', 'false' );
				const name = document.createElement( 'span' );
				name.textContent = located.name;
				option.append( name );
				// A distance is null with no pin, and Fill in's locations have none.
				if ( null !== ( located.distance ?? null ) ) {
					option.setAttribute(
						'aria-label',
						listedLabel( located, locale )
					);
					const distance = document.createElement( 'span' );
					distance.className = 'creel-dropdown-detail';
					distance.textContent = distanceLabel(
						located.distance,
						locale
					);
					option.append( distance );
				}
				// Before the field loses focus to it.
				option.addEventListener( 'mousedown', ( event ) => {
					event.preventDefault();
					pick( located );
				} );
				return option;
			} )
		);
		active = -1;
		field.removeAttribute( 'aria-activedescendant' );
		listbox.style.width = `${ field.offsetWidth }px`;
		listbox.hidden = false;
		field.setAttribute( 'aria-expanded', 'true' );
	};

	const onInput = () => open( false );
	const onClick = () => ( listbox.hidden ? open( true ) : close() );
	const onKeyDown = ( event ) => {
		if ( event.isComposing ) {
			return;
		}
		if ( 'ArrowDown' === event.key || 'ArrowUp' === event.key ) {
			event.preventDefault();
			if ( listbox.hidden ) {
				open( true );
			}
			if ( shown.length && ! listbox.hidden ) {
				// Round from the last location to the first, and back.
				const last = shown.length - 1;
				if ( 'ArrowDown' === event.key ) {
					activate( active >= last ? 0 : active + 1 );
				} else {
					activate( active <= 0 ? last : active - 1 );
				}
			}
		} else if ( 'Enter' === event.key && ! listbox.hidden && active >= 0 ) {
			event.preventDefault();
			pick( shown[ active ] );
		} else if ( 'Escape' === event.key && ! listbox.hidden ) {
			event.preventDefault();
			close();
		}
	};

	field.addEventListener( 'input', onInput );
	field.addEventListener( 'click', onClick );
	field.addEventListener( 'keydown', onKeyDown );
	field.addEventListener( 'blur', close );

	return () => {
		field.removeEventListener( 'input', onInput );
		field.removeEventListener( 'click', onClick );
		field.removeEventListener( 'keydown', onKeyDown );
		field.removeEventListener( 'blur', close );
		for ( const name of [
			'role',
			'aria-autocomplete',
			'aria-expanded',
			'aria-controls',
			'aria-activedescendant',
		] ) {
			field.removeAttribute( name );
		}
		if ( list ) {
			field.setAttribute( 'list', list );
		}
		listbox.remove();
	};
}
