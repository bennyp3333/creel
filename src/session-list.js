/**
 * The Session list block in the block editor and the Site Editor: the server draws its preview, and
 * this sidebar sets its settings in words, which can be translated. Which sessions: the latest
 * few, how many, and whether visitors load more of them, as on the Sessions page; or sessions the
 * angler chooses by searching them, drafts included, kept in the order picked. Then the cards'
 * shape, and up to how many columns.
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
import { ChosenRecords } from './catch-list/sources';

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
	const { source, sessionIds, count, loadMore, cardShape, columns } =
		attributes;

	return (
		<>
			<PanelBody title={ __( 'Sessions', 'creel' ) }>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Show', 'creel' ) }
					value={ source }
					options={ [
						{
							value: 'latest',
							label: __( 'Latest sessions', 'creel' ),
						},
						{
							value: 'chosen',
							label: __( 'Sessions you choose', 'creel' ),
						},
					] }
					onChange={ ( picked ) =>
						setAttributes( { source: picked } )
					}
				/>
				{ 'chosen' === source && (
					<>
						<ChosenRecords
							route="/wp/v2/sessions"
							ids={ sessionIds }
							label={ __( 'Add a fishing session', 'creel' ) }
							help={ __(
								'Search your fishing sessions. A draft can be chosen: visitors see it once it’s published.',
								'creel'
							) }
							deleted={ __(
								'A deleted fishing session',
								'creel'
							) }
							className="creel-session-list-chosen"
							onChange={ ( chosen ) =>
								setAttributes( { sessionIds: chosen } )
							}
						/>
						<p>
							{ __(
								'Chosen sessions show in the order picked.',
								'creel'
							) }
						</p>
					</>
				) }
				{ 'latest' === source && (
					<>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __( 'Show all', 'creel' ) }
							checked={ 0 === count }
							onChange={ ( all ) =>
								setAttributes( { count: all ? 0 : 3 } )
							}
						/>
						{ count > 0 && (
							<RangeControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								label={
									loadMore
										? __(
												'How many before Load more',
												'creel'
											)
										: __( 'How many', 'creel' )
								}
								value={ count }
								min={ 1 }
								max={ 48 }
								onChange={ ( picked ) =>
									setAttributes( { count: picked || 1 } )
								}
							/>
						) }
						{ count > 0 && (
							<ToggleControl
								__nextHasNoMarginBottom
								label={ __( 'Load more', 'creel' ) }
								help={ __(
									'Visitors load the next sessions, and the next, as on the Sessions page.',
									'creel'
								) }
								checked={ !! loadMore }
								onChange={ ( shown ) =>
									setAttributes( { loadMore: shown } )
								}
							/>
						) }
						<p>{ __( 'The newest show first.', 'creel' ) }</p>
					</>
				) }
			</PanelBody>
			<PanelBody title={ __( 'Layout', 'creel' ) }>
				<CardShape
					value={ cardShape }
					onChange={ ( picked ) =>
						setAttributes( { cardShape: picked } )
					}
				/>
				<Columns
					value={ columns }
					onChange={ ( picked ) =>
						setAttributes( { columns: picked } )
					}
				/>
			</PanelBody>
		</>
	);
}

registerBlockType( 'creel/session-list', {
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
							block="creel/session-list"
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
