/**
 * A catch's Gear box (Catch_Edit_Screen::render_gear_box()): picking a combo fills in its parts,
 * and for a combo used earlier in the catch's fishing session, the bait and tackle of its latest
 * catch there too (see gear-picker/combo-switch.js). Terminal tackle items are added and removed.
 * Without this script saving does the same for the fields left as they were, and the box holds one
 * empty tackle field to fill in. With it, the box tells the server so, which saves the box as it
 * shows (Catch_Edit_Screen::gear_changes()).
 *
 * License: GPL-2.0-or-later
 */
import { __, sprintf } from '@wordpress/i18n';

import { PARTS, gearForCombo, knowsCombo } from './gear-picker/combo-switch';

const box = document.querySelector( '.creel-gear' );

if ( box ) {
	const field = ( name ) =>
		box.querySelector( `input[name="creel_gear[${ name }]"]` );
	const tackle = box.querySelector( '.creel-gear-tackle' );
	const rows = () => [
		...tackle.querySelectorAll( '.creel-gear-tackle-item' ),
	];
	const input = ( row ) => row.querySelector( 'input' );
	const combo = field( 'combo' );
	const session = document.querySelector( 'select[name="creel_session"]' );

	// The fields as shown are the fields to save: the script fills in what a combo brings.
	box.querySelector( 'input[name="creel_gear[script]"]' ).value = '1';

	// The next new item's place in the form's names: after every item drawn.
	let next =
		Math.max(
			-1,
			...rows().map( ( row ) =>
				Number( /\[(\d+)\]$/.exec( input( row ).name )?.[ 1 ] ?? -1 )
			)
		) + 1;

	const drawn = {
		combo: combo.value,
		...Object.fromEntries(
			[ ...PARTS, 'bait' ].map( ( name ) => [
				name,
				field( name ).value,
			] )
		),
		tackle: rows()
			.map( ( row ) => input( row ).value )
			.filter( ( name ) => '' !== name.trim() ),
	};

	/**
	 * What the box knows, with the session picked now.
	 *
	 * @return {import('./gear-picker/combo-switch').GearBox} What it knows.
	 */
	const whatTheBoxKnows = () => ( {
		combos: JSON.parse( box.dataset.combos || '[]' ),
		recalled: JSON.parse(
			box.dataset.recalled || '{"session":0,"combos":[]}'
		),
		drawn,
		session: session ? session.value : null,
	} );

	/**
	 * Numbers the tackle items for screen readers, in order.
	 */
	const number = () => {
		rows().forEach( ( row, index ) => {
			row.querySelector( 'label' ).textContent = sprintf(
				/* translators: %d: a terminal tackle item's place in the list, such as 2. */
				__( 'Terminal tackle %d', 'creel' ),
				index + 1
			);
		} );
	};

	/**
	 * Adds an empty tackle item after the last.
	 *
	 * @return {HTMLElement} The item's field and its Remove button.
	 */
	const addRow = () => {
		const last = rows().at( -1 );
		const row = last.cloneNode( true );
		const added = input( row );
		added.value = '';
		added.name = added.name.replace( /\[\d+\]$/, `[${ next }]` );
		added.id = added.id.replace( /-\d+$/, `-${ next }` );
		row.querySelector( 'label' ).htmlFor = added.id;
		next++;
		last.after( row );
		number();

		return row;
	};

	/**
	 * Makes the tackle these items, with an empty one after them to fill in.
	 *
	 * @param {string[]} names The items' names.
	 */
	const setTackle = ( names ) => {
		while ( rows().length < names.length + 1 ) {
			addRow();
		}
		rows().forEach( ( row, index ) => {
			if ( index > names.length ) {
				row.remove();
			} else {
				input( row ).value = names[ index ] ?? '';
			}
		} );
		number();
	};

	/**
	 * Fills in what the combo brings.
	 */
	const fill = () => {
		for ( const [ name, value ] of Object.entries(
			gearForCombo( combo.value, whatTheBoxKnows() )
		) ) {
			if ( 'tackle' === name ) {
				setTackle( value );
			} else {
				field( name ).value = value;
			}
		}
	};

	// A combo picked from the list fills in at once; one typed, once it's left.
	combo.addEventListener( 'input', () => {
		if ( knowsCombo( combo.value, whatTheBoxKnows() ) ) {
			fill();
		}
	} );
	combo.addEventListener( 'change', fill );

	tackle.addEventListener( 'click', ( event ) => {
		if ( event.target.matches( '.creel-gear-tackle-add' ) ) {
			input( addRow() ).focus();
			return;
		}

		if ( event.target.matches( '.creel-gear-tackle-remove' ) ) {
			const row = event.target.closest( '.creel-gear-tackle-item' );
			if ( rows().length > 1 ) {
				row.remove();
				number();
				tackle.querySelector( '.creel-gear-tackle-add' ).focus();
			} else {
				// The last item is emptied instead, so there's still one to fill in.
				input( row ).value = '';
				input( row ).focus();
			}
		}
	} );
}
