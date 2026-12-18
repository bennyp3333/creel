<?php
/**
 * Layouts class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * creel's page layouts: block templates the angler edits in the Site Editor.
 *
 * WordPress keeps the angler's edited copy of a layout as their own, so creel's updates never
 * touch it, and the Site Editor's Reset brings back creel's version. A theme can replace a layout
 * by shipping a template with the same name, such as templates/single-creel_catch.html.
 */
final class Layouts {

	/**
	 * The Map page layout's name: a page's template, which the Map page creel makes has and any
	 * page can pick.
	 */
	public const MAP_PAGE = 'creel-map-page';

	/**
	 * The names of creel's layouts, which a theme's own templates for them share too.
	 */
	private const NAMES = array(
		'single-' . Catches::POST_TYPE,
		'single-' . Sessions::POST_TYPE,
		'archive-' . Catches::POST_TYPE,
		'archive-' . Sessions::POST_TYPE,
		'taxonomy-' . Species::TAXONOMY,
		'taxonomy-' . Locations::TAXONOMY,
		self::MAP_PAGE,
	);

	/**
	 * Deletes the angler's own versions of creel's layouts, saved in the Site Editor for any theme,
	 * as creel is deleted with its data: without creel they lay out nothing.
	 */
	public static function delete_customised(): void {
		$customised = get_posts(
			array(
				'post_type'      => 'wp_template',
				'post_status'    => array_values( get_post_stati() ),
				'post_name__in'  => self::NAMES,
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		foreach ( $customised as $template_id ) {
			wp_delete_post( $template_id, true );
		}
	}

	/**
	 * Registers creel's layouts, on block themes only. Hooked to init.
	 *
	 * A classic theme that supports block templates would otherwise draw creel's layouts without
	 * its own header and footer.
	 */
	public static function register(): void {
		if ( ! wp_is_block_theme() ) {
			return;
		}

		register_block_template(
			'creel//single-' . Catches::POST_TYPE,
			array(
				'title'       => __( 'Catch', 'creel' ),
				'description' => __( 'The page of one catch.', 'creel' ),
				'content'     => self::markup( 'single-' . Catches::POST_TYPE ),
			)
		);

		register_block_template(
			'creel//single-' . Sessions::POST_TYPE,
			array(
				'title'       => __( 'Fishing session', 'creel' ),
				'description' => __( 'The page of one fishing session.', 'creel' ),
				'content'     => self::markup( 'single-' . Sessions::POST_TYPE ),
			)
		);

		register_block_template(
			'creel//archive-' . Catches::POST_TYPE,
			array(
				'title'       => __( 'Catches', 'creel' ),
				'description' => __( 'The Catches page: every published catch, which visitors filter by species, location and year, and sort.', 'creel' ),
				'content'     => self::markup( 'archive-' . Catches::POST_TYPE ),
			)
		);

		register_block_template(
			'creel//archive-' . Sessions::POST_TYPE,
			array(
				'title'       => __( 'Fishing sessions', 'creel' ),
				'description' => __( 'The Sessions page: every published fishing session, the newest first, with Load more.', 'creel' ),
				'content'     => self::markup( 'archive-' . Sessions::POST_TYPE ),
			)
		);

		register_block_template(
			'creel//taxonomy-' . Species::TAXONOMY,
			array(
				'title'       => __( 'Species', 'creel' ),
				'description' => __( 'The page of one species. A species has one once a catch of it is published.', 'creel' ),
				'content'     => self::markup( 'taxonomy-' . Species::TAXONOMY ),
			)
		);

		register_block_template(
			'creel//taxonomy-' . Locations::TAXONOMY,
			array(
				'title'       => __( 'Location', 'creel' ),
				'description' => __( 'The page of one location. A Hidden location has none.', 'creel' ),
				'content'     => self::markup( 'taxonomy-' . Locations::TAXONOMY ),
			)
		);

		register_block_template(
			'creel//' . self::MAP_PAGE,
			array(
				'title'       => __( 'Map page', 'creel' ),
				'description' => __( 'The site\'s header, then the page\'s map filling the rest of the window, with no title or footer, so the page doesn\'t scroll.', 'creel' ),
				'content'     => self::markup( self::MAP_PAGE ),
				'post_types'  => array( 'page' ),
			)
		);
	}

	/**
	 * A layout's block markup, from its file in creel's templates folder.
	 *
	 * @param string $name The layout's file name, without .html.
	 */
	private static function markup( string $name ): string {
		return (string) file_get_contents( plugin_dir_path( __DIR__ ) . 'templates/' . $name . '.html' );
	}
}
