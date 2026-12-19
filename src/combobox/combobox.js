/**
 * A text field with its options listed under it, in place of a <datalist>, which phones show as
 * autofill hints over the keyboard: the species, location and gear fields of the catch editor and
 * Fill in, and Catches › Species' Add species. The field is an ARIA combobox over a listbox.
 *
 * Typing lists the options the field gives for what's typed. Pressing the field, or the down
 * arrow, lists them for browsing: a field may then list them all. The arrow keys choose one, round
 * from one end to the other; a click, a tap or Enter picks it, and Escape or leaving the field
 * closes the list. Enter with none chosen is left to the screen (Next, in Fill in), unless the
 * field takes the top option then. What an option is, and what picking one does, is the field's.
 *
 * License: GPL-2.0-or-later
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { enterPick, stepped } from './options';
import './combobox.css';

/**
 * An option in the list. The field adds what its onPick needs to it, such as an item's id or name.
 *
 * @typedef {Object} Option
 * @property {string}  key       Tells it from the others.
 * @property {Element} label     What it shows.
 * @property {string}  [variant] creel-combobox-add for one that adds what's typed.
 */

/**
 * The field and its list.
 *
 * @param {Object}                          props
 * @param {string}                          props.id            The field's ID, for its label.
 * @param {string}                          props.value         What the field holds.
 * @param {(value: string) => void}         props.onChange      Takes what's typed.
 * @param {(browsing: boolean) => Option[]} props.options       The options for what the field holds now,
 *                                                              browsing when it was opened by a press or
 *                                                              an arrow key rather than by typing.
 * @param {(option: Option) => void}        props.onPick        Picks an option.
 * @param {string}                          props.listLabel     The list's name, for screen readers.
 * @param {boolean}                         [props.pickTop]     Whether Enter with none chosen picks the top option.
 * @param {boolean}                         [props.openOnPress] Whether pressing the field lists the options.
 * @param {Object}                          [props.inputRef]    Takes the field.
 * @param {(event: Event) => void}          [props.onKeyDown]   Hears a key after the list has used it.
 * @param {(event: Event) => void}          [props.onBlur]      Hears the field being left, once the list is shut.
 * @return {Element} The field.
 */
export function Combobox( {
	id,
	value,
	onChange,
	options,
	onPick,
	listLabel,
	pickTop = false,
	openOnPress = true,
	inputRef,
	onKeyDown,
	onBlur,
	...field
} ) {
	const [ open, setOpen ] = useState( false );
	const [ browsing, setBrowsing ] = useState( false );
	const [ active, setActive ] = useState( -1 );
	const list = useRef();
	const listed = options( browsing );
	const expanded = open && listed.length > 0;
	const listId = `${ id }-options`;

	// The option chosen stays in sight as the arrow keys move through a long list.
	useEffect( () => {
		if ( expanded && active >= 0 ) {
			list.current?.children[ active ]?.scrollIntoView( {
				block: 'nearest',
			} );
		}
	}, [ expanded, active ] );

	const close = () => {
		setOpen( false );
		setActive( -1 );
	};

	const pick = ( option ) => {
		close();
		onPick( option );
	};

	const browse = () => {
		setBrowsing( true );
		setOpen( true );
		setActive( -1 );
	};

	const keyDown = ( event ) => {
		if ( event.nativeEvent.isComposing ) {
			return;
		}
		if ( 'ArrowDown' === event.key || 'ArrowUp' === event.key ) {
			event.preventDefault();
			// A shut list opens for browsing, and the key chooses from that.
			const shown = open ? listed : options( true );
			if ( ! open ) {
				browse();
			}
			setActive( stepped( open ? active : -1, shown.length, event.key ) );
		} else if ( 'Enter' === event.key ) {
			const at = enterPick( {
				expanded,
				active,
				count: listed.length,
				pickTop,
			} );
			if ( at >= 0 ) {
				event.preventDefault();
				pick( listed[ at ] );
			}
		} else if ( 'Escape' === event.key && expanded ) {
			event.preventDefault();
			close();
		}
		onKeyDown?.( event );
	};

	return (
		<div className="creel-combobox">
			<input
				{ ...field }
				ref={ inputRef }
				id={ id }
				type="text"
				value={ value }
				autoComplete="off"
				role="combobox"
				aria-autocomplete="list"
				aria-expanded={ expanded }
				aria-controls={ listId }
				aria-activedescendant={
					expanded && active >= 0
						? `${ listId }-${ active }`
						: undefined
				}
				onChange={ ( event ) => {
					onChange( event.target.value );
					setBrowsing( false );
					setOpen( true );
					setActive( -1 );
				} }
				onClick={ () => {
					if ( expanded ) {
						close();
					} else if ( openOnPress ) {
						browse();
					}
				} }
				onKeyDown={ keyDown }
				onBlur={ ( event ) => {
					close();
					onBlur?.( event );
				} }
			/>
			<ul
				ref={ list }
				id={ listId }
				className="creel-combobox-list"
				role="listbox"
				aria-label={ listLabel }
				hidden={ ! expanded }
			>
				{ expanded &&
					listed.map( ( option, index ) => (
						// Picked before the field loses focus; its arrow keys choose too.
						// eslint-disable-next-line jsx-a11y/click-events-have-key-events
						<li
							key={ option.key }
							id={ `${ listId }-${ index }` }
							className={ [
								'creel-combobox-option',
								option.variant,
							]
								.filter( Boolean )
								.join( ' ' ) }
							role="option"
							aria-selected={ index === active }
							onMouseDown={ ( event ) => event.preventDefault() }
							onClick={ () => pick( option ) }
						>
							{ option.label }
						</li>
					) ) }
			</ul>
		</div>
	);
}
