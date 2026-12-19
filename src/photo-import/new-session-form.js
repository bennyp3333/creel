/**
 * New…'s small form, beside the when line's Fishing session list: a fishing session's Title
 * (suggested from the catch's date and location, see new-session.js), Date (the catch's), From (the
 * catch's time) and To (left empty), with Cancel and "Make the session". Making it is the
 * screen's: it makes the session at once, as a draft, and picks it for the catch. Enter in a
 * field makes it too, rather than meaning Next.
 *
 * License: GPL-2.0-or-later
 */
import { Button, Spinner } from '@wordpress/components';
import { useEffect, useId, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * The form.
 *
 * @param {Object}                                                         props
 * @param {import('./new-session').NewSession}                             props.start    What it starts with.
 * @param {(session: import('./new-session').NewSession) => Promise<void>} props.onMake   Makes the session; a failure says why.
 * @param {() => void}                                                     props.onCancel Shuts it.
 * @return {Element} The form.
 */
export function NewSessionForm( { start, onMake, onCancel } ) {
	const id = useId();
	const [ typed, setTyped ] = useState( start );
	const [ busy, setBusy ] = useState( false );
	const [ failure, setFailure ] = useState( '' );
	const title = useRef();
	const alive = useRef( true );

	useEffect( () => {
		title.current?.focus();
		alive.current = true;

		return () => {
			alive.current = false;
		};
	}, [] );

	const set = ( change ) => setTyped( ( now ) => ( { ...now, ...change } ) );

	const make = async () => {
		if ( busy ) {
			return;
		}
		setBusy( true );
		setFailure( '' );
		try {
			await onMake( { ...typed, title: typed.title.trim() } );
		} catch ( error ) {
			if ( alive.current ) {
				setFailure(
					error?.message || __( 'The site didn’t answer.', 'creel' )
				);
			}
		} finally {
			if ( alive.current ) {
				setBusy( false );
			}
		}
	};

	// Enter in a field makes the session, and Esc shuts the form.
	const onKeyDown = ( event ) => {
		if ( 'Escape' === event.key ) {
			event.preventDefault();
			if ( ! busy ) {
				onCancel();
			}
			return;
		}
		if (
			'Enter' !== event.key ||
			'INPUT' !== event.target.tagName ||
			event.nativeEvent.isComposing
		) {
			return;
		}
		event.preventDefault();
		make();
	};

	const field = ( name, label, type ) => (
		<div className="creel-import-field">
			<label htmlFor={ `${ id }-${ name }` }>{ label }</label>
			<input
				id={ `${ id }-${ name }` }
				ref={ 'title' === name ? title : undefined }
				type={ type }
				value={ typed[ name ] }
				autoComplete="off"
				onChange={ ( event ) =>
					set( { [ name ]: event.target.value } )
				}
			/>
		</div>
	);

	return (
		// eslint-disable-next-line jsx-a11y/no-noninteractive-element-interactions -- Only takes its fields' Enter and Esc.
		<div
			className="creel-import-new-session"
			role="group"
			aria-label={ __( 'New fishing session', 'creel' ) }
			onKeyDown={ onKeyDown }
		>
			{ field( 'title', __( 'Title', 'creel' ), 'text' ) }
			{ field( 'date', __( 'Date', 'creel' ), 'date' ) }
			<div className="creel-import-pair">
				{ field( 'from', __( 'From', 'creel' ), 'time' ) }
				{ field( 'to', __( 'To', 'creel' ), 'time' ) }
			</div>
			{ failure && (
				<p className="creel-import-new-session-failure" role="alert">
					{ failure }
				</p>
			) }
			<p className="creel-import-new-session-foot">
				{ busy && <Spinner /> }
				<Button
					variant="secondary"
					disabled={ busy }
					accessibleWhenDisabled
					onClick={ onCancel }
				>
					{ __( 'Cancel', 'creel' ) }
				</Button>
				<Button
					variant="primary"
					disabled={ busy }
					accessibleWhenDisabled
					onClick={ make }
				>
					{ __( 'Make the session', 'creel' ) }
				</Button>
			</p>
		</div>
	);
}
