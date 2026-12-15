/**
 * The Map block in the block editor and the Site Editor: the server draws a still picture of the
 * map (Map_Picture), as a live map misbehaves in the editors' frame, and this sidebar sets which
 * catches it maps and how it looks, in words that can be translated.
 *
 * Which catches: every catch, featured ones, a fishing session's, a species', a location's,
 * catches the angler chooses, or the catch whose page it's on. How it looks: its base map, colours
 * and water ("Site default" keeps Settings › creel › Maps'), its shading, its size, its starting
 * view, its filter panel, and its buttons and zooming. "Choose starting view" opens a live map in
 * a pop-up beside the editor's frame, drawn from what the still picture holds.
 *
 * It uses the editors' own scripts, which WordPress loads (Assets lists them), and the site's map
 * settings, which Map_Html::enqueue_editor_assets() gives it.
 *
 * License: GPL-2.0-or-later
 */
import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	ColorPalette,
	Disabled,
	Flex,
	Modal,
	PanelBody,
	RadioControl,
	RangeControl,
	SelectControl,
	ToggleControl,
} from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import {
	ChosenCatches,
	EVERY_CATCH,
	RecordSourcePicker,
	SOURCE_OPTIONS,
} from './catch-list/sources';
import { drawOverview } from './map/overview';
import './map-block/view-picker.css';

const { registerBlockType } = window.wp.blocks;
const { InspectorControls, useBlockProps } = window.wp.blockEditor;
const ServerSideRender = window.wp.serverSideRender;

/**
 * The base maps the angler can pick and the site's own choices (Map_Html::enqueue_editor_assets()).
 */
const MAPS = window.creelMapBlock ?? {
	baseMaps: [],
	site: { baseMap: 'openstreetmap', colours: 'full', water: 'as-drawn' },
};

/**
 * The colours a base map can be shown in, by value.
 */
const COLOURS = {
	full: __( 'Full colour', 'creel' ),
	muted: __( 'Muted', 'creel' ),
	grey: __( 'Grey', 'creel' ),
};

/**
 * The ways water can be drawn, by value.
 */
const WATERS = {
	'as-drawn': __( 'As drawn', 'creel' ),
	bolder: __( 'Bolder blue', 'creel' ),
	outlined: __( 'Outlined (United States only)', 'creel' ),
};

/**
 * Colours offered for custom shading, besides any the angler mixes.
 */
const SHADING_COLOURS = [
	{ name: __( 'Blue', 'creel' ), color: '#2a7de1' },
	{ name: __( 'Teal', 'creel' ), color: '#0f8b8d' },
	{ name: __( 'Green', 'creel' ), color: '#2e8540' },
	{ name: __( 'Orange', 'creel' ), color: '#e66a1f' },
	{ name: __( 'Red', 'creel' ), color: '#c62828' },
	{ name: __( 'Purple', 'creel' ), color: '#6a3fb5' },
];

/**
 * The tallest a map may be set, in pixels.
 */
const TALLEST = 1200;

/**
 * Which catches the block maps.
 *
 * @param {Object}                    props               Its settings.
 * @param {Object}                    props.attributes    The block's settings.
 * @param {(changes: Object) => void} props.setAttributes Changes them.
 * @return {Element} The panel.
 */
function Catches( { attributes, setAttributes } ) {
	const { source, catchIds } = attributes;

	return (
		<PanelBody title={ __( 'Catches', 'creel' ) }>
			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Show', 'creel' ) }
				help={
					'catch' === source
						? __(
								'On a catch’s page: its exact pin while its privacy level is Exact, or the cell it falls in.',
								'creel'
							)
						: __(
								'Shaded squares, darker where there are more catches. A map never shows where exactly a catch was made, even of one catch.',
								'creel'
							)
				}
				value={ source }
				options={ [
					EVERY_CATCH,
					...SOURCE_OPTIONS,
					{
						value: 'catch',
						label: __( 'The catch whose page it’s on', 'creel' ),
					},
				] }
				onChange={ ( picked ) => setAttributes( { source: picked } ) }
			/>
			<RecordSourcePicker
				source={ source }
				attributes={ attributes }
				setAttributes={ setAttributes }
			/>
			{ 'chosen' === source && (
				<ChosenCatches
					catchIds={ catchIds }
					one={ false }
					onChange={ ( chosen ) =>
						setAttributes( { catchIds: chosen } )
					}
				/>
			) }
		</PanelBody>
	);
}

