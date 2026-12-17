/**
 * A file's stage bar on photo import's Upload and Groups screens, while it's on its way: one bar
 * in three sections for the stages it goes through, waiting its turn, being checked and being
 * sent, the last filling as its bytes go (summary.js's stageOf()). Screen readers hear the stage,
 * and the percent sent.
 *
 * License: GPL-2.0-or-later
 */
import { __, sprintf } from '@wordpress/i18n';
import { stageOf } from './summary';

/**
 * The stages, in order.
 */
const STAGES = [ 'waiting', 'checking', 'uploading' ];

/**
 * The stage bar.
 *
 * @param {Object} props
 * @param {Object} props.file The import's file.
 * @return {?Element} The bar, or nothing for a file no longer on its way.
 */
export function StageBar( { file } ) {
	const at = stageOf( file );
	if ( ! at ) {
		return null;
	}
	const reached = STAGES.indexOf( at.stage );
	const text = textOf( at );

	return (
		<span
			className="creel-import-stage-bar"
			role="progressbar"
			aria-label={ sprintf(
				/* translators: %s: a file's name, such as 20260614_063000.jpg. */
				__( 'Upload of %s', 'creel' ),
				file.name
			) }
			aria-valuemin={ 0 }
			aria-valuemax={ 100 }
			aria-valuenow={ at.percent }
			aria-valuetext={ text }
			title={ text }
		>
			{ STAGES.map( ( stage, index ) => (
				<span
					key={ stage }
					className={ `creel-import-stage is-${ stage }${
						index < reached ? ' is-done' : ''
					}${ index === reached ? ' is-current' : '' }` }
				>
					{ 'uploading' === at.stage && 'uploading' === stage && (
						<span
							className="creel-import-stage-fill"
							style={ { width: `${ at.percent }%` } }
						/>
					) }
				</span>
			) ) }
		</span>
	);
}

/**
 * What a stage is called, as screen readers hear it.
 *
 * @param {{stage: string, percent: number}} at The stage, and the percent sent.
 * @return {string} Its words.
 */
function textOf( { stage, percent } ) {
	switch ( stage ) {
		case 'waiting':
			return __( 'Waiting', 'creel' );
		case 'checking':
			return __( 'Checking…', 'creel' );
		default:
			return sprintf(
				/* translators: %d: how much of the file was sent, in percent, such as 45. */
				__( 'Uploading: %d%%', 'creel' ),
				percent
			);
	}
}
