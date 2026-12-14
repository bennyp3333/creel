/**
 * The report the species list's build prints: what changed against the committed list, for the
 * maintainer to read before committing the new one.
 *
 * License: GPL-2.0-or-later
 */
import { extraNames, nameKey, shownName } from './list.mjs';

/**
 * @typedef {import('./list.mjs').ListFish} ListFish
 */

/**
 * How many fish have an English name.
 *
 * @param {ListFish[]} list The list.
 * @return {number} How many.
 */
function countWithEnglish( list ) {
	return list.filter( ( fish ) => null !== shownName( fish ) ).length;
}

/**
 * A fish as the report names it: "Sander vitreus, Walleye (itis:550563)".
 *
 * @param {ListFish} fish The fish.
 * @return {string} Its name.
 */
function described( fish ) {
	const shown = shownName( fish );

	return `${ fish.scientific }${ null === shown ? '' : `, ${ shown }` } (${
		fish.id
	})`;
}

/**
 * A fish's shown name, or "(none)".
 *
 * @param {ListFish} fish The fish.
 * @return {string} The name.
 */
function shownOrNone( fish ) {
	return shownName( fish ) ?? '(none)';
}

/**
 * A section of the report: its heading with a count, then a line for each change, the best-known
 * fish first. Nothing if there are no changes.
 *
 * @param {number}                                  limit    The most changes it lists.
 * @param {string}                                  heading  The heading.
 * @param {Array<ListFish|ListFish[]>}              changes  The changes: fish, or pairs of the
 *                                                           fish before and after.
 * @param {(change: ListFish|ListFish[]) => string} describe A change's line.
 * @return {string[]} The section's lines.
 */
function section( limit, heading, changes, describe ) {
	if ( ! changes.length ) {
		return [];
	}

	const fame = ( change ) =>
		( Array.isArray( change ) ? change[ 1 ] : change ).fame;
	const ordered = [ ...changes ].sort( ( a, b ) => fame( b ) - fame( a ) );
	const lines = [
		`${ heading } (${ changes.length }):`,
		...ordered
			.slice( 0, limit )
			.map( ( change ) => `  ${ describe( change ) }` ),
	];

	if ( ordered.length > limit ) {
		lines.push( `  …and ${ ordered.length - limit } more` );
	}
	return lines;
}

/**
 * What changed between two species lists. Fame scores change on every build, so they're left out.
 *
 * @param {ListFish[]} before          The committed list.
 * @param {ListFish[]} after           The new one.
 * @param {Object}     [options]       Options.
 * @param {number}     [options.limit] The most changes a section lists; the rest are counted.
 * @return {string} The report, a line for each change.
 */
export function changeReport( before, after, { limit = Infinity } = {} ) {
	const beforeById = new Map( before.map( ( fish ) => [ fish.id, fish ] ) );
	const afterIds = new Set( after.map( ( fish ) => fish.id ) );
	const pairs = after
		.filter( ( fish ) => beforeById.has( fish.id ) )
		.map( ( fish ) => [ beforeById.get( fish.id ), fish ] );

	// A fish gone from one source and new from another, under the same scientific name, moved.
	const goneByName = Map.groupBy(
		before.filter( ( fish ) => ! afterIds.has( fish.id ) ),
		( fish ) => nameKey( fish.scientific )
	);
	const added = [];
	const moved = [];

	for ( const fish of after.filter(
		( each ) => ! beforeById.has( each.id )
	) ) {
		const was = goneByName.get( nameKey( fish.scientific ) )?.shift();

		if ( was ) {
			moved.push( [ was, fish ] );
		} else {
			added.push( fish );
		}
	}

	const removed = [ ...goneByName.values() ].flat();
	pairs.push( ...moved );

	const renamed = pairs.filter(
		( [ was, now ] ) => shownName( was ) !== shownName( now )
	);
	const reclassified = pairs.filter(
		( [ was, now ] ) => was.scientific !== now.scientific
	);
	const extraChanged = pairs.filter(
		( [ was, now ] ) =>
			extraNames( was ).join( '\n' ) !== extraNames( now ).join( '\n' )
	);

	const lines = [
		`Fish: ${ after.length } (was ${ before.length }), ` +
			`${ countWithEnglish( after ) } with an English name (was ${ countWithEnglish(
				before
			) }).`,
		...section(
			limit,
			'Added',
			added,
			( fish ) => `+ ${ described( fish ) }`
		),
		...section(
			limit,
			'Removed',
			removed,
			( fish ) => `- ${ described( fish ) }`
		),
		...section(
			limit,
			'Now from another source',
			moved,
			( [ was, now ] ) => `${ now.scientific }: ${ was.id } → ${ now.id }`
		),
		...section(
			limit,
			'Shown name changed',
			renamed,
			( [ was, now ] ) =>
				`${ now.scientific }: ${ shownOrNone( was ) } → ${ shownOrNone(
					now
				) }`
		),
		...section(
			limit,
			'Scientific name changed',
			reclassified,
			( [ was, now ] ) =>
				`${ shownOrNone( now ) } (${ now.id }): ${ was.scientific } → ${
					now.scientific
				}`
		),
	];

	if ( extraChanged.length ) {
		lines.push( `Extra names changed: ${ extraChanged.length } fish.` );
	}
	if ( 1 === lines.length ) {
		lines.push( 'No fish added, removed or renamed.' );
	}

	return lines.join( '\n' );
}
