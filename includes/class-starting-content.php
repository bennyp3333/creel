<?php
/**
 * Starting_Content class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What a fresh journal starts with, made once, on creel's first activation: the generic bait and
 * tackle types, and the Catches, Sessions, Map, Gear and Stats pages as ordinary Pages, with Page
 * Order 1 to 5, so a Page List shows them in that order after the angler's own (see Journal_Pages). Each
 * is never made again, so a page or type the angler deletes stays deleted, and one they edit stays
 * as they left it. A site that made some before gets only the others.
 */
final class Starting_Content {

	/**
	 * The option that records what creel has made, by what it is: the pages' IDs (by
	 * Journal_Pages' names for them), and whether the gear types were added.
	 */
	public const OPTION = 'creel_starting_content';

	/**
	 * Makes whatever of a fresh journal's starting content creel hasn't made before. Called on activation.
	 */
	public static function make(): void {
		$made = self::made();
		$was  = $made;

		if ( ! isset( $made['gear_types'] ) ) {
			Gear::add_starting_types();
			$made['gear_types'] = true;
		}
		$order = 0;
		foreach ( Journal_Pages::pages() as $page => $as_made ) {
			++$order;
			if ( ! isset( $made[ $page ] ) ) {
				$page_id = self::make_page( $as_made, $order );
				if ( $page_id ) {
					$made[ $page ] = $page_id;
				}
			}
		}

		if ( $made !== $was ) {
			update_option( self::OPTION, $made, false );
		}
	}

	/**
	 * The Catches page creel made, or 0 if it hasn't made one. The angler may since have renamed,
	 * moved or deleted it.
	 */
	public static function catches_page(): int {
		return self::made_pages()[ Journal_Pages::CATCHES ];
	}

	/**
	 * The Sessions page creel made, or 0 if it hasn't made one. The angler may since have renamed,
	 * moved or deleted it.
	 */
	public static function sessions_page(): int {
		return self::made_pages()[ Journal_Pages::SESSIONS ];
	}

	/**
	 * The Map page creel made, or 0 if it hasn't made one. The angler may since have renamed,
	 * moved or deleted it.
	 */
	public static function map_page(): int {
		return self::made_pages()[ Journal_Pages::MAP ];
	}

	/**
	 * The Gear page creel made, or 0 if it hasn't made one. The angler may since have renamed,
	 * moved or deleted it.
	 */
	public static function gear_page(): int {
		return self::made_pages()[ Journal_Pages::GEAR ];
	}

	/**
	 * The Stats page creel made, or 0 if it hasn't made one. The angler may since have renamed,
	 * moved or deleted it.
	 */
	public static function stats_page(): int {
		return self::made_pages()[ Journal_Pages::STATS ];
	}

	/**
	 * The pages creel made, whatever the angler has since done to them.
	 *
	 * @return array<string, int> Their IDs, or 0 for one it hasn't made, by what each is (see
	 *                            Journal_Pages).
	 */
	public static function made_pages(): array {
		$made  = self::made();
		$pages = array();
		foreach ( array_keys( Journal_Pages::pages() ) as $page ) {
			$pages[ $page ] = (int) ( $made[ $page ] ?? 0 );
		}

		return $pages;
	}

	/**
	 * Makes a moved journal's pages creel's here (see Journal_Import), in place of the
	 * pages creel made here while those are still as it made them: the moved pages take their
	 * addresses. A page here the angler has changed stays creel's, and the moved one keeps the
	 * address WordPress gave it.
	 *
	 * @param array<string, int> $moved The moved pages' IDs here, by what they are (see
	 *                                  Journal_Pages), or 0 for one that didn't come across.
	 */
	public static function take_moved_pages( array $moved ): void {
		$made = self::made();
		foreach ( Journal_Pages::pages() as $page => $as_made ) {
			$moved_id = (int) ( $moved[ $page ] ?? 0 );
			$here_id  = (int) ( $made[ $page ] ?? 0 );
			$here     = $here_id ? get_post( $here_id ) : null;
			if ( ! $moved_id || $moved_id === $here_id || 'page' !== get_post_type( $moved_id ) ) {
				continue;
			}
			if ( $here && ! ( 'page' === $here->post_type && 'publish' === $here->post_status && $as_made['title'] === $here->post_title && $as_made['slug'] === $here->post_name && $as_made['blocks'] === $here->post_content ) ) {
				continue;
			}

			if ( $here ) {
				wp_delete_post( $here_id, true );
			}
			wp_update_post(
				array(
					'ID'        => $moved_id,
					'post_name' => $as_made['slug'],
				)
			);
			$made[ $page ] = $moved_id;
		}

		update_option( self::OPTION, $made, false );
	}

	/**
	 * Moves the pages creel made to the Trash, wherever the angler has since put them,
	 * and forgets what it made, as creel is deleted with its data. The angler can still restore
	 * a page; its blocks then print nothing.
	 */
	public static function trash_pages(): void {
		foreach ( self::made_pages() as $page_id ) {
			if ( $page_id && 'page' === get_post_type( $page_id ) ) {
				wp_trash_post( $page_id );
			}
		}
		delete_option( self::OPTION );
	}

	/**
	 * What creel has made, as the option records it.
	 *
	 * @return array<string, mixed>
	 */
	private static function made(): array {
		$made = get_option( self::OPTION, array() );

		return is_array( $made ) ? $made : array();
	}

	/**
	 * Adds an ordinary published page, at its address unless that's taken, holding some blocks.
	 *
	 * The layout is set as is: on activation creel's layouts aren't registered yet, so WordPress
	 * would refuse it as a page_template. A classic theme, which has none of them, ignores it.
	 *
	 * @param array<string, string> $as_made The page as creel makes it (see Journal_Pages::pages()).
	 * @param int                   $order   Its Page Order.
	 * @return int The page's ID, or 0 if WordPress couldn't add it.
	 */
	private static function make_page( array $as_made, int $order ): int {
		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $as_made['title'],
				'post_name'    => $as_made['slug'],
				'post_content' => $as_made['blocks'],
				'menu_order'   => $order,
				'meta_input'   => $as_made['layout'] ? array( '_wp_page_template' => $as_made['layout'] ) : array(),
			),
			true
		);

		return is_wp_error( $page_id ) ? 0 : $page_id;
	}
}
