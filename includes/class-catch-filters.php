<?php
/**
 * Catch_Filters class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The filters of a Catch list of every catch, such as the Catches page's, as its address holds them:
 * the species, locations, years, months, sun stages and moon phases picked, the map square a map's
 * popup sent (see Square), the sort, and how many pages of catches are shown. A map of every catch
 * takes all but the square (see for_map()).
 *
 * A plain form sends each value picked as its own field, so the address repeats a name for each
 * one: /catches/?species=walleye&species=yellow-perch&year=2025&month=6&moon=full-moon. Unlike
 * year, month isn't one of WordPress's query vars (its own is monthnum), so it needs no care in
 * Catches_Page. Pure: it knows nothing of the journal, so a value may name a species or location
 * that isn't there (see among()).
 */
final class Catch_Filters {

	/**
	 * The filters, by their names in the address, in the filter bar's order. The angler chooses
	 * which of them visitors are offered (see Settings::filters_offered()).
	 */
	public const FILTERS = array( 'species', 'location', 'year', 'month', 'sun', 'moon' );

	/**
	 * The sorts, the first the default: newest first, oldest first and biggest (see
	 * biggest_first()). They're a Catch list's orders too.
	 */
	public const SORTS = array( 'newest', 'oldest', 'biggest' );

	/**
	 * The most values a filter takes from an address: more than a journal has, fewer than a
	 * made-up address could ask for.
	 */
	private const MOST_VALUES = 200;

	/**
	 * The Biggest sort's three parts, in order (see biggest_first()): fish weighed or with an
	 * estimated weight, fish only measured, and fish with no size.
	 */
	private const BY_WEIGHT = 0;
	private const BY_LENGTH = 1;
	private const NO_SIZE   = 2;

	/**
	 * The filters.
	 *
	 * @param string[]    $species     The species picked, by slug.
	 * @param string[]    $locations   The locations picked, by slug.
	 * @param int[]       $years       The years picked.
	 * @param int[]       $months      The months picked, each 1 to 12: a month alone is that month of
	 *                                 every year, with a year that month of that year.
	 * @param string[]    $sun_stages  The sun stages picked, each one of Sun_Moon::SUN_STAGES.
	 * @param string[]    $moon_phases The moon phases picked, each one of Sun_Moon::MOON_PHASES.
	 * @param Square|null $square      The map square picked, or null for none.
	 * @param string      $sort        One of SORTS.
	 * @param int         $pages       How many pages of catches are shown, from 1.
	 */
	public function __construct(
		public readonly array $species = array(),
		public readonly array $locations = array(),
		public readonly array $years = array(),
		public readonly array $months = array(),
		public readonly array $sun_stages = array(),
		public readonly array $moon_phases = array(),
		public readonly ?Square $square = null,
		public readonly string $sort = self::SORTS[0],
		public readonly int $pages = 1,
	) {}

	/**
	 * The filters an address's query holds. What isn't a filter, or isn't a value one takes, is
	 * left out.
	 *
	 * @param string $query The address's query, after its ?.
	 */
	public static function from_query( string $query ): self {
		$given = array(
			'species'  => array(),
			'location' => array(),
			'year'     => array(),
			'month'    => array(),
			'sun'      => array(),
			'moon'     => array(),
			'square'   => array(),
			'sort'     => array(),
			'pages'    => array(),
		);
		foreach ( explode( '&', $query ) as $pair ) {
			$parts = explode( '=', $pair, 2 );
			$name  = urldecode( $parts[0] );
			if ( isset( $given[ $name ] ) && isset( $parts[1] ) ) {
				$given[ $name ][] = trim( urldecode( $parts[1] ) );
			}
		}

		$square = end( $given['square'] );
		$sort   = end( $given['sort'] );
		$pages  = end( $given['pages'] );

		return new self(
			species: self::slugs( $given['species'] ),
			locations: self::slugs( $given['location'] ),
			years: array_slice( array_values( array_unique( array_map( 'intval', preg_grep( '/^\d{4}$/', $given['year'] ) ) ) ), 0, self::MOST_VALUES ),
			months: array_values( array_unique( array_map( 'intval', preg_grep( '/^(?:[1-9]|1[0-2])$/', $given['month'] ) ) ) ),
			sun_stages: self::only( $given['sun'], Sun_Moon::SUN_STAGES ),
			moon_phases: self::only( $given['moon'], Sun_Moon::MOON_PHASES ),
			square: is_string( $square ) ? Square::from_id( $square ) : null,
			sort: in_array( $sort, self::SORTS, true ) ? $sort : self::SORTS[0],
			pages: is_string( $pages ) && preg_match( '/^\d{1,4}$/', $pages ) ? max( 1, (int) $pages ) : 1,
		);
	}

