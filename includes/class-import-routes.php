<?php
/**
 * Import_Routes class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Photo import's routes (/wp-json/creel/v1/import/...), which its Groups step fixes catches
 * through: merge, split, move and delete, each one step that keeps photo order, covers, times
 * and positions right (see Catches::move_files()), and the fishing sessions it makes or adds the
 * catches to as the angler moves on to Fill in; and what Fill in fills in on a catch as it opens.
 *
 * They answer only creel's editors, signed in with WordPress's REST nonce.
 */
final class Import_Routes {

	/**
	 * Whether its routes answer only creel's editors (see Output_Context).
	 */
	public const EDITORS_ONLY = true;

	/**
	 * Registers the routes. Hooked to rest_api_init.
	 */
	public static function register(): void {
		$files = array(
			'description' => __( 'The files, by their attachment IDs, each a file of a catch.', 'creel' ),
			'type'        => 'array',
			'required'    => true,
			'minItems'    => 1,
			'maxItems'    => 1000,
			'items'       => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
		);
		$catch = static fn( string $description ): array => array(
			'description' => $description,
			'type'        => 'integer',
			'required'    => true,
			'minimum'     => 1,
		);

		register_rest_route(
			Upload_Routes::REST_NAMESPACE,
			'/import/merge',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'merge' ),
				'permission_callback' => array( self::class, 'may_fix' ),
				'args'                => array(
					'catch' => $catch( __( 'The catch that stays.', 'creel' ) ),
					'from'  => $catch( __( 'The catch merged into it, which is deleted.', 'creel' ) ),
				),
			)
		);

		register_rest_route(
			Upload_Routes::REST_NAMESPACE,
			'/import/split',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'split' ),
				'permission_callback' => array( self::class, 'may_fix' ),
				'args'                => array( 'files' => $files ),
			)
		);

		register_rest_route(
			Upload_Routes::REST_NAMESPACE,
			'/import/move',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'move' ),
				'permission_callback' => array( self::class, 'may_fix' ),
				'args'                => array(
					'files' => $files,
					'catch' => $catch( __( 'The catch the files join.', 'creel' ) ),
				),
			)
		);

		register_rest_route(
			Upload_Routes::REST_NAMESPACE,
			'/import/delete',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'delete' ),
				'permission_callback' => array( self::class, 'may_fix' ),
				'args'                => array( 'files' => $files ),
			)
		);

		$catches = array(
			'type'     => 'array',
			'maxItems' => 1000,
			'items'    => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
		);
		register_rest_route(
			Upload_Routes::REST_NAMESPACE,
			'/import/sessions',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( self::class, 'sessions_on' ),
					'permission_callback' => array( self::class, 'may_link_sessions' ),
					'args'                => array(
						'dates' => array(
							'description' => __( 'The days the upload\'s catches were made on, as YYYY-MM-DD.', 'creel' ),
							'type'        => 'array',
							'required'    => true,
							'minItems'    => 1,
							'maxItems'    => 1000,
							'items'       => array(
								'type'    => 'string',
								'pattern' => '^\d{4}-\d{2}-\d{2}$',
							),
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( self::class, 'link_sessions' ),
					'permission_callback' => array( self::class, 'may_link_sessions' ),
					'args'                => array(
						'sessions' => array(
							'description' => __( 'The sessions shown: each an existing session\'s ID, or 0 for a new one, and the catches it holds.', 'creel' ),
							'type'        => 'array',
							'default'     => array(),
							'maxItems'    => 1000,
							'items'       => array(
								'type'       => 'object',
								'properties' => array(
									'session' => array(
										'type'     => 'integer',
										'required' => true,
										'minimum'  => 0,
									),
									'catches' => array( 'required' => true ) + $catches,
								),
							),
						),
						'none'     => array(
							'description' => __( 'The catches shown in no session.', 'creel' ),
							'default'     => array(),
						) + $catches,
					),
				),
			)
		);

		register_rest_route(
			Upload_Routes::REST_NAMESPACE,
			'/import/prefill',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'prefill' ),
				'permission_callback' => array( self::class, 'may_fix' ),
				'args'                => array(
					'catch' => $catch( __( 'The catch Fill in opens.', 'creel' ) ),
				),
			)
		);
	}

	/**
	 * Whether the signed-in user may find and link fishing sessions for an import's catches: one
	 * of creel's editors of catches and sessions.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return true|\WP_Error
	 */
	public static function may_link_sessions( \WP_REST_Request $request ): true|\WP_Error {
		if ( ! Permissions::is_editor_of( Catches::POST_TYPE ) || ! Permissions::is_editor_of( Sessions::POST_TYPE ) ) {
			return new \WP_Error(
				'rest_forbidden',
				__( 'Only the journal\'s editors can put photo import\'s catches into fishing sessions.', 'creel' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		$named = array_map( 'intval', (array) $request['none'] );
		foreach ( (array) $request['sessions'] as $entry ) {
			$named = array( ...$named, (int) ( $entry['session'] ?? 0 ), ...array_map( 'intval', (array) ( $entry['catches'] ?? array() ) ) );
		}
		foreach ( array_filter( $named ) as $post_id ) {
			if ( get_post( $post_id ) && ! current_user_can( 'edit_post', $post_id ) ) {
				return new \WP_Error( 'rest_forbidden', __( 'You can\'t change this catch or fishing session.', 'creel' ), array( 'status' => 403 ) );
			}
		}

		return true;
	}

	/**
	 * The fishing sessions on the days given, outside the Trash, by day and start, for Groups to
	 * offer each day's.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return array{sessions: array<int, array<string, mixed>>} Each session's id, title,
	 *         local_date, start_time and end_time.
	 */
	public static function sessions_on( \WP_REST_Request $request ): array {
		$dates = array_values( array_unique( $request['dates'] ) );
		sort( $dates );
		$found = array();
		foreach ( Sessions::dated_between( reset( $dates ), end( $dates ) ) as $session_id ) {
			$fields = Sessions::get( $session_id );
			if ( $fields && in_array( $fields->local_date, $dates, true ) ) {
				$found[] = array(
					'id'         => $session_id,
					'title'      => $fields->title,
					'local_date' => $fields->local_date,
					'start_time' => $fields->start_time,
					'end_time'   => $fields->end_time,
				);
			}
		}
		usort( $found, static fn( array $a, array $b ): int => array( $a['local_date'], $a['start_time'], $a['id'] ) <=> array( $b['local_date'], $b['start_time'], $b['id'] ) );

		return array( 'sessions' => $found );
	}

	/**
	 * Creates and links the fishing sessions Groups shows, as the angler moves on to Fill in: each
	 * new one takes its date and times from its catches, and an existing one widens to them (see
	 * Sessions::add_catches()). Catches shown in no session leave theirs first, so they don't widen it.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return array{sessions: int[]}|\WP_Error Each session's ID, in the order given, or why one
	 *                                          couldn't be made.
	 */
	public static function link_sessions( \WP_REST_Request $request ): array|\WP_Error {
		foreach ( $request['none'] as $catch_id ) {
			if ( Catches::get( $catch_id )?->session ) {
				$left = Catches::update( $catch_id, array( 'session' => 0 ) );
				if ( is_wp_error( $left ) ) {
					return $left;
				}
			}
		}

		$linked = array();
		foreach ( $request['sessions'] as $entry ) {
			$session_id = (int) ( $entry['session'] ?? 0 );
			$catches    = array_map( 'intval', $entry['catches'] ?? array() );
			$made       = $session_id ? Sessions::add_catches( $session_id, $catches ) : Sessions::group( $catches );
			if ( is_wp_error( $made ) ) {
				return $made;
			}
			$linked[] = $session_id ? $session_id : $made;
		}

		return array( 'sessions' => $linked );
	}

	/**
	 * Whether the signed-in user may fix the catches a request names, and those of its files: one
	 * of creel's editors who may edit each of them.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return true|\WP_Error
	 */
	public static function may_fix( \WP_REST_Request $request ): true|\WP_Error {
		if ( ! Permissions::is_editor_of( Catches::POST_TYPE ) ) {
			return new \WP_Error(
				'rest_forbidden',
				__( 'Only the journal\'s editors can fix photo import\'s catches.', 'creel' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		$named = array(
			(int) $request['catch'],
			(int) $request['from'],
			...array_map( static fn( int $file ): int => Record_Files::record_of( $file, Catches::POST_TYPE ), array_map( 'intval', (array) $request['files'] ) ),
		);
		foreach ( array_filter( $named ) as $catch_id ) {
			if ( Catches::POST_TYPE === get_post_type( $catch_id ) && ! current_user_can( 'edit_post', $catch_id ) ) {
				return new \WP_Error( 'rest_forbidden', __( 'You can\'t change this catch.', 'creel' ), array( 'status' => 403 ) );
			}
		}

		return true;
	}

	/**
	 * Merges a catch into another.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return array{catch: int, deleted: int[]}|\WP_Error The catch that stays and the catches
	 *                                                     deleted, or why they couldn't be merged.
	 */
	public static function merge( \WP_REST_Request $request ): array|\WP_Error {
		return self::answer( $request['catch'], Catches::merge( $request['catch'], $request['from'] ) );
	}

	/**
	 * Splits files off their catches into a new draft catch.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return array{catch: int, deleted: int[]}|\WP_Error The new catch and the catches deleted, or
	 *                                                     why the files couldn't be split off.
	 */
	public static function split( \WP_REST_Request $request ): array|\WP_Error {
		return Catches::split_off( $request['files'] );
	}

	/**
	 * Moves files from their catches into another.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return array{catch: int, deleted: int[]}|\WP_Error The catch they joined and the catches
	 *                                                     deleted, or why they couldn't be moved.
	 */
	public static function move( \WP_REST_Request $request ): array|\WP_Error {
		return self::answer( $request['catch'], Catches::move_files( $request['files'], $request['catch'] ) );
	}

	/**
	 * Deletes files for good from their catches.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return array{deleted: int[]}|\WP_Error The catches deleted, or why the files couldn't be.
	 */
	public static function delete( \WP_REST_Request $request ): array|\WP_Error {
		$deleted = Catches::remove_files( $request['files'] );

		return is_wp_error( $deleted ) ? $deleted : array( 'deleted' => $deleted );
	}

	/**
	 * What Fill in fills in on a catch as it opens, without a tap: the gear carried over from its
	 * fishing session's previous catch, if it holds none (see Gear_Carry_Over::carried_over()); the
	 * gear each combo used earlier in the session comes back with when the angler picks it (see
	 * Gear_Carry_Over::recalled_by_combo()); and, if it has no location, the suggested location (see
	 * Locations::suggestion()), found from its position for those who may see exact positions, as on
	 * the catch's edit screen. Fill in saves the catch before it opens the next, so a location named
	 * on one catch is suggested for the nearby catches after it.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return array{gear: array<string, int|int[]>|null, recalled: array<int, array<string, int|int[]>>, location: array{id: int, name: string, distance: float|null}|null}|\WP_Error
	 *         The gear by field, each combo's gear, and the location with its distance in metres
	 *         (null for the session's), or why there's none.
	 */
	public static function prefill( \WP_REST_Request $request ): array|\WP_Error {
		$catch_id = (int) $request['catch'];
		$fields   = Catches::get( $catch_id );
		if ( ! $fields ) {
			return Catches::no_such_catch();
		}

		$session_id = $fields->session;
		$carried    = $session_id && $fields->gear->is_empty() ? Gear_Carry_Over::carried_over( $session_id, $catch_id ) : null;
		$recalled   = $session_id ? Gear_Carry_Over::recalled_by_combo( $session_id, $catch_id ) : array();
		$position   = current_user_can( Permissions::SEE_EXACT_POSITIONS ) ? Catches::position( $catch_id ) : null;
		$suggested  = null === $fields->location ? Locations::suggestion( $position, $session_id ) : null;

		return array(
			'gear'     => $carried && ! $carried->is_empty() ? $carried->fields() : null,
			'recalled' => array_values( array_map( static fn( Catch_Gear $gear ): array => $gear->fields(), $recalled ) ),
			'location' => $suggested ? Locations::described( $suggested ) : null,
		);
	}

	/**
	 * A group fix's answer: the catch the files are in and the catches it deleted.
	 *
	 * @param int             $catch_id The catch.
	 * @param int[]|\WP_Error $deleted  The catches deleted, or why the fix failed.
	 * @return array{catch: int, deleted: int[]}|\WP_Error
	 */
	private static function answer( int $catch_id, array|\WP_Error $deleted ): array|\WP_Error {
		return is_wp_error( $deleted ) ? $deleted : array(
			'catch'   => $catch_id,
			'deleted' => $deleted,
		);
	}
}