/**
 * The block's base map, colours and water, each "Site default" or its own.
 *
 * @param {Object}                    props               Its settings.
 * @param {Object}                    props.attributes    The block's settings.
 * @param {(changes: Object) => void} props.setAttributes Changes them.
 * @return {Element} The panel.
 */
function BaseMap( { attributes, setAttributes } ) {
	const { baseMap, colours, water } = attributes;
	const nameOf = ( id ) =>
		MAPS.baseMaps.find( ( map ) => map.id === id )?.name ?? id;
	const siteDefault = ( name ) =>
		/* translators: %s: the site's own choice, such as OpenStreetMap. */
		sprintf( __( 'Site default (%s)', 'creel' ), name );
	const shownWith = ( id ) =>
		MAPS.baseMaps.find( ( map ) => map.id === ( id || MAPS.site.baseMap ) );
	const shown = shownWith( baseMap );
	// Bolder blue needs the base map's water colour, as Map_Look says.
	const hasBolder = ! shown || shown.water;

	return (
		<PanelBody title={ __( 'Base map', 'creel' ) } initialOpen={ false }>
			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Base map', 'creel' ) }
				value={ baseMap }
				options={ [
					{
						value: '',
						label: siteDefault( nameOf( MAPS.site.baseMap ) ),
					},
					...MAPS.baseMaps.map( ( map ) => ( {
						value: map.id,
						label: map.usOnly
							? sprintf(
									/* translators: %s: a base map's name, such as USGS Topo. */
									__( '%s (United States only)', 'creel' ),
									map.name
								)
							: map.name,
					} ) ),
				] }
				onChange={ ( picked ) =>
					setAttributes( {
						baseMap: picked,
						...( 'bolder' === water && ! shownWith( picked )?.water
							? { water: 'as-drawn' }
							: {} ),
					} )
				}
			/>
			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Colours', 'creel' ) }
				value={ colours }
				options={ [
					{
						value: '',
						label: siteDefault( COLOURS[ MAPS.site.colours ] ),
					},
					...Object.entries( COLOURS ).map(
						( [ value, label ] ) => ( {
							value,
							label,
						} )
					),
				] }
				onChange={ ( picked ) => setAttributes( { colours: picked } ) }
			/>
			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Water', 'creel' ) }
				help={
					! hasBolder
						? __(
								'Bolder blue is offered on OpenStreetMap, OpenTopoMap and USGS Topo.',
								'creel'
							)
						: ''
				}
				value={ water }
				options={ [
					{
						value: '',
						label: siteDefault(
							WATERS[
								'bolder' === MAPS.site.water && ! hasBolder
									? 'as-drawn'
									: MAPS.site.water
							]
						),
					},
					...Object.entries( WATERS ).map( ( [ value, label ] ) => ( {
						value,
						label,
						disabled: 'bolder' === value && ! hasBolder,
					} ) ),
				] }
				onChange={ ( picked ) => setAttributes( { water: picked } ) }
			/>
		</PanelBody>
	);
}

/**
 * An overview map's shading: Classic or a custom colour, and how strong.
 *
 * @param {Object}                    props               Its settings.
 * @param {Object}                    props.attributes    The block's settings.
 * @param {(changes: Object) => void} props.setAttributes Changes them.
 * @return {Element} The panel.
 */
function Shading( { attributes, setAttributes } ) {
	const { shading, shadingColour, shadingStrength } = attributes;

	return (
		<PanelBody title={ __( 'Shading', 'creel' ) } initialOpen={ false }>
			<RadioControl
				label={ __( 'Colour', 'creel' ) }
				selected={ shading }
				options={ [
					{ value: 'classic', label: __( 'Classic', 'creel' ) },
					{
						value: 'custom',
						label: __(
							'A colour of my own, pale to deep',
							'creel'
						),
					},
				] }
				onChange={ ( picked ) => setAttributes( { shading: picked } ) }
			/>
			{ 'custom' === shading && (
				<ColorPalette
					colors={ SHADING_COLOURS }
					value={ shadingColour }
					clearable={ false }
					onChange={ ( picked ) =>
						setAttributes( { shadingColour: picked ?? '#2a7de1' } )
					}
				/>
			) }
			<RangeControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Strength', 'creel' ) }
				help={ __(
					'How solid the shading is: lower lets the base map show through.',
					'creel'
				) }
				value={ shadingStrength }
				min={ 40 }
				max={ 100 }
				step={ 5 }
				renderTooltipContent={ ( value ) => `${ value }%` }
				onChange={ ( value ) =>
					setAttributes( { shadingStrength: value ?? 85 } )
				}
			/>
		</PanelBody>
	);
}

