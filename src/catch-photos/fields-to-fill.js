/**
 * Which of the catch form's When and Where fields a photo fills in, so saving the form keeps what
 * the photo filled on the server rather than sending those fields empty, as the page drew them.
 *
 * License: GPL-2.0-or-later
 */

/**
 * The fields to fill with what a photo filled in on the server: only empty ones. The time and offset
 * the server filled belong to the date it holds, so they're filled only while the form shows that
 * date: never beside a date typed since and not yet saved, as saving would pair it with another
 * day's time.
 *
 * @param {Object} form                The fields as they are now, as text.
 * @param {string} form.local_date     The date, as YYYY-MM-DD, or ''.
 * @param {string} form.local_time     The time of day, or ''.
 * @param {string} form.utc_offset     The UTC offset, or ''.
 * @param {string} form.latitude       The latitude, or ''.
 * @param {string} form.longitude      The longitude, or ''.
 * @param {string} heldDate            The date the catch held on the server before the
 *                                     photo, or ''.
 * @param {Object} filled              What the photo filled in on the server: local_date,
 *                                     local_time and utc_offset, and latitude and longitude
 *                                     for those who may see exact positions.
 * @param {string} [filled.local_date]
 * @param {string} [filled.local_time]
 * @param {string} [filled.utc_offset]
 * @param {number} [filled.latitude]
 * @param {number} [filled.longitude]
 * @return {Object<string, string>} The fields to fill, by name, with their values.
 */
export function fieldsToFill( form, heldDate, filled ) {
	const fill = {};
	if ( '' === form.local_date && filled.local_date ) {
		fill.local_date = filled.local_date;
	}

	const shownDate = fill.local_date ?? form.local_date;
	if ( '' !== shownDate && shownDate === ( filled.local_date || heldDate ) ) {
		for ( const field of [ 'local_time', 'utc_offset' ] ) {
			if ( '' === form[ field ] && filled[ field ] ) {
				fill[ field ] = filled[ field ];
			}
		}
	}

	if (
		'' === form.latitude.trim() &&
		'' === form.longitude.trim() &&
		undefined !== filled.latitude &&
		undefined !== filled.longitude
	) {
		fill.latitude = String( filled.latitude );
		fill.longitude = String( filled.longitude );
	}

	return fill;
}
