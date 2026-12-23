/**
 * Menu icons in the block editors and the Site Editor, wherever menus are edited (decided in
 * #183): an Icon panel, "from creel", under the settings of each of a menu's items (WordPress's
 * Page Link, Custom Link, Home Link and submenu items). Its drop-down shows the pick, None at
 * first, and lists all of creel's icons in their groups to pick from. The pick is the item's
 * creelIcon setting, saved in the menu itself; the site draws it before the item's words
 * (Site_Menu_Icons).
 *
 * The icons, in their groups, come drawn from Site_Menu_Icons::enqueue_editor_assets(), in creel's
 * look, so they show in the site's icon style. It uses the editors' own scripts, which WordPress
 * loads (Assets lists them).
 *
 * License: GPL-2.0-or-later
 */
import { __, sprintf } from '@wordpress/i18n';
import { Button, Dropdown, PanelBody } from '@wordpress/components';
import './menu-icons/picker.css';

const { addFilter } = window.wp.hooks;
const { createHigherOrderComponent } = window.wp.compose;
const { InspectorControls } = window.wp.blockEditor;

/**
 * The setting on each menu item naming its icon, or '' for none (Site_Menu_Icons::ATTRIBUTE).
 */
const ATTRIBUTE = 'creelIcon';

/**
 * WordPress's menu items that can have an icon (Site_Menu_Icons::LINK_BLOCKS).
 */
const LINK_BLOCKS = [
	'core/navigation-link',
	'core/navigation-submenu',
	'core/home-link',
];

/**
 * creel's icons in their groups, in order: each group's name and its icons, each with its name,
 * its label and its SVG.
 */
const GROUPS = window.creelMenuIcons?.groups ?? [];

/**
 * Each icon, by name.
 */
const ICONS = new Map(
	GROUPS.flatMap( ( group ) =>
		group.icons.map( ( icon ) => [ icon.name, icon ] )
	)
);

/**
 * An icon as creel draws it, hidden from screen readers beside its label.
 *
 * @param {Object} props     The icon.
 * @param {string} props.svg Its SVG, from creel.
 */
function DrawnIcon( { svg } ) {
	return (
		<span
			className="creel-menu-icon-drawn"
			// The SVG is creel's own drawing, from the server.
			dangerouslySetInnerHTML={ { __html: svg } }
		/>
	);
}

/**
 * The drop-down: a button showing the pick, which opens every icon in its group, with None first.
 *
 * @param {Object}                 props          The picker's settings.
 * @param {string}                 props.value    The icon picked, or '' for none.
 * @param {(icon: string) => void} props.onChange Called with the icon picked, or '' for none.
 */
function IconPicker( { value, onChange } ) {
	const picked = ICONS.get( value );
	const pickedLabel = picked ? picked.label : __( 'None', 'creel' );
	/* translators: %s: The icon picked, such as Fish, or None. */
	const toggleLabel = sprintf( __( 'Icon: %s', 'creel' ), pickedLabel );

	return (
		<Dropdown
			className="creel-menu-icon-picker"
			contentClassName="creel-menu-icon-choices"
			popoverProps={ { placement: 'left-start' } }
			renderToggle={ ( { isOpen, onToggle } ) => (
				<Button
					className="creel-menu-icon-pick"
					onClick={ onToggle }
					aria-expanded={ isOpen }
					aria-label={ toggleLabel }
				>
					{ picked && <DrawnIcon svg={ picked.svg } /> }
					<span>{ pickedLabel }</span>
				</Button>
			) }
			renderContent={ ( { onClose } ) => {
				const pick = ( name ) => {
					onChange( name );
					onClose();
				};
				return (
					<>
						<Button
							className="creel-menu-icon-none"
							isPressed={ ! picked }
							onClick={ () => pick( '' ) }
						>
							{ __( 'None', 'creel' ) }
						</Button>
						{ GROUPS.map( ( group ) => (
							<div
								key={ group.label }
								role="group"
								aria-label={ group.label }
							>
								<h3 className="creel-menu-icon-group">
									{ group.label }
								</h3>
								<div className="creel-menu-icon-grid">
									{ group.icons.map( ( icon ) => (
										<Button
											key={ icon.name }
											isPressed={ icon.name === value }
											onClick={ () => pick( icon.name ) }
										>
											<DrawnIcon svg={ icon.svg } />
											<span>{ icon.label }</span>
										</Button>
									) ) }
								</div>
							</div>
						) ) }
					</>
				);
			} }
		/>
	);
}

/**
 * Gives each menu item its icon setting, as the server does, so the editors read and save it.
 *
 * @param {Object} settings The block type's settings.
 * @param {string} name     Its name, such as core/navigation-link.
 * @return {Object} The settings.
 */
function addSetting( settings, name ) {
	if ( ! LINK_BLOCKS.includes( name ) ) {
		return settings;
	}
	return {
		...settings,
		attributes: {
			...settings.attributes,
			[ ATTRIBUTE ]: { type: 'string', default: '' },
		},
	};
}

/**
 * Adds the Icon panel to each menu item's sidebar, under its own settings.
 */
const withIconPanel = createHigherOrderComponent(
	( BlockEdit ) => ( props ) => {
		const { name, attributes, setAttributes, isSelected } = props;
		if ( ! LINK_BLOCKS.includes( name ) ) {
			return <BlockEdit { ...props } />;
		}
		return (
			<>
				<BlockEdit { ...props } />
				{ isSelected && (
					// In the sidebar's Content tab, under the item's own settings.
					<InspectorControls group="content">
						<PanelBody
							className="creel-menu-icon-panel"
							title={
								<>
									{ __( 'Icon', 'creel' ) }{ ' ' }
									<span className="creel-menu-icon-from">
										{ __( 'from creel', 'creel' ) }
									</span>
								</>
							}
						>
							<IconPicker
								value={ attributes[ ATTRIBUTE ] ?? '' }
								onChange={ ( icon ) =>
									setAttributes( { [ ATTRIBUTE ]: icon } )
								}
							/>
							<p className="creel-menu-icon-note">
								{ __(
									"In front of the item's words, in the icon style set in Settings › creel.",
									'creel'
								) }
							</p>
						</PanelBody>
					</InspectorControls>
				) }
			</>
		);
	},
	'withIconPanel'
);

addFilter( 'blocks.registerBlockType', 'creel/menu-icon-setting', addSetting );
addFilter( 'editor.BlockEdit', 'creel/menu-icon-panel', withIconPanel );