/**
 * The map's height, and an overview map's starting view.
 *
 * @param {Object}                    props               Its settings.
 * @param {Object}                    props.attributes    The block's settings.
 * @param {(changes: Object) => void} props.setAttributes Changes them.
 * @param {() => Object|null}         props.picture       What the still picture holds.
 * @return {Element} The panel.
 */
function SizeAndView( { attributes, setAttributes, picture } ) {
	const { source, fillScreen, height, startingView, chosenView } = attributes;
	const [ choosing, setChoosing ] = useState( null );

	return (
		<PanelBody
			title={ __( 'Size and view', 'creel' ) }
			initialOpen={ false }
		>
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __( 'Fill the screen', 'creel' ) }
				checked={ fillScreen }
				onChange={ ( checked ) =>
					setAttributes( { fillScreen: checked } )
				}
			/>
			{ ! fillScreen && (
				<RangeControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Height in pixels', 'creel' ) }
					value={ height }
					min={ 120 }
					max={ TALLEST }
					step={ 10 }
					onChange={ ( value ) =>
						setAttributes( { height: value ?? 360 } )
					}
				/>
			) }
			{ 'catch' !== source && (
				<>
					<RadioControl
						label={ __( 'Starting view', 'creel' ) }
						selected={ startingView }
						options={ [
							{
								value: 'fit',
								label: __( 'Fit all catches', 'creel' ),
							},
							{
								value: 'chosen',
								label: __( 'A view I choose', 'creel' ),
							},
						] }
						onChange={ ( picked ) =>
							setAttributes( { startingView: picked } )
						}
					/>
					{ 'chosen' === startingView && (
						<>
							<Button
								variant="secondary"
								onClick={ () => setChoosing( picture() ) }
							>
								{ __( 'Choose starting view', 'creel' ) }
							</Button>
							<p className="components-base-control__help">
								{ chosenView
									? sprintf(
											/* translators: %d: a map's zoom level, from 0 (the world) up. */
											__(
												'Chosen: zoom level %d.',
												'creel'
											),
											chosenView.zoom
										)
									: __(
											'None chosen yet, so it fits all catches.',
											'creel'
										) }
							</p>
						</>
					) }
					{ choosing && (
						<ViewPicker
							picture={ choosing }
							onPick={ ( view ) => {
								setAttributes( { chosenView: view } );
								setChoosing( null );
							} }
							onClose={ () => setChoosing( null ) }
						/>
					) }
				</>
			) }
		</PanelBody>
	);
}

/**
 * The pop-up where the angler moves and zooms a live map to the view it should start at. It opens
 * beside the editor's frame, where Leaflet works, on what the still picture holds.
 *
 * @param {Object}                 props         Its settings.
 * @param {Object}                 props.picture The still picture's data, look and view.
 * @param {(view: Object) => void} props.onPick  Takes the view chosen.
 * @param {() => void}             props.onClose Closes the pop-up.
 * @return {Element} The pop-up.
 */
function ViewPicker( { picture, onPick, onClose } ) {
	const element = useRef();
	const overview = useRef();

	useEffect( () => {
		overview.current = drawOverview( element.current, picture.data, {
			look: {
				...picture.look,
				view: picture.view,
				wheelZoom: true,
				fullScreen: false,
			},
		} );

		return () => overview.current.map.remove();
	}, [ picture ] );

	const pick = () => {
		const { map } = overview.current;
		const middle = map.getCenter();
		onPick( {
			latitude: Math.round( middle.lat * 1e5 ) / 1e5,
			longitude: Math.round( middle.lng * 1e5 ) / 1e5,
			zoom: map.getZoom(),
		} );
	};

	return (
		<Modal
			title={ __( 'Choose starting view', 'creel' ) }
			onRequestClose={ onClose }
			size="large"
		>
			<p>
				{ __(
					'Move and zoom the map to where it should start, then use this view.',
					'creel'
				) }
			</p>
			<div ref={ element } className="creel-map creel-map-view-picker" />
			<Flex justify="flex-end" className="creel-map-view-picker-buttons">
				<Button variant="tertiary" onClick={ onClose }>
					{ __( 'Cancel', 'creel' ) }
				</Button>
				<Button variant="primary" onClick={ pick }>
					{ __( 'Use this view', 'creel' ) }
				</Button>
			</Flex>
		</Modal>
	);
}

