/**
 * The Conditions box in More, in the catch editor and Fill in (decided in #115, moved in #169): the
 * catch's conditions as text in two columns, each with a small label, a correction marked "typed"
 * with a way to put creel's value back, and a line per source saying where the values came from
 * or why one is missing. Correct turns it into fields in the journal's unit system; Done closes
 * them. The sun stage and moon can't be typed: they follow the date, time and position.
 *
 * What it shows is worked out in conditions.js. The corrections are part of the form, saved with
 * the catch.
 *
 * License: GPL-2.0-or-later
 */
import { Button } from '@wordpress/components';
import { useId, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	FIELDS,
	badCorrections,
	boxRows,
	correctFields,
	fieldText,
	settled,
	sourceLines,
	typedAfter,
	unitOf,
	withoutCorrection,
} from './conditions';

/**
 * The box.
 *
 * @param {Object}                                  props
 * @param {import('./conditions').Conditions}       props.conditions The catch's conditions, as the catches route gives them.
 * @param {Object<string, string>}                  props.typed      The corrections as typed.
 * @param {(typed: Object<string, string>) => void} props.onChange   Takes the corrections as typed.
 * @param {import('./conditions').Site}             props.site       What it's shown with.
 * @return {Element} The box.
 */
export function ConditionsBox( { conditions, typed, onChange, site } ) {
	const [ open, setOpen ] = useState( false );
	const headingId = useId();
	const putBack = ( field ) => onChange( withoutCorrection( typed, field ) );

	return (
		<section className="creel-conditions-box" aria-labelledby={ headingId }>
			<div className="creel-conditions-box-head">
				<h2 id={ headingId }>{ __( 'Conditions', 'creel' ) }</h2>
				{ ! open && (
					<Button variant="link" onClick={ () => setOpen( true ) }>
						{ __( 'Correct', 'creel' ) }
					</Button>
				) }
			</div>
			<div className="creel-conditions-box-in">
				{ open ? (
					<CorrectFields
						conditions={ conditions }
						typed={ typed }
						onChange={ onChange }
						putBack={ putBack }
						site={ site }
						onDone={ () => {
							// Fields holding what isn't a number stay open, marked.
							if ( badCorrections( typed ).length ) {
								return;
							}
							onChange( settled( typed ) );
							setOpen( false );
						} }
					/>
				) : (
					<Rows
						rows={ boxRows( conditions, typed, site ) }
						putBack={ putBack }
					/>
				) }
				<ul className="creel-conditions-notes">
					{ sourceLines( conditions, typed, site ).map( ( line ) => (
						<li
							key={ line.text }
							className={ line.hidden ? 'is-hidden' : undefined }
						>
							<Line text={ line.text } url={ line.url } />
						</li>
					) ) }
				</ul>
			</div>
		</section>
	);
}

/**
 * The conditions as text, in two columns.
 *
 * @param {Object}                  props
 * @param {Array<Object>}           props.rows    The rows (see boxRows()).
 * @param {(field: string) => void} props.putBack Puts creel's value back for a field.
 * @return {Element|null} The rows, or nothing for none.
 */
function Rows( { rows, putBack } ) {
	if ( ! rows.length ) {
		return null;
	}

	return (
		<dl className="creel-conditions-list">
			{ rows.map( ( row ) => (
				<div key={ row.field }>
					<dt>{ row.label }</dt>
					<dd>
						{ row.text }
						{ row.typed && (
							<>
								{ ' ' }
								<Typed />{ ' ' }
								<PutBack
									creel={ row.creel }
									withValue
									onClick={ () => putBack( row.field ) }
								/>
							</>
						) }
					</dd>
				</div>
			) ) }
		</dl>
	);
}

/**
 * The fields Correct opens, each marked once typed in, then the sun stage and moon, which can't
 * be typed, and Done.
 *
 * @param {Object}                                  props
 * @param {import('./conditions').Conditions}       props.conditions The catch's conditions.
 * @param {Object<string, string>}                  props.typed      The corrections as typed.
 * @param {(typed: Object<string, string>) => void} props.onChange   Takes the corrections as typed.
 * @param {(field: string) => void}                 props.putBack    Puts creel's value back for a field.
 * @param {import('./conditions').Site}             props.site       What it's shown with.
 * @param {() => void}                              props.onDone     Closes the fields.
 * @return {Element} The fields.
 */
