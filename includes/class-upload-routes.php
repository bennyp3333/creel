<?php
/**
 * Upload_Routes class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * creel's uploads routes, which creel's uploader sends files through (/wp-json/creel/v1/uploads).
 *
 * They answer only creel's editors who may upload files. Signed in through wp-admin, a request
 * also needs WordPress's REST nonce, as every REST request does, or WordPress treats it as a
 * visitor's.
 */
final class Upload_Routes {

	/**
	 * The routes' namespace.
	 */
	public const REST_NAMESPACE = 'creel/v1';

	/**
	 * Whether its routes answer only creel's editors (see Output_Context).
	 */
	public const EDITORS_ONLY = true;

	/**
	 * Registers the routes. Hooked to rest_api_init.
	 */
	public static function register(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/uploads',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'start' ),
				'permission_callback' => array( self::class, 'may_upload_to' ),
				'args'                => array(
					'name'      => array(
						'description' => __( 'The file\'s name.', 'creel' ),
						'type'        => 'string',
						'required'    => true,
						'minLength'   => 1,
					),
					'size'      => array(
						'description' => __( 'The file\'s size in bytes.', 'creel' ),
						'type'        => 'integer',
						'required'    => true,
						'minimum'     => 1,
					),
					'type'      => array(
						'description' => __( 'The file\'s type, such as image/jpeg.', 'creel' ),
						'type'        => 'string',
						'required'    => true,
					),
					'modified'  => array(
						'description' => __( 'When the file was last changed, as the browser reads it, in milliseconds since 1970. A file picked again resumes only if it\'s the same.', 'creel' ),
						'type'        => 'integer',
						'default'     => 0,
					),
					'record'    => array(
						'description' => __( 'The record the file joins: a catch or a fishing session.', 'creel' ),
						'type'        => 'integer',
						'minimum'     => 1,
					),
					'new_catch' => array(
						'description' => __( 'True to put the file into a new draft catch, made when the file arrives.', 'creel' ),
						'type'        => 'boolean',
						'default'     => false,
					),
					'import'    => array(
						'description' => __( 'True for a file sent through photo import: a copy creel has on any catch isn\'t stored again.', 'creel' ),
						'type'        => 'boolean',
						'default'     => false,
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/uploads/check',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'check' ),
				'permission_callback' => array( self::class, 'may_check' ),
				'args'                => array(
					'record' => array(
						'description' => __( 'The record the files would join (a catch or a fishing session), or none for new draft catches.', 'creel' ),
						'type'        => 'integer',
						'minimum'     => 1,
					),
					'files'  => array(
						'description' => __( 'The files picked, as the browser reads them.', 'creel' ),
						'type'        => 'array',
						'required'    => true,
						'maxItems'    => 1000,
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'name'           => array(
									'type'     => 'string',
									'required' => true,
								),
								'size'           => array(
									'type'     => 'integer',
									'required' => true,
								),
								'modified'       => array(
									'type'    => 'integer',
									'default' => 0,
								),
								'capture_moment' => array(
									'description' => __( 'When the photo was taken by the camera\'s clock, as YYYY-MM-DD HH:MM:SS.hh, if the browser read it.', 'creel' ),
									'type'        => 'string',
									'default'     => '',
								),
								'image_id'       => array(
									'description' => __( 'The camera\'s ID for the image, if the browser read it.', 'creel' ),
									'type'        => 'string',
									'default'     => '',
								),
								'has_position'   => array(
									'description' => __( 'Whether the file says where it was taken, as far as the browser can tell.', 'creel' ),
									'type'        => 'boolean',
									'default'     => false,
								),
							),
						),
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/uploads/(?P<upload>[0-9a-f]{32})',
			array(
				array(
					'methods'             => 'PUT',
					'callback'            => array( self::class, 'receive' ),
					'permission_callback' => array( self::class, 'may_upload' ),
					'args'                => array(
						'offset' => array(
							'description' => __( 'Where the piece in the request\'s body starts in the file, in bytes.', 'creel' ),
							'type'        => 'integer',
							'required'    => true,
							'minimum'     => 0,
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( self::class, 'give_up' ),
					'permission_callback' => array( self::class, 'may_upload' ),
				),
			)
		);
	}

	/**
	 * Whether the signed-in user may check files for the catch the request names, if any.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return true|\WP_Error
	 */
	public static function may_check( \WP_REST_Request $request ): true|\WP_Error {
		if ( ! $request['record'] ) {
			$request['new_catch'] = true;
		}

		return self::may_upload_to( $request );
	}

	/**
	 * Answers, for each file picked, whether creel already has it and whether it can resume an
	 * unfinished upload.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return array{files: array<int, array<string, mixed>>} An answer per file, in the order given:
	 *         existing (the copy creel has, its catch, that catch's title and whether it's a draft,
	 *         the catch asked about first, or null),
	 *         fills_position (whether the file says where it was taken and that catch doesn't, so
	 *         uploading it to that catch fills its position without storing it again) and resume
	 *         (the upload and how many bytes the server holds, or null).
	 */
	public static function check( \WP_REST_Request $request ): array {
		$record  = (int) self::target( $request );
		$answers = array();
		foreach ( $request['files'] as $file ) {
			// WordPress doesn't fill in the defaults of properties in a list's objects.
			$file    += array(
				'modified'       => 0,
				'capture_moment' => '',
				'image_id'       => '',
				'has_position'   => false,
			);
			$existing = Uploads::existing( $file['name'], $file['capture_moment'], $file['image_id'], '', $record );
			if ( $existing ) {
				$existing['title'] = self::title_of( $existing['record'] );
				$existing['draft'] = Catches::is_draft( $existing['record'] );
			}
			$answers[] = array(
				'existing'       => $existing,
				'fills_position' => $existing && $file['has_position'] && Catches::POST_TYPE === get_post_type( $existing['record'] ) && ! Catches::position( $existing['record'] ),
				'resume'         => Uploads::resumable( $file['name'], $file['size'], $file['modified'], $record ),
			);
		}

		return array( 'files' => $answers );
	}

	/**
	 * Gives up on an upload, deleting its pieces.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return array{deleted: true}|\WP_Error
	 */
	public static function give_up( \WP_REST_Request $request ): array|\WP_Error {
		$given_up = Uploads::give_up( $request['upload'] );

		return is_wp_error( $given_up ) ? $given_up : array( 'deleted' => true );
	}

	/**
	 * Whether the signed-in user may upload through creel's uploader: one of creel's editors who
	 * may upload files.
	 *
	 * @return true|\WP_Error
	 */
	public static function may_upload(): true|\WP_Error {
		if ( Permissions::is_editor_of( Catches::POST_TYPE ) && current_user_can( 'upload_files' ) ) {
			return true;
		}

		return new \WP_Error(
			'rest_forbidden',
			__( 'Only the journal\'s editors can upload here.', 'creel' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Whether the signed-in user may upload a file onto what the request names: a catch or fishing
	 * session they may edit, or a new draft catch.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return true|\WP_Error
	 */
	public static function may_upload_to( \WP_REST_Request $request ): true|\WP_Error {
		$allowed = self::may_upload();
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$target = self::target( $request );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		if ( $target && ! current_user_can( 'edit_post', $target ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'You can\'t add files to this record.', 'creel' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Starts an upload.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return \WP_REST_Response|\WP_Error The upload's ID and the biggest piece it takes, or why it
	 *                                     can't start.
	 */
	public static function start( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$upload = Uploads::start( $request['name'], $request['size'], $request['type'], $request['modified'], (int) self::target( $request ), (bool) $request['import'] );
		if ( is_wp_error( $upload ) ) {
			return $upload;
		}

		return new \WP_REST_Response(
			array(
				'upload'     => $upload,
				'received'   => 0,
				'piece_size' => Uploads::PIECE_SIZE,
			),
			201
		);
	}

	/**
	 * Takes one piece of an upload, from the request's body. Once the file has arrived, the answer
	 * says what was added (see Uploads::receive()), with its record's title, whether that's a draft
	 * catch, what creel read from the file (see facts_as_told()), and what to tell the angler of it
	 * (notices). Once a video has arrived, it also gives its poster's address (poster), where its
	 * web version stands (web_version) and, on a site without ffmpeg, where in the clip the uploader
	 * is to take its poster, in seconds (poster_at; null where the server took one).
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function receive( \WP_REST_Request $request ): array|\WP_Error {
		$answer = Uploads::receive( $request['upload'], $request['offset'], $request->get_body() );
		if ( is_array( $answer ) && isset( $answer['added'] ) ) {
			$answer['added']['filled'] = self::filled_as_told( $answer['added']['filled'] );
			$answer['added']['facts']  = self::facts_as_told( $answer['added']['facts'], $answer['added']['length'] );
			$answer['added']['title']  = self::title_of( $answer['added']['record'] );
			$answer['added']['draft']  = Catches::is_draft( $answer['added']['record'] );
			unset( $answer['added']['length'] );
			$video = $answer['added']['attachment'];
			if ( wp_attachment_is( 'video', $video ) ) {
				// The screen shows a video with its poster, and whether it's still being made.
				$answer['added']['poster']      = Videos::poster_url( $video );
				$answer['added']['web_version'] = Web_Versions::status( $video );
				// Without ffmpeg, a new clip's poster is drawn in the browser: a placeholder stands in.
				$answer['added']['poster_at'] = Videos::posters_in_browser() && ! $answer['added']['duplicate'] ? Videos::POSTER_AT : null;
			}
		}

		return $answer;
	}

	/**
	 * The fields a file filled in, as the uploader is told them, so the screen it's on can show
	 * them. A position is told only to those who may see exact positions.
	 *
	 * @param array<string, mixed> $filled The fields, as Record_Files::add() gives them.
	 * @return array<string, mixed>
	 */
	private static function filled_as_told( array $filled ): array {
		$position = $filled['position'] ?? null;
		unset( $filled['position'] );
		if ( $position instanceof Position && current_user_can( Permissions::SEE_EXACT_POSITIONS ) ) {
			$filled['latitude']  = $position->latitude;
			$filled['longitude'] = $position->longitude;
		}

		return $filled;
	}

	/**
	 * What creel read from a file that has arrived, as the uploader is told it, so photo import
	 * can take it over what the browser read. A position is told only to those who may see exact
	 * positions; others are told only whether the file has one.
	 *
	 * @param File_Facts|null $facts  What creel read, or null if it read nothing.
	 * @param int             $length How long a video runs, in whole seconds, or 0.
	 * @return array<string, mixed> capture_moment, utc_offset, image_id, has_position, length, and
	 *                              latitude and longitude.
	 */
	private static function facts_as_told( ?File_Facts $facts, int $length ): array {
		$told = array(
			'capture_moment' => $facts->capture_moment ?? '',
			'utc_offset'     => $facts->utc_offset ?? '',
			'image_id'       => $facts->image_id ?? '',
			'has_position'   => null !== $facts?->position,
			'length'         => $length,
		);
		if ( $facts?->position && current_user_can( Permissions::SEE_EXACT_POSITIONS ) ) {
			$told['latitude']  = $facts->position->latitude;
			$told['longitude'] = $facts->position->longitude;
		}

		return $told;
	}

	/**
	 * A catch's or fishing session's title as stored, for the uploader to name the record a file
	 * went into.
	 *
	 * @param int $record The record's ID.
	 */
	private static function title_of( int $record ): string {
		return ( Catches::get( $record ) ?? Sessions::get( $record ) )?->title ?? '';
	}

	/**
	 * The catch or fishing session a request names, or 0 for a new draft catch.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return int|\WP_Error The record's ID or 0, or why the request names nothing it can upload to.
	 */
	private static function target( \WP_REST_Request $request ): int|\WP_Error {
		$record = (int) $request['record'];
		if ( $record && ! $request['new_catch'] && in_array( get_post_type( $record ), array( Catches::POST_TYPE, Sessions::POST_TYPE ), true ) ) {
			return $record;
		}
		if ( ! $record && $request['new_catch'] ) {
			return 0;
		}

		return new \WP_Error(
			'creel_upload_target',
			__( 'An upload joins one catch or fishing session (record), or a new draft catch (new_catch).', 'creel' ),
			array( 'status' => 400 )
		);
	}
}
