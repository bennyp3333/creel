/**
 * Fill in's fields beyond the species: kept or released, the Personal best tick, the gear with its
 * combo line, and the position's pin map. Each shows a part of the form (see fill-in.js) and
 * changes it with set(). The date and time are the when line's (see fill-in-when.js).
 *
 * License: GPL-2.0-or-later
 */
import { Button } from '@wordpress/components';
import {
	createInterpolateElement,
	Fragment,
	useEffect,
	useId,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Combobox } from '../combobox/combobox';
import { isCalled, labelOf, leftHolding, matching } from '../combobox/options';
import { createMap, pinIcon, PIN_ZOOM, L } from '../map/base-map';
import { comboLine } from './combo-line';
import { PART_KINDS } from './fill-in';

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
 * The Personal best tick under Size, with the trophy before its words in every state (see
 * personal-best.js): ticked on the angler's pick, greyed and ticked on creel's, and unticked with a
 * hint when the angler's pick stands but this fish beats every other of its species. Ticking it
 * makes this fish the angler's pick, the greyed tick included; unticking their pick hands it back
 * to creel.
 *
 * @param {Object}                                                                                          props
 * @param {{state: import('./personal-best').TickState, pick: import('./personal-best').StandingPick|null}} props.shown       How it shows (see tickShown()).
 * @param {string}                                                                                          props.speciesName The species' name, or ''.
 * @param {string}                                                                                          props.trophy      The trophy, as SVG.
 * @param {boolean}                                                                                         props.disabled    Whether it can't be ticked, as for a catch with no species.
 * @param {(picked: boolean) => void}                                                                       props.onChange    Takes whether the angler picks this fish.
 * @return {Element} The tick.
 */
export function PersonalBestTick( {
	shown,
	speciesName,
	trophy,
	disabled,
	onChange,
} ) {
	const id = useId();
	const { state, pick } = shown;
	let help = '';
	if ( 'hand' === state ) {
		help = __(
			'Your pick. It stays your personal best until you untick it.',
			'creel'
		);
	} else if ( 'creels' === state ) {
		help = speciesName
			? sprintf(
					/* translators: %s: a species, such as Brown Trout. */
					__(
						'Your biggest %s, so creel marks it. Tick to keep it as your personal best even when a bigger one comes in.',
						'creel'
					),
					speciesName
				)
			: __(
					'Your biggest of its species, so creel marks it. Tick to keep it as your personal best even when a bigger one comes in.',
					'creel'
				);
	}

	return (
		<div className={ `creel-import-personal-best is-${ state }` }>
			<div className="creel-import-field creel-import-tick">
				<input
					id={ id }
					type="checkbox"
					checked={ 'hand' === state || 'creels' === state }
					disabled={ disabled }
					aria-describedby={
						help || pick ? `${ id }-help` : undefined
					}
					onChange={ () => onChange( 'hand' !== state ) }
				/>
				<label htmlFor={ id }>
					<span
						className="creel-import-trophy"
						aria-hidden="true"
						// The site's own icon, drawn by Icons::svg().
						dangerouslySetInnerHTML={ { __html: trophy } }
					/>
					{ __( 'Personal best', 'creel' ) }
				</label>
			</div>
			{ help && (
				<p id={ `${ id }-help` } className="creel-import-hint">
					{ help }
				</p>
			) }
			{ 'hint' === state && (
				<p id={ `${ id }-help` } className="creel-import-pick-hint">
					{ createInterpolateElement(
						sprintf(
							/* translators: 1: the angler's pick, such as Brown Trout · 22 in, linked. 2: its date, such as April 4, 2026. */
							__(
								'This fish beats your pick, %1$s of %2$s. Tick to make this one your personal best.',
								'creel'
							),
							'<pick />',
							'<date />'
						),
						{
							pick: <a href={ pick.link }>{ pick.title }</a>,
							date: <span>{ pick.date }</span>,
						}
					) }
				</p>
			) }
		</div>
	);
}

