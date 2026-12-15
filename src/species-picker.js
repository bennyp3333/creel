/**
 * The species picker in a catch's Details box: the angler's recent species as chips over a search
 * box. Typing searches the angler's species and the species list in the browser (search.js), and
 * picking a list fish, or "Add "…" as a new species", adds the species through creel's route. The
 * form sends the species picked by its ID, with its name. Without this script the field still
 * offers the angler's species as they type, and takes a name.
 *
 * Each pick is told to the page as a creel-species-picked event on the picker, so another screen
 * can use the picker: Catches › Species adds species with it (species-screen.js).
 *
 * License: GPL-2.0-or-later
 */
import { __, sprintf } from '@wordpress/i18n';
import { createSearch } from './species-picker/search';
import {
	addSpecies,
	fetchMine,
	loadSpeciesList,
	recentSpecies,
	CHIPS,
} from './species-picker/sources';
import './species-picker.css';

/**
 * How many suggestions are shown at a time.
 */
const SUGGESTIONS = 8;

const picker = document.querySelector( '.creel-species' );
const field = document.getElementById( 'creel-species' );
const pickedId = document.getElementById( 'creel-species-id' );

if ( picker && field && pickedId ) {
	fetchMine().then(
		( mine ) => setUpPicker( mine ),
		// The field stays as the server drew it: it still takes a name.
		() => {}
	);
}

/**
 * Turns the field into the picker.
 *
 * @param {import('./species-picker/search').Species[]} mine The angler's species.
 */
