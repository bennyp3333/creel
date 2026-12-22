<?php
/**
 * Video_Routes class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The route Fill in's poster dialog sets a video's poster through ("Use this frame"):
 * POST /wp-json/creel/v1/videos/<id>/poster, with the time of the frame picked, which ffmpeg takes.
 * Without ffmpeg, the frame comes too, as a JPEG drawn in the browser, as the request's body: the
 * poster dialog's, or the one creel's uploader takes as it uploads a clip.
 *
 * It answers only creel's editors who may upload files and edit the catch or fishing session the
 * video belongs to, and needs WordPress's REST nonce, as creel's uploads routes do.
 */
final class Video_Routes {

	/**
	 * Whether its routes answer only creel's editors (see Output_Context).
	 */
	public const EDITORS_ONLY = true;

	/**
	 * Registers the route. Hooked to rest_api_init.
	 */
	public static function register(): void {
		register_rest_route(
			Upload_Routes::REST_NAMESPACE,
			'/videos/(?P<video>\d+)/poster',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'set_poster' ),
				'permission_callback' => array( self::class, 'may_set_poster' ),
				'args'                => array(
					'video' => array(
						'description' => __( 'The video\'s attachment ID.', 'creel' ),
						'type'        => 'integer',
						'required'    => true,
					),
					'time'  => array(
						'description' => __( 'Where the frame is, in seconds from the start of the video. Without ffmpeg, the frame itself is the request\'s body, a JPEG drawn in the browser.', 'creel' ),
						'type'        => 'number',
						'required'    => true,
						'minimum'     => 0,
					),
				),
			)
		);
	}

	/**
	 * Whether the signed-in user may set the poster of the video the request names: one of
	 * creel's editors who may upload files and edit the video's catch or fishing session.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return true|\WP_Error
	 */
	public static function may_set_poster( \WP_REST_Request $request ): true|\WP_Error {
		$allowed = Upload_Routes::may_upload();
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$record = self::record_of( (int) $request['video'] );
		if ( ! $record ) {
			return new \WP_Error( 'creel_no_such_video', __( 'There is no such video in the journal.', 'creel' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'edit_post', $record ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'You can\'t change this video.', 'creel' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Makes the frame at the time given the video's poster, or without ffmpeg the JPEG sent.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return array{poster: int, url: string}|\WP_Error The new poster and its address, or why it
	 *                                                   couldn't be made.
	 */
	public static function set_poster( \WP_REST_Request $request ): array|\WP_Error {
		$video  = (int) $request['video'];
		$poster = Videos::posters_in_browser()
			? Videos::use_frame( $video, $request->get_body() )
			: Videos::make_poster( $video, (float) $request['time'] );
		if ( is_wp_error( $poster ) ) {
			return $poster;
		}

		return array(
			'poster' => $poster,
			'url'    => Videos::poster_url( $video ),
		);
	}

	/**
	 * The catch or fishing session a video belongs to.
	 *
	 * @param int $video_id The video's attachment ID.
	 * @return int The record's ID, or 0 if it isn't a video of the journal's.
	 */
	private static function record_of( int $video_id ): int {
		return wp_attachment_is( 'video', $video_id ) ? Record_Files::record_of( $video_id ) : 0;
	}
}