	/**
	 * Whether any species, location, year, month, sun stage, moon phase or square is picked.
	 */
	public function is_filtered(): bool {
		return $this->species || $this->locations || $this->years || $this->months || $this->sun_stages || $this->moon_phases || $this->square;
	}

	/**
	 * The catches these filters list, in their sort. A catch matches a filter when it has any value
	 * picked in it, and is listed when it matches every filter picked: one without a date, sun stage
	 * or moon phase never matches that filter.
	 *
	 * Each catch is an array{id: int, species: string, location: string, year: int, month: int,
	 * sun_stage: string, moon_phase: string, length_cm: ?float, weight_kg: ?float,
	 * estimated_weight_kg: ?float, cell: ?Cell}: its ID, its species' slug, the slug of the location
	 * it shows ('' for none), the year and month it was caught (0 for none), its sun stage and moon
	 * phase ('' for none), its size (see biggest_first()), and the cell it shows (null for none),
	 * which a square holds or not.
	 *
	 * @param array[] $catches The catches as the public sees them, newest first.
	 * @return array[] The catches listed, in order.
	 */
	public function apply( array $catches ): array {
		$listed = array_values(
			array_filter(
				$catches,
				fn( array $caught ): bool => ( ! $this->species || in_array( $caught['species'], $this->species, true ) )
					&& ( ! $this->locations || in_array( $caught['location'], $this->locations, true ) )
					&& ( ! $this->years || in_array( $caught['year'], $this->years, true ) )
					&& ( ! $this->months || in_array( $caught['month'], $this->months, true ) )
					&& ( ! $this->sun_stages || in_array( $caught['sun_stage'], $this->sun_stages, true ) )
					&& ( ! $this->moon_phases || in_array( $caught['moon_phase'], $this->moon_phases, true ) )
					&& ( ! $this->square || ( isset( $caught['cell'] ) && $this->square->holds( $caught['cell'] ) ) )
			)
		);

		return match ( $this->sort ) {
			'oldest'  => array_reverse( $listed ),
			'biggest' => self::biggest_first( $listed ),
			default   => $listed,
		};
	}

	/**
	 * Catches in the Biggest sort: every fish by its weight, weighed or estimated (one with both a
	 * weight and a length goes by its weight), heaviest first; then those with only a length and no
	 * estimate, such as a species with no formula or a fish outside its formula's range, longest
	 * first; then those with no size, newest first. Of two as big, the earlier catch comes first.
	 *
	 * @param array[] $catches The catches, newest first, each an array{length_cm: ?float, weight_kg:
	 *                         ?float, estimated_weight_kg: ?float}, with anything else it holds: its
	 *                         length, its weight, and its weight estimated from its length (see
	 *                         Size_Formula::estimates()), each null for none.
	 * @return array[] The catches, biggest first.
	 */
	public static function biggest_first( array $catches ): array {
		$ranked = array();
		// Given newest first, a catch's place counts up as it gets older.
		foreach ( array_values( $catches ) as $age => $caught ) {
			$weight   = $caught['weight_kg'] ?? $caught['estimated_weight_kg'] ?? null;
			$length   = $caught['length_cm'] ?? null;
			$ranked[] = array(
				'part'   => null !== $weight ? self::BY_WEIGHT : ( null !== $length ? self::BY_LENGTH : self::NO_SIZE ),
				'size'   => (float) ( $weight ?? $length ?? 0 ),
				'age'    => $age,
				'caught' => $caught,
			);
		}

		usort(
			$ranked,
			static function ( array $one, array $other ): int {
				if ( $one['part'] !== $other['part'] ) {
					return $one['part'] <=> $other['part'];
				}
				if ( $one['size'] !== $other['size'] ) {
					return $other['size'] <=> $one['size'];
				}

				// Fish as big go earliest first, so the first caught stays its species' personal
				// best; those with no size, newest first.
				return self::NO_SIZE === $one['part'] ? $one['age'] <=> $other['age'] : $other['age'] <=> $one['age'];
			}
		);

		return array_column( $ranked, 'caught' );
	}