function CorrectFields( {
	conditions,
	typed,
	onChange,
	putBack,
	site,
	onDone,
} ) {
	const id = useId();
	const { names, units } = site;
	const text = ( condition ) =>
		fieldText( condition, typed, conditions, units );
	const type = ( condition ) => ( event ) =>
		onChange(
			typedAfter(
				typed,
				condition,
				event.target.value,
				conditions,
				units
			)
		);
	// A list offers none only where creel found none, as a value it found can only be corrected.
	const list = ( condition, choices, none, label ) => (
		<select
			id={ label ? undefined : `${ id }-${ condition }` }
			aria-label={ label }
			value={ text( condition ) }
			onChange={ type( condition ) }
		>
			{ undefined === conditions.values?.[ condition ] && (
				<option value="">{ none }</option>
			) }
			{ Object.entries( choices ).map( ( [ value, name ] ) => (
				<option key={ value } value={ value }>
					{ name }
				</option>
			) ) }
		</select>
	);
	const bad = badCorrections( typed );
	// Each number's field: the number is its first condition.
	const fieldOf = Object.fromEntries(
		Object.entries( FIELDS ).map( ( [ field, [ first ] ] ) => [
			first,
			field,
		] )
	);
	const number = ( condition ) => (
		<>
			<input
				id={ `${ id }-${ condition }` }
				type="text"
				inputMode="decimal"
				autoComplete="off"
				aria-invalid={
					bad.includes( fieldOf[ condition ] ) || undefined
				}
				value={ text( condition ) }
				placeholder={ __( 'none', 'creel' ) }
				onChange={ type( condition ) }
			/>
			<span className="creel-conditions-unit">
				{ unitOf( condition, units ) }
			</span>
		</>
	);
	// Clear is how a sunny sky reads at night, not a sky of its own.
	const skies = Object.fromEntries(
		Object.entries( names.skies ).filter( ( [ sky ] ) => 'clear' !== sky )
	);
	const controls = {
		sky: list( 'sky', skies, __( 'none', 'creel' ) ),
		air: number( 'air_temperature' ),
		wind: (
			<>
				{ number( 'wind_speed' ) }
				{ list(
					'wind_direction',
					Object.fromEntries(
						Object.entries( names.points ).map(
							( [ point, name ] ) => [
								point,
								/* translators: %s: a compass point, such as NW. */
								sprintf( __( 'from the %s', 'creel' ), name ),
							]
						)
					),
					__( 'from…', 'creel' ),
					__( 'Wind direction', 'creel' )
				) }
			</>
		),
		pressure: (
			<>
				{ number( 'pressure' ) }
				{ list(
					'pressure_trend',
					names.trends,
					__( 'trend…', 'creel' ),
					__( 'Pressure trend', 'creel' )
				) }
			</>
		),
		flow: number( 'flow' ),
		level: number( 'level' ),
		water: number( 'water_temperature' ),
	};
	const sunAndMoon = [
		names.sunStages[ conditions.values?.sun_stage ],
		names.moonPhases[ conditions.values?.moon_phase ],
	].filter( Boolean );

	return (
		<>
			<div className="creel-conditions-fields">
				{ correctFields( conditions, typed, site ).map( ( field ) => (
					<div
						key={ field.field }
						className={
							'creel-conditions-field' +
							( field.typed ? ' is-typed' : '' )
						}
					>
						<label
							htmlFor={ `${ id }-${ FIELDS[ field.field ][ 0 ] }` }
						>
							{ field.label }
						</label>
						<div className="creel-conditions-control">
							{ controls[ field.field ] }
						</div>
						{ field.typed && (
							<p className="creel-import-hint">
								<Typed />{ ' ' }
								{ field.creel &&
									sprintf(
										/* translators: %s: the value creel found, such as Fog. */
										__( 'creel found %s ·', 'creel' ),
										field.creel
									) }{ ' ' }
								<PutBack
									creel={ field.creel }
									onClick={ () => putBack( field.field ) }
								/>
							</p>
						) }
						{ ! field.typed && field.why && (
							<p className="creel-import-hint">{ field.why }</p>
						) }
						{ bad.includes( field.field ) && (
							<p className="creel-import-hint">
								{ __(
									'Type a number, or empty the field to keep creel’s value.',
									'creel'
								) }
							</p>
						) }
					</div>
				) ) }
				<div className="creel-conditions-field">
					<span className="creel-import-label">
						{ __( 'Sun stage and moon', 'creel' ) }
					</span>
					<p className="creel-conditions-worked-out">
						{ sunAndMoon.join( ' · ' ) || '–' }
					</p>
					<p className="creel-import-hint">
						{ __(
							'Worked out from the date, time and position.',
							'creel'
						) }
					</p>
				</div>
			</div>
			<p className="creel-conditions-done">
				<Button variant="secondary" onClick={ onDone }>
					{ __( 'Done', 'creel' ) }
				</Button>
			</p>
		</>
	);
}

/**
 * The mark on a correction.
 *
 * @return {Element} The mark.
 */
function Typed() {
	return (
		<span className="creel-conditions-typed">
			{ __( 'typed', 'creel' ) }
		</span>
	);
}

/**
 * The link that puts creel's value back for a correction, or removes one typed where creel found
 * none.
 *
 * @param {Object}     props
 * @param {string}     props.creel       creel's value as text, or '' for none.
 * @param {boolean}    [props.withValue] Whether the link names creel's value.
 * @param {() => void} props.onClick     Puts it back.
 * @return {Element} The link.
 */
function PutBack( { creel, withValue = false, onClick } ) {
	let text = __( 'Remove', 'creel' );
	if ( creel ) {
		text = withValue
			? /* translators: %s: the value creel found, such as Fog. */
				sprintf( __( 'Use creel’s value (%s)', 'creel' ), creel )
			: __( 'Use creel’s value', 'creel' );
	}

	return (
		<Button variant="link" onClick={ onClick }>
			{ text }
		</Button>
	);
}

/**
 * A line, with its link, whose text is between <a> and </a>.
 *
 * @param {Object} props
 * @param {string} props.text  The line.
 * @param {string} [props.url] Where its link leads, if it has one.
 * @return {Element} The line.
 */
function Line( { text, url } ) {
	const start = text.indexOf( '<a>' );
	const end = text.indexOf( '</a>' );
	if ( ! url || start < 0 || end < start ) {
		return <>{ text.replace( /<\/?a>/g, '' ) }</>;
	}

	return (
		<>
			{ text.slice( 0, start ) }
			<a href={ url }>{ text.slice( start + 3, end ) }</a>
			{ text.slice( end + 4 ) }
		</>
	);
}
