/**
 * The New… fishing session's suggested title, made from the catch's date and location, such as
 * "Dec 11 · Mill Pond", and what its form holds.
 *
 * It knows nothing of the page, so it's tested on its own.
 *
 * License: GPL-2.0-or-later
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * What New… is typed: a fishing session's fields as its form holds them.
 *
 * @typedef {Object} NewSession
 * @property {string} title Its title, or '' for the one creel makes from its location and date.
 * @property {string} date  Its date, as YYYY-MM-DD, or ''.
 * @property {string} from  When it started, as HH:MM, or ''.
 * @property {string} to    When it ended, as HH:MM, or ''.
 */

/**
 * The privacy level that shows nothing of where a catch was made (Privacy_Rules::HIDDEN).
 */
const HIDDEN = 'hidden';

/**
 * The title suggested for a session made from a catch.
 *
 * @param {Object}  from             The catch.
 * @param {string}  from.date        Its local date, as YYYY-MM-DD, or ''.
 * @param {string}  from.location    Its location's name, or ''.
 * @param {boolean} from.hidden      Whether the location is hidden from the public (see locationHidden()).
 * @param {Object}  options
 * @param {string}  [options.locale] The language it's written in.
 * @param {number}  options.thisYear This year.
 * @return {string} The title.
 */
export function suggestedTitle(
	{ date, location, hidden },
	{ locale, thisYear }
) {
	const shown = date ? shortDay( date, locale, thisYear ) : '';
	const place = hidden ? '' : location.trim();

	if ( ! place || ! shown ) {
		return shown || place;
	}

	return sprintf(
		/* translators: 1: a fishing session's day, such as "Dec 11". 2: its location, such as Mill Pond. */
		__( '%1$s · %2$s', 'creel' ),
		shown,
		place
	);
}

/**
 * Whether a catch's location is hidden from the public, so a title suggested from it leaves it out,
 * as the titles creel makes do: the catch is Hidden by its own level, or its location is Hidden by
 * its level in effect, or a location not made yet would be, by the site's default.
 *
 * @param {Object}                                             from                    The catch.
 * @param {string}                                             from.location           Its location's name, or ''.
 * @param {string}                                             from.privacy            Its own privacy level, or ''.
 * @param {Object}                                             site
 * @param {Array<{id: number, name: string, hidden: boolean}>} site.locations          The locations, each with whether it's Hidden.
 * @param {boolean}                                            site.newLocationsHidden Whether a new location is Hidden, by the site's default.
 * @return {boolean} Whether its location is hidden.
 */
export function locationHidden(
	{ location, privacy },
	{ locations, newLocationsHidden }
) {
	if ( HIDDEN === privacy ) {
		return true;
	}
	const name = location.trim().toLowerCase();
	const known = locations.find(
		( each ) => each.name.trim().toLowerCase() === name
	);

	return known ? known.hidden : newLocationsHidden;
}

/**
 * A day, short, in the language given, such as "Dec 11".
 *
 * @param {string} date     The date, as YYYY-MM-DD.
 * @param {string} locale   The language, or undefined for the browser's.
 * @param {number} thisYear This year, which is left out.
 * @return {string} The day.
 */
function shortDay( date, locale, thisYear ) {
	const [ year, month, day ] = date.split( '-' ).map( Number );

	// Written as it is, wherever the browser is: the date is already the catch's own.
	return new Intl.DateTimeFormat( locale, {
		month: 'short',
		day: 'numeric',
		...( year === thisYear ? {} : { year: 'numeric' } ),
		timeZone: 'UTC',
	} ).format( Date.UTC( year, month - 1, day ) );
}
