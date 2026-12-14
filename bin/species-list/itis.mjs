/**
 * Reads the species list's records from ITIS (https://www.itis.gov), the Integrated Taxonomic
 * Information System, whose data is CC0: its fish species, their English names with the
 * newest AFS edition citing each, and their synonyms. It downloads ITIS's whole database as SQLite
 * (about 215 MB zipped, 900 MB unpacked) and reads it with Node's own SQLite.
 *
 * License: GPL-2.0-or-later
 */
import { execFileSync } from 'node:child_process';
import {
	createWriteStream,
	existsSync,
	mkdirSync,
	readdirSync,
	renameSync,
	rmSync,
	statSync,
	utimesSync,
} from 'node:fs';
import { join } from 'node:path';
import { Readable } from 'node:stream';
import { pipeline } from 'node:stream/promises';
import { DatabaseSync } from 'node:sqlite';

/**
 * @typedef {import('./list.mjs').ItisRecords} ItisRecords
 */

const DOWNLOAD = 'https://www.itis.gov/downloads/itisSqlite.zip';

/**
 * ITIS's fish: every valid species under these groups. ITIS has no one taxon for fish, and
 * Sarcopterygii also holds the four-legged animals in some classifications, so its two fish
 * classes are named instead.
 */
const FISH_GROUPS = {
	914178: 'Agnatha',
	914180: 'Chondrichthyes',
	161061: 'Actinopterygii',
	1025181: 'Coelacanthi',
	161039: 'Dipnoi',
};

/** ITIS publishes its download about monthly; one this many days old is fetched again. */
const DOWNLOAD_KEPT_DAYS = 7;

/**
 * Downloads ITIS's database into the cache folder, unless a recent copy is there.
 *
 * @param {string}                 cache The cache folder.
 * @param {(line: string) => void} log   Prints a line of progress.
 * @return {Promise<string>} The zip's path.
 */
async function download( cache, log ) {
	const zip = join( cache, 'itisSqlite.zip' );
	const ageInDays = existsSync( zip )
		? ( Date.now() - statSync( zip ).mtimeMs ) / 86_400_000
		: Infinity;

	if ( ageInDays < DOWNLOAD_KEPT_DAYS ) {
		log( `ITIS: using the download in ${ cache }` );
		return zip;
	}

	log( `ITIS: downloading ${ DOWNLOAD } (about 215 MB)…` );
	const response = await fetch( DOWNLOAD );
	if ( ! response.ok ) {
		throw new Error( `ITIS's download answered ${ response.status }.` );
	}
	await pipeline(
		Readable.fromWeb( response.body ),
		createWriteStream( `${ zip }.part` )
	);
	renameSync( `${ zip }.part`, zip );

	return zip;
}

/**
 * Unpacks the database from ITIS's zip, unless it already has been since the zip was downloaded.
 * The zip holds one folder named for the data's date, itisSqlite<MMDDYY>, with ITIS.sqlite in it.
 * An older unpacked copy is deleted first. Unpacking keeps the date ITIS made the file, so the
 * file is then dated when it was unpacked.
 *
 * @param {string}                 zip   The zip's path.
 * @param {string}                 cache The cache folder.
 * @param {(line: string) => void} log   Prints a line of progress.
 * @return {string} The database's path.
 */
function unpack( zip, cache, log ) {
	const into = join( cache, 'itis' );
	const unpacked = findDatabase( into );

	if ( unpacked && statSync( unpacked ).mtimeMs >= statSync( zip ).mtimeMs ) {
		return unpacked;
	}

	log( 'ITIS: unpacking the database (about 900 MB)…' );
	rmSync( into, { recursive: true, force: true } );
	mkdirSync( into );
	try {
		execFileSync( 'unzip', [ '-o', '-q', zip, '-d', into ] );
	} catch ( error ) {
		if ( 'ENOENT' !== error.code ) {
			throw error;
		}
		// Windows has tar, which reads zips, but no unzip outside Git Bash.
		execFileSync( 'tar', [ '-xf', zip, '-C', into ] );
	}

	const database = findDatabase( into );
	if ( ! database ) {
		throw new Error( "ITIS's zip held no itisSqlite<MMDDYY>/ITIS.sqlite." );
	}
	const now = new Date();
	utimesSync( database, now, now );

	return database;
}

/**
 * The unpacked database, if it's there.
 *
 * @param {string} into Where the zip is unpacked.
 * @return {string|null} The database's path.
 */
function findDatabase( into ) {
	if ( ! existsSync( into ) ) {
		return null;
	}

	const folder = readdirSync( into ).find( ( name ) =>
		/^itisSqlite\d{6}$/.test( name )
	);
	const database = folder ? join( into, folder, 'ITIS.sqlite' ) : null;

	return database && existsSync( database ) ? database : null;
}

/**
 * The date of ITIS's data, YYYY-MM-DD, from its folder's name: itisSqlite112326 is 23 November
 * 2026.
 *
 * @param {string} database The database's path.
 * @return {string} The date.
 */
