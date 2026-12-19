/**
 * The gear editor's sections, in one column: the kind as tiles with creel's icons; the photo as a
 * small square beside the name and note (above them on a phone), which opens WordPress's media
 * window; a bait's or tackle's type, or a combo's parts; and the shop links as cards.
 *
 * License: GPL-2.0-or-later
 */
import { Button } from '@wordpress/components';
import { useEffect, useId, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Combobox } from '../combobox/combobox';
import { matching } from '../combobox/options';
import { linkTyped } from './gear';

/**
 * A section of the column.
 *
 * @param {Object}  props
 * @param {string}  [props.title]  Its heading, if it has one.
 * @param {string}  [props.id]     Its heading's ID, for what it names.
 * @param {Element} props.children What it holds.
 * @return {Element} The section.
 */
function Section( { title, id, children } ) {
	return (
		<section className="creel-gear-section">
			{ title && <h2 id={ id }>{ title }</h2> }
			{ children }
		</section>
	);
}

/**
 * The kind: seven tiles, each with creel's icon, picked like radio buttons.
 *
 * @param {Object}                                             props
 * @param {Array<{kind: string, label: string, icon: string}>} props.kinds    The kinds, with their icons as SVG.
 * @param {string}                                             props.value    The kind picked.
 * @param {(kind: string) => void}                             props.onChange Takes the kind picked.
 * @return {Element} The section.
 */
export function KindTiles( { kinds, value, onChange } ) {
	const id = useId();

	return (
		<Section title={ __( 'Kind', 'creel' ) } id={ id }>
			<div
				className="creel-gear-kinds"
				role="radiogroup"
				aria-labelledby={ id }
			>
				{ kinds.map( ( { kind, label, icon } ) => (
					<label
						key={ kind }
						htmlFor={ `${ id }-${ kind }` }
						className={ `creel-gear-kind${
							kind === value ? ' is-picked' : ''
						}` }
					>
						<input
							id={ `${ id }-${ kind }` }
							type="radio"
							name={ `${ id }-kind` }
							value={ kind }
							checked={ kind === value }
							onChange={ () => onChange( kind ) }
						/>
						<span
							className="creel-gear-kind-icon"
							// creel's own drawing, from Icons::svg().
							dangerouslySetInnerHTML={ { __html: icon } }
						/>
						<span>{ label }</span>
					</label>
				) ) }
			</div>
		</Section>
	);
}

/**
 * The photo as a small square, then the name and the note beside it, or under it on a phone.
 *
 * @param {Object}                    props
 * @param {import('./gear').GearForm} props.form The form.
 * @param {(change: Object) => void}  props.set  Changes the form.
 * @param {Element}                   props.note The note's field.
 * @return {Element} The section.
 */
export function PhotoAndName( { form, set, note } ) {
	const id = useId();

	return (
		<Section>
			<div className="creel-gear-photo-row">
				<PhotoSquare
					photo={ form.photo }
					onChange={ ( photo ) => set( { photo } ) }
				/>
				<div className="creel-gear-words">
					<div className="creel-import-field">
						<label htmlFor={ id }>{ __( 'Name', 'creel' ) }</label>
						<input
							id={ id }
							type="text"
							autoComplete="off"
							value={ form.name }
							placeholder={ __(
								'Such as Combo 4, or the product’s name',
								'creel'
							) }
							onChange={ ( event ) =>
								set( { name: event.target.value } )
							}
						/>
					</div>
					{ note }
				</div>
			</div>
		</Section>
	);
}

/**
 * The photo's square: pressing it opens WordPress's media window, to pick a photo or upload one,
 * and Remove under it takes the photo away.
 *
 * @param {Object}                                          props
 * @param {{id: number, url: string}|null}                  props.photo    The photo, or null for none.
 * @param {(photo: {id: number, url: string}|null) => void} props.onChange Takes the photo picked, or null.
 * @return {Element} The square.
 */
