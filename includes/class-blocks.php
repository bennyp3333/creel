<?php
/**
 * Blocks class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * creel's blocks. Each is a folder in blocks/ with a block.json and a render.php.
 *
 * They're drawn by the server. Most are WordPress 7.0 PHP-only blocks: autoRegister in block.json
 * puts them in the editors with a preview drawn by the server, so they need no JavaScript of their
 * own. The Catch list, Session list and Map have sidebars of their own instead, in their
 * editorScripts (src/catch-list.js, src/session-list.js, src/map-block.js).
 */
final class Blocks {

	/**
	 * The folders of creel's blocks, in blocks/.
	 */
	private const BLOCKS = array( 'catch-facts', 'photos-and-videos', 'notes', 'map', 'session-details', 'fishing-session', 'gear-list', 'gear-used', 'gear-card', 'species-details', 'catch-list', 'session-list', 'posts', 'like' );

	/**
	 * Whether the request being answered is an editor's preview of one of creel's blocks.
	 *
	 * @var bool
	 */
	private static bool $previewing = false;

	/**
	 * The sessions whose story is being drawn, by ID, so a story that holds the Notes block doesn't
	 * draw itself again inside itself.
	 *
	 * @var array<int, true>
	 */
	private static array $stories_being_drawn = array();

	/**
	 * Registers creel's blocks. Hooked to init.
	 */
	public static function register(): void {
		foreach ( self::BLOCKS as $block ) {
			register_block_type( plugin_dir_path( __DIR__ ) . 'blocks/' . $block );
		}
	}

	/**
	 * Whether a block is being drawn for an editor's preview, such as the Site Editor's while the
	 * angler arranges a layout. A preview there has no catch, so creel's blocks show what goes where.
	 */
	public static function is_editor_preview(): bool {
		return self::$previewing;
	}

	/**
	 * Whether a block is being drawn for a feed or a REST answer, such as WordPress's posts route,
	 * rather than a page: a reader there gets it apart from the page, with none of creel's scripts
	 * or styles. An editor's preview isn't one: it shows a block as the page will.
	 */
	public static function is_feed_or_rest(): bool {
		return ! self::$previewing && ( is_feed() || Rest_Lockdown::is_answering_rest() );
	}

	/**
	 * Whether a gear block may print shop links: on a page, but never in a feed or a REST answer
	 * (see is_feed_or_rest()), where a reader would see them without their labels and disclosure.
	 */
	public static function may_show_shop_links(): bool {
		return ! self::is_feed_or_rest();
	}

	/**
	 * A fishing session's story as a page shows it, filtered as any post's content is (paragraphs,
	 * embeds, shortcodes and blocks), as the Notes block draws it.
	 *
	 * @param Public_Session $session The session.
	 * @return string The story's HTML, or '' with no story, or inside itself.
	 */
	public static function story_html( Public_Session $session ): string {
		if ( '' === trim( $session->story ) || isset( self::$stories_being_drawn[ $session->id ] ) ) {
			return '';
		}

		self::$stories_being_drawn[ $session->id ] = true;
		try {
			return (string) apply_filters( 'the_content', $session->story ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter.
		} finally {
			unset( self::$stories_being_drawn[ $session->id ] );
		}
	}

	/**
	 * Notes when WordPress starts answering a request for a preview of one of creel's blocks.
	 * Hooked to rest_request_before_callbacks.
	 *
	 * @param mixed            $response The response so far, passed through.
	 * @param array            $handler  The route's handler (unused).
	 * @param \WP_REST_Request $request  The request.
	 * @return mixed The response, unchanged.
	 */
	public static function note_preview_start( mixed $response, array $handler, \WP_REST_Request $request ): mixed { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- The hook passes them in this order.
		self::$previewing = str_starts_with( $request->get_route(), '/wp/v2/block-renderer/creel/' );

		return $response;
	}

	/**
	 * Notes when WordPress has answered a request. Hooked to rest_request_after_callbacks.
	 *
	 * @param mixed $response The response, passed through.
	 * @return mixed The response, unchanged.
	 */
	public static function note_preview_end( mixed $response ): mixed {
		self::$previewing = false;

		return $response;
	}
}