/**
 * The gear: the combo, which brings its rod, reel and lines with it on the server, its combo line,
 * the bait, and the terminal tackle in order. Each lists the angler's current gear of its kind
 * under it as it's typed (combobox/), a bait or terminal tackle with its gear note; an item the
 * catch holds that isn't offered (retired gear) shows the same way. The tackle ends with an empty
 * field that adds an item, and emptying an item's field takes it off. What picking a combo changes
 * is the screen's to say (combo recall).
 *
 * @param {Object}                                                      props
 * @param {Object}                                                      props.form      The form.
 * @param {(changes: Object) => void}                                   props.set       Changes it.
 * @param {(combo: number) => void}                                     props.onCombo   Takes the combo picked, or 0.
 * @param {Object<string, Array<import('../combobox/options').Option>>} props.gear      The angler's gear by kind, each combo with its own parts.
 * @param {Object<number, import('../combobox/options').Option>}        props.unoffered Gear the form holds that isn't offered, by ID.
 * @return {Element} The gear.
 */
export function GearFields( { form, set, onCombo, gear, unoffered } ) {
	const tackle = [ ...form.tackle, 0 ];
	const combo = comboLine( form, gear, unoffered );

	return (
		<fieldset className="creel-import-field creel-import-gear">
			<legend className="creel-import-label">
				{ __( 'Gear', 'creel' ) }
			</legend>
			<GearChoice
				label={ __( 'Combo', 'creel' ) }
				value={ form.combo }
				items={ gear.combo }
				unoffered={ unoffered }
				onChange={ onCombo }
			/>
			{ combo && (
				<ComboParts
					// Another combo's parts start shut.
					key={ form.combo }
					combo={ combo }
					gear={ gear }
					unoffered={ unoffered }
					onChange={ ( parts ) => set( { parts } ) }
				/>
			) }
			<GearChoice
				label={ __( 'Bait', 'creel' ) }
				value={ form.bait }
				items={ gear.bait }
				unoffered={ unoffered }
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
					unoffered={ unoffered }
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
 * The combo line, under the Combo field: the catch's parts in one small line, each that differs
 * from the combo's own marked, then Change for this catch. That opens Rod, Reel, Main line and
 * Leader, each labelled "changed" when it differs, with Done and "Back to <combo>'s parts". A part
 * changed is the catch's own, which the next catch in its session carries over.
 *
 * @param {Object}                                                      props
 * @param {import('./combo-line').ComboLine}                            props.combo     The combo and its parts, as the line shows them.
 * @param {Object<string, Array<import('../combobox/options').Option>>} props.gear      The angler's gear by kind.
 * @param {Object<number, import('../combobox/options').Option>}        props.unoffered Gear the form holds that isn't offered, by ID.
 * @param {(parts: import('./fill-in').Parts) => void}                  props.onChange  Takes the catch's parts.
 * @return {Element} The line, or its fields while they're open.
 */
function ComboParts( { combo, gear, unoffered, onChange } ) {
	const id = useId();
	const [ open, setOpen ] = useState( false );
	const opener = useRef();
	const fields = useRef();
	const done = useRef();
	// Whether the focus goes with the line or the fields as they swap, so it isn't lost.
	const moved = useRef( false );
	const labels = {
		rod: __( 'Rod', 'creel' ),
		reel: __( 'Reel', 'creel' ),
		main_line: __( 'Main line', 'creel' ),
		leader: __( 'Leader', 'creel' ),
	};

	useEffect( () => {
		if ( moved.current ) {
			moved.current = false;
			( open ? fields : opener ).current?.focus();
		}
	}, [ open ] );

	const toggle = ( opening ) => {
		moved.current = true;
		setOpen( opening );
	};

	if ( ! open ) {
		return (
			<p className="creel-import-combo-line">
				{ combo.shown.map( ( shown, at ) => (
					<Fragment key={ shown.part || 'none' }>
						{ at > 0 && ' · ' }
						<span
							className={
								shown.changed
									? 'creel-import-part is-changed'
									: 'creel-import-part'
							}
						>
							{ shown.changed && (
								<span aria-hidden="true">● </span>
							) }
							{ shown.text }
							{ shown.changed && (
								<span className="screen-reader-text">
									{ ' ' }
									{ __( '(changed)', 'creel' ) }
								</span>
							) }
						</span>
					</Fragment>
				) ) }
				{ ' · ' }
				<button
					ref={ opener }
					type="button"
					className="button-link creel-import-combo-change"
					onClick={ () => toggle( true ) }
				>
					{ __( 'Change for this catch', 'creel' ) }
				</button>
			</p>
		);
	}

	return (
		<div
			ref={ fields }
			className="creel-import-parts"
			role="group"
			aria-label={ __( 'Parts for this catch', 'creel' ) }
			aria-describedby={ `${ id }-hint` }
			tabIndex={ -1 }
		>
			{ Object.entries( PART_KINDS ).map( ( [ part, kind ] ) => (
				<GearChoice
					key={ part }
					label={
						<>
							{ labels[ part ] }
							{ combo.changed.includes( part ) && (
								<>
									{ ' ' }
									<em className="creel-import-part-changed">
										{ __( 'changed', 'creel' ) }
									</em>
								</>
							) }
						</>
					}
					value={ combo.held[ part ] }
					items={ gear[ kind ] ?? [] }
					unoffered={ unoffered }
					onChange={ ( picked ) =>
						onChange( { ...combo.held, [ part ]: picked } )
					}
				/>
			) ) }
			<p id={ `${ id }-hint` } className="creel-import-hint">
				{ __(
					'For this catch. The next catch in its fishing session starts with them.',
					'creel'
				) }
			</p>
			<p className="creel-import-parts-foot">
				<Button
					ref={ done }
					variant="secondary"
					onClick={ () => toggle( false ) }
				>
					{ __( 'Done', 'creel' ) }
				</Button>
				{ combo.own && combo.changed.length > 0 && (
					<Button
						variant="link"
						onClick={ () => {
							// The button goes once the parts are the combo's.
							done.current.focus();
							onChange( { ...combo.own } );
						} }
					>
						{ sprintf(
							/* translators: %s: a combo's name, such as Combo 1. */
							__( 'Back to %s’s parts', 'creel' ),
							combo.name
						) }
					</Button>
				) }
			</p>
		</div>
	);
}

/**
 * One gear field. It shows an item by its label, and holds one only by a pick, or by the item's
 * whole label or name typed: leaving it with text that's no item's brings back the one it held,
 * and leaving it empty takes the item off. Enter takes the top match for what's typed, or what the
 * field holds once left, before it means Next.
 *
 * @param {Object}                                               props
 * @param {string|Element}                                       props.label     Its label.
 * @param {number}                                               props.value     The item chosen, or 0.
 * @param {Array<import('../combobox/options').Option>}          props.items     The items offered.
 * @param {Object<number, import('../combobox/options').Option>} props.unoffered Items held but not offered, by ID.
 * @param {(id: number) => void}                                 props.onChange  Takes the item chosen, or 0.
 * @return {Element} The field.
 */
function GearChoice( { label, value, items, unoffered, onChange } ) {
	const id = useId();
	const offered = items.find( ( item ) => item.id === value );
	// The item held: none, or one not offered that isn't read yet, which shows as ….
	const held = offered ?? unoffered[ value ];
	const unread = Boolean( value && ! held );
	const heldLabel = unread ? '…' : labelOf( held );
	const [ text, setText ] = useState( heldLabel );
	// The items a name can take: those offered, and the one held.
	const listed = held && ! offered ? [ ...items, held ] : items;
	// The bare name of the item held isn't a search: its top match may be another item of that name.
	// Nor is anything typed over one not read yet, as it may be that name.
	const typed =
		'' !== text.trim() && ! unread && ! ( held && isCalled( held, text ) );

	// An item picked, carried over or copied shows its label.
	useEffect( () => setText( heldLabel ), [ heldLabel ] );

	const leave = () => {
		const kept = leftHolding( text, value, listed );
		setText(
			kept === value
				? heldLabel
				: labelOf( listed.find( ( item ) => item.id === kept ) )
		);
		if ( kept !== value ) {
			onChange( kept );
		}

		return kept !== value;
	};

	return (
		<div className="creel-import-gear-choice">
			<label htmlFor={ id }>{ label }</label>
			<Combobox
				id={ id }
				value={ text }
				onChange={ setText }
				options={ ( browsing ) =>
					matching( items, browsing && ! typed ? '' : text ).map(
						( item ) => ( {
							key: String( item.id ),
							id: item.id,
							label: labelOf( item ),
						} )
					)
				}
				onPick={ ( option ) => {
					setText(
						labelOf(
							items.find( ( item ) => item.id === option.id )
						)
					);
					onChange( option.id );
				} }
				// Not the field's own label, which names it.
				listLabel={ __( 'Suggestions', 'creel' ) }
				pickTop={ typed }
				enterKeyHint="next"
				onKeyDown={ ( event ) => {
					// What's typed is taken before Enter means Next, which saves the form.
					if (
						'Enter' === event.key &&
						! event.isDefaultPrevented() &&
						! event.nativeEvent.isComposing &&
						leave()
					) {
						event.preventDefault();
					}
				} }
				onBlur={ leave }
			/>
		</div>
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
