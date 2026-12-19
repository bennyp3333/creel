/**
 * The session editor's bar: "Add Fishing Session" or "Edit Fishing Session" over the session's
 * title as it follows the fields, its Draft or Published label, Save draft until it's published,
 * and Publish (Update once published), greyed out with "Needs a date" until it has one. The ⋯
 * menu holds View session, Switch to draft, Add Fishing Session and Move to Trash.
 *
 * License: GPL-2.0-or-later
 */
import { Button } from '@wordpress/components';
import { useId } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { statusLabel } from './bar';
import { sessionPublishing } from './session';
import { MoreMenu, TopBar } from './top-bar';

/**
 * The bar.
 *
 * @param {Object}                               props
 * @param {string}                               props.heading         Add Fishing Session or Edit Fishing Session.
 * @param {string}                               props.title           The session's title, as it follows the fields.
 * @param {Object}                               props.answer          The session, as the route last gave it.
 * @param {import('./session').SessionForm|null} props.form            The form, or null until the session is read.
 * @param {boolean}                              props.busy            Whether the session is being saved, or a file sent.
 * @param {string}                               props.addNewUrl       Where Add Fishing Session is.
 * @param {() => void}                           props.onSaveDraft     Saves the session as a draft.
 * @param {() => void}                           props.onPublish       Saves and publishes the session, or saves it once published.
 * @param {() => void}                           props.onSwitchToDraft Makes the published session a draft.
 * @param {() => void}                           props.onTrash         Moves the session to the Trash.
 * @return {Element} The bar.
 */
export function SessionBar( {
	heading,
	title,
	answer,
	form,
	busy,
	addNewUrl,
	onSaveDraft,
	onPublish,
	onSwitchToDraft,
	onTrash,
} ) {
	const needsId = useId();
	const status = answer?.status ?? 'auto-draft';
	const { published, button, needs } = form
		? sessionPublishing( form, status )
		: { published: false, button: __( 'Publish', 'creel' ), needs: '' };
	const opened = Boolean( form );
	const menu = [
		...( published
			? [
					{ label: __( 'View session', 'creel' ), href: answer.link },
					{
						label: __( 'Switch to draft', 'creel' ),
						onClick: onSwitchToDraft,
					},
				]
			: [] ),
		{ label: __( 'Add Fishing Session', 'creel' ), href: addNewUrl },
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
		>
			{ needs && (
				<span id={ needsId } className="creel-editor-needs">
					{ needs }
				</span>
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
