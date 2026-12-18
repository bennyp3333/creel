<?php
/**
 * Catches_Page class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The Catches page: a Catch list of every catch with its filters shown, as creel's layout for
 * /catches/ has it, drawn by Catch_Filters_Html. Here are where its filters come from (the page's
 * address, see Catch_Filters), the address they apply to, the Map page they carry over to, and
 * keeping them out of WordPress's own query. The Map page's map of every catch takes the same
 * filters from its own address.
 */
final class Catches_Page {

	/**
	 * Keeps the address's year filter out of WordPress's own query wherever a Catch list with its
	 * filters may be: the Catches page, a page, a post or a catch, and a static front page. There
	 * WordPress would take year= for a date archive's year, and find nothing. Hooked to request.
	 *
	 * @param array<string, mixed> $query_vars What WordPress is about to query.
	 * @return array<string, mixed> The query, without the year filter.
	 */
	public static function leave_filters_out_of_query( array $query_vars ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A visitor's address, only looked at.
		if ( ! isset( $query_vars['year'], $_GET['year'] ) ) {
			return $query_vars;
		}

		$catches_page = Catches::POST_TYPE === ( $query_vars['post_type'] ?? '' );
		$singular     = ! empty( $query_vars['pagename'] ) || ! empty( $query_vars['page_id'] ) || ! empty( $query_vars['name'] ) || ! empty( $query_vars['p'] );
		// The home page's address with nothing but the year, where the site shows a page.
		$front_page = array( 'year' ) === array_keys( $query_vars ) && 'page' === get_option( 'show_on_front' ) && get_option( 'page_on_front' );
		if ( $catches_page || $singular || $front_page ) {
			unset( $query_vars['year'] );
		}

		return $query_vars;
	}

	/**
	 * The filters the address of the page being drawn holds, or none in an editor's preview.
	 */
	public static function filters_of_request(): Catch_Filters {
		if ( Output_Context::is_editor_preview() ) {
			return new Catch_Filters();
		}
		$address = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		return Catch_Filters::from_query( (string) wp_parse_url( $address, PHP_URL_QUERY ) );
	}

	/**
	 * The address the filters of the page being drawn apply to: the page's own, or else the
	 * Catches page's.
	 */
	public static function base_address(): string {
		return is_singular() ? (string) get_permalink( get_queried_object_id() ) : self::address();
	}

	/**
	 * The Catches page's own address, with no filters.
	 */
	public static function address(): string {
		return (string) get_post_type_archive_link( Catches::POST_TYPE );
	}

	/**
	 * The Map page's address (see map_page()).
	 *
	 * @return string The address, or '' if there's no such page.
	 */
	public static function map_address(): string {
		$page_id = self::map_page();

		return $page_id ? (string) get_permalink( $page_id ) : '';
	}

	/**
	 * Whether the page being drawn is the Map page (see map_page()), whose map of every catch has
	 * the Catches page's filters. Maps on other pages have none.
	 */
	public static function is_map_page(): bool {
		return is_page() && get_queried_object_id() === self::map_page();
	}

	/**
	 * The Map page: the first published page holding a Map block of every catch, such as the one
	 * creel makes.
	 *
	 * @return int The page's ID, or 0 if there's no such page.
	 */
	private static function map_page(): int {
		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 20,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				's'              => '<!-- wp:creel/map',
				'sentence'       => true,
				'search_columns' => array( 'post_content' ),
			)
		);
		foreach ( $pages as $page ) {
			if ( self::holds_map_of_all( parse_blocks( $page->post_content ) ) ) {
				return $page->ID;
			}
		}

		return 0;
	}

	/**
	 * Whether some blocks hold a Map block of every catch, at any depth.
	 *
	 * @param array<int, array<string, mixed>> $blocks The blocks, as parse_blocks() gives them.
	 */
	private static function holds_map_of_all( array $blocks ): bool {
		foreach ( $blocks as $block ) {
			if ( 'creel/map' === $block['blockName'] && 'all' === ( $block['attrs']['source'] ?? 'all' ) ) {
				return true;
			}
			if ( self::holds_map_of_all( $block['innerBlocks'] ?? array() ) ) {
				return true;
			}
		}

		return false;
	}
}
