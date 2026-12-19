/**
 * The species field of the catch editor and Fill in, and of Catches › Species' Add species: the
 * angler's recent species as chips over a search, its suggestions in creel's combobox list
 * (combobox/). Typing searches the angler's species and the species list in the browser
 * (species-picker/search.js); picking a list fish, or "Add "…" as a new species", adds the species
 * through creel's route first. The field holds a species only by a pick: a name typed over it
 * leaves none until one is picked. The screen draws a new field for each catch.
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
import { Combobox } from '../combobox/combobox';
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
 * @param {Object}                                       props
 * @param {number}                                       props.value      The species picked, by term ID, or 0.
 * @param {(id: number, how?: {added: boolean}) => void} props.onChange   Picks a species, saying whether it was just
 *                                                                        added, or 0 for none.
 * @param {Object[]|null}                                props.mine       The angler's species, or null until they're in.
 * @param {(mine: Object[]) => void}                     props.setMine    Keeps a species added among them.
 * @param {string}                                       props.listUrl    The species list's address.
 * @param {Object}                                       [props.inputRef] Takes the search box, for the screen to focus.
 * @param {() => void}                                   props.onDone     Moves on to the next field, as Enter does.
 * @param {string}                                       [props.helpId]   A help text's id, which describes the field too.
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
	helpId,
} ) {
	const id = useId();
	const nameOf = ( speciesId ) =>
		( mine ?? [] ).find( ( species ) => species.id === speciesId )?.name ??
		'';
	const [ text, setText ] = useState( nameOf( value ) );
	const [ fish, setFish ] = useState( [] );
	const [ listLoading, setListLoading ] = useState( true );
	const [ message, setMessage ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	// Whether the species went because a name was typed over it, which then stays as typed.
	const typedOver = useRef( false );
	// A name typed, with no species picked.
	const typed = ! value && '' !== text.trim();

	// The species the text was last set for, so the angler's species coming in leaves a name typed.
	const shownFor = useRef( value );

	// A species picked another way, or the angler's species coming in, shows its name.
	useEffect( () => {
		const changed = shownFor.current !== value;
		shownFor.current = value;
		if ( ! value && ( typedOver.current || ! changed ) ) {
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

		return suggestions.map( ( suggestion ) => ( {
			key: `${ suggestion.kind }-${
				suggestion.species ?? suggestion.fish ?? suggestion.name
			}`,
			suggestion,
			variant: 'add' === suggestion.kind ? 'creel-combobox-add' : '',
			label:
				'add' === suggestion.kind ? (
					sprintf(
						/* translators: %s: a species' name, as the angler typed it. */
						__( 'Add “%s” as a new species', 'creel' ),
						suggestion.name
					)
				) : (
					<>
						<span>{ suggestion.name }</span>
						{ suggestion.scientific &&
							suggestion.scientific !== suggestion.name && (
								<i className="creel-combobox-detail">
									{ suggestion.scientific }
								</i>
							) }
					</>
				),
		} ) );
	}, [ search, text, listLoading ] );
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
			onChange( added.id, { added: true } );
		} catch ( error ) {
			setMessage(
				error?.message ??
					__( "The species couldn't be added.", 'creel' )
			);
		} finally {
			setBusy( false );
		}
	};

	// A name typed takes the top match, or the one chosen with the arrow keys (the list picks it),
	// and Enter goes on to the next field. The screen leaves an Enter already handled alone.
	const onKeyDown = ( event ) => {
		if ( 'Enter' !== event.key || event.nativeEvent.isComposing ) {
			return;
		}
		const picked = event.isDefaultPrevented();
		event.preventDefault();
		// With nothing to pick yet, the name stays to be picked rather than left behind.
		if ( picked || ! typed ) {
			onDone();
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
			<Combobox
				id={ id }
				inputRef={ inputRef }
				value={ text }
				options={ () => shown }
				onPick={ ( option ) => pick( option.suggestion ) }
				listLabel={ __( 'Species', 'creel' ) }
				pickTop={ typed }
				openOnPress={ false }
				placeholder={ __( 'Search species…', 'creel' ) }
				aria-describedby={ [ helpId, `${ id }-message` ]
					.filter( Boolean )
					.join( ' ' ) }
				aria-busy={ busy || undefined }
				enterKeyHint="next"
				onFocus={ loadList }
				onChange={ ( typedText ) => {
					setText( typedText );
					setMessage( '' );
					if ( value ) {
						typedOver.current = true;
						onChange( 0 );
					}
				} }
				onKeyDown={ onKeyDown }
			/>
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
