/**
 * Fill in's fields beyond the species: kept or released, the gear, the date and time, and the
 * position's pin map. Each shows a part of the form (see fill-in.js) and changes it with set().
 *
 * License: GPL-2.0-or-later
 */
import { Button } from '@wordpress/components';
import { useEffect, useId, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { createMap, pinIcon, PIN_ZOOM, L } from '../map/base-map';

/**
 * The view of a catch with no pin yet: the whole world.
 */
const WORLD = { center: [ 20, 0 ], zoom: 2 };

/**
 * Kept or released: two buttons, one pressed, or neither for not recorded. Pressing the one
 * pressed takes it off.
 *
 * @param {Object}                  props
 * @param {string}                  props.value    released, kept or ''.
 * @param {Object<string, string>}  props.choices  Labels by value.
 * @param {(value: string) => void} props.onChange Takes the new value.
 * @return {Element} The buttons.
 */
export function KeptOrReleased( { value, choices, onChange } ) {
	const id = useId();

	return (
		<div className="creel-import-field">
			<span id={ id } className="creel-import-label">
				{ __( 'Kept or released', 'creel' ) }
			</span>
			<div
				className="creel-import-toggles"
				role="group"
				aria-labelledby={ id }
			>
				{ Object.entries( choices ).map( ( [ choice, label ] ) => (
					<button
						key={ choice }
						type="button"
						className="creel-import-toggle"
						aria-pressed={ choice === value }
						onClick={ () =>
							onChange( choice === value ? '' : choice )
						}
					>
						{ label }
					</button>
				) ) }
			</div>
		</div>
	);
}

/**
 * The gear: the combo, which brings its rod, reel and lines with it on the server, the bait, and
 * the terminal tackle in order. Each offers the angler's current gear of its kind; an item the
 * catch holds that isn't offered (retired gear) shows by its name all the same. The tackle ends
 * with an empty choice that adds an item, and choosing "—" for an item takes it off. What picking
 * a combo changes is the screen's to say (combo recall).
 *
 * @param {Object}                                            props
 * @param {Object}                                            props.form    The form.
 * @param {(changes: Object) => void}                         props.set     Changes it.
 * @param {(combo: number) => void}                           props.onCombo Takes the combo picked, or 0.
 * @param {Object<string, Array<{id: number, name: string}>>} props.gear    The angler's gear by kind.
 * @param {Object<number, string>}                            props.names   Names of gear the form holds that isn't offered.
 * @return {Element} The gear.
 */
export function GearFields( { form, set, onCombo, gear, names } ) {
	const tackle = [ ...form.tackle, 0 ];

	return (
		<fieldset className="creel-import-field creel-import-gear">
			<legend className="creel-import-label">
				{ __( 'Gear', 'creel' ) }
			</legend>
			<GearChoice
				label={ __( 'Combo', 'creel' ) }
				value={ form.combo }
				items={ gear.combo }
				names={ names }
				onChange={ onCombo }
			/>
			<GearChoice
				label={ __( 'Bait', 'creel' ) }
				value={ form.bait }
				items={ gear.bait }
				names={ names }
				onChange={ ( bait ) => set( { bait } ) }
			/>
			{ tackle.map( ( item, at ) => (
				<GearChoice
					// The empty choice keeps its place at the end as items are added.

					key={ at }
					label={
						item
							? sprintf(
									/* translators: %d: a terminal tackle item's place in the list, such as 2. */
									__( 'Terminal tackle %d', 'creel' ),
									at + 1
								)
							: __( 'Add terminal tackle', 'creel' )
					}
					value={ item }
					items={ gear.tackle }
					names={ names }
					onChange={ ( picked ) => {
						const next = [ ...form.tackle ];
						if ( ! item ) {
							next.push( picked );
						} else if ( picked ) {
							next[ at ] = picked;
						} else {
							next.splice( at, 1 );
						}
						set( { tackle: next.filter( Boolean ) } );
					} }
				/>
			) ) }
			{ ! gear.combo.length &&
				! gear.bait.length &&
				! gear.tackle.length && (
					<p className="creel-import-hint">
						{ __(
							'Add your gear on the Gear screen, and it will be offered here.',
							'creel'
						) }
					</p>
				) }
		</fieldset>
	);
}

/**
 * One gear choice.
 *
 * @param {Object}                            props
 * @param {string}                            props.label    Its label.
 * @param {number}                            props.value    The item chosen, or 0.
 * @param {Array<{id: number, name: string}>} props.items    The items offered.
 * @param {Object<number, string>}            props.names    Names of items held but not offered.
 * @param {(id: number) => void}              props.onChange Takes the item chosen, or 0.
 * @return {Element} The choice.
 */
function GearChoice( { label, value, items, names, onChange } ) {
	const id = useId();
	const offered = items.some( ( item ) => item.id === value );

	return (
		<div className="creel-import-gear-choice">
			<label htmlFor={ id }>{ label }</label>
			<select
				id={ id }
				value={ String( value ) }
				onChange={ ( event ) =>
					onChange( Number( event.target.value ) )
				}
			>
				<option value="0">—</option>
				{ value && ! offered ? (
					<option value={ String( value ) }>
						{ names[ value ] ?? '…' }
					</option>
				) : null }
				{ items.map( ( item ) => (
					<option key={ item.id } value={ String( item.id ) }>
						{ item.name }
					</option>
				) ) }
			</select>
		</div>
	);
}

/**
 * The date and time where the fish was caught.
 *
 * @param {Object}                    props
 * @param {Object}                    props.form       The form.
 * @param {(changes: Object) => void} props.set        Changes it.
 * @param {boolean}                   props.broughtOut Whether the catch came without a date.
 * @return {Element} The fields.
 */
export function DateAndTime( { form, set, broughtOut } ) {
	const id = useId();

	return (
		<fieldset className="creel-import-field creel-import-when-fields">
			<legend className="creel-import-label">
				{ __( 'Date and time', 'creel' ) }
			</legend>
			<div className="creel-import-pair">
				<label htmlFor={ `${ id }-date` }>
					<span className="screen-reader-text">
						{ __( 'Date', 'creel' ) }
					</span>
					<input
						id={ `${ id }-date` }
						type="date"
						value={ form.date }
						onChange={ ( event ) =>
							set( { date: event.target.value } )
						}
					/>
				</label>
				<label htmlFor={ `${ id }-time` }>
					<span className="screen-reader-text">
						{ __( 'Time', 'creel' ) }
					</span>
					<input
						id={ `${ id }-time` }
						type="time"
						value={ form.time }
						onChange={ ( event ) =>
							set( { time: event.target.value } )
						}
					/>
				</label>
			</div>
			<p className="creel-import-hint">
				{ broughtOut
					? __(
							'No time in these files or their names: type in the date. A catch needs one to be published.',
							'creel'
						)
					: __( 'By the clock where the fish was caught.', 'creel' ) }
			</p>
		</fieldset>
	);
}

/**
 * The position: a map where a tap places the pin and a drag moves it, and Remove pin.
 *
 * @param {Object}                     props
 * @param {Object}                     props.form       The form.
 * @param {(changes: Object) => void}  props.set        Changes it.
 * @param {boolean}                    props.broughtOut Whether the catch came without a position.
 * @param {import('../map/look').Look} props.look       The map's look (Map_Look::pin_map()).
 * @return {Element} The field.
 */
export function PositionField( { form, set, broughtOut, look } ) {
	const id = useId();
	const element = useRef();
	const map = useRef( null );
	const pin = useRef( null );
	const setRef = useRef( set );
	setRef.current = set;
	const { latitude, longitude } = form;

	// The map, once.
	useEffect( () => {
		const made = createMap( element.current, look );
		map.current = made;
		if ( null !== latitude ) {
			made.setView( L.latLng( latitude, longitude ), PIN_ZOOM );
		} else {
			made.setView( WORLD.center, WORLD.zoom );
		}
		made.on( 'click', ( event ) =>
			setRef.current( positionOf( event.latlng.wrap() ) )
		);

		return () => {
			made.remove();
			map.current = null;
			pin.current = null;
		};
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps -- The view is set once; the pin follows below.

	// The pin, wherever the form puts it.
	useEffect( () => {
		if ( null === latitude ) {
			pin.current?.remove();
			pin.current = null;
			return;
		}
		const at = L.latLng( latitude, longitude );
		if ( pin.current ) {
			pin.current.setLatLng( at );
			return;
		}
		pin.current = L.marker( at, {
			icon: pinIcon(),
			draggable: true,
			keyboard: false,
		} ).addTo( map.current );
		pin.current.on( 'dragend', () =>
			setRef.current( positionOf( pin.current.getLatLng().wrap() ) )
		);
	}, [ latitude, longitude ] );

	return (
		<fieldset className="creel-import-field creel-import-position">
			<legend className="creel-import-label">
				{ __( 'Position', 'creel' ) }
			</legend>
			<p id={ id } className="creel-import-hint">
				{ broughtOut && null === latitude
					? __(
							'No position in these files. Tap the map where the fish was caught to place the pin.',
							'creel'
						)
					: __(
							'Tap the map to place the pin, and drag it to move it. Only you see the exact point.',
							'creel'
						) }
			</p>
			<div
				ref={ element }
				className="creel-import-map"
				aria-describedby={ id }
			/>
			{ null !== latitude && (
				<Button
					variant="link"
					onClick={ () => set( { latitude: null, longitude: null } ) }
				>
					{ __( 'Remove pin', 'creel' ) }
				</Button>
			) }
		</fieldset>
	);
}

/**
 * A map position as the form holds it, to 7 decimals (about a centimetre).
 *
 * @param {L.LatLng} at The position.
 * @return {{latitude: number, longitude: number}} The form's fields.
 */
function positionOf( at ) {
	return {
		latitude: Number( at.lat.toFixed( 7 ) ),
		longitude: Number( at.lng.toFixed( 7 ) ),
	};
}