function PhotoSquare( { photo, onChange } ) {
	const frame = useRef();
	// The window is made once, so it hears of the photo and the form as they are now.
	const now = useRef( { photo, onChange } );
	now.current = { photo, onChange };
	const media = window.wp?.media;

	const open = () => {
		if ( ! frame.current ) {
			frame.current = media( {
				title: __( 'Gear item photo', 'creel' ),
				library: { type: 'image' },
				button: { text: __( 'Use as photo', 'creel' ) },
				multiple: false,
			} );
			frame.current.on( 'open', () => {
				const picked = now.current.photo;
				frame.current
					.state()
					.get( 'selection' )
					.reset( picked ? [ media.attachment( picked.id ) ] : [] );
			} );
			frame.current.on( 'select', () => {
				const picked = frame.current
					.state()
					.get( 'selection' )
					.first()
					.toJSON();
				now.current.onChange( {
					id: picked.id,
					url: picked.sizes?.medium?.url ?? picked.url,
				} );
			} );
		}
		frame.current.open();
	};

	return (
		<div className="creel-gear-photo">
			<button
				type="button"
				className={ `creel-gear-photo-square${
					photo ? ' has-photo' : ''
				}` }
				aria-label={
					photo
						? __( 'Change the photo', 'creel' )
						: __( 'Add a photo', 'creel' )
				}
				disabled={ ! media }
				onClick={ open }
			>
				{ photo ? (
					<>
						<img src={ photo.url } alt="" />
						<span className="creel-gear-photo-change">
							{ __( 'Change', 'creel' ) }
						</span>
					</>
				) : (
					<span>
						{ __( '+ Photo', 'creel' ) }
						<small>{ __( 'optional', 'creel' ) }</small>
					</span>
				) }
			</button>
			{ photo && (
				<Button
					variant="link"
					isDestructive
					// Told apart from the shop links' Remove, with its word first.
					label={ __( 'Remove the photo', 'creel' ) }
					showTooltip={ false }
					onClick={ () => onChange( null ) }
				>
					{ __( 'Remove', 'creel' ) }
				</Button>
			) }
		</div>
	);
}

/**
 * A field that takes one of a list's names, or a new one, offering them as it's typed in.
 *
 * @param {Object}                  props
 * @param {string}                  props.id       The field's ID.
 * @param {string}                  props.value    What it holds.
 * @param {string[]}                props.names    The names it offers.
 * @param {(value: string) => void} props.onChange Takes what's typed or picked.
 * @param {Object}                  [props.field]  More of the field's attributes.
 * @return {Element} The field.
 */
function NameCombobox( { id, value, names, onChange, ...field } ) {
	const listed = names.map( ( name ) => ( { name } ) );

	return (
		<Combobox
			{ ...field }
			id={ id }
			value={ value }
			onChange={ onChange }
			options={ ( browsing ) =>
				matching(
					listed,
					browsing && names.includes( value ) ? '' : value
				).map( ( { name } ) => ( { key: name, name, label: name } ) )
			}
			onPick={ ( option ) => onChange( option.name ) }
			listLabel={ __( 'Suggestions', 'creel' ) }
		/>
	);
}

/**
 * A bait's or terminal tackle's type: one of its kind's types, or a new one typed.
 *
 * @param {Object}                  props
 * @param {string}                  props.kind     bait or tackle.
 * @param {string}                  props.value    The type, as typed.
 * @param {string[]}                props.types    The kind's types.
 * @param {(value: string) => void} props.onChange Takes the type.
 * @return {Element} The section.
 */
export function TypeField( { kind, value, types, onChange } ) {
	const id = useId();

	return (
		<Section>
			<div className="creel-import-field">
				<label htmlFor={ id }>
					{ 'bait' === kind
						? __( 'Bait type', 'creel' )
						: __( 'Tackle type', 'creel' ) }
				</label>
				<NameCombobox
					id={ id }
					value={ value }
					names={ types }
					onChange={ onChange }
					aria-describedby={ `${ id }-help` }
				/>
				<p id={ `${ id }-help` } className="creel-import-hint">
					{ __(
						'Pick a type, or type a new one to add it.',
						'creel'
					) }
				</p>
			</div>
		</Section>
	);
}

/**
 * A combo's parts: its Rod, Reel, Main line and Leader, each picked from the angler's gear.
 *
 * @param {Object}                                                                           props
 * @param {Object<string, number>}                                                           props.value    The parts picked, by part.
 * @param {Array<{part: string, label: string, options: Array<{id: number, name: string}>}>} props.parts    The parts, with what each is picked from.
 * @param {(parts: Object<string, number>) => void}                                          props.onChange Takes the parts.
 * @return {Element} The section.
 */
export function PartsFields( { value, parts, onChange } ) {
	const id = useId();

	return (
		<Section title={ __( 'Parts', 'creel' ) }>
			<div className="creel-gear-parts">
				{ parts.map( ( { part, label, options } ) => (
					<div key={ part } className="creel-import-field">
						<label htmlFor={ `${ id }-${ part }` }>{ label }</label>
						<select
							id={ `${ id }-${ part }` }
							value={
								value[ part ] ? String( value[ part ] ) : ''
							}
							onChange={ ( event ) =>
								onChange( {
									...value,
									[ part ]: Number( event.target.value ) || 0,
								} )
							}
						>
							<option value="">{ __( 'None', 'creel' ) }</option>
							{ options.map( ( option ) => (
								<option key={ option.id } value={ option.id }>
									{ option.name }
								</option>
							) ) }
						</select>
					</div>
				) ) }
			</div>
			<p className="creel-import-hint">
				{ __(
					'Picked from your gear. A catch keeps the parts it was caught with.',
					'creel'
				) }
			</p>
		</Section>
	);
}