	/**
	 * Each species' personal best: the angler's pick (see hand_picks()), or else creel's (see
	 * creels_picks()).
	 *
	 * @param array[] $catches The catches, newest first, each an array{id: int, species: int|string,
	 *                         length_cm: ?float, weight_kg: ?float, estimated_weight_kg: ?float,
	 *                         picked?: bool}: its ID, its species ('' or 0 for none), its size, and
	 *                         whether the angler picked it by hand (false if not given).
	 * @return array<int|string, int> The best catch's ID, by species.
	 */
	public static function personal_bests( array $catches ): array {
		return array_replace( self::creels_picks( $catches ), self::hand_picks( $catches ) );
	}

	/**
	 * creel's pick of each species' personal best: the first of its catches in the Biggest sort
	 * (see biggest_first()), so a fish measured but not weighed can be one by its estimated weight.
	 * The angler's picks count for nothing here. A fish with no size is never one, nor is a catch
	 * with no species.
	 *
	 * @param array[] $catches The catches, as personal_bests() takes them.
	 * @return array<int|string, int> The catch's ID, by species.
	 */
	public static function creels_picks( array $catches ): array {
		return self::first_of_each_species(
			array_filter( $catches, static fn( array $caught ): bool => null !== ( $caught['weight_kg'] ?? $caught['estimated_weight_kg'] ?? $caught['length_cm'] ?? null ) )
		);
	}

	/**
	 * The angler's pick of each species' personal best: the catch they picked by hand, whatever its
	 * size. Of two, which saving never leaves, the first in the Biggest sort stands.
	 *
	 * @param array[] $catches The catches, as personal_bests() takes them.
	 * @return array<int|string, int> The catch's ID, by species.
	 */
	public static function hand_picks( array $catches ): array {
		return self::first_of_each_species( array_filter( $catches, static fn( array $caught ): bool => ! empty( $caught['picked'] ) ) );
	}

	/**
	 * The first of each species' catches in the Biggest sort, leaving out catches with no species.
	 *
	 * @param array[] $catches The catches, newest first, as biggest_first() takes them, each with its species.
	 * @return array<int|string, int> The catch's ID, by species.
	 */
	private static function first_of_each_species( array $catches ): array {
		$firsts = array();
		foreach ( self::biggest_first( $catches ) as $caught ) {
			if ( $caught['species'] ) {
				$firsts[ $caught['species'] ] ??= $caught['id'];
			}
		}

		return $firsts;
	}

	/**
	 * The address of a page showing these filters, as its form would send them: each species,
	 * location, year, month, sun stage and moon phase picked, the square, then the sort and the pages,
	 * leaving out the first sort and page.
	 *
	 * @param string $base The page's address, which may have a query of its own, as a plain one
	 *                     such as /?page_id=12 does.
	 */
	public function address( string $base ): string {
		$fields = array();
		foreach ( array(
			'species'  => $this->species,
			'location' => $this->locations,
			'year'     => $this->years,
			'month'    => $this->months,
			'sun'      => $this->sun_stages,
			'moon'     => $this->moon_phases,
			'square'   => $this->square ? array( $this->square->id() ) : array(),
			'sort'     => self::SORTS[0] !== $this->sort ? array( $this->sort ) : array(),
			'pages'    => $this->pages > 1 ? array( $this->pages ) : array(),
		) as $name => $values ) {
			foreach ( $values as $value ) {
				$fields[] = $name . '=' . rawurlencode( (string) $value );
			}
		}
		if ( ! $fields ) {
			return $base;
		}

		return $base . ( str_contains( $base, '?' ) ? '&' : '?' ) . implode( '&', $fields );
	}

