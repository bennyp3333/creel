/**
 * Photo import (Catches › Import photos): makes draft catches from the photos and videos the
 * angler picks; and Finish catches (Catches › Finish catches), which lists every unpublished catch.
 * A React app with WordPress's components, using creel's own controls where those look wrong at
 * phone size. Its logic is in plain modules (src/photo-import/).
 *
 * License: GPL-2.0-or-later
 */
import { createRoot } from '@wordpress/element';
import { PhotoImport } from './photo-import/app';
import './photo-import.css';

const root = document.querySelector( '.creel-photo-import' );
if ( root ) {
	createRoot( root ).render(
		<PhotoImport
			settings={ JSON.parse( root.dataset.settings ) }
			screen={ root.dataset.screen }
		/>
	);
}
