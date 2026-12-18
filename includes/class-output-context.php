<?php
/**
 * Output_Context class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Who will see the output being made: a visitor on a page, a reader of a feed or a REST answer, or
 * an editor in a preview; and of a REST answer, whether it's for creel's editors only.
 *
 * Each REST route says whether it answers only creel's editors, with an EDITORS_ONLY constant on
 * the class that answers it: creel's route classes, and the controllers Rest_Lockdown gives creel's
 * types. A route whose class doesn't say, such as WordPress's own, answers everyone.
 */
final class Output_Context {

	/**
	 * What the REST routes of previews of creel's blocks start with.
	 */
	private const PREVIEW_ROUTES = '/wp/v2/block-renderer/creel/';

	/**
	 * For each REST request being answered, innermost last, whether it answers only creel's editors
	 * and whether it's a preview of one of creel's blocks. A response embeds other requests, each
	 * answered in turn.
	 *
	 * @var array<int, array{editors_only: bool, preview: bool}>
	 */
	private static array $answering = array();

	/**
	 * Whether a block is being drawn for an editor's preview, such as the Site Editor's while the
	 * angler arranges a layout. A preview there has no catch, so creel's blocks show what goes where.
	 */
	public static function is_editor_preview(): bool {
		return self::innermost()['preview'];
	}

	/**
	 * Whether what's being made is for a feed or a REST answer, such as WordPress's posts route,
	 * rather than a page: a reader there gets it apart from the page, with none of creel's scripts
	 * or styles. An editor's preview isn't one: it shows a block as the page will.
	 */
	public static function is_feed_or_rest(): bool {
		return ! self::is_editor_preview() && ( is_feed() || self::$answering || wp_is_serving_rest_request() );
	}

	/**
	 * Whether the REST request being answered is to a route that answers only creel's editors, who
	 * read and write records as they are, rather than as the public sees them.
	 */
	public static function is_editors_only_rest(): bool {
		return self::innermost()['editors_only'];
	}

	/**
	 * Notes when WordPress starts answering a REST request. Hooked to rest_request_before_callbacks.
	 *
	 * @param mixed            $response The response so far, passed through.
	 * @param array            $handler  The route's handler.
	 * @param \WP_REST_Request $request  The request.
	 * @return mixed The response, unchanged.
	 */
	public static function note_answer_start( mixed $response, array $handler, \WP_REST_Request $request ): mixed {
		self::$answering[] = array(
			'editors_only' => self::answers_only_editors( $handler ),
			'preview'      => str_starts_with( $request->get_route(), self::PREVIEW_ROUTES ),
		);

		return $response;
	}

	/**
	 * Notes when WordPress has answered a REST request. Hooked to rest_request_after_callbacks.
	 *
	 * @param mixed $response The response, passed through.
	 * @return mixed The response, unchanged.
	 */
	public static function note_answer_end( mixed $response ): mixed {
		array_pop( self::$answering );

		return $response;
	}

	/**
	 * What's known of the innermost REST request being answered, if any.
	 *
	 * @return array{editors_only: bool, preview: bool}
	 */
	private static function innermost(): array {
		$innermost = end( self::$answering );

		return false === $innermost ? array(
			'editors_only' => false,
			'preview'      => false,
		) : $innermost;
	}

	/**
	 * Whether a route answers only creel's editors, as the class that answers it says.
	 *
	 * @param array $handler The route's handler.
	 */
	private static function answers_only_editors( array $handler ): bool {
		$class = is_array( $handler['callback'] ?? null ) ? $handler['callback'][0] : null;
		if ( ! is_object( $class ) && ! ( is_string( $class ) && class_exists( $class ) ) ) {
			return false;
		}

		$reflection = new \ReflectionClass( $class );

		return $reflection->hasConstant( 'EDITORS_ONLY' ) && true === $reflection->getConstant( 'EDITORS_ONLY' );
	}
}
