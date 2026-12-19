/**
 * What the catch editor's bar says: the catch's title as it follows the fields, its Draft or
 * Published label, and whether it can be published, and what it needs if it can't.
 *
 * It knows nothing of the page, so it's tested on its own.
 *
 * License: GPL-2.0-or-later
 */
import { __, _x, sprintf } from '@wordpress/i18n';
import { missingToPublish, typedNumber } from '../photo-import/fill-in';

/**
 * Ounces in a pound.
 */
const OUNCES_PER_POUND = 16;

/**
 * The statuses of a catch or session visitors see, as Fill in counts them.
 */
export const PUBLISHED = [ 'publish', 'future' ];

/**
 * The label beside the title: Published, Draft, or, for the catch Add New made before it's
 * saved, which WordPress clears away after a week, Not saved yet.
 *
 * @param {string} status The catch's status, as the catches route gives it.
 * @return {string} The label.
 */
export function statusLabel( status ) {
	if ( PUBLISHED.includes( status ) ) {
		return __( 'Published', 'creel' );
	}

	return 'auto-draft' === status
		? __( 'Not saved yet', 'creel' )
		: __( 'Draft', 'creel' );
}

/**
 * Where publishing the catch stands: whether it's published, which the bar's main button is
 * (Publish, or Update once it's published), and what the catch needs before that button works,
 * by the publish rule: a species, then a date. The site won't save a published catch without them
 * either.
 *
 * @param {import('../photo-import/fill-in').Form} form   The form.
 * @param {string}                                 status The catch's status.
 * @return {{published: boolean, button: string, needs: string}} Where it stands; needs is '' when
 *                                                               the button works.
 */
export function publishing( form, status ) {
	const published = PUBLISHED.includes( status );
	const [ missing ] = missingToPublish( form );
	let needs = '';
	if ( 'species' === missing ) {
		needs = __( 'Needs a species', 'creel' );
	} else if ( 'date' === missing ) {
		needs = __( 'Needs a date', 'creel' );
	}

	return {
		published,
		button: published ? __( 'Update', 'creel' ) : __( 'Publish', 'creel' ),
		needs,
	};
}

/**
 * The catch's title as the bar shows it while the fields are typed in: the angler's own, else the
 * one creel makes from the species and size (Catches::made_title()), else "New catch".
 *
 * @param {import('../photo-import/fill-in').Form} form             The form.
 * @param {Object}                                 site
 * @param {string}                                 site.speciesName The picked species' name, or ''.
 * @param {string}                                 site.units       The site's unit system: imperial or metric.
 * @param {string}                                 [site.locale]    The language numbers are written in.
 * @return {string} The title.
 */
export function catchTitle( form, { speciesName, units, locale } ) {
	const given = form.title.trim();
	if ( given ) {
		return given;
	}
	const species = form.species ? speciesName : '';
	const size = sizeOf( form, units, locale );
	if ( species && size ) {
		return sprintf(
			/* translators: 1: a species, such as Smallmouth Bass. 2: the fish's size, such as 17.25 in. */
			__( '%1$s · %2$s', 'creel' ),
			species,
			size
		);
	}

	return species || size || __( 'New catch', 'creel' );
}

/**
 * The size a made title names: the length, or the weight if the fish wasn't measured, as visitors
 * read it (see Units).
 *
 * @param {import('../photo-import/fill-in').Form} form     The form.
 * @param {string}                                 units    The site's unit system.
 * @param {string}                                 [locale] The language numbers are written in.
 * @return {string} The size, or '' for none.
 */
function sizeOf( form, units, locale ) {
	const imperial = 'imperial' === units;
	const length = typedNumber( form.length );
	if ( length ) {
		return sprintf(
			/* translators: 1: a length, such as 17.25. 2: its unit, such as in or cm. */
			__( '%1$s %2$s', 'creel' ),
			readable( length, locale ),
			imperial
				? _x( 'in', 'inches', 'creel' )
				: _x( 'cm', 'centimetres', 'creel' )
		);
	}
	const weight = typedNumber( form.weight );
	if ( ! weight ) {
		return '';
	}
	if ( ! imperial ) {
		return sprintf(
			/* translators: 1: a weight, such as 1.5. 2: its unit, kg. */
			__( '%1$s %2$s', 'creel' ),
			readable( weight, locale ),
			_x( 'kg', 'kilograms', 'creel' )
		);
	}
	const ounces = Math.round( weight * OUNCES_PER_POUND );
	const pounds = Math.floor( ounces / OUNCES_PER_POUND );
	const left = ounces % OUNCES_PER_POUND;
	if ( ! left ) {
		/* translators: %s: a number of pounds. */
		return sprintf( __( '%s lb', 'creel' ), readable( pounds, locale ) );
	}
	if ( ! pounds ) {
		/* translators: %s: a number of ounces. */
		return sprintf( __( '%s oz', 'creel' ), readable( left, locale ) );
	}

	return sprintf(
		/* translators: 1: a number of pounds. 2: a number of ounces. */
		__( '%1$s lb %2$s oz', 'creel' ),
		readable( pounds, locale ),
		readable( left, locale )
	);
}

/**
 * A number as visitors read it: at most two decimals, none trailing.
 *
 * @param {number} number   The number.
 * @param {string} [locale] The language it's written in.
 * @return {string} The number.
 */
function readable( number, locale ) {
	return number.toLocaleString( locale, { maximumFractionDigits: 2 } );
}
