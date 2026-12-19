/**
 * The gear editor's bar: "Add Gear Item" or "Edit Gear Item" over the item's name, its Draft or
 * Published label, Retire once it's saved ("✓ Retired" while it's retired, which brings it back),
 * Save draft until it's published, and Publish (Update once published), greyed out with "Needs a
 * name" until it has one. The ⋯ menu holds View on the Gear page, Switch to draft, Add Gear Item
 * and Move to Trash, greyed out while catches use the item.
 *
 * License: GPL-2.0-or-later
 */
import { Button } from '@wordpress/components';
import { useId } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { statusLabel } from './bar';
import { gearPublishing, gearTitle, trashRefusal } from './gear';
import { MoreMenu, TopBar } from './top-bar';

/**
 * The bar.
 *
 * @param {Object}                         props
 * @param {string}                         props.heading         Add Gear Item or Edit Gear Item.
 * @param {Object}                         props.answer          The item, as the route last gave it.
 * @param {import('./gear').GearForm|null} props.form            The form, or null until the item is read.
 * @param {boolean}                        props.busy            Whether the item is being saved.
 * @param {string}                         props.addNewUrl       Where Add Gear Item is.
 * @param {string}                         props.gearPageUrl     Where the Gear page is, or '' for none.
 * @param {() => void}                     props.onSaveDraft     Saves the item as a draft.
 * @param {() => void}                     props.onPublish       Saves and publishes the item, or saves it once published.
 * @param {() => void}                     props.onRetire        Saves the item retired, or active again.
 * @param {() => void}                     props.onSwitchToDraft Makes the published item a draft.
 * @param {() => void}                     props.onTrash         Moves the item to the Trash.
 * @return {Element} The bar.
 */
export function GearBar( {
	heading,
	answer,
	form,
	busy,
	addNewUrl,
	gearPageUrl,
	onSaveDraft,
	onPublish,
	onRetire,
	onSwitchToDraft,
	onTrash,
} ) {
	const needsId = useId();
	const status = answer?.status ?? 'auto-draft';
	const { published, button, needs } = form
		? gearPublishing( form, status )
		: { published: false, button: __( 'Publish', 'creel' ), needs: '' };
	const opened = Boolean( form );
	const retired = Boolean( answer?.retired );
	const trashReason = trashRefusal( answer?.catches_using ?? 0 );
	const menu = [
		...( published && ! retired && gearPageUrl
			? [
					{
						label: __( 'View on the Gear page', 'creel' ),
						href: gearPageUrl,
					},
				]
			: [] ),
		...( published
			? [
					{
						label: __( 'Switch to draft', 'creel' ),
						onClick: onSwitchToDraft,
					},
				]
			: [] ),
		{ label: __( 'Add Gear Item', 'creel' ), href: addNewUrl },
		trashReason
			? {
					label: __( 'Move to Trash', 'creel' ),
					disabled: true,
					info: trashReason,
				}
			: {
					label: __( 'Move to Trash', 'creel' ),
					onClick: onTrash,
					destructive: true,
				},
	];

	return (
		<TopBar
			heading={ heading }
			title={ form ? gearTitle( form ) : '' }
			status={ status }
			statusLabel={ statusLabel( status ) }
		>
			{ needs && (
				<span id={ needsId } className="creel-editor-needs">
					{ needs }
				</span>
			) }
			{ 'auto-draft' !== status && (
				<Button
					variant="secondary"
					isPressed={ retired }
					// A published item saves with the retire, which its name must allow.
					disabled={
						! opened || busy || ( published && Boolean( needs ) )
					}
					accessibleWhenDisabled
					aria-describedby={
						published && needs ? needsId : undefined
					}
					onClick={ onRetire }
				>
					{ retired
						? __( '✓ Retired', 'creel' )
						: __( 'Retire', 'creel' ) }
				</Button>
			) }
			{ ! published && (
				<Button
					variant="secondary"
					disabled={ ! opened || busy }
					accessibleWhenDisabled
					onClick={ onSaveDraft }
				>
					{ __( 'Save draft', 'creel' ) }
				</Button>
			) }
			<Button
				variant="primary"
				disabled={ ! opened || busy || Boolean( needs ) }
				accessibleWhenDisabled
				aria-describedby={ needs ? needsId : undefined }
				onClick={ onPublish }
			>
				{ button }
			</Button>
			{ 'auto-draft' !== status && (
				<MoreMenu items={ menu } disabled={ ! opened || busy } />
			) }
		</TopBar>
	);
}
