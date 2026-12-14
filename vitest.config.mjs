/**
 * Vitest settings for creel's JavaScript unit tests (`npm test`).
 *
 * License: GPL-2.0-or-later
 */
import { defineConfig } from 'vitest/config';

export default defineConfig( {
	test: {
		include: [ 'src/**/*.test.{js,mjs,jsx}', 'bin/**/*.test.mjs' ],
		environment: 'node',
		globals: false,
		restoreMocks: true,
	},
} );
