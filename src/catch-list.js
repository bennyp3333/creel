/**
 * The Catch list block in the block editor and the Site Editor: the server draws its preview, and
 * this sidebar sets its settings in words, which can be translated. Which catches: featured, a
 * fishing session's, a species', a location's, or catches the angler chooses by searching them,
 * drafts included, kept in the order picked, or every catch, with or without the visitors' filters,
 * sorts and Load more of the Catches page. Then how many and in which order, and whether they
 * show as Photo cards, in a card shape and up to a number of columns, or as List rows. The block
 * menu also offers it as Catch: one chosen catch.
 *
 * It uses the editors' own scripts, which WordPress loads (Assets lists them).
 *
 * License: GPL-2.0-or-later
 */
import { __ } from '@wordpress/i18n';
import {
	Disabled,
	PanelBody,
	RangeControl,
	SelectControl,
	ToggleControl,
} from '@wordpress/components';
import { CardShape, Columns } from './catch-list/card-layout';
import { isOneCatch } from './catch-list/picks';
import { cardSettings } from './look/card-settings';
import metadata from '../blocks/catch-list/block.json';
import {
	ChosenCatches,
	EVERY_CATCH,
	RecordSourcePicker,
	SOURCE_OPTIONS,
} from './catch-list/sources';

const { registerBlockType } = window.wp.blocks;
const { InspectorControls, useBlockProps } = window.wp.blockEditor;
const ServerSideRender = window.wp.serverSideRender;

/**
 * The block's settings in the sidebar.
 *
 * @param {Object}                    props               Its settings.
 * @param {Object}                    props.attributes    The block's settings.
 * @param {(changes: Object) => void} props.setAttributes Changes them.
 * @return {Element} The sidebar's panels.
 */
function Settings( { attributes, setAttributes } ) {
	const {
		source,
		catchIds,
		count,
		order,
		display,
		cardShape,
		columns,
		showFilters,
	} = attributes;
	const one = isOneCatch( attributes );
	const filtered = 'all' === source && showFilters;

	return (
		<>
			<PanelBody title={ __( 'Catches', 'creel' ) }>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Show', 'creel' ) }
					value={ source }
					options={ [ ...SOURCE_OPTIONS, EVERY_CATCH ] }
					onChange={ ( picked ) =>
						setAttributes( { source: picked } )
					}
				/>
				<RecordSourcePicker
					source={ source }
					attributes={ attributes }
					setAttributes={ setAttributes }
				/>
				{ 'all' === source && (
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Filters, sorts and Load more', 'creel' ) }
						help={ __(
							'Visitors filter the catches by species, location, year, month, sun stage and moon phase, sort them, and load more, all kept in the page’s address, as on the Catches page.',
							'creel'
						) }
						checked={ !! showFilters }
						onChange={ ( shown ) =>
							setAttributes( { showFilters: shown } )
						}
					/>
				) }
				{ 'chosen' === source && (
					<ChosenCatches
						catchIds={ catchIds }
						one={ one }
						onChange={ ( chosen ) =>
							setAttributes( { catchIds: chosen } )
						}
					/>
				) }
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __( 'Show all', 'creel' ) }
					checked={ 0 === count }
					onChange={ ( all ) =>
						setAttributes( { count: all ? 0 : 6 } )
					}
				/>
				{ count > 0 && (
					<RangeControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={
							filtered
								? __( 'How many before Load more', 'creel' )
								: __( 'How many', 'creel' )
						}
						help={
							1 === count && 'cards' === display
								? __(
										'One catch is one large photo card.',
										'creel'
									)
								: undefined
						}
						value={ count }
						min={ 1 }
						max={ 48 }
						onChange={ ( picked ) =>
							setAttributes( { count: picked || 1 } )
						}
					/>
				) }
				{ 'chosen' === source && (
					<p>
						{ __(
							'Chosen catches show in the order picked.',
							'creel'
						) }
					</p>
				) }
				{ filtered && (
					<p>
						{ __(
							'Visitors see the newest first, unless they pick another sort.',
							'creel'
						) }
					</p>
				) }
				{ 'chosen' !== source && ! filtered && (
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Order', 'creel' ) }
						value={ order }
						options={ [
							{
								value: 'newest',
								label: __( 'Newest first', 'creel' ),
							},
							{
								value: 'oldest',
								label: __( 'Oldest first', 'creel' ),
							},
							{
								value: 'biggest',
								label: __( 'Biggest', 'creel' ),
							},
						] }
						onChange={ ( picked ) =>
							setAttributes( { order: picked } )
						}
					/>
				) }
			</PanelBody>
			<PanelBody title={ __( 'Layout', 'creel' ) }>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Layout', 'creel' ) }
					value={ display }
					options={ [
						{ value: 'cards', label: __( 'Photo cards', 'creel' ) },
						{ value: 'list', label: __( 'List', 'creel' ) },
					] }
					onChange={ ( picked ) =>
						setAttributes( { display: picked } )
					}
				/>
				{ 'cards' === display && (
					<CardShape
						value={ cardShape }
						onChange={ ( picked ) =>
							setAttributes( { cardShape: picked } )
						}
					/>
				) }
				{ 'cards' === display && 1 !== count && (
					<Columns
						value={ columns }
						onChange={ ( picked ) =>
							setAttributes( { columns: picked } )
						}
					/>
				) }
			</PanelBody>
		</>
	);
}

/**
 * The settings the server draws the preview with: the block's own, as its block.json lists them,
 * and those its rows' card takes (or, with Photo cards, its wrapper). WordPress's others, such as
 * its margin and type, stay on the editor's own wrapper round the preview, so none applies twice.
 *
 * @param {Object} attributes The block's settings.
 * @return {Object} The settings to draw the preview with.
 */
function previewAttributes( attributes ) {
	const own = Object.keys( metadata.attributes ).map( ( name ) => [
		name,
		attributes[ name ],
	] );

	return { ...Object.fromEntries( own ), ...cardSettings( attributes ) };
}

registerBlockType( 'creel/catch-list', {
	edit: function Edit( { attributes, setAttributes } ) {
		return (
			<>
				<InspectorControls>
					<Settings
						attributes={ attributes }
						setAttributes={ setAttributes }
					/>
				</InspectorControls>
				<div { ...useBlockProps() }>
					<Disabled>
						<ServerSideRender
							block="creel/catch-list"
							attributes={ previewAttributes( attributes ) }
						/>
					</Disabled>
				</div>
			</>
		);
	},
	save: () => null,
} );
