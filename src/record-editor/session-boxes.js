/**
 * The session editor's side boxes, in order: When (Date, From and To, the time zone behind a line
 * that opens its offsets), Where (the location), Cover (the cover, where it comes from, and Change
 * cover's strip), Catches (each with its cover, linked title and time, and Add a catch) and More
 * (the private note and Allow comments).
 *
 * License: GPL-2.0-or-later
 */
import { Button } from '@wordpress/components';
import { useId, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	AllowComments,
	LocationField,
	TextField,
} from '../photo-import/fill-in-screen';
import { stateText } from '../uploader/state-text';
import { automaticCover, coverLine, coverStrip } from './session';

/**
 * The kinds of file the cover's upload tile offers: photos, HEIC ones included.
 */
const PHOTOS = 'image/*,.heic,.heif';

/**
 * A box down the side.
 *
 * @param {Object}  props
 * @param {string}  props.title    Its heading.
 * @param {number}  [props.count]  A count beside the heading, if any.
 * @param {Element} props.children What it holds.
 * @return {Element} The box.
 */
function Box( { title, count, children } ) {
	return (
		<section className="creel-session-box">
			<h2>
				{ title }
				{ count > 0 && (
					<span className="creel-session-count">{ count }</span>
				) }
			</h2>
			<div className="creel-session-box-in">{ children }</div>
		</section>
	);
}

/**
 * A field of one line, such as a date or a time.
 *
 * @param {Object}                  props
 * @param {string}                  props.label       Its label.
 * @param {string}                  props.type        Its input's type.
 * @param {string}                  props.value       What it holds.
 * @param {(value: string) => void} props.onChange    Takes what's typed.
 * @param {string}                  [props.help]      What it's for.
 * @param {string}                  [props.className] More classes.
 * @return {Element} The field.
 */
function LineField( { label, type, value, onChange, help, className = '' } ) {
	const id = useId();

	return (
		<div className={ `creel-import-field ${ className }` }>
			<label htmlFor={ id }>{ label }</label>
			<input
				id={ id }
				type={ type }
				value={ value }
				aria-describedby={ help ? `${ id }-help` : undefined }
				onChange={ ( event ) => onChange( event.target.value ) }
			/>
			{ help && (
				<p id={ `${ id }-help` } className="creel-import-hint">
					{ help }
				</p>
			) }
		</div>
	);
}

/**
 * When: the date, needed to publish, From and To, and the time zone, which the session takes from
 * the site's unless an offset is picked.
 *
 * @param {Object}                          props
 * @param {import('./session').SessionForm} props.form     The form.
 * @param {(change: Object) => void}        props.set      Changes the form.
 * @param {string}                          props.timeZone The time zone the offset comes from when none is picked.
 * @param {string[]}                        props.offsets  The offsets that can be picked.
 * @return {Element} The box.
 */
export function WhenBox( { form, set, timeZone, offsets } ) {
	const zoneId = useId();

	return (
		<Box title={ __( 'When', 'creel' ) }>
			<div className="creel-session-when">
				<LineField
					className="creel-session-date"
					label={ __( 'Date', 'creel' ) }
					type="date"
					value={ form.date }
					help={ __( 'Needed to publish.', 'creel' ) }
					onChange={ ( date ) => set( { date } ) }
				/>
				<LineField
					label={ __( 'From', 'creel' ) }
					type="time"
					value={ form.from }
					onChange={ ( from ) => set( { from } ) }
				/>
				<LineField
					label={ __( 'To', 'creel' ) }
					type="time"
					value={ form.to }
					onChange={ ( to ) => set( { to } ) }
				/>
			</div>
			<p className="creel-import-hint">
				{ __(
					'As the clock read where you fished. An end before the start is on the next day.',
					'creel'
				) }
			</p>
			<details className="creel-session-zone">
				<summary>
					{ sprintf(
						/* translators: %s: a time zone, such as America/Chicago, or an offset from UTC, such as UTC-05:00. */
						__( 'Time zone: %s', 'creel' ),
						form.offset
							? /* translators: %s: an offset from UTC, such as -05:00. */
								sprintf( __( 'UTC%s', 'creel' ), form.offset )
							: timeZone
					) }
				</summary>
				<div className="creel-import-field">
					<label htmlFor={ zoneId }>
						{ __( 'Time zone', 'creel' ) }
					</label>
					<select
						id={ zoneId }
						value={ form.offset }
						onChange={ ( event ) =>
							set( { offset: event.target.value } )
						}
					>
						<option value="">
							{ sprintf(
								/* translators: %s: a time zone, such as America/Chicago. */
								__( '%s time on that date', 'creel' ),
								timeZone
							) }
						</option>
						{ offsets.map( ( offset ) => (
							<option key={ offset } value={ offset }>
								{
									/* translators: %s: an offset from UTC, such as -05:00. */
									sprintf( __( 'UTC%s', 'creel' ), offset )
								}
							</option>
						) ) }
					</select>
				</div>
			</details>
		</Box>
	);
}

