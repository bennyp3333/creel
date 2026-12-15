/**
 * Fill in's species field: the species picker of the catch edit screen (species-picker.js), as a
 * React control, with the angler's recent species as chips over the search. Typing searches the
 * angler's species and the species list in the browser (species-picker/search.js); picking a list
 * fish, or "Add "…" as a new species", adds the species through creel's route first. The catch gets
 * a species only by a pick: a name typed over it leaves the catch with none until one is picked.
 * The screen draws a new field for each catch.
 *
 * On a PC, Tab skips the chips, and Enter picks the top match (or the one chosen with the arrow
 * keys) and moves on to the next field.
 *
 * License: GPL-2.0-or-later
 */
import {
	useEffect,
	useId,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { createSearch } from '../species-picker/search';
import {
	addSpecies,
	loadSpeciesList,
	recentSpecies,
	CHIPS,
} from '../species-picker/sources';

/**
 * How many suggestions are shown at a time.
 */
const SUGGESTIONS = 8;

/**
 * The species field.
 *
 * @param {Object}                   props
 * @param {number}                   props.value    The species picked, by term ID, or 0.
 * @param {(id: number) => void}     props.onChange Picks a species, or 0 for none.
 * @param {Object[]|null}            props.mine     The angler's species, or null until they're in.
 * @param {(mine: Object[]) => void} props.setMine  Keeps a species added among them.
 * @param {string}                   props.listUrl  The species list's address.
 * @param {Object}                   props.inputRef Takes the search box, for the screen to focus.
 * @param {() => void}               props.onDone   Moves on to the next field, as Enter does.
 * @return {Element} The field.
 */
export function SpeciesField( {
	value,
	onChange,
	mine,
	setMine,
	listUrl,
	inputRef,
	onDone,
} ) {
	const id = useId();
	const nameOf = ( speciesId ) =>
		( mine ?? [] ).find( ( species ) => species.id === speciesId )?.name ??
		'';
	const [ text, setText ] = useState( nameOf( value ) );
	const [ fish, setFish ] = useState( [] );
	const [ listLoading, setListLoading ] = useState( true );
	const [ open, setOpen ] = useState( false );
	const [ active, setActive ] = useState( -1 );
	const [ message, setMessage ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	// Whether the species went because a name was typed over it, which then stays as typed.
	const typedOver = useRef( false );

	// A species picked another way, or the angler's species coming in, shows its name.
	useEffect( () => {
		if ( ! value && typedOver.current ) {
			return;
		}
		typedOver.current = false;
		setText( nameOf( value ) );
	}, [ value, mine ] ); // eslint-disable-line react-hooks/exhaustive-deps -- nameOf reads mine.

	const search = useMemo(
		() => createSearch( { fish, mine: mine ?? [] } ),
		[ fish, mine ]
	);
	const shown = useMemo( () => {
		if ( ! text.trim() ) {
			return [];
		}
		const found = search( text );
		const suggestions = found.suggestions.slice( 0, SUGGESTIONS );
		// Until the species list is in, a name typed may be a fish on it, so isn't offered as new.
		if ( null !== found.addable && ! listLoading ) {
			suggestions.push( { kind: 'add', name: found.addable } );
		}

		return suggestions;
	}, [ search, text, listLoading ] );
	const expanded = open && shown.length > 0;
	const recent = useMemo(
		() => recentSpecies( mine ?? [], CHIPS ),
		[ mine ]
	);

	const loadList = () =>
		loadSpeciesList( listUrl ).then(
			( listed ) => {
				setFish( listed );
				setListLoading( false );
			},
			() => {
				setListLoading( false );
				setMessage(
					__(
						"The species list couldn't be loaded, so only your own species are suggested.",
						'creel'
					)
				);
			}
		);

	const pick = async ( suggestion ) => {
		if ( busy ) {
			return;
		}
		setOpen( false );
		if ( 'mine' === suggestion.kind ) {
			setText( suggestion.name );
			onChange( suggestion.species );
			return;
		}
		setBusy( true );
		setMessage( __( 'Adding the species…', 'creel' ) );
		try {
			const added = await addSpecies(
				'list' === suggestion.kind
					? { list_fish: suggestion.fish }
					: { name: suggestion.name }
			);
			setMine( [ ...( mine ?? [] ), added ] );
			setText( added.name );
			setMessage( '' );
			onChange( added.id );
		} catch ( error ) {
			setMessage(
				error?.message ??
					__( "The species couldn't be added.", 'creel' )
			);
		} finally {
			setBusy( false );
		}
	};

	const onKeyDown = ( event ) => {
		if ( 'ArrowDown' === event.key || 'ArrowUp' === event.key ) {
			event.preventDefault();
			setOpen( true );
			if ( shown.length ) {
				// Round from the last suggestion to the first, and back.
				const last = shown.length - 1;
				if ( 'ArrowDown' === event.key ) {
					setActive( active >= last ? 0 : active + 1 );
				} else {
					setActive( active <= 0 ? last : active - 1 );
				}
			}
		} else if ( 'Enter' === event.key && ! event.nativeEvent.isComposing ) {
			// A name typed takes the top match, or the one chosen with the arrow keys, and Enter
			// goes on to the next field. The screen leaves an Enter already handled alone.
			event.preventDefault();
			const typed = ! value && '' !== text.trim();
			if ( typed && ! shown.length ) {
				// Nothing to pick yet, so the name stays to be picked rather than left behind.
				return;
			}
			if ( typed ) {
				pick( shown[ expanded ? Math.max( active, 0 ) : 0 ] );
			}
			onDone();
		} else if ( 'Escape' === event.key && expanded ) {
			event.preventDefault();
			setOpen( false );
		}
	};

	return (
		<div className="creel-import-field creel-import-species">
			<label htmlFor={ id }>{ __( 'Species', 'creel' ) }</label>
			{ recent.length > 0 && (
				<div
					className="creel-import-species-chips"
					role="group"
					aria-label={ __( 'Recent species', 'creel' ) }
				>
					{ recent.map( ( species ) => (
						<button
							key={ species.id }
							type="button"
							className="creel-import-species-chip"
							aria-pressed={ species.id === value }
							// The search box is the keyboard's way in, so Tab goes straight to it.
							tabIndex={ -1 }
							onClick={ () =>
								pick( {
									kind: 'mine',
									species: species.id,
									name: species.name,
								} )
							}
						>
							{ species.name }
						</button>
					) ) }
				</div>
			) }
			<div className="creel-import-species-search">
				<input
					ref={ inputRef }
					id={ id }
					type="text"
					value={ text }
					placeholder={ __( 'Search species…', 'creel' ) }
					autoComplete="off"
					role="combobox"
					aria-autocomplete="list"
					aria-expanded={ expanded }
					aria-controls={ `${ id }-suggestions` }
					aria-activedescendant={
						expanded && active >= 0
							? `${ id }-suggestion-${ active }`
							: undefined
					}
					aria-describedby={ `${ id }-message` }
					aria-busy={ busy || undefined }
					enterKeyHint="next"
					onFocus={ loadList }
					onChange={ ( event ) => {
						setText( event.target.value );
						setOpen( true );
						setActive( -1 );
						setMessage( '' );
						if ( value ) {
							typedOver.current = true;
							onChange( 0 );
						}
					} }
					onBlur={ () => setOpen( false ) }
					onKeyDown={ onKeyDown }
				/>
				<ul
					id={ `${ id }-suggestions` }
					className="creel-import-species-suggestions"
					role="listbox"
					aria-label={ __( 'Species', 'creel' ) }
					hidden={ ! expanded }
				>
					{ shown.map( ( suggestion, index ) => (
						// Picked before the field loses focus; the field's arrow keys choose too.
						// eslint-disable-next-line jsx-a11y/click-events-have-key-events
						<li
							key={ `${ suggestion.kind }-${
								suggestion.species ??
								suggestion.fish ??
								suggestion.name
							}` }
							id={ `${ id }-suggestion-${ index }` }
							className={ `creel-import-species-suggestion${
								'add' === suggestion.kind ? ' is-add' : ''
							}` }
							role="option"
							aria-selected={ index === active }
							onMouseDown={ ( event ) => event.preventDefault() }
							onClick={ () => pick( suggestion ) }
						>
							{ 'add' === suggestion.kind ? (
								sprintf(
									/* translators: %s: a species' name, as the angler typed it. */
									__( 'Add “%s” as a new species', 'creel' ),
									suggestion.name
								)
							) : (
								<>
									<span>{ suggestion.name }</span>
									{ suggestion.scientific &&
										suggestion.scientific !==
											suggestion.name && (
											<i>{ suggestion.scientific }</i>
										) }
								</>
							) }
						</li>
					) ) }
				</ul>
			</div>
			<p
				id={ `${ id }-message` }
				className="creel-import-hint"
				role="status"
			>
				{ message }
			</p>
		</div>
	);
}
