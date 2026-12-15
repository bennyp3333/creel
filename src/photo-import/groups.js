/**
 * Photo import's groups: which catch each file the angler picked goes into. The grouping rule
 * makes them, and the angler fixes them on Groups.
 *
 * The groups are what the angler sees, and the server's catches follow them. A group's catch is
 * the catch of its first file to arrive, or the draft catch its files were already in; files
 * still to send go to it. After each fix, and each file that arrives, the groups are settled: the
 * files that have arrived but sit in another group's catch are split off or moved through photo
 * import's routes, one call at a time. So a fix made while files are still on their way ends up
 * right on the server too.
 *
 * It knows nothing of the page or of HTTP, so it's tested, through the import, against a fake
 * server.
 *
 * License: GPL-2.0-or-later
 */
import { __ } from '@wordpress/i18n';
import { groupFiles } from './grouping';

/**
 * The statuses of files on their way into the import's catches, or that failed and wait for
 * Retry.
 */
const ON_THEIR_WAY = [
	'reading',
	'waiting',
	'checking',
	'uploading',
	'failed',
];

/**
 * Whether a file goes into one of the import's catches, as Groups shows it: it's on its way, or
 * it's in one. A file creel had on a published catch isn't, nor is one refused or deleted.
 *
 * @param {Object} file The import's file.
 * @return {boolean} Whether it does.
 */
export const inImport = ( file ) =>
	ON_THEIR_WAY.includes( file.status ) ||
	( [ 'added', 'in-creel' ].includes( file.status ) && file.joinable );

/**
 * Makes the groups.
 *
 * @param {Object}                 options
 * @param {Object}                 options.server   Photo import's routes: merge, split, move and
 *                                                  remove (see Import_Routes).
 * @param {(file: Object) => void} options.cancel   Stops a file that hasn't arrived from being sent.
 * @param {() => void}             options.onChange Called whenever a group changes.
 * @return {Object} The groups.
 */
