/**
 * creel's editors in wp-admin, in place of WordPress's edit screen (Record_Editor_Screen): the
 * catch editor, which is photo import's Fill in screen under a bar of the catch's actions. A
 * React app with WordPress's components, like photo import, whose style it goes over; its logic
 * is in plain modules (src/record-editor/ and src/photo-import/).
 *
 * License: GPL-2.0-or-later
 */
import { createRoot } from '@wordpress/element';
import { CatchEditor } from './record-editor/catch-editor';
import './record-editor.css';

/**
 * The editors, by the record they edit.
 */
const EDITORS = { catch: CatchEditor };

const root = document.querySelector( '.creel-record-editor' );
const Editor = EDITORS[ root?.dataset.record ];
if ( Editor ) {
	createRoot( root ).render(
		<Editor settings={ JSON.parse( root.dataset.settings ) } />
	);
}
