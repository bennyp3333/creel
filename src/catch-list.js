/**
 * The Catch list block in the block editor and the Site Editor: the server draws its preview, and
 * this sidebar sets its settings in words, which can be translated. Which catches: featured, a
 * fishing session's, a species', a location's, or catches the angler chooses by searching them,
 * drafts included, kept in the order picked, or every catch, with or without the visitors' filters,
 * sorts and Load more of the Catches page. Then how many and in which order, and whether they
 * show as Photo cards, in a card shape, or as List rows. The block menu also offers it as Catch:
 * one chosen catch.
 *
 * It uses the editors' own scripts, which WordPress loads (Assets lists them).
 *
 * License: GPL-2.0-or-later
 */
import { __ } from '@wordpress/i18n';
import {
	Button,
	Disabled,
	Flex,
	FlexBlock,
	FlexItem,
	PanelBody,
	RangeControl,
	SelectControl,
	ToggleControl,
} from '@wordpress/components';
import RecordPicker, { useRecords } from './catch-list/record-picker';
import {
	isOneCatch,
	move,
	pick,
	recordLabel,
	unpick,
} from './catch-list/picks';

const { registerBlockType } = window.wp.blocks;
const { InspectorControls, useBlockProps } = window.wp.blockEditor;
const ServerSideRender = window.wp.serverSideRender;

/**
 * The catches route, for creel's editors.
 */
const CATCHES = '/wp/v2/catches';

/**
 * The sources set to one record, by source: its route, the setting that holds it, and its
 * search box's words.
 */
const RECORD_SOURCES = {
	session: {
		route: '/wp/v2/sessions',
		posts: true,
		attribute: 'sessionId',
		label: __( 'Fishing session', 'creel' ),
		help: __(
			'Leave it empty on a fishing session’s page to show that session’s catches.',
			'creel'
		),
	},
	species: {
		route: '/wp/v2/species',
		posts: false,
		attribute: 'speciesId',
		label: __( 'Species', 'creel' ),
		help: __(
			'Leave it empty on a species’ page to show that species’ catches.',
			'creel'
		),
	},
	location: {
		route: '/wp/v2/locations',
		posts: false,
		attribute: 'locationId',
		label: __( 'Location', 'creel' ),
		help: __(
			'Leave it empty on a location’s page to show its catches. Catches that hide where they were made aren’t listed.',
			'creel'
		),
	},
};

/**
 * The catches chosen, in order, each with buttons to move it and take it out.
 *
 * @param {Object}                       props          Its settings.
 * @param {number[]}                     props.catchIds The catches chosen, in order.
 * @param {boolean}                      props.one      Whether it's the Catch block, which shows one.
 * @param {(catchIds: number[]) => void} props.onChange Called with the catches in their new order.
 * @return {Element} The list and the search box that adds to it.
 */
function ChosenCatches( { catchIds, one, onChange } ) {
	const picked = useRecords( CATCHES, true, catchIds );

	return (
		<>
			<RecordPicker
				route={ CATCHES }
				posts
				label={
					one ? __( 'Catch', 'creel' ) : __( 'Add a catch', 'creel' )
				}
				help={ __(
					'Search your catches. A draft can be chosen: visitors see it once it’s published.',
					'creel'
				) }
				value={ null }
				onChange={ ( catchId ) =>
					catchId && onChange( pick( catchIds, catchId, one ) )
				}
			/>
			{ catchIds.length > 0 && (
				<ol className="creel-catch-list-chosen">
					{ catchIds.map( ( catchId, index ) => {
						const record = picked.find(
							( { id } ) => id === catchId
						);
						const label = record
							? recordLabel( record )
							: __( 'A deleted catch', 'creel' );

						return (
							<li key={ catchId }>
								<Flex align="center">
									<FlexBlock>{ label }</FlexBlock>
									{ ! one && (
										<>
											<FlexItem>
												<Button
													size="small"
													icon="arrow-up-alt2"
													label={ __(
														'Move up',
														'creel'
													) }
													disabled={ 0 === index }
													accessibleWhenDisabled
													onClick={ () =>
														onChange(
															move(
																catchIds,
																index,
																-1
															)
														)
													}
												/>
											</FlexItem>
											<FlexItem>
												<Button
													size="small"
													icon="arrow-down-alt2"
													label={ __(
														'Move down',
														'creel'
													) }
													disabled={
														index ===
														catchIds.length - 1
													}
													accessibleWhenDisabled
													onClick={ () =>
														onChange(
															move(
																catchIds,
																index,
																1
															)
														)
													}
												/>
											</FlexItem>
										</>
									) }
									<FlexItem>
										<Button
											size="small"
											icon="no-alt"
											label={ __( 'Remove', 'creel' ) }
											onClick={ () =>
												onChange(
													unpick( catchIds, catchId )
												)
											}
										/>
									</FlexItem>
								</Flex>
							</li>
						);
					} ) }
				</ol>
			) }
		</>
	);
}

/**
 * The block's settings in the sidebar.
 *
 * @param {Object}                    props               Its settings.
 * @param {Object}                    props.attributes    The block's settings.
 * @param {(changes: Object) => void} props.setAttributes Changes them.
 * @return {Element} The sidebar's panels.
 */
function Settings( { attributes, setAttributes } ) {
	const { source, catchIds, count, order, display, cardShape, showFilters } =
		attributes;
	const one = isOneCatch( attributes );
	const recordSource = RECORD_SOURCES[ source ];
	const filtered = 'all' === source && showFilters;

	return (
		<>
			<PanelBody title={ __( 'Catches', 'creel' ) }>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Show', 'creel' ) }
					value={ source }
					options={ [
						{
							value: 'featured',
							label: __( 'Featured catches', 'creel' ),
						},
						{
							value: 'session',
							label: __( 'A fishing session’s catches', 'creel' ),
						},
						{
							value: 'species',
							label: __( 'A species’ catches', 'creel' ),
						},
						{
							value: 'location',
							label: __( 'A location’s catches', 'creel' ),
						},
						{
							value: 'chosen',
							label: __( 'Catches you choose', 'creel' ),
						},
						{
							value: 'all',
							label: __( 'Every catch', 'creel' ),
						},
					] }
					onChange={ ( picked ) =>
						setAttributes( { source: picked } )
					}
				/>
				{ recordSource && (
					<RecordPicker
						route={ recordSource.route }
						posts={ recordSource.posts }
						label={ recordSource.label }
						help={ recordSource.help }
						value={ attributes[ recordSource.attribute ] || null }
						onChange={ ( id ) =>
							setAttributes( { [ recordSource.attribute ]: id } )
						}
					/>
				) }
				{ 'all' === source && (
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Filters, sorts and Load more', 'creel' ) }
						help={ __(
							'Visitors filter the catches by species, location and year, sort them, and load more, all kept in the page’s address, as on the Catches page.',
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
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Card shape', 'creel' ) }
						help={ __(
							'Each cover is cropped from the centre to fit.',
							'creel'
						) }
						value={ cardShape }
						options={ [
							{
								value: '3:4',
								label: __( 'Portrait, 3:4', 'creel' ),
							},
							{
								value: '1:1',
								label: __( 'Square, 1:1', 'creel' ),
							},
							{
								value: '9:16',
								label: __( 'Tall, 9:16', 'creel' ),
							},
							{
								value: '4:3',
								label: __( 'Landscape, 4:3', 'creel' ),
							},
						] }
						onChange={ ( picked ) =>
							setAttributes( { cardShape: picked } )
						}
					/>
				) }
			</PanelBody>
		</>
	);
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
