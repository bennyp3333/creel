/**
 * What the gear editor works out from its fields: the item's title as the bar shows it, whether
 * it can be published and what it needs, its fields as the form holds them and what a save sends
 * of them, the Affiliate link tick as a shop link is typed, and why Move to Trash is greyed out.
 *
 * It knows nothing of the page, so it's tested on its own.
 *
 * License: GPL-2.0-or-later
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { affiliateDefault, lastTickedByShop } from './affiliate';
import { PUBLISHED } from './bar';

/**
 * The kinds that have a type.
 */
export const TYPED_KINDS = [ 'bait', 'tackle' ];

/**
 * A shop link as the form holds it.
 *
 * @typedef {Object} GearLink
 * @property {string}  shop      The shop's name, as typed.
 * @property {string}  address   Its address, as typed.
 * @property {boolean} affiliate Whether Affiliate link is ticked.
 * @property {boolean} [saved]   The tick it was saved with, for a saved link.
 * @property {boolean} [decided] Whether the angler ticked or unticked it, which it then keeps.
 */

/**
 * The item's fields as the gear editor's form holds them.
 *
 * @typedef {Object} GearForm
 * @property {string}                         name  Its name.
 * @property {string}                         kind  Its kind, such as bait.
 * @property {{bait: string, tackle: string}} types A bait's type and a tackle item's, each as typed, so changing the kind back finds it.
 * @property {Object<string, number>}         parts A combo's parts by part (rod, reel, main_line, leader), each a gear item's ID or 0.
 * @property {string}                         note  Its note.
 * @property {{id: number, url: string}|null} photo Its photo, or null for none.
 * @property {GearLink[]}                     links Its shop links, in order, empty ones included.
 */

/**
 * The item's fields as the form holds them, from the item as the gear route gives it in the edit
 * context. The item Add New made has no name yet, whatever WordPress titled it.
 *
 * @param {Object} answer The item, as the route gives it.
 * @return {GearForm} The form.
 */
export function gearFormOf( answer ) {
	return {
		name: 'auto-draft' === answer.status ? '' : answer.title.raw,
		kind: answer.kind,
		types: Object.fromEntries(
			TYPED_KINDS.map( ( kind ) => [
				kind,
				kind === answer.kind ? answer.type : '',
			] )
		),
		parts: { ...answer.parts },
		note: answer.note,
		photo: answer.photo,
		links: answer.shop_links.map( ( link ) => ( {
			...link,
			saved: link.affiliate,
		} ) ),
	};
}

/**
 * What a save sends: the fields changed since the item was read, by the route's names. The type
 * goes only for a bait or tackle item, and the parts only for a combo; the site takes away what
 * another kind had.
 *
 * @param {GearForm} loaded The form as the item was read.
 * @param {GearForm} form   The form now.
 * @return {Object} The changes.
 */
export function gearChangesOf( loaded, form ) {
	const changes = {};
	const kindChanged = form.kind !== loaded.kind;
	if ( form.name !== loaded.name ) {
		changes.title = form.name;
	}
	if ( kindChanged ) {
		changes.kind = form.kind;
	}
	if (
		TYPED_KINDS.includes( form.kind ) &&
		( kindChanged || form.types[ form.kind ] !== loaded.types[ form.kind ] )
	) {
		changes.type = form.types[ form.kind ];
	}
	if (
		'combo' === form.kind &&
		( kindChanged ||
			JSON.stringify( form.parts ) !== JSON.stringify( loaded.parts ) )
	) {
		changes.parts = form.parts;
	}
	if ( form.note !== loaded.note ) {
		changes.note = form.note;
	}
	if ( ( form.photo?.id ?? 0 ) !== ( loaded.photo?.id ?? 0 ) ) {
		changes.featured_media = form.photo?.id ?? 0;
	}
	const links = filled( form.links );
	if (
		JSON.stringify( links ) !== JSON.stringify( filled( loaded.links ) )
	) {
		changes.shop_links = links;
	}

	return changes;
}

/**
 * The shop links a save sends: those with a shop or an address, as the route takes them.
 *
 * @param {GearLink[]} links The links in the form.
 * @return {Array<{shop: string, address: string, affiliate: boolean}>} The links.
 */
function filled( links ) {
	return links
		.filter( ( link ) => link.shop.trim() || link.address.trim() )
		.map( ( { shop, address, affiliate } ) => ( {
			shop,
			address,
			affiliate,
		} ) );
}

/**
 * The item's title as the bar shows it: its name, or "New gear item" until it has one.
 *
 * @param {GearForm} form The form.
 * @return {string} The title.
 */
export function gearTitle( form ) {
	return form.name.trim() || __( 'New gear item', 'creel' );
}

/**
 * Where publishing the item stands: whether it's published, which the bar's main button is
 * (Publish, or Update once it's published), and what it needs before that button works: a name.
 * The site won't save a published item without one either.
 *
 * @param {GearForm} form   The form.
 * @param {string}   status The item's status, as the route gives it.
 * @return {{published: boolean, button: string, needs: string}} Where it stands; needs is '' when
 *                                                               the button works.
 */
export function gearPublishing( form, status ) {
	const published = PUBLISHED.includes( status );

	return {
		published,
		button: published ? __( 'Update', 'creel' ) : __( 'Publish', 'creel' ),
		needs: form.name.trim() ? '' : __( 'Needs a name', 'creel' ),
	};
}

/**
 * The shop links once one of them is typed in. Its Affiliate link tick follows its shop and
 * address (see affiliateDefault()), the other links on the screen counting as later than the
 * saved ones, until the angler ticks or unticks it.
 *
 * @param {GearLink[]}                                links      The links.
 * @param {number}                                    index      The link typed in, by its place.
 * @param {Partial<GearLink>}                         change     What changed: its shop, address or tick.
 * @param {Array<{shop: string, affiliate: boolean}>} shopsSaved The shops linked to before, with whether the last link to each was ticked.
 * @return {GearLink[]} The links.
 */
export function linkTyped( links, index, change, shopsSaved ) {
	const ticked = 'affiliate' in change;
	const typed = {
		...links[ index ],
		...change,
		...( ticked ? { decided: true } : {} ),
	};
	if ( ! ticked && ! typed.decided ) {
		const others = links
			.filter(
				( other, place ) => place !== index && other.address.trim()
			)
			.map( ( { shop, affiliate } ) => ( { shop, affiliate } ) );
		typed.affiliate = affiliateDefault(
			typed,
			lastTickedByShop( [ ...shopsSaved, ...others ] )
		);
	}

	return links.map( ( link, place ) => ( place === index ? typed : link ) );
}

/**
 * Why Move to Trash is greyed out: catches use the item, which can only be retired.
 *
 * @param {number} catchesUsing How many catches use it.
 * @return {string} Why, or '' when it can go to the Trash.
 */
export function trashRefusal( catchesUsing ) {
	return catchesUsing
		? sprintf(
				/* translators: %d: how many catches use a gear item. */
				_n(
					'Used for %d catch: retire it instead',
					'Used for %d catches: retire it instead',
					catchesUsing,
					'creel'
				),
				catchesUsing
			)
		: '';
}
