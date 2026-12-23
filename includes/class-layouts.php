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
	 * The name of the layout of a fishing session with a long story (decided in #184), which creel
	 * picks for such a session itself (see pick_session_layout()): it names no post types, so it's
	 * never given to a session by hand.
	 */
	public const LONG_STORY = 'creel-session-long-story';

	/**
	 * The names of creel's layouts, which a theme's own templates for them share too.
	 */
	private const NAMES = array(
		'single-' . Catches::POST_TYPE,
		'single-' . Sessions::POST_TYPE,
		'taxonomy-' . Species::TAXONOMY,
		'taxonomy-' . Locations::TAXONOMY,
		self::MAP_PAGE,
		self::LONG_STORY,
	);

	/**
	 * Layouts creel no longer has, whose saved versions a site may still hold: the Catches and
	 * Sessions pages' before they became ordinary pages (see Journal_Pages).
	 */
	private const RETIRED = array(
		'archive-' . Catches::POST_TYPE,
		'archive-' . Sessions::POST_TYPE,
	);

	/**
	 * Deletes the angler's own versions of creel's layouts, saved in the Site Editor for any theme,
	 * retired layouts' included, as creel is deleted with its data: without creel they lay out
	 * nothing.
	 */
	public static function delete_customised(): void {
		$customised = get_posts(
			array(
				'post_type'      => 'wp_template',
				'post_status'    => array_values( get_post_stati() ),
				'post_name__in'  => array( ...self::NAMES, ...self::RETIRED ),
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
				'description' => __( 'The page of a fishing session without a long story, or with no story at all. creel picks it for such a session itself.', 'creel' ),
				'content'     => self::markup( 'single-' . Sessions::POST_TYPE ),
			)
		);

		register_block_template(
			'creel//' . self::LONG_STORY,
			array(
				'title'       => __( 'Fishing session with a long story', 'creel' ),
				'description' => __( 'The page of a fishing session with a long story: over about 100 words, or with a photo or video placed in it. creel picks it for such a session itself.', 'creel' ),
				'content'     => self::markup( self::LONG_STORY ),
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
	 * Puts the long-story layout before the session layout in a session's page's template hierarchy
	 * when its story, as the public sees it, is long (Long_Story). Hooked to single_template_hierarchy.
	 *
	 * @param string[] $templates The page's templates, the first found used.
	 * @return string[]
	 */
	public static function pick_session_layout( array $templates ): array {
		$session = is_singular( Sessions::POST_TYPE ) ? Public_View::session( get_queried_object_id() ) : null;
		if ( ! $session || ! Long_Story::is_long( $session->story ) ) {
			return $templates;
		}

		$at = array_search( 'single-' . Sessions::POST_TYPE . '.php', $templates, true );
		array_splice( $templates, false === $at ? 0 : $at, 0, array( self::LONG_STORY . '.php' ) );

		return $templates;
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