function dataDate( database ) {
	const [ , month, day, year ] = database.match(
		/itisSqlite(\d\d)(\d\d)(\d\d)/
	);

	return `20${ year }-${ month }-${ day }`;
}

/**
 * Checks that ITIS's fish groups are still where creel looks for them.
 *
 * @param {DatabaseSync} db The database.
 */
function checkFishGroups( db ) {
	const named = db.prepare(
		"SELECT complete_name FROM taxonomic_units WHERE tsn = ? AND name_usage IN ('valid', 'accepted')"
	);

	for ( const [ tsn, name ] of Object.entries( FISH_GROUPS ) ) {
		if ( named.get( Number( tsn ) )?.complete_name !== name ) {
			throw new Error(
				`ITIS's ${ tsn } is no longer the valid ${ name }: check FISH_GROUPS in itis.mjs.`
			);
		}
	}
}

/**
 * ITIS's records, read from its database.
 *
 * @param {DatabaseSync} db The database.
 * @return {ItisRecords} Its fish species and their synonyms.
 */
function readRecords( db ) {
	checkFishGroups( db );

	const inGroup = Object.keys( FISH_GROUPS )
		.map(
			( tsn ) =>
				`('-' || h.hierarchy_string || '-') LIKE '%-${ Number( tsn ) }-%'`
		)
		.join( ' OR ' );
	// The hierarchy table has no index on TSN, so the query reads it first (a CROSS JOIN keeps
	// SQLite to that order) and looks each taxon up by its TSN, which is indexed.
	const rows = db
		.prepare(
			`SELECT t.tsn, t.complete_name
			FROM hierarchy h CROSS JOIN taxonomic_units t ON t.tsn = h.TSN
			WHERE t.kingdom_id = 5 AND t.rank_id = 220 AND t.name_usage IN ('valid', 'accepted')
				AND (${ inGroup })`
		)
		.all();
	const species = new Map(
		rows.map( ( row ) => [
			row.tsn,
			{ tsn: row.tsn, scientific: row.complete_name, names: [] },
		] )
	);

	// The newest edition of the AFS's "Common and Scientific Names of Fishes" citing each name.
	const afs = db
		.prepare(
			`SELECT r.tsn, r.vern_id, MAX(SUBSTR(COALESCE(p.listed_pub_date, p.actual_pub_date), 1, 4)) AS year
			FROM vern_ref_links r
			JOIN publications p ON p.pub_id_prefix = r.doc_id_prefix AND p.publication_id = r.documentation_id
			WHERE r.doc_id_prefix = 'PUB'
				AND (COALESCE(p.title, '') || ' ' || COALESCE(p.publication_name, '')) LIKE '%Names of Fishes%'
				AND (COALESCE(p.publisher, '') || ' ' || COALESCE(p.publication_name, '')) LIKE '%American Fisheries Society%'
			GROUP BY r.tsn, r.vern_id`
		)
		.all();
	const afsYears = new Map(
		afs.map( ( row ) => [
			`${ row.tsn }:${ row.vern_id }`,
			Number( row.year ),
		] )
	);

	const vernaculars = db
		.prepare(
			"SELECT tsn, vern_id, vernacular_name FROM vernaculars WHERE language IN ('English', 'eng') ORDER BY tsn, vern_id"
		)
		.all();
	for ( const row of vernaculars ) {
		species.get( row.tsn )?.names.push( {
			name: row.vernacular_name,
			afs: afsYears.get( `${ row.tsn }:${ row.vern_id }` ) ?? null,
		} );
	}

	const synonyms = db
		.prepare(
			`SELECT s.tsn, t.complete_name, s.tsn_accepted
			FROM synonym_links s JOIN taxonomic_units t ON t.tsn = s.tsn
			WHERE t.kingdom_id = 5 AND t.rank_id = 220`
		)
		.all()
		.filter( ( row ) => species.has( row.tsn_accepted ) )
		.map( ( row ) => ( {
			tsn: row.tsn,
			scientific: row.complete_name,
			acceptedTsn: row.tsn_accepted,
		} ) );

	return { species: [ ...species.values() ], synonyms };
}

/**
 * ITIS's records for the species list.
 *
 * @param {Object}                 options       Options.
 * @param {string}                 options.cache The folder downloads are kept in.
 * @param {(line: string) => void} options.log   Prints a line of progress.
 * @return {Promise<{records: ItisRecords, date: string}>} Its records, and the date of its data.
 */
export async function readItis( { cache, log } ) {
	const zip = await download( cache, log );
	const database = unpack( zip, cache, log );
	const db = new DatabaseSync( database, { readOnly: true } );

	try {
		const records = readRecords( db );
		log(
			`ITIS: ${ records.species.length } fish species, ${ records.synonyms.length } synonyms.`
		);
		return { records, date: dataDate( database ) };
	} finally {
		db.close();
	}
}
