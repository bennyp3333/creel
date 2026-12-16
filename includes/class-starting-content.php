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
 * full-screen map of every catch. Each is never made again, so a page or type the angler deletes
 * stays deleted, and one they edit stays as they left it.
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
		$pages = array(
			'gear_page' => array( __( 'Gear', 'creel' ), 'gear', '<!-- wp:creel/gear-list /-->' ),
			'map_page'  => array( __( 'Map', 'creel' ), 'map', '<!-- wp:creel/map {"fillScreen":true,"align":"full"} /-->' ),
		);
		foreach ( $pages as $page => list( $title, $slug, $content ) ) {
			if ( ! isset( $made[ $page ] ) ) {
				$page_id = self::make_page( $title, $slug, $content );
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
	 * @param string $title   The page's title.
	 * @param string $slug    Its address, such as gear for /gear/.
	 * @param string $content Its blocks.
	 * @return int The page's ID, or 0 if WordPress couldn't add it.
	 */
	private static function make_page( string $title, string $slug, string $content ): int {
		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_name'    => $slug,
				'post_content' => $content,
			),
			true
		);

		return is_wp_error( $page_id ) ? 0 : $page_id;
	}
}
