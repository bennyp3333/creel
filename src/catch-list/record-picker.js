/**
 * A search box for one of the angler's catches, fishing sessions, gear, species or locations,
 * through WordPress's routes for creel's editors. Catches, sessions and gear that aren't published
 * can be picked too, and say so.
 *
 * License: GPL-2.0-or-later
 */
import apiFetch from '@wordpress/api-fetch';
import { ComboboxControl } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { recordLabel } from './picks';

/**
 * How long typing pauses before the search runs, in milliseconds.
 */
const PAUSE = 300;

/**
 * Every state a post may be in, the Trash included, which `status: 'any'` leaves out.
 */
const IN_ANY_STATE = 'publish,future,draft,pending,private,trash';

/**
 * A route's address with its query.
 *
 * @param {string}  route The route, such as /wp/v2/catches.
 * @param {boolean} posts Whether its records are posts, which may be unpublished, or terms.
 * @param {Object}  query What to ask for.
 * @return {string} The address, for apiFetch().
 */
function address( route, posts, query ) {
	const params = new URLSearchParams( {
		context: 'edit',
		_fields: posts ? 'id,title,status' : 'id,name',
		...( posts ? { status: 'any' } : {} ),
		...query,
	} );

	return `${ route }?${ params }`;
}

/**
 * Records of one type by ID, as they're read, in no set order, those in the Trash included.
 * Those not found, such as a catch deleted since it was picked, are missing.
 *
 * @param {string}   route The route, such as /wp/v2/catches.
 * @param {boolean}  posts Whether its records are posts or terms.
 * @param {number[]} ids   Their IDs.
 * @return {Object[]} The records found so far.
 */
export function useRecords( route, posts, ids ) {
	const [ records, setRecords ] = useState( [] );
	const wanted = ids.join( ',' );

	useEffect( () => {
		if ( '' === wanted ) {
			setRecords( [] );
			return;
		}

		let current = true;
		apiFetch( {
			path: address( route, posts, {
				include: wanted,
				per_page: '100',
				...( posts ? { status: IN_ANY_STATE } : {} ),
			} ),
		} )
			.then( ( found ) => current && setRecords( found ) )
			.catch( () => current && setRecords( [] ) );

		return () => {
			current = false;
		};
	}, [ route, posts, wanted ] );

	return records;
}

/**
 * The search box.
 *
 * @param {Object}               props               Its settings.
 * @param {string}               props.route         The route of the records, such as /wp/v2/catches.
 * @param {boolean}              props.posts         Whether they're posts or terms.
 * @param {string}               props.label         The box's label.
 * @param {string}               props.help          What it's for.
 * @param {number|null}          props.value         The record picked, by ID, or null for none: a box that adds
 *                                                   to a list shows none.
 * @param {Object}               [props.searchQuery] More of the search's query, such as
 *                                                   { retired: false } for gear.
 * @param {(id: number) => void} props.onChange      Called with a record's ID as it's picked, or 0 as the box
 *                                                   is cleared.
 * @return {Element} The box.
 */
export default function RecordPicker( {
	route,
	posts,
	label,
	help,
	value,
	searchQuery,
	onChange,
} ) {
	const [ search, setSearch ] = useState( '' );
	const [ found, setFound ] = useState( [] );
	const picked = useRecords( route, posts, value ? [ value ] : [] );
	// As a string, so a query given anew each time the box is drawn doesn't search again.
	const searchQueryKey = new URLSearchParams( searchQuery ).toString();

	useEffect( () => {
		let current = true;
		const timer = setTimeout( () => {
			apiFetch( {
				path: address( route, posts, {
					...Object.fromEntries(
						new URLSearchParams( searchQueryKey )
					),
					search,
					per_page: '20',
				} ),
			} )
				.then( ( records ) => current && setFound( records ) )
				.catch( () => current && setFound( [] ) );
		}, PAUSE );

		return () => {
			current = false;
			clearTimeout( timer );
		};
	}, [ route, posts, search, searchQueryKey ] );

	const options = [
		...picked,
		...found.filter(
			( record ) => ! picked.some( ( { id } ) => id === record.id )
		),
	].map( ( record ) => ( {
		value: String( record.id ),
		label: recordLabel( record ),
	} ) );

	return (
		<ComboboxControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ label }
			help={ help }
			value={ value ? String( value ) : null }
			options={ options }
			onFilterValueChange={ setSearch }
			onChange={ ( id ) => onChange( id ? Number( id ) : 0 ) }
		/>
	);
}
