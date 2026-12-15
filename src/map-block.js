/**
 * The Map block in the block editor and the Site Editor: the server draws a still picture of the
 * map (Map_Picture), as a live map misbehaves in the editors' frame, and this sidebar sets which
 * catches it maps, in words that can be translated: every catch, featured ones, a fishing
 * session's, a species', a location's, catches the angler chooses, or the catch whose page it's on.
 *
 * It uses the editors' own scripts, which WordPress loads (Assets lists them).
 *
 * License: GPL-2.0-or-later
 */
import { __ } from '@wordpress/i18n';
import { Disabled, PanelBody, SelectControl } from '@wordpress/components';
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
 * @return {Element} The sidebar's panel.
 */
function Settings( { attributes, setAttributes } ) {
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

registerBlockType( 'creel/map', {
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
