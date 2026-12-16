<?php
/**
 * Mentions class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The mentions data layer: which catches and fishing sessions each post mentions, worked out when
 * the post is saved and stored with it, so a catch's or session's page can list the posts that
 * mention it.
 *
 * A post mentions a catch or session when a Catch list or Map in it has the catch chosen, a
 * Session list in it has the session chosen, a Catch list or Map in it is set to the session, or
 * its text links to the catch's or session's page. A featured, species, location or every-catch
 * source mentions nothing: what it shows changes without the post.
 */
final class Mentions {

	/**
	 * The post type whose posts mention catches and sessions: WordPress's own posts.
	 */
	public const POST_TYPE = 'post';

	/**
	 * The meta key holding a post's mentions, one row per catch or session it mentions.
	 */
	private const META_KEY = '_creel_mentions';

	/**
	 * The blocks that show catches from a source, which mention the catches they have chosen or
	 * the session they're set to.
	 */
	private const CATCH_BLOCKS = array( 'creel/catch-list', 'creel/map' );

	/**
	 * Registers the meta key holding posts' mentions. Hooked to init.
	 */
	public static function register(): void {
		// Registered to declare it (ADR 0001), and kept out of REST meta: only this class reads and
		// writes it.
		register_post_meta(
			self::POST_TYPE,
			self::META_KEY,
			array(
				'type'         => 'integer',
				'single'       => false,
				'show_in_rest' => false,
			)
		);
	}

	/**
	 * Works out which catches and sessions a post mentions, and stores them with it, in place of
	 * what it mentioned before. Hooked to save_post_post, so it runs however the post is saved.
	 *
	 * @param int      $post_id The post's ID.
	 * @param \WP_Post $post    The post as saved.
	 */
	public static function work_out( int $post_id, \WP_Post $post ): void {
		delete_post_meta( $post_id, self::META_KEY );
		foreach ( self::in_content( $post->post_content ) as $record_id ) {
			add_post_meta( $post_id, self::META_KEY, $record_id );
		}
	}

	/**
	 * The catches and sessions a post mentions, as worked out when it was last saved.
	 *
	 * @param int $post_id The post's ID.
	 * @return int[] Their IDs, lowest first.
	 */
	public static function of_post( int $post_id ): array {
		$mentioned = array_map( 'intval', get_post_meta( $post_id, self::META_KEY, false ) );
		sort( $mentioned );

		return $mentioned;
	}

	/**
	 * The published posts that mention any of some catches and sessions, the newest first.
	 *
	 * @param int[] $record_ids The catches' and sessions' IDs.
	 * @return int[] The posts' IDs, each once.
	 */
	public static function published_posts_mentioning( array $record_ids ): array {
		if ( ! $record_ids ) {
			return array();
		}

		$post_ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'orderby'        => array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One catch's or session's posts.
				'meta_query'     => array(
					array(
						'key'     => self::META_KEY,
						'value'   => array_map( 'intval', $record_ids ),
						'compare' => 'IN',
					),
				),
			)
		);

		return array_values( array_unique( array_map( 'intval', $post_ids ) ) );
	}

	/**
	 * The catches and sessions a post's content mentions, through its blocks and its links.
	 *
	 * @param string $content The post's content.
	 * @return int[] Their IDs, each once, lowest first.
	 */
	private static function in_content( string $content ): array {
		// 0, for a link to no post, would be read as the global post.
		$mentioned = array_filter(
			array_unique( array_filter( array( ...self::in_blocks( parse_blocks( $content ) ), ...self::linked_records( $content ) ) ) ),
			static fn( int $record_id ): bool => in_array( get_post_type( $record_id ), array( Catches::POST_TYPE, Sessions::POST_TYPE ), true )
		);
		sort( $mentioned );

		return $mentioned;
	}

	/**
	 * The catches and sessions some blocks mention, the blocks inside them included.
	 *
	 * @param array<int, array<string, mixed>> $blocks The blocks, as parse_blocks() gives them.
	 * @return int[] Their IDs.
	 */
	private static function in_blocks( array $blocks ): array {
		$mentioned = array();
		foreach ( $blocks as $block ) {
			array_push(
				$mentioned,
				...self::in_block( (string) $block['blockName'], (array) $block['attrs'] ),
				...self::in_blocks( (array) $block['innerBlocks'] )
			);
		}

		return $mentioned;
	}

	/**
	 * The catches and sessions one block mentions by its settings.
	 *
	 * @param string               $name       The block's name, such as creel/catch-list.
	 * @param array<string, mixed> $attributes Its settings, as saved: a default isn't saved.
	 * @return int[] Their IDs.
	 */
	private static function in_block( string $name, array $attributes ): array {
		$source = (string) ( $attributes['source'] ?? '' );
		if ( in_array( $name, self::CATCH_BLOCKS, true ) && 'chosen' === $source ) {
			return self::record_ids_in( $attributes['catchIds'] ?? array() );
		}
		if ( in_array( $name, self::CATCH_BLOCKS, true ) && 'session' === $source ) {
			return self::record_ids_in( array( $attributes['sessionId'] ?? 0 ) );
		}
		if ( 'creel/session-list' === $name && 'chosen' === $source ) {
			return self::record_ids_in( $attributes['sessionIds'] ?? array() );
		}

		return array();
	}

	/**
	 * The records a content's links lead to: any post whose page a link's address is, on this site.
	 *
	 * @param string $content The content.
	 * @return int[] Their IDs.
	 */
	private static function linked_records( string $content ): array {
		$links  = new \WP_HTML_Tag_Processor( $content );
		$linked = array();
		while ( $links->next_tag( 'A' ) ) {
			$address = $links->get_attribute( 'href' );
			if ( is_string( $address ) && '' !== trim( $address ) ) {
				$linked[] = url_to_postid( \WP_Http::make_absolute_url( trim( $address ), home_url( '/' ) ) );
			}
		}

		return $linked;
	}

	/**
	 * The IDs a block setting holds, leaving out anything that isn't one, such as 0 for none.
	 *
	 * @param mixed $setting The setting: a list of IDs.
	 * @return int[] The IDs.
	 */
	private static function record_ids_in( mixed $setting ): array {
		return array_values( array_filter( array_map( 'intval', array_filter( (array) $setting, 'is_numeric' ) ) ) );
	}
}
