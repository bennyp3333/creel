<?php
/**
 * Map_Data class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What an overview map prints into its page, which its script draws the map from: the cells its
 * catches fall in, each with how many catches it holds and its newest few for its popup. As the
 * map zooms out, the script merges neighbouring cells into bigger squares, and works out each
 * square's newest from its cells' (src/map/squares.js). A popup ends with "See all N in the
 * list", on the Catches page's address the data holds plus the square, or else "and N more".
 *
 * Only catches the public sees as Exact or Approximate have a cell (see Public_View), so only they
 * are on a map. It reads no position, so it prints none, even for a map of one Exact catch, and
 * what it prints never depends on who's reading, so a page cache can store it.
 */
final class Map_Data {

	/**
	 * How many of a cell's newest catches the page holds: as many as a popup lists.
	 */
	public const NEWEST = 4;

	/**
	 * What an overview map of every catch prints, as the editors picture a map with no record yet.
	 *
	 * @return array<string, mixed>|null As of() gives it.
	 */
	public static function every_catch(): ?array {
		return self::of( Public_View::all_catches( 'newest', 0 ), '' );
	}

	/**
	 * What an overview map of some catches prints.
	 *
	 * @param Public_Catch[] $catches The catches to map. Those without a cell, and unpublished ones,
	 *                                are left off.
	 * @param string         $listing The Catches page's address listing the map's catches, which a
	 *                                popup's "See all N in the list" adds its square to, as on a map
	 *                                of every catch, a species' or a location's; or '' for popups that
	 *                                end "and N more", as on a session's map, or a map of featured or
	 *                                chosen catches.
	 * @return array{size: string, list: string, cells: array<int, array<string, mixed>>}|null The
	 *         cells' size, the list's address, and the cells, the newest catch's first; or null if
	 *         none of the catches is on the map.
	 */
	public static function of( array $catches, string $listing ): ?array {
		$mapped = array_values( array_filter( $catches, static fn( Public_Catch $item ): bool => $item->published && null !== $item->cell ) );
		if ( ! $mapped ) {
			return null;
		}

		// One size for every cell: the biggest among them, which holds the smaller ones whole. Cells
		// differ only while they're being made again at a new size.
		$size = Privacy_Rules::CELL_SIZES[ max( array_map( static fn( Public_Catch $item ): int => (int) array_search( $item->cell->size, Privacy_Rules::CELL_SIZES, true ), $mapped ) ) ];

		usort( $mapped, array( self::class, 'newer_first' ) );
		$cells = array();
		foreach ( $mapped as $rank => $item ) {
			$cell = $item->cell->at_least( $size );
			$id   = $cell->id();
			if ( ! isset( $cells[ $id ] ) ) {
				$cells[ $id ] = array(
					'x'      => $cell->x,
					'y'      => $cell->y,
					'count'  => 0,
					'newest' => array(),
				);
			}
			++$cells[ $id ]['count'];
			if ( count( $cells[ $id ]['newest'] ) < self::NEWEST ) {
				$cells[ $id ]['newest'][] = self::entry( $item, $rank );
			}
		}

		return array(
			'size'  => $size,
			'list'  => $listing,
			'cells' => array_values( $cells ),
		);
	}

	/**
	 * What an overview map with no catch on it prints, as a map of every catch does when its filters
	 * leave none, so they can be changed.
	 *
	 * @param string $listing The Catches page's address listing the map's catches (see of()).
	 * @return array{size: string, list: string, cells: array<int, array<string, mixed>>}
	 */
	public static function none( string $listing ): array {
		return array(
			'size'  => Settings::privacy()->cell_size,
			'list'  => $listing,
			'cells' => array(),
		);
	}

	/**
	 * A catch as a popup lists it.
	 *
	 * @param Public_Catch $item The catch.
	 * @param int          $rank Its place among the map's catches, newest first, from 0.
	 * @return array{rank: int, title: string, date: string, location: string, cover: string, link: string}
	 */
	private static function entry( Public_Catch $item, int $rank ): array {
		return array(
			'rank'     => $rank,
			'title'    => $item->title,
			'date'     => '' !== $item->local_date ? Local_Time::date_label( $item->local_date ) : '',
			'location' => $item->location ? $item->location->name : '',
			'cover'    => $item->cover ? (string) wp_get_attachment_image_url( $item->cover, 'thumbnail' ) : '',
			'link'     => (string) get_permalink( $item->id ),
		);
	}

	/**
	 * Orders catches newest first, by when they were caught there, then the newest added. Catches
	 * with no date come last.
	 *
	 * @param Public_Catch $one   A catch.
	 * @param Public_Catch $other Another.
	 */
	private static function newer_first( Public_Catch $one, Public_Catch $other ): int {
		return array( $other->local_date, $other->local_time, $other->id ) <=> array( $one->local_date, $one->local_time, $one->id );
	}
}
