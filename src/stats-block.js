/**
 * The Stats block in the block editor and the Site Editor: the server draws its preview, and this
 * sidebar sets its settings in words, which can be translated. Its Year, then a Show switch for
 * each of its parts in their order, each graph's Count right under its switch, shown only while
 * that switch is on (decided in #225). WordPress's own sidebar for a block's settings, which
 * the block had before, can't hide one setting by another.
 *
 * It uses the editors' own scripts, which WordPress loads (Assets lists them).
 *
 * License: GPL-2.0-or-later
 */
import { __ } from '@wordpress/i18n';
import {
	Disabled,
	PanelBody,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { cardSettings } from './look/card-settings';

const { registerBlockType } = window.wp.blocks;
const { InspectorControls, useBlockProps } = window.wp.blockEditor;
const ServerSideRender = window.wp.serverSideRender;

/**
 * The block's own settings, which the preview is drawn with, and its width: Wide or Full, which a
 * block marked one column narrows to the content width from, as on the site.
 */
const SETTINGS = [
	'year',
	'showTotals',
	'showCatchesByMonth',
	'catchesByMonthCount',
	'showCatchesByMoonPhase',
	'catchesByMoonPhaseCount',
	'showSpecies',
	'align',
];

/**
 * The block's settings in the sidebar.
 *
 * @param {Object}                    props               Its settings.
 * @param {Object}                    props.attributes    The block's settings.
 * @param {(changes: Object) => void} props.setAttributes Changes them.
 * @return {Element} The sidebar's panel.
 */
function Settings( { attributes, setAttributes } ) {
	/**
	 * A part's Show switch.
	 *
	 * @param {string} name  The setting.
	 * @param {string} label Its label.
	 * @return {Element} The switch.
	 */
	const showSwitch = ( name, label ) => (
		<ToggleControl
			__nextHasNoMarginBottom
			label={ label }
			checked={ !! attributes[ name ] }
			onChange={ ( checked ) => setAttributes( { [ name ]: checked } ) }
		/>
	);

	/**
	 * A graph's Count: Catches, or Catches a day fished.
	 *
	 * @param {string} name The setting.
	 * @return {Element} The drop-down.
	 */
	const countSetting = ( name ) => (
		<SelectControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ __( 'Count', 'creel' ) }
			value={ attributes[ name ] }
			options={ [
				{ value: 'catches', label: __( 'Catches', 'creel' ) },
				{
					value: 'catches-a-day-fished',
					label: __( 'Catches a day fished', 'creel' ),
				},
			] }
			onChange={ ( count ) => setAttributes( { [ name ]: count } ) }
		/>
	);

	return (
		<PanelBody title={ __( 'Settings', 'creel' ) }>
			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __(
					'Year, or empty for the visitor’s choice',
					'creel'
				) }
				value={ attributes.year }
				onChange={ ( year ) => setAttributes( { year } ) }
			/>
			{ showSwitch( 'showTotals', __( 'Show totals', 'creel' ) ) }
			{ showSwitch(
				'showCatchesByMonth',
				__( 'Show catches by month', 'creel' )
			) }
			{ attributes.showCatchesByMonth &&
				countSetting( 'catchesByMonthCount' ) }
			{ showSwitch(
				'showCatchesByMoonPhase',
				__( 'Show catches by moon phase', 'creel' )
			) }
			{ attributes.showCatchesByMoonPhase &&
				countSetting( 'catchesByMoonPhaseCount' ) }
			{ showSwitch( 'showSpecies', __( 'Show species', 'creel' ) ) }
		</PanelBody>
	);
}

/**
 * The settings the server draws the preview with: the block's own, and what its cards take from
 * the block: the card style, colours, border and padding. The rest, such as margin and type, stays
 * on the editor's own wrapper, so none of it applies twice.
 *
 * @param {Object} attributes The block's settings.
 * @return {Object} The settings to draw the preview with.
 */
function previewAttributes( attributes ) {
	return {
		...Object.fromEntries(
			SETTINGS.map( ( name ) => [ name, attributes[ name ] ] )
		),
		...cardSettings( attributes ),
	};
}

registerBlockType( 'creel/stats', {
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
							block="creel/stats"
							attributes={ previewAttributes( attributes ) }
						/>
					</Disabled>
				</div>
			</>
		);
	},
	save: () => null,
} );
