<?php
/**
 * Like_Routes class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * creel's public likes routes, which the Like button's script asks (src/like.js):
 * GET /wp-json/creel/v1/likes?ids=… gives the counts of published catches, fishing sessions and
 * posts, sent as uncacheable; POST /wp-json/creel/v1/likes/<id> likes one, and DELETE unlikes it,
 * each answering with the new count.
 *
 * Unlike creel's other routes, they answer anyone, with no sign-in and no nonce, as a visitor
 * likes without an account. They read records only through Public_View, so they refuse anything
 * visitors can't see, and they store only the count (see Likes). Likes and unlikes count against
 * their IP address's allowance (Like_Allowance), so past about 30 a minute they're refused with
 * 429; the counts are never limited.
 */
final class Like_Routes {

	/**
	 * The most counts asked for at once: more than a page shows.
	 */
	private const MOST_IDS = 100;

	/**
	 * The counts route, in creel's namespace; a record's like route adds its ID.
	 */
	private const ROUTE = '/likes';

	/**
	 * Whether its routes answer only creel's editors (see Output_Context): no, every visitor's
	 * browser asks them.
	 */
	public const EDITORS_ONLY = false;

	/**
	 * Headers no cache keeps an answer by, as counts change with every like. WordPress's own
	 * no-cache headers (wp_get_nocache_headers()) say no-store only to signed-in users.
	 */
	private const UNCACHEABLE = array(
		'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0, private',
		'Expires'       => 'Wed, 11 Jan 1984 05:00:00 GMT',
	);

	/**
	 * Registers the routes. Hooked to rest_api_init.
	 */
	public static function register(): void {
		register_rest_route(
			Upload_Routes::REST_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'counts' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'ids' => array(
						'description' => __( 'The catches, fishing sessions and posts whose counts are wanted, by ID, separated by commas.', 'creel' ),
						'type'        => 'array',
						'items'       => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'minItems'    => 1,
						'maxItems'    => self::MOST_IDS,
						'required'    => true,
					),
				),
			)
		);
		register_rest_route(
			Upload_Routes::REST_NAMESPACE,
			self::ROUTE . '/(?P<id>\d+)',
			array(
				'args' => array(
					'id' => array(
						'description' => __( 'The published catch, fishing session or post.', 'creel' ),
						'type'        => 'integer',
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( self::class, 'like' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( self::class, 'unlike' ),
					'permission_callback' => '__return_true',
				),
			)
		);
	}

	/**
	 * The counts route's address, where the Like section's script asks.
	 */
	public static function address(): string {
		return rest_url( Upload_Routes::REST_NAMESPACE . self::ROUTE );
	}

	/**
	 * Answers with the count of each record asked for, by ID, leaving out those that don't take
	 * likes, such as one unpublished since the page was made. Sent as uncacheable, so a page cache
	 * that keeps the page never freezes its counts.
	 *
	 * @param \WP_REST_Request $request The request.
	 */
	public static function counts( \WP_REST_Request $request ): \WP_REST_Response {
		$counts = array();
		foreach ( array_map( 'intval', (array) $request['ids'] ) as $record_id ) {
			$count = Public_View::likes( $record_id );
			if ( null !== $count ) {
				$counts[ $record_id ] = $count;
			}
		}

		return self::answer( $counts );
	}

	/**
	 * Likes a record, and answers with its new count.
	 *
	 * @param \WP_REST_Request $request The request.
	 */
	public static function like( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( ! self::take_from_allowance() ) {
			return self::too_many();
		}
		$record_id = (int) $request['id'];
		if ( null === Public_View::likes( $record_id ) ) {
			return self::not_found();
		}

		return self::answer( array( 'count' => Likes::add( $record_id ) ) );
	}

	/**
	 * Unlikes a record, and answers with its new count.
	 *
	 * @param \WP_REST_Request $request The request.
	 */
	public static function unlike( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( ! self::take_from_allowance() ) {
			return self::too_many();
		}
		$record_id = (int) $request['id'];
		if ( null === Public_View::likes( $record_id ) ) {
			return self::not_found();
		}

		return self::answer( array( 'count' => Likes::remove( $record_id ) ) );
	}

	/**
	 * An answer no cache keeps.
	 *
	 * @param array<mixed> $data What to send.
	 */
	private static function answer( array $data ): \WP_REST_Response {
		return new \WP_REST_Response( $data, 200, self::UNCACHEABLE );
	}

	/**
	 * Takes a like or unlike from the allowance of the IP address the request came from: the
	 * connection's own (REMOTE_ADDR), never a forwarded header, which visitors can forge. Behind a
	 * proxy that hides visitors' IP addresses, they share one allowance rather than none. It's
	 * counted by the moment PHP says the request came in.
	 *
	 * @return bool Whether the IP address had one left.
	 */
	private static function take_from_allowance(): bool {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$now = isset( $_SERVER['REQUEST_TIME'] ) ? (int) $_SERVER['REQUEST_TIME'] : time();

		return Like_Allowance::take( $ip, $now );
	}

	/**
	 * The refusal past an IP address's allowance. The Like button says the same words, its page's,
	 * beside it.
	 */
	private static function too_many(): \WP_REST_Response {
		$refusal = rest_convert_error_to_response(
			new \WP_Error( 'creel_too_many_likes', __( 'Too many likes from here. Try again in a minute.', 'creel' ), array( 'status' => 429 ) )
		);
		$refusal->set_headers( array( 'Retry-After' => (string) MINUTE_IN_SECONDS ) + self::UNCACHEABLE );

		return $refusal;
	}

	/**
	 * The refusal for a record that doesn't take likes.
	 */
	private static function not_found(): \WP_Error {
		return new \WP_Error( 'rest_post_invalid_id', __( 'Only published catches, fishing sessions and posts take likes.', 'creel' ), array( 'status' => 404 ) );
	}
}
