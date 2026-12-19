/**
 * The bar across the top of creel's editors: the screen's heading over the record's title and a
 * Draft or Published label, then the record's actions, and a row under them for what goes with
 * publishing, such as the fishing session tick. On a PC it stays at the top as the page scrolls;
 * on a phone it scrolls away, the title on a line of its own (see record-editor.css).
 *
 * License: GPL-2.0-or-later
 */
import {
	Button,
	Dropdown,
	MenuItem,
	NavigableMenu,
} from '@wordpress/components';
import { useLayoutEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * The bar.
 *
 * @param {Object}  props
 * @param {string}  props.heading     The screen's heading, such as Edit Catch.
 * @param {string}  props.title       The record's title.
 * @param {string}  props.status      The record's status, as WordPress names it.
 * @param {string}  props.statusLabel Its label, such as Draft.
 * @param {Element} props.children    The record's actions.
 * @param {Element} [props.below]     What goes under the actions, if anything.
 * @return {Element} The bar.
 */
export function TopBar( {
	heading,
	title,
	status,
	statusLabel,
	children,
	below,
} ) {
	const bar = useRef();
	// What's kept in view under the bar goes by its height, which its row under the buttons changes.
	useLayoutEffect( () => {
		const element = bar.current;
		const measure = () =>
			element.parentElement?.style.setProperty(
				'--creel-editor-bar-height',
				`${ element.offsetHeight }px`
			);
		measure();
		const observer = new window.ResizeObserver( measure );
		observer.observe( element );

		return () => observer.disconnect();
	}, [] );

	return (
		<div ref={ bar } className="creel-editor-bar">
			<div className="creel-editor-bar-row">
				<div className="creel-editor-bar-title">
					<span className="creel-editor-bar-heading">
						{ heading }
					</span>
					<h1>{ title }</h1>
				</div>
				<span className={ `creel-editor-status is-${ status }` }>
					{ statusLabel }
				</span>
				<div className="creel-editor-bar-actions">{ children }</div>
			</div>
			{ below && <div className="creel-editor-bar-below">{ below }</div> }
		</div>
	);
}

/**
 * The ⋯ menu of a record's rarer actions. An item greyed out says why under its label.
 *
 * @param {Object}                                                                                                                props
 * @param {Array<{label: string, href?: string, onClick?: () => void, destructive?: boolean, disabled?: boolean, info?: string}>} props.items    Its items: each a link or an action.
 * @param {boolean}                                                                                                               props.disabled Whether it can't be opened now.
 * @return {Element} The menu's button.
 */
export function MoreMenu( { items, disabled } ) {
	return (
		<Dropdown
			className="creel-editor-more"
			popoverProps={ { placement: 'bottom-end' } }
			renderToggle={ ( { isOpen, onToggle } ) => (
				<Button
					variant="secondary"
					label={ __( 'More actions', 'creel' ) }
					showTooltip={ false }
					aria-haspopup="true"
					aria-expanded={ isOpen }
					disabled={ disabled }
					accessibleWhenDisabled
					onClick={ onToggle }
				>
					<span aria-hidden="true">⋯</span>
				</Button>
			) }
			renderContent={ ( { onClose } ) => (
				<NavigableMenu
					className="creel-editor-more-menu"
					role="menu"
					aria-label={ __( 'More actions', 'creel' ) }
				>
					{ items.map( ( item ) => (
						<MenuItem
							key={ item.label }
							href={ item.href }
							isDestructive={
								item.destructive && ! item.disabled
							}
							disabled={ item.disabled }
							accessibleWhenDisabled={ item.disabled }
							info={ item.info }
							onClick={
								item.onClick &&
								( () => {
									onClose();
									item.onClick();
								} )
							}
						>
							{ item.label }
						</MenuItem>
					) ) }
				</NavigableMenu>
			) }
		/>
	);
}
