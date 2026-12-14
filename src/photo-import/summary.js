/**
 * How the Upload screen sorts the import's files: those that need a look come first (failed with
 * Retry, too big, already in creel, videos skipped without ffmpeg, HEIC refused, other kinds
 * refused), then those still on their way. The rest, the files added, fold into one line.
 *
 * License: GPL-2.0-or-later
 */

/**
 * The statuses of files that need a look, in the order they're shown.
 */
const NEEDS_A_LOOK = [
	'failed',
	'too-big',
	'in-creel',
	'no-videos',
	'no-heic',
	'refused',
];

/**
 * The statuses of files on their way.
 */
const UNDERWAY = [ 'reading', 'waiting', 'checking', 'uploading' ];

/**
 * Sorts the import's files for the Upload screen.
 *
 * @param {Object[]} files The import's files, in the order picked.
 * @return {Object} needsALook, underway and added (each a list of files), and progress: the share
 *                  of files settled, counting the part sent of each on its way, from 0 to 1.
 */
export function summarise( files ) {
	const sending = files.filter( ( file ) =>
		UNDERWAY.includes( file.status )
	);
	const sent = sending.reduce(
		( sum, file ) => sum + ( file.size ? file.received / file.size : 0 ),
		0
	);

	return {
		needsALook: NEEDS_A_LOOK.flatMap( ( status ) =>
			files.filter( ( file ) => status === file.status )
		),
		underway: [
			...files.filter( ( file ) =>
				[ 'checking', 'uploading' ].includes( file.status )
			),
			...files.filter( ( file ) =>
				[ 'reading', 'waiting' ].includes( file.status )
			),
		],
		added: files.filter( ( file ) => 'added' === file.status ),
		progress: files.length
			? ( files.length - sending.length + sent ) / files.length
			: 1,
	};
}
