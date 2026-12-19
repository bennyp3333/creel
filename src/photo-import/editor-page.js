/**
 * What the catch and session editors do to the page they're on: the record Add New made takes its
 * Edit address once it's saved, and leaving with changes not saved asks first.
 *
 * License: GPL-2.0-or-later
 */
import { useEffect } from '@wordpress/element';

/**
 * Once the record Add New made is saved, the address becomes its Edit one, as WordPress gives it,
 * so going back to it, or reloading, opens it again.
 *
 * @param {Object}           props
 * @param {string|undefined} props.status  The record's status, once it's read.
 * @param {string}           props.editUrl Where post.php is.
 * @param {number}           props.id      The record's ID.
 * @param {boolean}          [props.on]    Whether the page is the editor's (Fill in's isn't).
 */
export function useEditAddress( { status, editUrl, id, on = true } ) {
	useEffect( () => {
		if (
			on &&
			status &&
			'auto-draft' !== status &&
			window.location.pathname.endsWith( '/post-new.php' )
		) {
			window.history.replaceState(
				null,
				'',
				`${ editUrl }?post=${ id }&action=edit`
			);
		}
	}, [ status ] ); // eslint-disable-line react-hooks/exhaustive-deps -- Only once saved.
}

/**
 * Leaving the page while something isn't saved asks first, unless the editor is the one leaving.
 *
 * @param {boolean}            unsaved Whether changes, or files on their way, aren't saved.
 * @param {{current: boolean}} leaving Set when the editor goes elsewhere itself.
 */
export function useLeaveWarning( unsaved, leaving ) {
	useEffect( () => {
		if ( ! unsaved ) {
			return;
		}
		const warn = ( event ) => {
			if ( ! leaving.current ) {
				event.preventDefault();
				event.returnValue = '';
			}
		};
		window.addEventListener( 'beforeunload', warn );

		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ unsaved, leaving ] );
}
