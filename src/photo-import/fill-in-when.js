/**
 * Fill in's when line, under the catch's photos: its day, time and fishing session (see
 * when-line.js), and Change, which opens its Date, Time and Fishing session fields. They start
 * open on a catch with no date, which it needs to be published.
 *
 * License: GPL-2.0-or-later
 */
import { useEffect, useId, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { sessionLabel, whenLine } from './when-line';

/**
 * The when line, and its fields while they're open.
 *
 * @param {Object}                                                  props
 * @param {import('./fill-in').Form}                                props.form        The form.
 * @param {(changes: Object) => void}                               props.set         Changes it.
 * @param {import('./when-line').SessionShown|null|undefined}       props.session     The catch's fishing session, null for none, or undefined while it's read.
 * @param {Array<{id: number, title: string, draft: boolean}>|null} props.choices     The sessions to pick from, or null until they're read.
 * @param {() => void}                                              props.onOpen      Asks for the sessions to pick from, as the fields open.
 * @param {boolean}                                                 props.startsOpen  Whether the fields start open.
 * @param {boolean}                                                 props.hasFiles    Whether the catch has photos or videos, whose times would have dated it.
 * @param {(event: KeyboardEvent) => void}                          [props.onKeyDown] What a key in a field does, such as Enter meaning Next.
 * @return {Element} The when line.
 */
export function WhenLine( {
	form,
	set,
	session,
	choices,
	onOpen,
	startsOpen,
	hasFiles,
	onKeyDown,
} ) {
	const id = useId();
	const [ open, setOpen ] = useState( startsOpen );
	useEffect( () => {
		if ( open ) {
			onOpen();
		}
	}, [ open ] ); // eslint-disable-line react-hooks/exhaustive-deps -- Asked as the fields open.

	// The catch's own session is offered while the list is read, or if it isn't in it.
	const offered = [
		...( form.session &&
		! ( choices ?? [] ).some( ( each ) => each.id === form.session )
			? [ { id: form.session, ...( session ?? { title: '…' } ) } ]
			: [] ),
		...( choices ?? [] ),
	];
	let hint = __( 'By the clock where the fish was caught.', 'creel' );
	if ( ! form.date ) {
		hint = hasFiles
			? __(
					'No time in these files or their names: type in the date. A catch needs one to be published.',
					'creel'
				)
			: __( 'A catch needs a date to be published.', 'creel' );
	}

	return (
		<div className="creel-import-when-line">
			<p className="creel-import-when">
				{ whenLine( form, session, {
					locale: document.documentElement.lang || undefined,
					thisYear: new Date().getFullYear(),
				} ) }
				{ ' · ' }
				<button
					type="button"
					className="button-link creel-import-when-change"
					aria-expanded={ open }
					aria-controls={ `${ id }-fields` }
					onClick={ () => setOpen( ! open ) }
				>
					{ open ? __( 'Done', 'creel' ) : __( 'Change', 'creel' ) }
				</button>
			</p>
			{ open && (
				// eslint-disable-next-line jsx-a11y/no-static-element-interactions -- Only passes on its fields' keys.
				<div
					id={ `${ id }-fields` }
					className="creel-import-when-fields"
					onKeyDown={ onKeyDown }
				>
					<div className="creel-import-pair">
						<div className="creel-import-field">
							<label htmlFor={ `${ id }-date` }>
								{ __( 'Date', 'creel' ) }
							</label>
							<input
								id={ `${ id }-date` }
								type="date"
								value={ form.date }
								aria-describedby={ `${ id }-hint` }
								onChange={ ( event ) =>
									set( { date: event.target.value } )
								}
							/>
						</div>
						<div className="creel-import-field">
							<label htmlFor={ `${ id }-time` }>
								{ __( 'Time', 'creel' ) }
							</label>
							<input
								id={ `${ id }-time` }
								type="time"
								value={ form.time }
								aria-describedby={ `${ id }-hint` }
								onChange={ ( event ) =>
									set( { time: event.target.value } )
								}
							/>
						</div>
					</div>
					<p id={ `${ id }-hint` } className="creel-import-hint">
						{ hint }
					</p>
					<div className="creel-import-field">
						<label htmlFor={ `${ id }-session` }>
							{ __( 'Fishing session', 'creel' ) }
						</label>
						<select
							id={ `${ id }-session` }
							value={ form.session }
							onChange={ ( event ) =>
								set( { session: Number( event.target.value ) } )
							}
						>
							<option value={ 0 }>
								{ __( 'No fishing session', 'creel' ) }
							</option>
							{ offered.map( ( each ) => (
								<option key={ each.id } value={ each.id }>
									{ sessionLabel( each ) }
								</option>
							) ) }
						</select>
					</div>
				</div>
			) }
		</div>
	);
}
