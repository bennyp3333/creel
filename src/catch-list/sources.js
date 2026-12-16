/**
 * Which catches a Catch list or a Map block shows, set in its sidebar: the session, species or
 * location it's set to, searched by name, or the catches chosen, in order. A Session list's
 * sessions are chosen the same way.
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
	return (
		<ChosenRecords
			route={ CATCHES }
			ids={ catchIds }
			one={ one }
			label={
				one ? __( 'Catch', 'creel' ) : __( 'Add a catch', 'creel' )
			}
			help={ __(
				'Search your catches. A draft can be chosen: visitors see it once it’s published.',
				'creel'
			) }
			deleted={ __( 'A deleted catch', 'creel' ) }
			className="creel-catch-list-chosen"
			onChange={ onChange }
		/>
	);
}

/**
 * Catches, fishing sessions or gear chosen, in order, each with buttons to move it and take it out.
 *
 * @param {Object}                  props               Its settings.
 * @param {string}                  props.route         The records' route, such as /wp/v2/catches.
 * @param {number[]}                props.ids           The records chosen, in order.
 * @param {boolean}                 [props.one]         Whether the block shows one, which picking replaces.
 * @param {string}                  props.label         The search box's label.
 * @param {string}                  props.help          What it's for.
 * @param {string}                  props.deleted       What a record deleted since it was picked is called.
 * @param {string}                  props.className     The list's class.
 * @param {Object}                  [props.searchQuery] More of the search's query, such as
 *                                                      { retired: false } for gear.
 * @param {(id: number) => void}    [props.onPick]      Called with a record as it's picked, in
 *                                                      place of onChange, which isn't then.
 * @param {(ids: number[]) => void} props.onChange      Called with the records in their new order.
 * @return {Element} The list and the search box that adds to it.
 */
export function ChosenRecords( {
	route,
	ids,
	one = false,
	label,
	help,
	deleted,
	className,
	searchQuery,
	onPick,
	onChange,
} ) {
	const picked = useRecords( route, true, ids );

	return (
		<>
			<RecordPicker
				route={ route }
				posts
				label={ label }
				help={ help }
				value={ null }
				searchQuery={ searchQuery }
				onChange={ ( id ) => {
					if ( ! id ) {
						return;
					}
					if ( onPick ) {
						onPick( id );
					} else {
						onChange( pick( ids, id, one ) );
					}
				} }
			/>
			{ ids.length > 0 && (
				<ol className={ className }>
					{ ids.map( ( id, index ) => {
						const record = picked.find(
							( found ) => found.id === id
						);
						const name = record ? recordLabel( record ) : deleted;

						return (
							<li key={ id }>
								<Flex align="center">
									<FlexBlock>{ name }</FlexBlock>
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
																ids,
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
														index === ids.length - 1
													}
													accessibleWhenDisabled
													onClick={ () =>
														onChange(
															move(
																ids,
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
												onChange( unpick( ids, id ) )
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
