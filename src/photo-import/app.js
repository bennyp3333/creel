/**
 * Photo import's screens, under a step bar reading Upload · Groups · Fill in. Upload takes the
 * files the angler picks (creel has no file picker of its own: the browser's opens, or files are
 * dropped), then shows how the upload stands: files that need a look first, then those still on
 * their way, and the rest folded into one line. Groups, open while files still upload, is where
 * the angler fixes the catches and settles each day's sessions (see groups-screen.js).
 *
 * License: GPL-2.0-or-later
 */
import { Button } from '@wordpress/components';
import {
	createInterpolateElement,
	useEffect,
	useId,
	useMemo,
	useReducer,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { createRestServer } from '../uploader/rest-server';
import { DEFAULT_GAP } from './grouping';
import { catchesOf, GroupsScreen } from './groups-screen';
import { createImport } from './importer';
import { createImportRoutes } from './routes';
import { summarise } from './summary';

/**
 * The longest and shortest grouping gaps the angler can set, in minutes.
 */
const LONGEST_GAP = 60;
const SHORTEST_GAP = 1;

/**
 * Photo import.
 *
 * @param {Object} props
 * @param {Object} props.settings What the site takes, as Photo_Import_Screen prints it.
 * @return {Element} The screens.
 */
export function PhotoImport( { settings } ) {
	const [ , changed ] = useReducer( ( count ) => count + 1, 0 );
	const server = useMemo(
		() => ( {
			...createRestServer( { uploadsUrl: settings.uploadsUrl } ),
			...createImportRoutes(),
		} ),
		[ settings ]
	);
	const upload = useMemo(
		() => createImport( { server, site: settings, onChange: changed } ),
		[ server, settings ]
	);
	const sessions = useRef( {
		existing: [],
		asked: new Set(),
		chosen: {},
		made: {},
	} ).current;
	const [ started, setStarted ] = useState( false );
	const [ step, setStep ] = useState( 'upload' );
	const [ gap, setGap ] = useState( DEFAULT_GAP );
	const underway = summarise( upload.files ).underway.length > 0;

	// Leaving the page stops the files on their way; those that arrived are already in catches.
	useEffect( () => {
		if ( ! underway ) {
			return;
		}
		const warn = ( event ) => {
			event.preventDefault();
			event.returnValue = '';
		};
		window.addEventListener( 'beforeunload', warn );

		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ underway ] );

	const take = ( files ) => {
		if ( ! files.length ) {
			return;
		}
		setStarted( true );
		upload.start( Array.from( files ), { gap } );
	};
	const go = ( to ) => {
		setStep( to );
		window.scrollTo( 0, 0 );
	};

	return (
		<div className="creel-import">
			<StepBar step={ step } started={ started } go={ go } />
			{ ! started && (
				<Picker gap={ gap } setGap={ setGap } take={ take } />
			) }
			{ started && 'upload' === step && (
				<>
					<UploadProgress upload={ upload } settings={ settings } />
					<div className="creel-import-bar">
						<span className="creel-import-bar-note">
							{ __(
								'You can check the groups while files are still uploading.',
								'creel'
							) }
						</span>
						<Button
							variant="primary"
							onClick={ () => go( 'groups' ) }
						>
							{ __( 'Next: groups ›', 'creel' ) }
						</Button>
					</div>
				</>
			) }
			{ started && 'groups' === step && (
				<GroupsScreen
					upload={ upload }
					server={ server }
					sessions={ sessions }
					changed={ changed }
					onMoveOn={ () => go( 'fill' ) }
				/>
			) }
			{ started && 'fill' === step && (
				<FillIn upload={ upload } settings={ settings } />
			) }
		</div>
	);
}

/**
 * The steps, in order.
 */
const STEPS = [ 'upload', 'groups', 'fill' ];

/**
 * The step bar: Upload · Groups · Fill in. Once files are picked, Upload and Groups open with a
 * press; Fill in opens only through Groups' Next, which makes the sessions shown first.
 *
 * @param {Object}                 props
 * @param {string}                 props.step    The step shown.
 * @param {boolean}                props.started Whether files are picked.
 * @param {(step: string) => void} props.go      Opens a step.
 * @return {Element} The bar.
 */
function StepBar( { step, started, go } ) {
	const labels = {
		upload: __( 'Upload', 'creel' ),
		groups: __( 'Groups', 'creel' ),
		fill: __( 'Fill in', 'creel' ),
	};
	const furthest = started ? STEPS.indexOf( 'groups' ) : -1;

	return (
		<nav
			className="creel-import-steps"
			aria-label={ __( 'Photo import steps', 'creel' ) }
		>
			<ol>
				{ STEPS.map( ( each, i ) => {
					const current = each === step;
					const label = (
						<>
							<span
								className="creel-import-step-number"
								aria-hidden="true"
							>
								{ i + 1 }
							</span>
							{ labels[ each ] }
						</>
					);

					return (
						<li
							key={ each }
							className={ current ? 'is-current' : '' }
							aria-current={ current ? 'step' : undefined }
						>
							{ ! current && i <= furthest ? (
								<button
									type="button"
									className="creel-import-step-button"
									onClick={ () => go( each ) }
								>
									{ label }
								</button>
							) : (
								label
							) }
						</li>
					);
				} ) }
			</ol>
		</nav>
	);
}

/**
 * Fill in, until it's built (#58): the upload's catches, each opening its edit screen.
 *
 * @param {Object} props
 * @param {Object} props.upload   The import.
 * @param {Object} props.settings What the site takes.
 * @return {Element} The step.
 */
function FillIn( { upload, settings } ) {
	const catches = catchesOf( upload ).filter( ( each ) => each.catch );

	return (
		<div className="creel-import-fill">
			<p>
				{ sprintf(
					/* translators: %d: how many catches the upload made, such as 12. */
					_n(
						'%d catch is ready to fill in. Open it to give it its species, size and gear.',
						'%d catches are ready to fill in. Open each to give it its species, size and gear.',
						catches.length,
						'creel'
					),
					catches.length
				) }
			</p>
			<ul className="creel-import-files">
				{ catches.map( ( each, i ) => (
					<li key={ each.key } className="creel-import-file">
						<a
							href={ `${ settings.editUrl }?post=${ each.catch }&action=edit` }
						>
							{ sprintf(
								/* translators: %d: the catch's number in this upload, such as 3. */
								__( 'Catch %d', 'creel' ),
								i + 1
							) }
						</a>
					</li>
				) ) }
			</ul>
		</div>
	);
}

/**
 * Before the upload: the grouping gap, folded, over the tile that takes the files.
 *
 * @param {Object}                    props
 * @param {number}                    props.gap    The grouping gap, in minutes.
 * @param {(gap: number) => void}     props.setGap Changes it.
 * @param {(files: FileList) => void} props.take   Takes the files picked or dropped.
 * @return {Element} The picker.
 */
function Picker( { gap, setGap, take } ) {
	const [ dropping, setDropping ] = useState( false );
	const inputId = useId();

	return (
		<div className="creel-import-picker">
			<details className="creel-import-gap">
				<summary>
					{ sprintf(
						/* translators: %d: the grouping gap in minutes, such as 5. */
						_n(
							'Grouping: files taken within %d minute of each other make one catch',
							'Grouping: files taken within %d minutes of each other make one catch',
							gap,
							'creel'
						),
						gap
					) }
				</summary>
				<div className="creel-import-stepper">
					<Button
						variant="secondary"
						onClick={ () =>
							setGap( Math.max( SHORTEST_GAP, gap - 1 ) )
						}
						disabled={ gap <= SHORTEST_GAP }
						label={ __( 'Fewer minutes', 'creel' ) }
						showTooltip={ false }
					>
						−
					</Button>
					<output aria-live="polite">{ gap }</output>
					<Button
						variant="secondary"
						onClick={ () =>
							setGap( Math.min( LONGEST_GAP, gap + 1 ) )
						}
						disabled={ gap >= LONGEST_GAP }
						label={ __( 'More minutes', 'creel' ) }
						showTooltip={ false }
					>
						+
					</Button>
					<span>{ __( 'minutes', 'creel' ) }</span>
				</div>
			</details>
			<label
				htmlFor={ inputId }
				className={ `creel-import-tile${ dropping ? ' is-dropping' : '' }` }
				onDragOver={ ( event ) => {
					event.preventDefault();
					setDropping( true );
				} }
				onDragLeave={ () => setDropping( false ) }
				onDrop={ ( event ) => {
					event.preventDefault();
					setDropping( false );
					take( event.dataTransfer.files );
				} }
			>
				<input
					id={ inputId }
					type="file"
					className="screen-reader-text"
					accept="image/*,video/*,.heic,.heif"
					multiple
					onChange={ ( event ) => take( event.target.files ) }
				/>
				<span className="creel-import-tile-plus" aria-hidden="true">
					+
				</span>
				<span className="creel-import-tile-title">
					{ __( 'Add photos and videos', 'creel' ) }
				</span>
				<span className="creel-import-tile-help">
					{ __(
						'Gather them in one folder first, then pick them all.',
						'creel'
					) }
				</span>
			</label>
		</div>
	);
}

/**
 * How the upload stands: a summary and a progress bar, the files that need a look, those on
 * their way, and the files added folded into one line.
 *
 * @param {Object} props
 * @param {Object} props.upload   The import.
 * @param {Object} props.settings What the site takes.
 * @return {Element} The progress.
 */
function UploadProgress( { upload, settings } ) {
	const [ showAdded, setShowAdded ] = useState( false );
	const { needsALook, underway, added, progress } = summarise( upload.files );
	const row = ( file ) => (
		<FileRow
			key={ file.key }
			file={ file }
			upload={ upload }
			settings={ settings }
		/>
	);

	return (
		<div className="creel-import-upload">
			<div className="creel-import-summary">
				<p aria-live="polite">
					{ summaryOf( upload.files, needsALook, underway, added ) }
				</p>
				<progress
					max="1"
					value={ progress }
					aria-label={ __(
						'How much of the upload is done',
						'creel'
					) }
				/>
			</div>
			{ needsALook.length > 0 && (
				<ul
					className="creel-import-files is-needing-a-look"
					aria-label={ __( 'Files that need a look', 'creel' ) }
				>
					{ needsALook.map( row ) }
				</ul>
			) }
			{ underway.length > 0 && (
				<ul
					className="creel-import-files is-underway"
					aria-label={ __( 'Files on their way', 'creel' ) }
				>
					{ underway.map( row ) }
				</ul>
			) }
			{ added.length > 0 && (
				<div className="creel-import-added">
					<p>
						{ sprintf(
							/* translators: %d: how many files were added, such as 283. */
							__( '%d added ✓', 'creel' ),
							added.length
						) }
						{ ' · ' }
						<Button
							variant="link"
							aria-expanded={ showAdded }
							onClick={ () => setShowAdded( ! showAdded ) }
						>
							{ showAdded
								? __( 'Hide', 'creel' )
								: __( 'Show', 'creel' ) }
						</Button>
					</p>
					{ showAdded && (
						<ul
							className="creel-import-files"
							aria-label={ __( 'Files added', 'creel' ) }
						>
							{ added.map( row ) }
						</ul>
					) }
				</div>
			) }
		</div>
	);
}

/**
 * The summary line.
 *
 * @param {Object[]} files      The import's files.
 * @param {Object[]} needsALook Those that need a look.
 * @param {Object[]} underway   Those on their way.
 * @param {Object[]} added      Those added.
 * @return {string} The summary.
 */
function summaryOf( files, needsALook, underway, added ) {
	if ( files.some( ( file ) => 'reading' === file.status ) ) {
		return __( 'Reading when and where each file was taken…', 'creel' );
	}
	if ( underway.length ) {
		return sprintf(
			/* translators: 1: how many files are in, such as 17. 2: how many files were picked, such as 300. */
			__( 'Uploading: %1$d of %2$d files in', 'creel' ),
			files.length - underway.length,
			files.length
		);
	}
	const parts = [
		sprintf(
			/* translators: %d: how many files were added, such as 283. */
			_n( '%d file added', '%d files added', added.length, 'creel' ),
			added.length
		),
	];
	if ( needsALook.length ) {
		parts.push(
			sprintf(
				/* translators: %d: how many files need a look, such as 3. */
				_n(
					'%d needs a look',
					'%d need a look',
					needsALook.length,
					'creel'
				),
				needsALook.length
			)
		);
	}

	return parts.join( ' · ' );
}

/**
 * A file's row.
 *
 * @param {Object} props
 * @param {Object} props.file     The import's file.
 * @param {Object} props.upload   The import.
 * @param {Object} props.settings What the site takes.
 * @return {Element} The row.
 */
function FileRow( { file, upload, settings } ) {
	return (
		<li className={ `creel-import-file is-${ file.status }` }>
			<span className="creel-import-file-name">
				{ file.name }{ ' ' }
				<span className="creel-import-file-size">
					{ sprintf(
						/* translators: %s: a file's size in MB, such as 4.2. */
						__( '%s MB', 'creel' ),
						megabytes( file.size )
					) }
				</span>
			</span>
			<span className="creel-import-file-status">
				{ statusOf( file, upload, settings ) }
			</span>
			{ 'failed' === file.status && (
				<Button
					variant="secondary"
					size="compact"
					onClick={ () => upload.retry( file ) }
				>
					{ __( 'Retry', 'creel' ) }
				</Button>
			) }
		</li>
	);
}

/**
 * Where a file stands, as its row says it.
 *
 * @param {Object} file     The import's file.
 * @param {Object} upload   The import.
 * @param {Object} settings What the site takes.
 * @return {Element|string} What its row says.
 */
function statusOf( file, upload, settings ) {
	const catchLink = ( text ) => (
		<a href={ `${ settings.editUrl }?post=${ file.catch }&action=edit` }>
			{ text }
		</a>
	);
	switch ( file.status ) {
		case 'reading':
			return __( 'Reading…', 'creel' );
		case 'waiting':
			return __( 'Waiting', 'creel' );
		case 'checking':
			return __( 'Checking…', 'creel' );
		case 'uploading':
			return file.message
				? file.message
				: sprintf(
						/* translators: %d: how much of the file was sent, in percent, such as 45. */
						__( 'Uploading: %d%%', 'creel' ),
						Math.floor(
							( 100 * file.received ) / ( file.size || 1 )
						)
					);
		case 'added': {
			const number =
				upload.groups.findIndex( ( group ) =>
					group.files.includes( file )
				) + 1;

			return catchLink(
				sprintf(
					/* translators: %d: the catch's number in this upload, such as 3. */
					__( '✓ In catch %d', 'creel' ),
					number
				)
			);
		}
		case 'in-creel':
			return createInterpolateElement(
				__( 'Already in creel, on <catch />.', 'creel' ),
				{
					catch: catchLink(
						file.title ||
							sprintf(
								/* translators: %d: a catch's ID. */
								__( 'catch #%d', 'creel' ),
								file.catch
							)
					),
				}
			);
		case 'failed':
			return file.message
				? sprintf(
						/* translators: %s: why the upload failed, such as "The connection to the site was lost." */
						__( 'Failed after trying again: %s', 'creel' ),
						file.message
					)
				: __( 'Failed after trying again.', 'creel' );
		case 'too-big':
			return (
				file.message ||
				sprintf(
					/* translators: 1: the clip's size in MB, such as 612. 2: the biggest clip creel takes, in MB, such as 500. */
					__(
						'This clip is %1$s MB. creel takes clips up to %2$s MB: trim it on your phone, then upload it again.',
						'creel'
					),
					Math.ceil( file.size / 1000000 ),
					Math.round( settings.videoLimit / 1000000 )
				)
			);
		case 'no-videos':
			return file.message || settings.refusals.noVideos;
		case 'no-heic':
			return file.message || settings.refusals.noHeic;
		case 'refused':
			return file.message || settings.refusals.refused;
		default:
			return file.message;
	}
}

/**
 * A size in MB, to a tenth.
 *
 * @param {number} bytes The size in bytes.
 * @return {string} The size.
 */
function megabytes( bytes ) {
	return ( bytes / 1000000 ).toLocaleString( undefined, {
		minimumFractionDigits: 1,
		maximumFractionDigits: 1,
	} );
}
