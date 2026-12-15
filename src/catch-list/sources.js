/**
 * Which catches a Catch list or a Map block shows, set in its sidebar: the session, species or
 * location it's set to, searched by name, or the catches chosen, in order.
 *
 * License: GPL-2.0-or-later
 */
import { __ } from '@wordpress/i18n';
import { Button, Flex, FlexBlock, FlexItem } from '@wordpress/components';
import RecordPicker, { useRecords } from './record-picker';
import { move, pick, recordLabel, unpick } from './picks';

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
 * The sources both blocks' Show menus offer, in their order, bar Every catch, which each block
 * places itself.
 */
export const SOURCE_OPTIONS = [
	{ value: 'featured', label: __( 'Featured catches', 'creel' ) },
	{ value: 'session', label: __( 'A fishing session’s catches', 'creel' ) },
	{ value: 'species', label: __( 'A species’ catches', 'creel' ) },
	{ value: 'location', label: __( 'A location’s catches', 'creel' ) },
	{ value: 'chosen', label: __( 'Catches you choose', 'creel' ) },
];

/**
 * Every catch, as the Show menus offer it.
 */
export const EVERY_CATCH = {
	value: 'all',
	label: __( 'Every catch', 'creel' ),
};

/**
 * The search box for the record the block's source is set to, when it's set to one: a fishing
 * session, a species or a location.
 *
 * @param {Object}                    props               Its settings.
 * @param {string}                    props.source        The block's source.
 * @param {Object}                    props.attributes    The block's settings.
 * @param {(changes: Object) => void} props.setAttributes Changes them.
 * @return {?Element} The search box, or nothing for another source.
 */
export function RecordSourcePicker( { source, attributes, setAttributes } ) {
	const recordSource = RECORD_SOURCES[ source ];
	if ( ! recordSource ) {
		return null;
	}

	return (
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
	);
}

/**
 * The catches chosen, in order, each with buttons to move it and take it out.
 *
 * @param {Object}                       props          Its settings.
 * @param {number[]}                     props.catchIds The catches chosen, in order.
 * @param {boolean}                      props.one      Whether it's the Catch block, which shows one.
 * @param {(catchIds: number[]) => void} props.onChange Called with the catches in their new order.
 * @return {Element} The list and the search box that adds to it.
 */
export function ChosenCatches( { catchIds, one, onChange } ) {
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
