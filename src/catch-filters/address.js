/**
 * The address the Catches page's filters show: what the browser would go to on sending the
 * filters' form, without the first sort, as the page's own links leave it out (see the PHP
 * Catch_Filters::address()).
 *
 * License: GPL-2.0-or-later
 */

/**
 * The address of a filters form's fields.
 *
 * @param {string}                     action The form's address, without a query.
 * @param {Iterable<[string, string]>} fields The form's fields, in order, as FormData gives them.
 * @return {string} The address.
 */
export function addressOf( action, fields ) {
	const query = new URLSearchParams();
	for ( const [ name, value ] of fields ) {
		if ( 'sort' !== name || 'newest' !== value ) {
			query.append( name, value );
		}
	}
	const written = query.toString();

	return written ? `${ action }?${ written }` : action;
}
