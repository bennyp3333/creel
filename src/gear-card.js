/**
 * The Gear card block in the block editor: the server draws its preview, and this sidebar picks
 * its gear in words, which can be translated. The angler searches their gear, retired gear left
 * out, and the items are kept in the order picked. A combo keeps a copy of its parts as they are
 * when it's picked; picking it again brings them up to date (gear-card/items.js). A toggle shows
 * or hides the catch counts.
 *
 * It uses the editors' own scripts, which WordPress loads (Assets lists them).
 *
 * License: GPL-2.0-or-later
 */
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { Disabled, PanelBody, ToggleControl } from '@wordpress/components';
import { ChosenRecords } from './catch-list/sources';
import { inOrder, pickGear } from './gear-card/items';

const { registerBlockType } = window.wp.blocks;
const { InspectorControls, useBlockProps } = window.wp.blockEditor;
const ServerSideRender = window.wp.serverSideRender;

/**
 * The gear route, for creel's editors.
 */
const GEAR = '/wp/v2/gear';

/**
 * The block's settings in the sidebar.
 *
 * @param {Object}                    props               Its settings.
 * @param {Object}                    props.attributes    The block's settings.
 * @param {(changes: Object) => void} props.setAttributes Changes them.
 * @return {Element} The sidebar's panel.
 */
function Settings( { attributes, setAttributes } ) {
	const { items, showCatchCounts } = attributes;

	/**
	 * Adds a gear item picked, or brings a combo picked again up to date, with its parts now, those
	 * that are retired left out.
	 *
	 * @param {number} id The item's ID.
	 */
	const onPick = async ( id ) => {
		try {
			const record = await apiFetch( {
				path: `${ GEAR }/${ id }?context=edit&_fields=id,kind,parts`,
			} );
			const partIds = Object.values( record.parts ).filter( Boolean );
			const retired =
				'combo' === record.kind && partIds.length
					? await apiFetch( {
							path: `${ GEAR }?${ new URLSearchParams( {
								include: partIds.join( ',' ),
								retired: true,
								status: 'any',
								_fields: 'id',
							} ) }`,
						} )
					: [];

			setAttributes( {
				items: pickGear(
					items,
					record,
					retired.map( ( part ) => part.id )
				),
			} );
		} catch {
			// Left as it was: the angler can pick it again.
		}
	};

	return (
		<PanelBody title={ __( 'Gear', 'creel' ) }>
			<ChosenRecords
				route={ GEAR }
				ids={ items.map( ( { id } ) => id ) }
				label={ __( 'Add a gear item', 'creel' ) }
				help={ __(
					'Search your gear. Retired gear can’t be added, but an item retired after it’s added still shows.',
					'creel'
				) }
				deleted={ __( 'A deleted gear item', 'creel' ) }
				className="creel-gear-card-chosen"
				searchQuery={ { retired: false } }
				onPick={ onPick }
				onChange={ ( ids ) =>
					setAttributes( { items: inOrder( items, ids ) } )
				}
			/>
			<p>
				{ __(
					'Gear shows in the order picked. A combo shows the parts it had when you added it: add it again to show its parts now.',
					'creel'
				) }
			</p>
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __( 'Show catch counts', 'creel' ) }
				help={ __(
					'How many published catches each combo, bait and piece of terminal tackle made.',
					'creel'
				) }
				checked={ showCatchCounts }
				onChange={ ( checked ) =>
					setAttributes( { showCatchCounts: checked } )
				}
			/>
		</PanelBody>
	);
}

/**
 * The settings the server draws the preview with: the gear and the catch count toggle, and what
 * the tiles take from the block, which goes on each tile: the card style, colours, border and
 * padding. The rest, such as margin, type, width and the angler's own classes, stays on the
 * editor's own wrapper, so none of it applies twice.
 *
 * @param {Object} attributes The block's settings.
 * @return {Object} The settings to draw the preview with.
 */
function previewAttributes( attributes ) {
	const {
		items,
		showCatchCounts,
		className,
		backgroundColor,
		textColor,
		borderColor,
		style = {},
	} = attributes;

	return {
		items,
		showCatchCounts,
		// The card style, of the classes WordPress keeps in className.
		className: className?.match( /(?:^|\s)(is-style-\S+)/ )?.[ 1 ],
		backgroundColor,
		textColor,
		borderColor,
		style: {
			color: style.color,
			border: style.border,
			spacing: { padding: style.spacing?.padding },
		},
	};
}

registerBlockType( 'creel/gear-card', {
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
							block="creel/gear-card"
							attributes={ previewAttributes( attributes ) }
						/>
					</Disabled>
				</div>
			</>
		);
	},
	save: () => null,
} );
