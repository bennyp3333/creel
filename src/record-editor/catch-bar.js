/**
 * The catch editor's bar: "Add New Catch" or "Edit Catch" over the catch's title as it follows the
 * fields, its Draft or Published label, ☆ Feature once it's published, Save draft until then, and
 * Publish (Update once published), greyed out with what the catch needs. The ⋯ menu holds View
 * catch, Switch to draft, Add New Catch and Move to Trash, and the fishing session tick goes under
 * the buttons. Fill in, inside photo import, has none of it: Next saves there.
 *
 * License: GPL-2.0-or-later
 */
import { Button } from '@wordpress/components';
import { useId } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { publishing, statusLabel } from './bar';
import { MoreMenu, TopBar } from './top-bar';

/**
 * The bar.
 *
 * @param {Object}                                 props
 * @param {string}                                 props.heading         Add New Catch or Edit Catch.
 * @param {string}                                 props.title           The catch's title, as it follows the fields.
 * @param {Object}                                 props.answer          The catch, as the route last gave it.
 * @param {import('../photo-import/fill-in').Form} props.form            The form.
 * @param {boolean}                                props.busy            Whether the catch is being saved, or files sent.
 * @param {Element}                                [props.sessionTick]   The fishing session tick, if the session is a draft.
 * @param {string}                                 props.addNewUrl       Where Add New Catch is.
 * @param {() => void}                             props.onSaveDraft     Saves the catch as a draft.
 * @param {() => void}                             props.onPublish       Saves and publishes the catch, or saves it once published.
 * @param {() => void}                             props.onFeature       Features the catch, or stops.
 * @param {() => void}                             props.onSwitchToDraft Makes the published catch a draft.
 * @param {() => void}                             props.onTrash         Moves the catch to the Trash.
 * @return {Element} The bar.
 */
export function CatchBar( {
	heading,
	title,
	answer,
	form,
	busy,
	sessionTick,
	addNewUrl,
	onSaveDraft,
	onPublish,
	onFeature,
	onSwitchToDraft,
	onTrash,
} ) {
	const needsId = useId();
	const status = answer?.status ?? 'auto-draft';
	const { published, button, needs } = form
		? publishing( form, status )
		: { published: false, button: __( 'Publish', 'creel' ), needs: '' };
	const opened = Boolean( form );
	const menu = [
		...( published
			? [
					{ label: __( 'View catch', 'creel' ), href: answer.link },
					{
						label: __( 'Switch to draft', 'creel' ),
						onClick: onSwitchToDraft,
					},
				]
			: [] ),
		{ label: __( 'Add New Catch', 'creel' ), href: addNewUrl },
		{
			label: __( 'Move to Trash', 'creel' ),
			onClick: onTrash,
			destructive: true,
		},
	];

	return (
		<TopBar
			heading={ heading }
			title={ title }
			status={ status }
			statusLabel={ statusLabel( status ) }
			below={ sessionTick }
		>
			{ needs && (
				<span id={ needsId } className="creel-editor-needs">
					{ needs }
				</span>
			) }
			{ published && (
				<Button
					variant="secondary"
					isPressed={ Boolean( answer.featured ) }
					disabled={ busy }
					accessibleWhenDisabled
					onClick={ onFeature }
				>
					{ answer.featured
						? __( '★ Featured', 'creel' )
						: __( '☆ Feature', 'creel' ) }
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
