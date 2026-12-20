/**
 * The "Personal best" tick under Size in Fill in and the catch editor (decided in #120): the
 * angler ticks it to make the fish their pick of its species, which stands until they untick it
 * or tick another. It shows creel's own pick greyed and ticked, and hints when the angler's pick
 * stands but the fish being filled in beats every other of its species.
 *
 * License: GPL-2.0-or-later
 */

/**
 * The catches route's personal_best field (see Catch_Rest::personal_best()).
 *
 * @typedef {Object} PersonalBest
 * @property {boolean}           hand_picked   Whether the angler picked this fish, as saved.
 * @property {boolean}           creels_pick   Whether this fish is creel's pick of its species.
 * @property {StandingPick|null} standing_pick The species' published hand pick, when it's another catch.
 * @property {boolean}           beats_pick    Whether this fish beats every other of its species, the
 *                                             standing pick included, which was measured or weighed.
 */

/**
 * Another catch the angler picked as its species' personal best.
 *
 * @typedef {Object} StandingPick
 * @property {number} id    Its ID.
 * @property {string} title Its title, such as Walleye · 22 in.
 * @property {string} date  Its date, as the site writes dates.
 * @property {string} link  Where it's edited.
 */

/**
 * How the tick shows:
 * - hand: ticked, the angler's pick;
 * - creels: greyed and ticked, creel's pick while no pick of the angler's stands;
 * - hint: unticked, with the hint naming the angler's pick, which this fish beats (never one
 *   that wasn't measured or weighed, as creel can't tell);
 * - none: unticked.
 *
 * @typedef {'hand'|'creels'|'hint'|'none'} TickState
 */

/**
 * How the tick shows for the form. Creel's side goes by the catch as the site last saved it, so
 * once another species is picked, only the angler's tick shows until the catch is saved. A catch
 * with no species is no one's pick.
 *
 * @param {import('./fill-in').Form} form         The form now.
 * @param {import('./fill-in').Form} loaded       The form as the catch was loaded or last saved.
 * @param {PersonalBest|undefined}   personalBest The route's personal_best field for the catch.
 * @return {{state: TickState, pick: StandingPick|null}} Its state, and the pick the hint names.
 */
export function tickShown( form, loaded, personalBest ) {
	const none = { state: 'none', pick: null };
	if ( ! form.species ) {
		return none;
	}
	if ( form.personalBest ) {
		return { state: 'hand', pick: null };
	}
	if ( form.species !== loaded.species || ! personalBest ) {
		return none;
	}
	if ( personalBest.standing_pick ) {
		return personalBest.beats_pick
			? { state: 'hint', pick: personalBest.standing_pick }
			: none;
	}

	return personalBest.creels_pick ? { state: 'creels', pick: null } : none;
}

/**
 * The form with a species picked. Another species unticks the angler's pick, as saving the catch
 * with it would clear the pick; ticked again, it's the new species' pick.
 *
 * @param {import('./fill-in').Form} form    The form.
 * @param {number}                   species The species' term ID, or 0 for none.
 * @return {import('./fill-in').Form} The form.
 */
export function withSpecies( form, species ) {
	return species === form.species
		? form
		: { ...form, species, personalBest: false };
}
