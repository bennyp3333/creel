/**
 * Builds the species list, data/species-list.json, from ITIS with Wikidata filling the gaps, and
 * prints what changed against the committed list. The maintainer runs it about once a year, reads
 * the report and the diff, and commits the file; sites never contact ITIS or Wikidata.
 *
 *     npm run species-list             # a section of the report lists its 30 best-known fish
 *     npm run species-list -- --all    # every change
 *
 * Downloads are kept in the system's temporary folder (creel-species-list), so a second run the
 * same day reads them again rather than downloading. --cache <folder> puts them elsewhere.
 *
 * License: GPL-2.0-or-later
 */
import { execFileSync } from 'node:child_process';
import { mkdirSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, relative } from 'node:path';
import { parseArgs } from 'node:util';
import { gzipSync } from 'node:zlib';
import { fromFileText, toFileText } from './file.mjs';
import { readItis } from './itis.mjs';
import { buildList } from './list.mjs';
import { changeReport } from './report.mjs';
import { readWikidata } from './wikidata.mjs';

const REPO = join( import.meta.dirname, '..', '..' );
const LIST_FILE = join( REPO, 'data', 'species-list.json' );
const REPORT_LIMIT = 30;

const { values: options } = parseArgs( {
	options: {
		all: { type: 'boolean', default: false },
		cache: {
			type: 'string',
			default: join( tmpdir(), 'creel-species-list' ),
		},
	},
} );

/**
 * Prints a line of progress.
 *
 * @param {string} line The line.
 */
function log( line ) {
	process.stderr.write( `${ line }\n` );
}

/**
 * Today's date where the build runs, YYYY-MM-DD.
 *
 * @return {string} The date.
 */
function today() {
	const now = new Date();
	const twoDigits = ( number ) => String( number ).padStart( 2, '0' );

	return `${ now.getFullYear() }-${ twoDigits(
		now.getMonth() + 1
	) }-${ twoDigits( now.getDate() ) }`;
}

/**
 * The list as committed, which the report compares the new one with, or none before the first
 * commit.
 *
 * @return {import('./list.mjs').ListFish[]} The list.
 */
function committedList() {
	const path = relative( REPO, LIST_FILE ).replaceAll( '\\', '/' );
	let text;

	try {
		text = execFileSync( 'git', [ 'show', `HEAD:${ path }` ], {
			cwd: REPO,
			encoding: 'utf8',
			maxBuffer: 64 * 1024 * 1024,
			stdio: [ 'ignore', 'pipe', 'ignore' ],
		} );
	} catch {
		log( `No ${ path } is committed yet: every fish counts as added.` );
		return [];
	}

	return fromFileText( text ).list;
}

mkdirSync( options.cache, { recursive: true } );

const date = today();
const itis = await readItis( { cache: options.cache, log } );
const wikidata = await readWikidata( {
	cache: options.cache,
	today: date,
	log,
} );
const list = buildList( itis.records, wikidata.records );
const text = toFileText( list, {
	built: date,
	sources: { itis: itis.date, wikidata: wikidata.date },
} );

mkdirSync( join( LIST_FILE, '..' ), { recursive: true } );
writeFileSync( LIST_FILE, text );

const megabytes = ( bytes ) => ( bytes / 1_000_000 ).toFixed( 2 );
log(
	`Wrote ${ LIST_FILE }: ${ megabytes( Buffer.byteLength( text ) ) } MB, ` +
		`${ megabytes( gzipSync( text ).length ) } MB compressed.`
);
process.stdout.write(
	`${ changeReport( committedList(), list, {
		limit: options.all ? Infinity : REPORT_LIMIT,
	} ) }\n`
);
