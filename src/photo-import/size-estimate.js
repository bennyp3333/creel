/**
 * Size estimates in the catch editor: the weight of a measured fish, or the length of a weighed
 * one, from its species' standard-weight formula, which the species route sends with the species
 * (Species::described()). The same sums as Size_Formula's, checked against the same worked fish
 * (tests/support/size-estimates.json).
 *
 * License: GPL-2.0-or-later
 */
import { typedNumber } from './fill-in';

/**
 * A standard-weight formula: log10(W) = a + b × log10(L) + q × log10(L)², in grams and
 * millimetres of total length, for lengths from min to max.
 *
 * @typedef {Object} SizeFormula
 * @property {number}      a   Its a.
 * @property {number}      b   Its b.
 * @property {number}      q   Its q, 0 for none.
 * @property {number}      min The shortest length it holds for, in mm.
 * @property {number|null} max The longest, or null for no limit.
 */

/**
 * How many centimetres and kilograms make one of a unit system's lengths and weights, and the
 * steps an estimate is rounded to in it: 0.5 in and 4 oz, or 1 cm and 0.1 kg (see Size_Estimates).
 */
const UNITS = {
	imperial: {
		length: { per: 2.54, step: 0.5 },
		weight: { per: 0.45359237, step: 0.25 },
	},
	metric: {
		length: { per: 1, step: 1 },
		weight: { per: 1, step: 0.1 },
	},
};

/**
 * The weight of a well-fed fish of a length.
 *
 * @param {SizeFormula} formula The formula.
 * @param {number}      cm      The fish's total length in cm.
 * @return {number|null} Its weight in kg, or null if the length is outside the formula's range.
 */
export function weightKg( formula, cm ) {
	const lengthMm = cm * 10;
	if ( ! holdsFor( formula, lengthMm ) ) {
		return null;
	}
	const x = Math.log10( lengthMm );

	return 10 ** ( formula.a + formula.b * x + formula.q * x * x ) / 1000;
}

/**
 * The length of a well-fed fish of a weight: the formula turned round, as Size_Formula does.
 *
 * @param {SizeFormula} formula The formula.
 * @param {number}      kg      The fish's weight in kg.
 * @return {number|null} Its total length in cm, or null if that's outside the formula's range.
 */
export function lengthCm( formula, kg ) {
	if ( ! ( kg > 0 ) ) {
		return null;
	}
	const c = formula.a - Math.log10( kg * 1000 );
	const root = Math.sqrt( formula.b * formula.b - 4 * formula.q * c );
	if ( Number.isNaN( root ) || formula.b + root <= 0 ) {
		return null;
	}
	const lengthMm = 10 ** ( ( -2 * c ) / ( formula.b + root ) );

	return holdsFor( formula, lengthMm ) ? lengthMm / 10 : null;
}

/**
 * The estimate each empty size field shows, greyed, as the angler types the other: in the
 * field's own units, rounded as estimates are, with "~" in front.
 *
 * @param {SizeFormula|null}                 formula The species' formula, or null for none.
 * @param {{length: string, weight: string}} form    What the size fields hold.
 * @param {string}                           units   The site's unit system: imperial or metric.
 * @return {{length: string, weight: string}} The estimates, each '' for none.
 */
export function estimatesShown( formula, form, units ) {
	const shown = { length: '', weight: '' };
	if ( ! formula ) {
		return shown;
	}
	const unit = UNITS[ units ] ?? UNITS.metric;
	const length = typedNumber( form.length );
	const weight = typedNumber( form.weight );

	if ( length && null === weight ) {
		shown.weight = rounded(
			weightKg( formula, length * unit.length.per ),
			unit.weight
		);
	}
	if ( weight && null === length ) {
		shown.length = rounded(
			lengthCm( formula, weight * unit.weight.per ),
			unit.length
		);
	}

	return shown;
}

/**
 * An estimate in a field's units, rounded to its step, as the field shows it.
 *
 * @param {number|null}                 metric The estimate in cm or kg, or null for none.
 * @param {{per: number, step: number}} unit   The field's unit.
 * @return {string} The estimate with "~" in front, or '' for none or one that rounds to nothing.
 */
function rounded( metric, unit ) {
	if ( null === metric ) {
		return '';
	}
	const steps = Math.round( metric / unit.per / unit.step );

	return steps > 0
		? `~${ Number( ( steps * unit.step ).toFixed( 2 ) ) }`
		: '';
}

/**
 * Whether a formula holds for a length.
 *
 * @param {SizeFormula} formula  The formula.
 * @param {number}      lengthMm The total length in mm.
 * @return {boolean} Whether it does.
 */
function holdsFor( formula, lengthMm ) {
	return (
		lengthMm > 0 &&
		lengthMm >= formula.min &&
		( null === formula.max || lengthMm <= formula.max )
	);
}
