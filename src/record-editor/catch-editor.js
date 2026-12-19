/**
 * The catch editor, on Add New and Edit catch: photo import's Fill in screen for the one catch,
 * under the catch's bar (see catch-bar.js). It reads and saves the catch through the catches route
 * with creel's fields, and adds files through creel's uploader, as Fill in does.
 *
 * License: GPL-2.0-or-later
 */
import { useMemo, useRef } from '@wordpress/element';
import { FillInScreen } from '../photo-import/fill-in-screen';
import { createImportRoutes } from '../photo-import/routes';
import { catchTitle } from './bar';
import { CatchBar } from './catch-bar';

/**
 * What the editor knows of fishing sessions beyond the catch's: none, as Groups isn't open.
 */
const NO_SESSIONS = Object.freeze( { existing: [] } );

/**
 * The catch editor.
 *
 * @param {Object} props
 * @param {Object} props.settings What it needs to know, as Record_Editor_Screen prints it.
 * @return {Element} The editor.
 */
export function CatchEditor( { settings } ) {
	const server = useMemo( () => createImportRoutes(), [] );
	const catches = useMemo(
		() => [ { key: String( settings.catch ), catch: settings.catch } ],
		[ settings ]
	);
	// Gear is carried over from the fishing session's catch before only onto a new catch, as Fill
	// in carries it only onto one it opens for the first time.
	const visited = useRef(
		new Set( settings.isNew ? [] : [ settings.catch ] )
	).current;

	return (
		<div className="creel-import is-filling-in creel-catch-editor">
			<FillInScreen
				catches={ catches }
				upload={ null }
				server={ server }
				settings={ settings }
				sessions={ NO_SESSIONS }
				visited={ visited }
				startIn={ settings.session }
				go={ () => {} }
				bar={ ( {
					answer,
					form,
					speciesName,
					busy,
					sessionTick,
					actions,
				} ) => (
					<CatchBar
						heading={
							// Add New's catch, once saved, is at its Edit address.
							answer && 'auto-draft' !== answer.status
								? settings.editHeading
								: settings.heading
						}
						title={
							form
								? catchTitle( form, {
										speciesName,
										units: settings.units,
										locale:
											document.documentElement.lang ||
											undefined,
									} )
								: ''
						}
						answer={ answer }
						form={ form }
						busy={ busy }
						sessionTick={ sessionTick }
						addNewUrl={ settings.addNewUrl }
						onSaveDraft={ actions.saveDraft }
						onPublish={ actions.publish }
						onFeature={ actions.feature }
						onSwitchToDraft={ actions.switchToDraft }
						onTrash={ actions.trash }
					/>
				) }
			/>
		</div>
	);
}