export function createGroups( { server, cancel, onChange } ) {
	let list = [];
	let nextKey = 1;
	let fixed = false;
	let settling = false;
	const tasks = [];
	let running = null;
	let problem = '';
	// The catches the server deleted as fixes emptied them.
	const gone = new Set();

	/**
	 * Whether a file is in a catch on the server that its group's fixes may move it from.
	 *
	 * @param {Object} file The import's file.
	 * @return {boolean} Whether it is.
	 */
	const isIn = ( file ) =>
		[ 'added', 'in-creel' ].includes( file.status ) &&
		file.joinable &&
		Boolean( file.catch && file.attachment );

	/**
	 * The groups the angler sees, in order: those with a file in the import.
	 *
	 * @return {Object[]} The groups, each with its key, its files in the import, and its catch.
	 */
	const shown = () =>
		list.filter( ( group ) => group.files.some( inImport ) );

	/**
	 * The group a file is in.
	 *
	 * @param {Object} file The import's file.
	 * @return {Object|undefined} Its group.
	 */
	const groupOf = ( file ) =>
		list.find( ( group ) => group.files.includes( file ) );

	/**
	 * The group a catch is the catch of.
	 *
	 * @param {number} catchId The catch.
	 * @return {Object|undefined} Its group.
	 */
	const ownerOf = ( catchId ) =>
		shown().find( ( group ) => group.catch === catchId );

	/**
	 * A new group.
	 *
	 * @param {Object[]} files     Its files.
	 * @param {number}   [catchId] Its catch, or 0 for none yet.
	 * @return {Object} The group.
	 */
	const newGroup = ( files, catchId = 0 ) => ( {
		key: nextKey++,
		files,
		catch: catchId,
	} );

	/**
	 * When a file was taken, to put it among others.
	 *
	 * @param {Object} file The import's file.
	 * @return {string} Its capture moment, or '' if it has none.
	 */
	const momentOf = ( file ) => file.metadata?.capture_moment ?? '';

	/**
	 * Puts a file into a group among its files in the order taken: before the first taken after
	 * it, or last.
	 *
	 * @param {Object} group The group.
	 * @param {Object} file  The file.
	 */
	const place = ( group, file ) => {
		const moment = momentOf( file );
		const at = group.files.findIndex(
			( other ) => moment && momentOf( other ) > moment
		);
		group.files.splice( -1 === at ? group.files.length : at, 0, file );
	};

	/**
	 * Takes a file out of its group, and the group out of the list once no file of it is in the
	 * import.
	 *
	 * @param {Object} file The file.
	 * @return {Object} The group it was in.
	 */
	const take = ( file ) => {
		const group = groupOf( file );
		group.files.splice( group.files.indexOf( file ), 1 );
		if ( ! group.files.some( inImport ) ) {
			list.splice( list.indexOf( group ), 1 );
		}

		return group;
	};

	/**
	 * Lets go of the catches the server deleted: no group has them, and no file goes to them.
	 *
	 * @param {number[]} deleted The catches.
	 */
	const forget = ( deleted ) => {
		deleted.forEach( ( id ) => gone.add( id ) );
		for ( const group of list ) {
			if ( deleted.includes( group.catch ) ) {
				group.catch = 0;
			}
			for ( const file of group.files ) {
				if ( deleted.includes( file.catch ) && ! isIn( file ) ) {
					file.catch = 0;
				}
			}
		}
	};

	/**
	 * Calls the server once the calls before it are done, then settles the groups.
	 *
	 * @param {() => Promise<void>} call The call.
	 */
	const then = ( call ) => {
		tasks.push( call );
		sync();
	};

	/**
	 * Deletes files that arrived, for good.
	 *
	 * @param {Object[]} files The files.
	 */
	const removeArrived = ( files ) =>
		then( async () => {
			const answer = await server.remove(
				files.map( ( file ) => file.attachment )
			);
			forget( answer.deleted );
		} );

	/**
	 * Takes in a fix the angler made: from now on the groups are theirs, and the grouping rule
	 * never groups the files again.
	 */
	const fix = () => {
		fixed = true;
		// In the order taken: by each group's first file, those with no time last.
		const startOf = ( group ) =>
			group.files
				.filter( inImport )
				.map( momentOf )
				.filter( Boolean )
				.sort()[ 0 ] ?? '\uffff';
		list.sort( ( a, b ) => startOf( a ).localeCompare( startOf( b ) ) );
		onChange();
		sync();
	};

	/**
	 * Runs the calls to the server, one at a time, in order. One that fails stops them, until
	 * the angler tries again.
	 */
	async function run() {
		if ( running || problem ) {
			return running;
		}
		running = ( async () => {
			while ( tasks.length ) {
				try {
					await tasks[ 0 ]();
				} catch ( error ) {
					problem =
						error?.message ||
						__( 'The site didn’t answer.', 'creel' );
					onChange();
					break;
				}
				tasks.shift();
			}
		} )();
		await running;
		running = null;
		onChange();
	}

	/**
	 * Settles the groups with the server, once the calls before it are done.
	 */
	function sync() {
		if ( ! settling ) {
			settling = true;
			tasks.push( settle );
		}
		run();
	}

	/**
	 * Moves each file that has arrived into its group's catch: a group with no catch yet takes
	 * that of its first file in a catch no other group has, or else its files are split off into
	 * a new one.
	 */
	async function settle() {
		settling = false;
		for ( const group of shown() ) {
			const arrived = group.files.filter( isIn );
			// A fix since this settle began may have joined the group into another.
			if ( ! list.includes( group ) || ! arrived.length ) {
				continue;
			}
			if ( ! group.catch ) {
				const own = arrived.find( ( file ) => ! ownerOf( file.catch ) );
				if ( own ) {
					group.catch = own.catch;
				} else {
					const answer = await server.split(
						arrived.map( ( file ) => file.attachment )
					);
					forget( answer.deleted );
					arrived.forEach( ( file ) => {
						file.catch = answer.catch;
					} );
					group.catch ||= answer.catch;
					onChange();
					continue;
				}
			}
			const catchId = group.catch;
			const strays = arrived.filter( ( file ) => file.catch !== catchId );
			if ( strays.length ) {
				const answer = await server.move(
					strays.map( ( file ) => file.attachment ),
					catchId
				);
				forget( answer.deleted );
				strays.forEach( ( file ) => {
					file.catch = catchId;
				} );
				onChange();
			}
		}
	}

	return {
		/**
		 * The groups the angler sees, in order.
		 *
		 * @return {Object[]} The groups.
		 */
		get shown() {
			return shown();
		},

		/**
		 * Why the server's catches aren't in step with the groups: its answer to the call that
		 * failed, or '' if none failed.
		 *
		 * @return {string} Why.
		 */
		get problem() {
			return problem;
		},

		/**
		 * Whether the server's catches are still being brought in step with the groups.
		 *
		 * @return {boolean} Whether they are.
		 */
		get busy() {
			return Boolean( running ) || tasks.length > 0;
		},

		/**
		 * Makes the calls to the server again, from the one that failed.
		 */
		tryAgain() {
			problem = '';
			onChange();
			run();
		},

		/**
		 * Groups the files by the grouping rule, until the angler fixes a group.
		 *
		 * @param {Object[]} files The files grouped, each with its name and metadata.
		 * @param {number}   gap   The grouping gap in minutes.
		 */
		regroup( files, gap ) {
			if ( fixed ) {
				onChange();
				return;
			}
			list = groupFiles(
				files.map( ( file ) => ( {
					...file.metadata,
					name: file.name,
					file,
				} ) ),
				{ gap }
			).map( ( group ) =>
				newGroup( group.files.map( ( each ) => each.file ) )
			);
			// Each group's catch: that of its first file whose catch its other files may join,
			// unless an earlier group has it, so groups never share a catch.
			const taken = new Set();
			for ( const group of list ) {
				group.catch =
					group.files.find(
						( file ) =>
							file.joinable &&
							file.catch &&
							! taken.has( file.catch )
					)?.catch ?? 0;
				taken.add( group.catch );
			}
			sync();
		},

		/**
		 * What a file joins as its turn comes: the catch it would fill, or its group's catch, or
		 * else a new draft catch.
		 *
		 * @param {Object} file The import's file.
		 * @return {Object} Its target, as the uploader takes it.
		 */
		targetOf( file ) {
			const catchId = file.catch || groupOf( file )?.catch;

			return catchId
				? { record: catchId, import: true }
				: { new_catch: true, import: true };
		},

		/**
		 * Takes in a file that has arrived in a catch, or that creel had: its group takes the
		 * catch if it has none, and the groups are settled.
		 *
		 * @param {Object} file The import's file.
		 */
		arrived( file ) {
			const group = groupOf( file );
			if (
				group &&
				! group.catch &&
				isIn( file ) &&
				! ownerOf( file.catch )
			) {
				group.catch = file.catch;
			}
			sync();
		},

		/**
		 * "✂ Split here": cuts a file's group in two before it.
		 *
		 * @param {Object} file The file the new group starts with.
		 */
		split( file ) {
			const group = groupOf( file );
			const at = group?.files.indexOf( file ) ?? -1;
			if ( at < 1 ) {
				return;
			}
			list.splice(
				list.indexOf( group ) + 1,
				0,
				newGroup( group.files.splice( at ) )
			);
			fix();
		},

		/**
		 * "Join": merges the group after a group into it.
		 *
		 * @param {Object} group The group.
		 */
		join( group ) {
			const groups = shown();
			const next = groups[ groups.indexOf( group ) + 1 ];
			if ( ! next ) {
				return;
			}
			group.files.push( ...next.files );
			list.splice( list.indexOf( next ), 1 );
			const [ catchId, from ] = [ group.catch, next.catch ];
			group.catch ||= from;
			if ( catchId && from ) {
				then( async () => {
					// A settle that ran first may have emptied either catch, or given the one
					// after to another group; settling then does the rest.
					const owner = ownerOf( from );
					if (
						gone.has( catchId ) ||
						gone.has( from ) ||
						( owner && owner !== group )
					) {
						sync();
						return;
					}
					const answer = await server.merge( catchId, from );
					forget( answer.deleted );
					for ( const file of list.flatMap(
						( each ) => each.files
					) ) {
						if ( from === file.catch ) {
							file.catch = catchId;
						}
					}
					sync();
				} );
			}
			fix();
		},

		/**
		 * Moves a file to the previous or the next group.
		 *
		 * @param {Object} file The file.
		 * @param {number} step -1 for the previous group, 1 for the next.
		 */
		move( file, step ) {
			const groups = shown();
			const to = groups[ groups.indexOf( groupOf( file ) ) + step ];
			if ( ! to ) {
				return;
			}
			take( file );
			place( to, file );
			fix();
		},

		/**
		 * Splits a file off as a new group, which goes after its own, or before it if the file was
		 * taken first.
		 *
		 * @param {Object} file The file.
		 */
		splitOff( file ) {
			const group = groupOf( file );
			if ( ! group ) {
				return;
			}
			take( file );
			const at = list.indexOf( group );
			list.splice(
				-1 === at ? list.length : at + 1,
				0,
				newGroup( [ file ] )
			);
			fix();
		},

		/**
		 * Deletes a file: for good once it's in a catch, and otherwise it's never sent.
		 *
		 * @param {Object} file The file.
		 */
		remove( file ) {
			if ( ! groupOf( file ) ) {
				return;
			}
			take( file );
			if ( isIn( file ) ) {
				removeArrived( [ file ] );
			} else {
				cancel( file );
			}
			file.status = 'deleted';
			fix();
		},

		/**
		 * Takes in a deleted file that arrived all the same, as its last piece was on its way: its
		 * copy is deleted, unless it was creel's copy on another catch.
		 *
		 * @param {Object} file The file.
		 */
		arrivedDeleted( file ) {
			if ( file.attachment && ! file.duplicate ) {
				removeArrived( [ file ] );
			}
		},

		/**
		 * Waits until the server's catches are in step with the groups.
		 *
		 * @return {Promise<void>} Resolves once they are.
		 */
		async settled() {
			while ( running ) {
				await running;
			}
		},
	};
}
