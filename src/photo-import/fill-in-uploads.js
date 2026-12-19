/**
 * Adding photos and videos to the catch Fill in shows, as the catch editor's + tile and drop area
 * do: creel's uploader sends each file straight onto the catch, and says when one is in, so the
 * screen reads the catch again. A file the catch already has is skipped.
 *
 * License: GPL-2.0-or-later
 */
import { useMemo, useReducer, useRef } from '@wordpress/element';
import { createUploader, isUnderway } from '../uploader/uploader';
import { createRestServer } from '../uploader/rest-server';

/**
 * The uploads onto a catch.
 *
 * @param {number}                                  catchId    The catch the files join.
 * @param {string}                                  uploadsUrl creel's uploads route.
 * @param {(item: Object, catchId: number) => void} onArrived  Told of each file once the catch holds it, with the catch.
 * @return {{add: (files: FileList) => void, items: Object[], retry: (item: Object) => void, cancel: (item: Object) => void, underway: boolean}}
 *         Adds files; the files sent, each as the uploader keeps it; Retry and Cancel; and whether any is on its way.
 */
export function useUploads( catchId, uploadsUrl, onArrived ) {
	const [ , changed ] = useReducer( ( count ) => count + 1, 0 );
	const arrived = useRef();
	arrived.current = onArrived;
	const uploader = useMemo(
		() =>
			createUploader( {
				server: createRestServer( { uploadsUrl } ),
				target: { record: catchId },
				onChange: ( item ) => {
					changed();
					if ( [ 'done', 'skipped' ].includes( item.state ) ) {
						arrived.current( item, catchId );
					}
				},
			} ),
		[ catchId, uploadsUrl ]
	);

	return {
		add: ( files ) => {
			if ( files?.length ) {
				uploader.add( files );
			}
		},
		items: uploader.items,
		retry: ( item ) => uploader.retry( item ),
		cancel: ( item ) => uploader.cancel( item ),
		underway: uploader.items.some( isUnderway ),
	};
}