/**
 * Where: the location, one of the angler's or a new name.
 *
 * @param {Object}                            props
 * @param {import('./session').SessionForm}   props.form      The form.
 * @param {(change: Object) => void}          props.set       Changes the form.
 * @param {Array<{id: number, name: string}>} props.locations The angler's locations.
 * @return {Element} The box.
 */
export function WhereBox( { form, set, locations } ) {
	return (
		<Box title={ __( 'Where', 'creel' ) }>
			<LocationField
				value={ form.location }
				locations={ locations }
				onChange={ ( location ) => set( { location } ) }
			/>
		</Box>
	);
}

/**
 * Cover: the cover as a picture and where it comes from. Change cover opens a strip: Automatic
 * first, then the story's photos and the catches' covers, then a tile that uploads one.
 *
 * @param {Object}                          props
 * @param {import('./session').SessionForm} props.form    The form.
 * @param {(change: Object) => void}        props.set     Changes the form.
 * @param {Object}                          props.answer  The session, as the route last gave it.
 * @param {Object}                          props.uploads The uploads onto the session (see useUploads()).
 * @return {Element} The box.
 */
export function CoverBox( { form, set, answer, uploads } ) {
	const [ open, setOpen ] = useState( false );
	const name = useId();
	const { photos, fallback } = answer.cover_choices;
	const automatic = automaticCover( { story: form.story, photos, fallback } );
	const strip = coverStrip( {
		story: form.story,
		catches: answer.catches,
		photos,
		picked: form.cover,
	} );
	// The strip knows a photo placed in the story since the session was read, by its image.
	const shown = form.cover
		? strip.find( ( photo ) => photo.id === form.cover )?.url
		: automatic?.url;
	const latest = uploads.items[ uploads.items.length - 1 ];

	return (
		<Box title={ __( 'Cover', 'creel' ) }>
			{ shown && (
				<img
					className="creel-session-cover"
					src={ shown }
					alt={ __( 'The session’s cover', 'creel' ) }
				/>
			) }
			<p className="creel-import-hint">
				{ coverLine( form.cover, automatic ) }
			</p>
			<div>
				<Button
					variant="secondary"
					size="compact"
					aria-expanded={ open }
					onClick={ () => setOpen( ! open ) }
				>
					{ open
						? __( 'Done', 'creel' )
						: __( 'Change cover', 'creel' ) }
				</Button>
			</div>
			{ open && (
				<fieldset className="creel-session-covers">
					<legend className="screen-reader-text">
						{ __( 'Cover', 'creel' ) }
					</legend>
					<CoverTile
						name={ name }
						picked={ ! form.cover }
						url={ automatic?.url }
						label={ __( 'Automatic', 'creel' ) }
						shown
						onPick={ () => set( { cover: 0 } ) }
					/>
					{ strip.map( ( photo, place ) => (
						<CoverTile
							key={ photo.id }
							name={ name }
							picked={ form.cover === photo.id }
							url={ photo.thumb }
							label={ sprintf(
								/* translators: %d: a photo's place in the strip, from 1. */
								__( 'Photo %d', 'creel' ),
								place + 1
							) }
							onPick={ () => set( { cover: photo.id } ) }
						/>
					) ) }
					<input
						id={ `${ name }-upload` }
						type="file"
						className="screen-reader-text creel-session-upload"
						accept={ PHOTOS }
						disabled={ uploads.underway }
						onChange={ ( event ) => {
							uploads.add( event.target.files );
							event.target.value = '';
						} }
					/>
					<label
						htmlFor={ `${ name }-upload` }
						className="creel-session-cover-tile is-upload"
					>
						<span aria-hidden="true">+</span>
						<span className="screen-reader-text">
							{ __( 'Upload a photo', 'creel' ) }
						</span>
					</label>
				</fieldset>
			) }
			{ latest && (
				<p className="creel-import-hint" role="status">
					{ stateText( latest ) }
				</p>
			) }
		</Box>
	);
}

