/**
 * How the Upload screen sorts the import's files: those that need a look come first (failed with
 * Retry, too big, already in creel, HEIC refused, other kinds refused, then added with a notice,
 * such as a clip some browsers can't play), then those still on their way. The rest, the files
 * added with nothing to tell, fold into one line. And where a file on its way stands, as its stage
 * bar shows it (stage-bar.js).
 *
 * License: GPL-2.0-or-later
 */

/**
 * The statuses of files that need a look, in the order they're shown.
 */
const NEEDS_A_LOOK = [ 'failed', 'too-big', 'in-creel', 'no-heic', 'refused' ];

/**
 * The statuses of files on their way.
 */
const UNDERWAY = [ 'reading', 'waiting', 'checking', 'uploading' ];

/**
 * Sorts the import's files for the Upload screen.
 *
 * @param {Object[]} files The import's files, in the order picked.
 * @return {Object} needsALook, underway and folded (each a list of files; folded: those added
 *                  with no notice), and progress: the share of files settled, counting the part
 *                  sent of each on its way, from 0 to 1.
 */
export function summarise( files ) {
	const sending = files.filter( ( file ) =>
		UNDERWAY.includes( file.status )
	);
	const sent = sending.reduce(
		( sum, file ) => sum + ( file.size ? file.sent / file.size : 0 ),
		0
	);
	const noticed = ( file ) => Boolean( file.notices?.length );
	const added = files.filter( ( file ) => 'added' === file.status );

	return {
		needsALook: [
			...NEEDS_A_LOOK.flatMap( ( status ) =>
				files.filter( ( file ) => status === file.status )
			),
			...added.filter( noticed ),
		],
		underway: [
			...files.filter( ( file ) =>
				[ 'checking', 'uploading' ].includes( file.status )
			),
			...files.filter( ( file ) =>
				[ 'reading', 'waiting' ].includes( file.status )
			),
		],
		folded: added.filter( ( file ) => ! noticed( file ) ),
		progress: files.length
			? ( files.length - sending.length + sent ) / files.length
			: 1,
	};
}

/**
 * Where a file on its way stands: the stage it's at, waiting its turn (or being read first),
 * being checked or being sent, and how much of it has been sent.
 *
 * @param {Object} file The import's file.
 * @return {{stage: string, percent: number}|null} Its stage, and the whole percent of its bytes
 *                                                 sent; null for a file no longer on its way.
 */
export function stageOf( file ) {
	switch ( file.status ) {
		case 'reading':
		case 'waiting':
			return { stage: 'waiting', percent: 0 };
		case 'checking':
			return { stage: 'checking', percent: 0 };
		case 'uploading':
			return {
				stage: 'uploading',
				percent: file.size
					? Math.floor(
							( 100 * Math.min( file.sent, file.size ) ) /
								file.size
						)
					: 100,
			};
		default:
			return null;
	}
}
