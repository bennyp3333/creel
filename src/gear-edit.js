/**
 * A gear item's edit screen (Gear_Edit_Screen): the Kind box shows only the fields of the kind
 * picked, and the Shop links box adds and removes links and ticks "Affiliate link" as a new
 * link's address is typed (see gear-edit/affiliate.js). Without this script every field shows, and
 * the form holds one empty link to fill in.
 *
 * License: GPL-2.0-or-later
 */
import { __, sprintf } from '@wordpress/i18n';

import { affiliateDefault, lastTickedByShop } from './gear-edit/affiliate';

const kinds = document.querySelectorAll( 'input[name="creel_gear_kind"]' );
const box = document.querySelector( '.creel-shop-links-box' );

/**
 * Shows the fields of the kind picked, and hides the others.
 */
const showFieldsOfKind = () => {
	const picked = [ ...kinds ].find( ( kind ) => kind.checked )?.value;
	for ( const field of document.querySelectorAll( '[data-creel-kind]' ) ) {
		field.hidden = field.dataset.creelKind !== picked;
	}
};

if ( kinds.length ) {
	for ( const kind of kinds ) {
		kind.addEventListener( 'change', showFieldsOfKind );
	}
	showFieldsOfKind();
}

if ( box ) {
	const shopsSaved = JSON.parse( box.dataset.lastTicked || '[]' );
	const rows = () => [ ...box.querySelectorAll( '.creel-shop-link' ) ];
	const part = ( row, name ) =>
		row.querySelector( `.creel-shop-link-${ name }` );
	// The next new link's place in the form's names: after every link drawn.
	let next =
		Math.max(
			-1,
			...rows().map( ( row ) =>
				Number(
					/\[(\d+)\]/.exec( part( row, 'shop' ).name )?.[ 1 ] ?? -1
				)
			)
		) + 1;

	/**
	 * Numbers the links for screen readers, in order.
	 */
	const number = () => {
		rows().forEach( ( row, index ) => {
			row.querySelector( 'legend' ).textContent = sprintf(
				/* translators: %d: a shop link's place in the list, such as 2. */
				__( 'Shop link %d', 'creel' ),
				index + 1
			);
		} );
	};

	/**
	 * Empties a link's fields, so its tick follows what's typed again.
	 *
	 * @param {HTMLElement} row The link's fields.
	 */
	const empty = ( row ) => {
		for ( const field of row.querySelectorAll( 'input' ) ) {
			if ( 'checkbox' === field.type ) {
				field.checked = false;
			} else {
				field.value = '';
			}
		}
		delete row.dataset.decided;
		delete row.dataset.saved;
	};

	// A saved link keeps the tick it was saved with (affiliateDefault()).
	for ( const row of rows() ) {
		if ( '' !== part( row, 'address' ).value.trim() ) {
			row.dataset.saved = part( row, 'affiliate' ).checked ? '1' : '';
		}
	}

	/**
	 * Ticks a link's Affiliate link box as its address or shop is typed, until the angler ticks or
	 * unticks it: the other links on this screen count as later than the saved ones.
	 *
	 * @param {HTMLElement} row The link's fields.
	 */
	const setDefault = ( row ) => {
		if ( row.dataset.decided ) {
			return;
		}
		const others = rows()
			.filter(
				( other ) =>
					other !== row &&
					'' !== part( other, 'address' ).value.trim()
			)
			.map( ( other ) => ( {
				shop: part( other, 'shop' ).value,
				affiliate: part( other, 'affiliate' ).checked,
			} ) );
		part( row, 'affiliate' ).checked = affiliateDefault(
			{
				address: part( row, 'address' ).value,
				shop: part( row, 'shop' ).value,
				saved:
					undefined === row.dataset.saved
						? undefined
						: '1' === row.dataset.saved,
			},
			lastTickedByShop( [ ...shopsSaved, ...others ] )
		);
	};

	box.addEventListener( 'input', ( event ) => {
		const row = event.target.closest( '.creel-shop-link' );
		if (
			row &&
			( event.target.matches( '.creel-shop-link-address' ) ||
				event.target.matches( '.creel-shop-link-shop' ) )
		) {
			setDefault( row );
		}
	} );

	box.addEventListener( 'change', ( event ) => {
		if ( event.target.matches( '.creel-shop-link-affiliate' ) ) {
			event.target.closest( '.creel-shop-link' ).dataset.decided = '1';
		}
	} );

	box.addEventListener( 'click', ( event ) => {
		if ( event.target.matches( '.creel-shop-link-add' ) ) {
			const last = rows().at( -1 );
			const row = last.cloneNode( true );
			empty( row );
			for ( const field of row.querySelectorAll( 'input' ) ) {
				field.name = field.name.replace( /\[\d+\]/, `[${ next }]` );
				field.id = field.id.replace( /-\d+-/, `-${ next }-` );
			}
			for ( const label of row.querySelectorAll( 'label[for]' ) ) {
				label.htmlFor = label.htmlFor.replace( /-\d+-/, `-${ next }-` );
			}
			next++;
			last.after( row );
			number();
			part( row, 'shop' ).focus();
			return;
		}

		if ( event.target.matches( '.creel-shop-link-remove' ) ) {
			const row = event.target.closest( '.creel-shop-link' );
			if ( rows().length > 1 ) {
				row.remove();
				number();
				box.querySelector( '.creel-shop-link-add' ).focus();
			} else {
				// The last link is emptied instead, so there's still one to fill in.
				empty( row );
				part( row, 'shop' ).focus();
			}
		}
	} );
}
