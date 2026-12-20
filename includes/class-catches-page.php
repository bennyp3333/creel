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
 * The Catches page: a Catch list of every catch with its filters shown (see Journal_Pages), drawn
 * by Catch_Filters_Html. Here are where its filters come from (the page's address, see
 * Catch_Filters), the address they apply to, and keeping them out of WordPress's own query. The
 * Map page's map of every catch takes the same filters from its own address.
 */
final class Catches_Page {

	/**
	 * Keeps the address's year filter out of WordPress's own query wherever a Catch list with its
	 * filters, or the Stats block's year drop-down, may be: a page, such as the Catches or Stats
	 * page, a post or a catch, and a static front page. There WordPress would take year= for a date
	 * archive's year, and find nothing. Hooked to request.
	 *
	 * @param array<string, mixed> $query_vars What WordPress is about to query.
	 * @return array<string, mixed> The query, without the year filter.
	 */
	public static function leave_filters_out_of_query( array $query_vars ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A visitor's address, only looked at.
		if ( ! isset( $query_vars['year'], $_GET['year'] ) ) {
			return $query_vars;
		}

		$singular = ! empty( $query_vars['pagename'] ) || ! empty( $query_vars['page_id'] ) || ! empty( $query_vars['name'] ) || ! empty( $query_vars['p'] );
		// The home page's address with nothing but the year, where the site shows a page.
		$front_page = array( 'year' ) === array_keys( $query_vars ) && 'page' === get_option( 'show_on_front' ) && get_option( 'page_on_front' );
		if ( $singular || $front_page ) {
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
	 * Catches page's, or '' for the address being drawn when there's no Catches page.
	 */
	public static function base_address(): string {
		return is_singular() ? (string) get_permalink( get_queried_object_id() ) : Journal_Pages::address( Journal_Pages::CATCHES );
	}
}
