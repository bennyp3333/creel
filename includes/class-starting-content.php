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
 * tackle types, an ordinary Gear page holding the Gear list, and an ordinary Map page holding a
 * full-screen map of every catch, with the Map page layout (see Layouts). Each is never made
 * again, so a page or type the angler deletes stays deleted, and one they edit stays as they
 * left it.
 */
final class Starting_Content {

	/**
	 * The option that records what creel has made, by what it is: the Gear and Map pages' IDs, and
	 * whether the gear types were added.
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
		foreach ( self::pages() as $page => list( $title, $slug, $content, $layout ) ) {
			if ( ! isset( $made[ $page ] ) ) {
				$page_id = self::make_page( $title, $slug, $content, $layout );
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
	 * The Gear page creel made, or 0 if it hasn't made one. The angler may since have renamed,
	 * moved or deleted it.
	 */
	public static function gear_page(): int {
		return (int) ( self::made()['gear_page'] ?? 0 );
	}

	/**
	 * The Map page creel made, or 0 if it hasn't made one. The angler may since have renamed,
	 * moved or deleted it.
	 */
	public static function map_page(): int {
		return (int) ( self::made()['map_page'] ?? 0 );
	}

	/**
	 * Makes a moved journal's Gear and Map pages creel's here (see Journal_Import), in place of the
	 * pages creel made here while those are still as it made them: the moved pages take their
	 * addresses. A page here the angler has changed stays creel's, and the moved one keeps the
	 * address WordPress gave it.
	 *
	 * @param array<string, int> $moved The moved pages' IDs here, by what they are (gear_page,
	 *                                  map_page), or 0 for one that didn't come across.
	 */
	public static function take_moved_pages( array $moved ): void {
		$made = self::made();
		foreach ( self::pages() as $page => list( $title, $slug, $content ) ) {
			$moved_id = (int) ( $moved[ $page ] ?? 0 );
			$here_id  = (int) ( $made[ $page ] ?? 0 );
			$here     = $here_id ? get_post( $here_id ) : null;
			if ( ! $moved_id || $moved_id === $here_id || 'page' !== get_post_type( $moved_id ) ) {
				continue;
			}
			if ( $here && ! ( 'page' === $here->post_type && 'publish' === $here->post_status && $title === $here->post_title && $slug === $here->post_name && $content === $here->post_content ) ) {
				continue;
			}

			if ( $here ) {
				wp_delete_post( $here_id, true );
			}
			wp_update_post(
				array(
					'ID'        => $moved_id,
					'post_name' => $slug,
				)
			);
			$made[ $page ] = $moved_id;
		}

		update_option( self::OPTION, $made, false );
	}

	/**
	 * Moves the Gear and Map pages creel made to the Trash, wherever the angler has since put them,
	 * and forgets what it made, as creel is deleted with its data. The angler can still restore
	 * a page; its blocks then print nothing.
	 */
	public static function trash_pages(): void {
		foreach ( array( self::gear_page(), self::map_page() ) as $page_id ) {
			if ( $page_id && 'page' === get_post_type( $page_id ) ) {
				wp_trash_post( $page_id );
			}
		}
		delete_option( self::OPTION );
	}

	/**
	 * The pages creel makes, as it makes them: their titles, addresses, blocks and layouts ('' for
	 * the theme's own), by what they are.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	private static function pages(): array {
		return array(
			'gear_page' => array( __( 'Gear', 'creel' ), 'gear', '<!-- wp:creel/gear-list /-->', '' ),
			'map_page'  => array( __( 'Map', 'creel' ), 'map', '<!-- wp:creel/map {"fillScreen":true,"align":"full"} /-->', Layouts::MAP_PAGE ),
		);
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
	 * @param string $title   The page's title.
	 * @param string $slug    Its address, such as gear for /gear/.
	 * @param string $content Its blocks.
	 * @param string $layout  Its layout, or '' for the theme's own.
	 * @return int The page's ID, or 0 if WordPress couldn't add it.
	 */
	private static function make_page( string $title, string $slug, string $content, string $layout ): int {
		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_name'    => $slug,
				'post_content' => $content,
				'meta_input'   => $layout ? array( '_wp_page_template' => $layout ) : array(),
			),
			true
		);

		return is_wp_error( $page_id ) ? 0 : $page_id;
	}
}