/**
 * The shop links as cards, each its shop, its address, the Affiliate link tick and Remove, then
 * Add a shop link and what the tick is for.
 *
 * @param {Object}                                       props
 * @param {import('./gear').GearLink[]}                  props.links    The links.
 * @param {Array<{shop: string, affiliate: boolean}>}    props.shops    The shops linked to before, with whether the last link to each was ticked.
 * @param {(links: import('./gear').GearLink[]) => void} props.onChange Takes the links.
 * @return {Element} The section.
 */
export function ShopLinks( { links, shops, onChange } ) {
	const add = useRef();
	const shopFields = useRef( [] );
	// Where the keyboard goes once the cards change: a new card's shop, or Add after a removal.
	const focusNext = useRef( null );
	useEffect( () => {
		if ( null === focusNext.current ) {
			return;
		}
		const next = focusNext.current;
		focusNext.current = null;
		( 'add' === next ? add.current : shopFields.current[ next ] )?.focus();
	}, [ links.length ] );

	return (
		<Section title={ __( 'Shop links', 'creel' ) }>
			{ links.length > 0 && (
				<div className="creel-gear-links">
					{ links.map( ( link, index ) => (
						<ShopLinkCard
							// The cards are told apart by their place: removing one moves those after it up.
							key={ index }
							number={ index + 1 }
							link={ link }
							shops={ shops.map( ( { shop } ) => shop ) }
							shopRef={ ( field ) => {
								shopFields.current[ index ] = field;
							} }
							onType={ ( change ) =>
								onChange(
									linkTyped( links, index, change, shops )
								)
							}
							onRemove={ () => {
								focusNext.current = 'add';
								onChange(
									links.filter(
										( _link, place ) => place !== index
									)
								);
							} }
						/>
					) ) }
				</div>
			) }
			<p className="creel-gear-add-link">
				<Button
					ref={ add }
					variant="secondary"
					onClick={ () => {
						focusNext.current = links.length;
						onChange( [
							...links,
							{ shop: '', address: '', affiliate: false },
						] );
					} }
				>
					{ __( 'Add a shop link', 'creel' ) }
				</Button>
			</p>
			<p className="creel-import-hint">
				{ __(
					'Tick Affiliate link on a link that earns you a commission: readers see it marked as a paid link.',
					'creel'
				) }
			</p>
		</Section>
	);
}

/**
 * One shop link's card.
 *
 * @param {Object}                       props
 * @param {number}                       props.number   Its place in the list, from 1.
 * @param {import('./gear').GearLink}    props.link     The link.
 * @param {string[]}                     props.shops    The shops linked to before.
 * @param {(field: HTMLElement) => void} props.shopRef  Takes its shop's field.
 * @param {(change: Object) => void}     props.onType   Takes what's typed or ticked.
 * @param {() => void}                   props.onRemove Removes it.
 * @return {Element} The card.
 */
function ShopLinkCard( { number, link, shops, shopRef, onType, onRemove } ) {
	const id = useId();

	return (
		<fieldset className="creel-gear-link">
			<legend className="screen-reader-text">
				{ sprintf(
					/* translators: %d: a shop link's place in the list, such as 2. */
					__( 'Shop link %d', 'creel' ),
					number
				) }
			</legend>
			<div className="creel-import-field creel-gear-link-shop">
				<label htmlFor={ `${ id }-shop` }>
					{ __( 'Shop', 'creel' ) }
				</label>
				<NameCombobox
					id={ `${ id }-shop` }
					value={ link.shop }
					names={ shops }
					inputRef={ shopRef }
					onChange={ ( shop ) => onType( { shop } ) }
				/>
			</div>
			<div className="creel-import-field creel-gear-link-address">
				<label htmlFor={ `${ id }-address` }>
					{ __( 'Address', 'creel' ) }
				</label>
				<input
					id={ `${ id }-address` }
					type="url"
					autoComplete="off"
					placeholder="https://"
					value={ link.address }
					onChange={ ( event ) =>
						onType( { address: event.target.value } )
					}
				/>
			</div>
			<div className="creel-gear-link-foot">
				<div className="creel-import-field creel-import-tick">
					<input
						id={ `${ id }-affiliate` }
						type="checkbox"
						checked={ link.affiliate }
						onChange={ ( event ) =>
							onType( { affiliate: event.target.checked } )
						}
					/>
					<label htmlFor={ `${ id }-affiliate` }>
						{ __( 'Affiliate link', 'creel' ) }
					</label>
				</div>
				<Button variant="link" isDestructive onClick={ onRemove }>
					{ __( 'Remove', 'creel' ) }
				</Button>
			</div>
		</fieldset>
	);
}