/**
 * A map of every catch's filter panel: open, behind a Filters button, or none.
 *
 * @param {Object}                    props               Its settings.
 * @param {Object}                    props.attributes    The block's settings.
 * @param {(changes: Object) => void} props.setAttributes Changes them.
 * @return {Element} The panel.
 */
function Filters( { attributes, setAttributes } ) {
	return (
		<PanelBody title={ __( 'Filters', 'creel' ) } initialOpen={ false }>
			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Filter panel', 'creel' ) }
				help={ __(
					'On the Map page, over the map’s top-left corner. On a phone it’s always behind the Filters button.',
					'creel'
				) }
				value={ attributes.filters }
				options={ [
					{ value: 'open', label: __( 'Open', 'creel' ) },
					{
						value: 'button',
						label: __( 'Behind a Filters button', 'creel' ),
					},
					{ value: 'none', label: __( 'No filters', 'creel' ) },
				] }
				onChange={ ( picked ) => setAttributes( { filters: picked } ) }
			/>
		</PanelBody>
	);
}

/**
 * The map's buttons and zooming. A map that fills the screen zooms with the mouse wheel and has no
 * full-screen button unless its block says otherwise; any other has the button, and its wheel
 * scrolls the page (as Map_Look).
 *
 * @param {Object}                    props               Its settings.
 * @param {Object}                    props.attributes    The block's settings.
 * @param {(changes: Object) => void} props.setAttributes Changes them.
 * @return {Element} The panel.
 */
function ButtonsAndZooming( { attributes, setAttributes } ) {
	const { fillScreen, zoomButtons, wheelZoom, fullScreenButton } = attributes;

	return (
		<PanelBody
			title={ __( 'Buttons and zooming', 'creel' ) }
			initialOpen={ false }
		>
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __( 'Zoom buttons', 'creel' ) }
				checked={ zoomButtons }
				onChange={ ( checked ) =>
					setAttributes( { zoomButtons: checked } )
				}
			/>
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __( 'Zoom with the mouse wheel', 'creel' ) }
				help={ __(
					'Off, the wheel scrolls the page, and zooms the map with Ctrl held.',
					'creel'
				) }
				checked={ wheelZoom ?? fillScreen }
				onChange={ ( checked ) =>
					setAttributes( { wheelZoom: checked } )
				}
			/>
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __( 'Full-screen button', 'creel' ) }
				checked={ fullScreenButton ?? ! fillScreen }
				onChange={ ( checked ) =>
					setAttributes( { fullScreenButton: checked } )
				}
			/>
		</PanelBody>
	);
}

registerBlockType( 'creel/map', {
	edit: function Edit( { attributes, setAttributes } ) {
		const block = useRef();
		const settings = { attributes, setAttributes };
		const overview = 'catch' !== attributes.source;
		// What the still picture holds, read as the pop-up opens, after the picture's last redraw.
		const picture = () => {
			const held = block.current?.querySelector( '[data-creel-picture]' )
				?.dataset.creelPicture;

			return held ? JSON.parse( held ) : null;
		};

		return (
			<>
				<InspectorControls>
					<Catches { ...settings } />
					<BaseMap { ...settings } />
					{ overview && <Shading { ...settings } /> }
					<SizeAndView { ...settings } picture={ picture } />
					{ 'all' === attributes.source && (
						<Filters { ...settings } />
					) }
					<ButtonsAndZooming { ...settings } />
				</InspectorControls>
				<div { ...useBlockProps( { ref: block } ) }>
					<Disabled>
						<ServerSideRender
							block="creel/map"
							attributes={ attributes }
							skipBlockSupportAttributes
						/>
					</Disabled>
				</div>
			</>
		);
	},
	save: () => null,
} );
