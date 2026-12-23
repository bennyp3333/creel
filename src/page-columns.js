/**
 * A page layout's two columns on the site (Page_Columns): its style, and the shorter column staying
 * in view (see page-columns/hold.js). Each column is sticky (page-columns.css) while the two sit
 * side by side.
 *
 * Plain JavaScript with no WordPress scripts, as the site's visitors load it.
 *
 * License: GPL-2.0-or-later
 */
import { holdShorter } from './page-columns/hold';
import './page-columns.css';

holdShorter(
	document.querySelectorAll(
		'.creel-page-columns:not(.creel-one-column) > .wp-block-column'
	)
);