	/**
	 * These filters without one value picked, from the first page, as its chip links to.
	 *
	 * @param string $filter The filter: species, location, year, month, sun, moon or square.
	 * @param string $value  The value picked: a slug, a year, a month, a sun stage, a moon phase or a
	 *                       square's ID.
	 */
	public function without( string $filter, string $value ): self {
		$all_but = static fn( array $values ): array => array_values( array_filter( $values, static fn( string|int $picked ): bool => (string) $picked !== $value ) );

		return new self(
			species: 'species' === $filter ? $all_but( $this->species ) : $this->species,
			locations: 'location' === $filter ? $all_but( $this->locations ) : $this->locations,
			years: 'year' === $filter ? $all_but( $this->years ) : $this->years,
			months: 'month' === $filter ? $all_but( $this->months ) : $this->months,
			sun_stages: 'sun' === $filter ? $all_but( $this->sun_stages ) : $this->sun_stages,
			moon_phases: 'moon' === $filter ? $all_but( $this->moon_phases ) : $this->moon_phases,
			square: 'square' === $filter && $this->square?->id() === $value ? null : $this->square,
			sort: $this->sort,
		);
	}

	/**
	 * Nothing picked, in the same sort, from the first page: Clear all.
	 */
	public function cleared(): self {
		return new self( sort: $this->sort );
	}

	/**
	 * These filters showing one more page: Load more.
	 */
	public function next_page(): self {
		return new self( $this->species, $this->locations, $this->years, $this->months, $this->sun_stages, $this->moon_phases, $this->square, $this->sort, $this->pages + 1 );
	}

	/**
	 * The species, locations, years, months, sun stages and moon phases picked, as a map of every
	 * catch takes them: without the square, the sort or the pages.
	 */
	public function for_map(): self {
		return new self( $this->species, $this->locations, $this->years, $this->months, $this->sun_stages, $this->moon_phases );
	}

	/**
	 * These filters with only the values a journal has: a species, location, year, month, sun stage
	 * or moon phase that isn't there, or the public can't see, is left out, as if it weren't picked.
	 * Any square of the grid is kept: one holding no catch lists none.
	 *
	 * @param string[] $species     The slugs of the species there are.
	 * @param string[] $locations   The slugs of the locations there are.
	 * @param int[]    $years       The years there are.
	 * @param int[]    $months      The months there are, 1 to 12.
	 * @param string[] $sun_stages  The sun stages there are.
	 * @param string[] $moon_phases The moon phases there are.
	 */
	public function among( array $species, array $locations, array $years, array $months, array $sun_stages, array $moon_phases ): self {
		return new self(
			species: array_values( array_intersect( $this->species, $species ) ),
			locations: array_values( array_intersect( $this->locations, $locations ) ),
			years: array_values( array_intersect( $this->years, $years ) ),
			months: array_values( array_intersect( $this->months, $months ) ),
			sun_stages: array_values( array_intersect( $this->sun_stages, $sun_stages ) ),
			moon_phases: array_values( array_intersect( $this->moon_phases, $moon_phases ) ),
			square: $this->square,
			sort: $this->sort,
			pages: $this->pages,
		);
	}

	/**
	 * Only the values given that a filter takes, each once, in the order given.
	 *
	 * @param string[] $values  The values given.
	 * @param string[] $allowed The values the filter takes.
	 * @return string[] The values.
	 */
	private static function only( array $values, array $allowed ): array {
		return array_values( array_unique( array_intersect( $values, $allowed ) ) );
	}

	/**
	 * The values given that may be slugs, each once, in the order given.
	 *
	 * @param string[] $values The values given.
	 * @return string[] The slugs.
	 */
	private static function slugs( array $values ): array {
		return array_slice( array_values( array_unique( preg_grep( '/^[a-z0-9_%-]{1,200}$/', $values ) ) ), 0, self::MOST_VALUES );
	}
}
