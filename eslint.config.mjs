/**
 * ESLint settings for `npm run lint:js`: wp-scripts' own, except that the browser tests
 * (tests/browser/) get Playwright's rules rather than the Vitest rules wp-scripts gives every
 * *.spec.js. Agents' worktrees (.claude/) hold copies of the code and aren't linted.
 *
 * License: GPL-2.0-or-later
 */
import wpScripts from '@wordpress/scripts/config/eslint.config.cjs';
import wordPressPlugin from '@wordpress/eslint-plugin';

const browserTests = 'tests/browser/**/*.js';

const holdsVitestRules = ( config ) =>
	Object.keys( config.rules ?? {} ).some( ( rule ) =>
		rule.startsWith( 'vitest/' )
	);

export default [
	{ ignores: [ '.claude/**' ] },
	...wpScripts.map( ( config ) =>
		holdsVitestRules( config )
			? {
					...config,
					ignores: [ ...( config.ignores ?? [] ), browserTests ],
				}
			: config
	),
	...wordPressPlugin.configs[ 'test-playwright' ].map( ( config ) => ( {
		...config,
		files: [ browserTests ],
	} ) ),
];
