/**
 * What a file's row says about where it is in creel's uploader: waiting, sent so far, added,
 * already on the catch, refused, failed or cancelled. The Photos & videos box and Fill in's
 * photos both show it.
 *
 * License: GPL-2.0-or-later
 */
import { __, sprintf } from '@wordpress/i18n';
import { isUnderway } from './uploader';

/**
 * What a file's row says about where it is.
 *
 * @param {Object} item The file's item (see createUploader()).
 * @return {string} The text.
 */
export function stateText( item ) {
	if ( item.retrying && isUnderway( item ) ) {
		return __( 'Connection lost. Trying again…', 'creel' );
	}

	switch ( item.state ) {
		case 'waiting':
			return __( 'Waiting…', 'creel' );
		case 'checking':
			return __( 'Checking…', 'creel' );
		case 'uploading':
			return sprintf(
				/* translators: %d: how much of the file has been sent, in percent. */
				__( 'Uploading: %d%%', 'creel' ),
				item.size ? Math.floor( ( 100 * item.sent ) / item.size ) : 0
			);
		case 'done':
			return item.added?.duplicate
				? alreadyThere( item )
				: __( 'Added.', 'creel' );
		case 'skipped':
			return alreadyThere( item );
		case 'refused':
			/* translators: %s: why, as the site says it. */
			return sprintf( __( 'Not added: %s', 'creel' ), item.message );
		case 'failed':
			return sprintf(
				/* translators: %s: why, as the site says it. */
				__( 'Couldn’t upload: %s', 'creel' ),
				item.message
			);
		case 'cancelled':
			return __( 'Cancelled.', 'creel' );
	}

	return '';
}

/**
 * What a file's row says when the catch already has the file.
 *
 * @param {Object} item The file's item.
 * @return {string} The text.
 */
function alreadyThere( item ) {
	return item.file?.type?.startsWith( 'video/' )
		? __( 'The catch already has this video.', 'creel' )
		: __( 'The catch already has this photo.', 'creel' );
}
