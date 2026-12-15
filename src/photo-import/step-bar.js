/**
 * Photo import's step bar: Upload · Groups · Fill in. Once files are picked, Upload and Groups
 * open with a press; Fill in opens only through Groups, which makes the sessions shown first. On
 * Fill in, the steps before it are ✓ circles, and the step says which catch is shown.
 *
 * License: GPL-2.0-or-later
 */
import { __ } from '@wordpress/i18n';

/**
 * The steps, in order.
 */
const STEPS = [ 'upload', 'groups', 'fill' ];

/**
 * The step bar.
 *
 * @param {Object}                 props
 * @param {string}                 props.step      The step shown.
 * @param {boolean}                props.started   Whether files are picked.
 * @param {(step: string) => void} props.go        Opens a step.
 * @param {string}                 [props.current] What the step shown reads, if not its name.
 * @return {Element} The bar.
 */
export function StepBar( { step, started, go, current } ) {
	const labels = {
		upload: __( 'Upload', 'creel' ),
		groups: __( 'Groups', 'creel' ),
		fill: __( 'Fill in', 'creel' ),
	};
	const furthest = started ? STEPS.indexOf( 'groups' ) : -1;
	const filling = 'fill' === step;

	return (
		<nav
			className="creel-import-steps"
			aria-label={ __( 'Photo import steps', 'creel' ) }
		>
			<ol>
				{ STEPS.map( ( each, i ) => {
					const isCurrent = each === step;
					const done = filling && ! isCurrent;
					const label = (
						<>
							<span
								className="creel-import-step-number"
								aria-hidden="true"
							>
								{ done ? '✓' : i + 1 }
							</span>
							<span
								className={
									done ? 'creel-import-step-done' : undefined
								}
							>
								{ isCurrent && current
									? current
									: labels[ each ] }
							</span>
						</>
					);

					return (
						<li
							key={ each }
							className={ isCurrent ? 'is-current' : '' }
							aria-current={ isCurrent ? 'step' : undefined }
						>
							{ ! isCurrent && i <= furthest ? (
								<button
									type="button"
									className="creel-import-step-button"
									onClick={ () => go( each ) }
								>
									{ label }
								</button>
							) : (
								label
							) }
						</li>
					);
				} ) }
			</ol>
		</nav>
	);
}