/**
 * One of the strip's choices.
 *
 * @param {Object}     props
 * @param {string}     props.name    The strip's name, which its choices share.
 * @param {boolean}    props.picked  Whether it's the one picked.
 * @param {string}     [props.url]   Its picture, if it has one.
 * @param {string}     props.label   What it's called.
 * @param {boolean}    [props.shown] Whether its name shows on it, not only to screen readers.
 * @param {() => void} props.onPick  Picks it.
 * @return {Element} The choice.
 */
function CoverTile( { name, picked, url, label, shown = false, onPick } ) {
	const id = useId();

	return (
		<label
			htmlFor={ id }
			className={ `creel-session-cover-tile${
				picked ? ' is-picked' : ''
			}` }
		>
			<input
				id={ id }
				type="radio"
				className="screen-reader-text"
				name={ name }
				checked={ picked }
				onChange={ onPick }
			/>
			{ url && <img src={ url } alt="" /> }
			<span
				className={
					shown ? 'creel-session-cover-name' : 'screen-reader-text'
				}
			>
				{ label }
			</span>
		</label>
	);
}

/**
 * Catches: each with its cover, linked title and time, marked Draft when it is one and "Outside
 * the session's times" when it is, then Add a catch.
 *
 * @param {Object}                 props
 * @param {Array<Object>}          props.catches     The session's catches, as the route lists them.
 * @param {string|null}            props.addCatchUrl Where Add New Catch in this session is, or null.
 * @param {(event: Event) => void} props.onAddCatch  Hears Add a catch pressed, before it's followed.
 * @return {Element} The box.
 */
export function CatchesBox( { catches, addCatchUrl, onAddCatch } ) {
	return (
		<Box title={ __( 'Catches', 'creel' ) } count={ catches.length }>
			{ catches.length > 0 ? (
				<ul className="creel-session-catches">
					{ catches.map( ( each ) => (
						<li key={ each.id }>
							{ each.cover ? (
								<img src={ each.cover.thumb } alt="" />
							) : (
								<span className="creel-session-no-cover" />
							) }
							<span className="creel-session-catch">
								<a href={ each.edit_link }>{ each.title }</a>
								<span className="creel-import-hint">
									{ [
										each.time,
										each.draft && __( 'Draft', 'creel' ),
									]
										.filter( Boolean )
										.join( ' · ' ) }
									{ each.outside && (
										<>
											{ ( each.time || each.draft ) &&
												' · ' }
											<strong className="creel-session-outside">
												{ __(
													'Outside the session’s times',
													'creel'
												) }
											</strong>
										</>
									) }
								</span>
							</span>
						</li>
					) ) }
				</ul>
			) : (
				<p className="creel-import-hint">
					{ __(
						'No catches yet. Add one here, or group catches into this session from All Catches.',
						'creel'
					) }
				</p>
			) }
			{ addCatchUrl && (
				<div>
					<Button
						variant="secondary"
						href={ addCatchUrl }
						onClick={ onAddCatch }
					>
						{ __( 'Add a catch', 'creel' ) }
					</Button>
				</div>
			) }
		</Box>
	);
}

/**
 * More: the private note, and Allow comments.
 *
 * @param {Object}                          props
 * @param {import('./session').SessionForm} props.form The form.
 * @param {(change: Object) => void}        props.set  Changes the form.
 * @return {Element} The box.
 */
export function MoreBox( { form, set } ) {
	return (
		<Box title={ __( 'More', 'creel' ) }>
			<TextField
				label={ __( 'Private note', 'creel' ) }
				help={ __(
					'Only for you: it’s seen here and nowhere on the site.',
					'creel'
				) }
				value={ form.privateNote }
				onChange={ ( privateNote ) => set( { privateNote } ) }
			/>
			<AllowComments
				value={ form.allowComments }
				onChange={ ( allowComments ) => set( { allowComments } ) }
			/>
		</Box>
	);
}