function setUpPicker( mine ) {
	let fish = [];
	// Until the species list is in, a name typed may be a fish on it, so isn't offered as new.
	let listLoading = true;
	let search = createSearch( { fish, mine } );
	let shown = [];
	let active = -1;
	let busy = false;

	const chips = document.createElement( 'div' );
	chips.className = 'creel-species-chips';
	chips.setAttribute( 'role', 'group' );
	chips.setAttribute( 'aria-label', __( 'Recent species', 'creel' ) );

	const listbox = document.createElement( 'ul' );
	listbox.id = 'creel-species-suggestions';
	listbox.className = 'creel-species-suggestions';
	listbox.setAttribute( 'role', 'listbox' );
	listbox.setAttribute( 'aria-label', __( 'Species', 'creel' ) );
	listbox.hidden = true;

	const message = document.createElement( 'p' );
	message.className = 'creel-species-message';
	message.setAttribute( 'role', 'status' );

	const searchBox = document.createElement( 'div' );
	searchBox.className = 'creel-species-search';
	field.replaceWith( searchBox );
	searchBox.append( field, listbox );
	searchBox.before( chips );
	searchBox.after( message );

	// The script's list replaces the browser's.
	field.removeAttribute( 'list' );
	document.getElementById( 'creel-species-list' )?.remove();
	field.setAttribute( 'role', 'combobox' );
	field.setAttribute( 'aria-autocomplete', 'list' );
	field.setAttribute( 'aria-expanded', 'false' );
	field.setAttribute( 'aria-controls', listbox.id );
	field.placeholder = __( 'Search species…', 'creel' );

	/**
	 * Says something under the field, with a link if one is given.
	 *
	 * @param {string}                            text     What to say.
	 * @param {{name: string, link: string}|null} [linked] A species to link where its name appears.
	 */
	const say = ( text, linked = null ) => {
		message.replaceChildren();
		const at = linked?.link ? text.indexOf( linked.name ) : -1;
		if ( at < 0 ) {
			message.textContent = text;
			return;
		}
		const link = document.createElement( 'a' );
		link.href = linked.link;
		link.textContent = linked.name;
		message.append(
			text.slice( 0, at ),
			link,
			text.slice( at + linked.name.length )
		);
	};

	/**
	 * Shows the recent species as chips, the one picked pressed.
	 */
	const showChips = () => {
		chips.replaceChildren(
			...recentSpecies( mine, CHIPS ).map( ( species ) => {
				const chip = document.createElement( 'button' );
				chip.type = 'button';
				chip.className = 'creel-species-chip';
				chip.textContent = species.name;
				chip.setAttribute(
					'aria-pressed',
					String( String( species.id ) === pickedId.value )
				);
				chip.addEventListener( 'click', () =>
					pick( {
						kind: 'mine',
						species: species.id,
						name: species.name,
					} )
				);
				return chip;
			} )
		);
		chips.hidden = ! chips.childElementCount;
	};

	/**
	 * Closes the suggestions.
	 */
	const close = () => {
		listbox.hidden = true;
		field.setAttribute( 'aria-expanded', 'false' );
		field.removeAttribute( 'aria-activedescendant' );
		active = -1;
	};

	/**
	 * Marks a suggestion as the one Enter picks.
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

	/**
	 * Shows the suggestions for what the field holds, and "Add "…" as a new species" when nothing
	 * matches exactly, once the species list is in (or couldn't be loaded).
	 */
	const suggest = () => {
		const found = search( field.value );
		shown = found.suggestions.slice( 0, SUGGESTIONS );
		if ( null !== found.addable && ! listLoading ) {
			shown.push( { kind: 'add', name: found.addable } );
		}

		listbox.replaceChildren(
			...shown.map( ( suggestion, index ) => {
				const option = document.createElement( 'li' );
				option.id = `creel-species-suggestion-${ index }`;
				option.className = 'creel-species-suggestion';
				option.setAttribute( 'role', 'option' );
				option.setAttribute( 'aria-selected', 'false' );
				if ( 'add' === suggestion.kind ) {
					option.classList.add( 'is-add' );
					option.textContent = sprintf(
						/* translators: %s: a species' name, as the angler typed it. */
						__( 'Add “%s” as a new species', 'creel' ),
						suggestion.name
					);
				} else {
					const name = document.createElement( 'span' );
					name.className = 'creel-species-name';
					name.textContent = suggestion.name;
					option.append( name );
					if (
						suggestion.scientific &&
						suggestion.scientific !== suggestion.name
					) {
						const scientific = document.createElement( 'i' );
						scientific.className = 'creel-species-scientific';
						scientific.textContent = suggestion.scientific;
						option.append( ' ', scientific );
					}
				}
				// Picked before the field loses focus.
				option.addEventListener( 'mousedown', ( event ) => {
					event.preventDefault();
					pick( suggestion );
				} );
				return option;
			} )
		);

		listbox.hidden = ! shown.length;
		field.setAttribute( 'aria-expanded', String( ! listbox.hidden ) );
		activate( -1 );
	};

	/**
	 * Makes a species the one picked, and tells the page.
	 *
	 * @param {number}  id    Its term ID.
	 * @param {string}  name  Its name.
	 * @param {boolean} added Whether it was just added.
	 */
	const choose = ( id, name, added ) => {
		field.value = name;
		pickedId.value = String( id );
		say( '' );
		close();
		showChips();
		picker.dispatchEvent(
			new CustomEvent( 'creel-species-picked', {
				detail: { id, name, added, say },
			} )
		);
	};

	/**
	 * Picks a suggestion or a chip: one of the angler's species, or a list fish or a new name,
	 * which are added as species first.
	 *
	 * @param {Object} suggestion The suggestion.
	 */
	const pick = async ( suggestion ) => {
		if ( busy ) {
			return;
		}
		if ( 'mine' === suggestion.kind ) {
			choose( suggestion.species, suggestion.name, false );
			return;
		}

		busy = true;
		field.setAttribute( 'aria-busy', 'true' );
		close();
		say( __( 'Adding the species…', 'creel' ) );
		try {
			const added = await addSpecies(
				'list' === suggestion.kind
					? { list_fish: suggestion.fish }
					: { name: suggestion.name }
			);
			mine = [ ...mine, added ];
			search = createSearch( { fish, mine } );
			choose( added.id, added.name, true );
		} catch ( error ) {
			say(
				error?.message ??
					__( "The species couldn't be added.", 'creel' ),
				error?.data?.species ?? null
			);
		} finally {
			busy = false;
			field.removeAttribute( 'aria-busy' );
		}
	};

	/**
	 * Suggests again for what the field holds, if the angler is typing in it.
	 */
	const suggestAgain = () => {
		if (
			field.ownerDocument.activeElement === field &&
			field.value.trim()
		) {
			suggest();
		}
	};

	/**
	 * Downloads the species list, once, and searches it from then on.
	 */
	const loadList = () => {
		loadSpeciesList( picker.dataset.list ).then(
			( listed ) => {
				fish = listed;
				listLoading = false;
				search = createSearch( { fish, mine } );
				suggestAgain();
			},
			() => {
				listLoading = false;
				say(
					__(
						"The species list couldn't be loaded, so only your own species are suggested.",
						'creel'
					)
				);
				suggestAgain();
			}
		);
	};

	field.addEventListener( 'focus', loadList, { once: true } );
	field.addEventListener( 'input', () => {
		// A name typed over the one picked is sent as typed.
		pickedId.value = '';
		showChips();
		say( '' );
		suggest();
	} );
	field.addEventListener( 'blur', close );
	field.addEventListener( 'keydown', ( event ) => {
		if ( 'ArrowDown' === event.key || 'ArrowUp' === event.key ) {
			event.preventDefault();
			if ( listbox.hidden ) {
				suggest();
			}
			if ( shown.length ) {
				// Round from the last suggestion to the first, and back.
				const last = shown.length - 1;
				if ( 'ArrowDown' === event.key ) {
					activate( active >= last ? 0 : active + 1 );
				} else {
					activate( active <= 0 ? last : active - 1 );
				}
			}
		} else if (
			'Enter' === event.key &&
			! listbox.hidden &&
			shown.length
		) {
			// The top match, or the one chosen with the arrow keys, rather than sending the form.
			event.preventDefault();
			pick( shown[ Math.max( active, 0 ) ] );
		} else if ( 'Escape' === event.key && ! listbox.hidden ) {
			event.preventDefault();
			close();
		}
	} );

	showChips();
}
