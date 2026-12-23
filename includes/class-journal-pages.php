<?php
/**
 * Journal_Pages class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The journal's pages: the Catches, Sessions, Map, Gear and Stats pages. creel makes each once as an
 * ordinary Page (see Starting_Content), which the angler may rename, move, edit or delete. Whatever
 * they do, a page is found by what it holds: the first published Page holding its block in its
 * form is that page, so links to it follow it, and are left out when there's none.
 */
final class Journal_Pages {

	/**
	 * The Catches page: a Catch list of every catch with its filters shown.
	 */
	public const CATCHES = 'catches_page';

	/**
	 * The Sessions page: a Session list of the latest sessions with Load more.
	 */
	public const SESSIONS = 'sessions_page';

	/**
	 * The Map page: a Map of every catch.
	 */
	public const MAP = 'map_page';

	/**
	 * The Gear page: a Gear list.
	 */
	public const GEAR = 'gear_page';

	/**
	 * The Stats page: a Stats block with the visitor's choice of year.
	 */
	public const STATS = 'stats_page';

	/**
	 * How many Pages holding a page's block are looked through at a time.
	 */
	private const BATCH = 20;

	/**
	 * The pages found, by what they are, while the site's posts are as they were when found.
	 *
	 * @var array<string, int>
	 */
	private static array $found = array();

	/**
	 * When the site's posts last changed, as WordPress records it, when the pages were found.
	 *
	 * @var string
	 */
	private static string $found_as_of = '';

	/**
	 * The pages as creel makes them, in their Page Order, from 1, by what each is: its title,
	 * address, blocks and layout ('' for the theme's own); its label in Pages › All Pages; and the
	 * title and description of the page pattern that gets one back (see Patterns).
	 *
	 * @return array<string, array{title: string, slug: string, blocks: string, layout: string, label: string, pattern_title: string, pattern_about: string}>
	 */
	public static function pages(): array {
		return array(
			self::CATCHES  => array(
				'title'         => __( 'Catches', 'creel' ),
				'slug'          => 'catches',
				'blocks'        => '<!-- wp:creel/catch-list {"source":"all","count":24,"showFilters":true,"align":"wide"} /-->',
				'layout'        => '',
				'label'         => __( 'Catches Page', 'creel' ),
				'pattern_title' => __( 'Catches page', 'creel' ),
				'pattern_about' => __( 'Every published catch, which visitors filter by species, location, year, month, sun stage and moon phase, sort, and page through with Load more. A published page holding this list is the Catches page.', 'creel' ),
			),
			self::SESSIONS => array(
				'title'         => __( 'Sessions', 'creel' ),
				'slug'          => 'sessions',
				'blocks'        => '<!-- wp:creel/session-list {"count":12,"loadMore":true,"align":"wide"} /-->',
				'layout'        => '',
				'label'         => __( 'Sessions Page', 'creel' ),
				'pattern_title' => __( 'Sessions page', 'creel' ),
				'pattern_about' => __( 'Every published fishing session, the newest first, with Load more. A published page holding this list is the Sessions page.', 'creel' ),
			),
			self::MAP      => array(
				'title'         => __( 'Map', 'creel' ),
				'slug'          => 'map',
				'blocks'        => '<!-- wp:creel/map {"fillScreen":true,"align":"full"} /-->',
				'layout'        => Layouts::MAP_PAGE,
				'label'         => __( 'Map Page', 'creel' ),
				'pattern_title' => __( 'Map page', 'creel' ),
				'pattern_about' => __( 'A map of every published catch, with the Catches page\'s filters. A published page holding this map is the Map page: pick the Map page template for it, so the map fills the window.', 'creel' ),
			),
			self::GEAR     => array(
				'title'         => __( 'Gear', 'creel' ),
				'slug'          => 'gear',
				'blocks'        => '<!-- wp:creel/gear-list {"align":"wide"} /-->',
				'layout'        => '',
				'label'         => __( 'Gear Page', 'creel' ),
				'pattern_title' => __( 'Gear page', 'creel' ),
				'pattern_about' => __( 'All the gear you fish with and where to buy it. A published page holding this list is the Gear page.', 'creel' ),
			),
			self::STATS    => array(
				'title'         => __( 'Stats', 'creel' ),
				'slug'          => 'stats',
				'blocks'        => '<!-- wp:creel/stats {"align":"wide"} /-->',
				'layout'        => '',
				'label'         => __( 'Stats Page', 'creel' ),
				'pattern_title' => __( 'Stats page', 'creel' ),
				'pattern_about' => __( 'Your published catches counted, for all time or the year a visitor picks: catches, species, fishing sessions and days fished. A published page holding these stats, with the visitor\'s choice of year, is the Stats page.', 'creel' ),
			),
		);
	}

	/**
	 * Finds one of the pages: the first published Page, the oldest first, holding its block in its
	 * form, at any depth.
	 *
	 * @param string $page What it is, such as Journal_Pages::CATCHES.
	 * @return int The Page's ID, or 0 if there's no such Page.
	 */
	public static function find( string $page ): int {
		$as_of = wp_cache_get_last_changed( 'posts' );
		if ( $as_of !== self::$found_as_of ) {
			self::$found       = array();
			self::$found_as_of = $as_of;
		}
		if ( ! isset( self::$found[ $page ] ) ) {
			self::$found[ $page ] = self::look_for( $page );
		}

		return self::$found[ $page ];
	}

	/**
	 * One of the pages' address.
	 *
	 * @param string $page What it is, such as Journal_Pages::CATCHES.
	 * @return string The address, or '' if there's no such page.
	 */
	public static function address( string $page ): string {
		$page_id = self::find( $page );

		return $page_id ? (string) get_permalink( $page_id ) : '';
	}

	/**
	 * Whether the page being drawn is one of the pages.
	 *
	 * @param string $page What it is, such as Journal_Pages::MAP.
	 */
	public static function is_current( string $page ): bool {
		$page_id = self::find( $page );

		return $page_id && is_page() && get_queried_object_id() === $page_id;
	}

	/**
	 * Labels the pages found in Pages › All Pages as WordPress labels its own special pages, such as
	 * "— Catches Page". Hooked to display_post_states.
	 *
	 * @param array<string, string> $states The labels.
	 * @param \WP_Post              $post   The post.
	 * @return array<string, string> The labels.
	 */
	public static function add_states( array $states, \WP_Post $post ): array {
		if ( 'page' !== $post->post_type ) {
			return $states;
		}
		foreach ( self::pages() as $page => $as_made ) {
			if ( self::find( $page ) === $post->ID ) {
				$states[ 'creel_' . $page ] = $as_made['label'];
			}
		}

		return $states;
	}

	/**
	 * Finds one of the pages afresh (see find()).
	 *
	 * @param string $page What it is.
	 * @return int The Page's ID, or 0.
	 */
	private static function look_for( string $page ): int {
		$block = self::block_of( $page );
		if ( '' === $block ) {
			return 0;
		}
		// Pages holding the block in another form, such as Journal home's featured catches, may be
		// many, so they're looked through a batch at a time.
		for ( $batch = 1; ; ++$batch ) {
			$pages = get_posts(
				array(
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'posts_per_page' => self::BATCH,
					'paged'          => $batch,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					's'              => '<!-- wp:' . $block,
					'sentence'       => true,
					'search_columns' => array( 'post_content' ),
				)
			);
			foreach ( $pages as $found ) {
				if ( self::holds( $page, $block, parse_blocks( $found->post_content ) ) ) {
					return $found->ID;
				}
			}
			if ( count( $pages ) < self::BATCH ) {
				return 0;
			}
		}
	}

	/**
	 * Whether some blocks hold one of the pages' block in its form, at any depth.
	 *
	 * @param string                           $page   What the page is.
	 * @param string                           $name   Its block's name (see block_of()).
	 * @param array<int, array<string, mixed>> $blocks The blocks, as parse_blocks() gives them.
	 */
	private static function holds( string $page, string $name, array $blocks ): bool {
		foreach ( $blocks as $block ) {
			if ( $name === $block['blockName'] && self::in_form( $page, (array) $block['attrs'] ) ) {
				return true;
			}
			if ( self::holds( $page, $name, $block['innerBlocks'] ?? array() ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The block one of the pages holds.
	 *
	 * @param string $page What the page is.
	 * @return string The block's name, or '' for no page creel knows.
	 */
	private static function block_of( string $page ): string {
		return match ( $page ) {
			self::CATCHES  => 'creel/catch-list',
			self::SESSIONS => 'creel/session-list',
			self::MAP      => 'creel/map',
			self::GEAR     => 'creel/gear-list',
			self::STATS    => 'creel/stats',
			default        => '',
		};
	}

	/**
	 * Whether a page's block is in the page's form: a Catch list of every catch with its filters
	 * shown, a Session list of the latest sessions with Load more, a Map of every catch, any Gear
	 * list, or a Stats block with the visitor's choice of year. Missing settings are the blocks'
	 * defaults.
	 *
	 * @param string               $page  What the page is.
	 * @param array<string, mixed> $attrs The block's settings.
	 */
	private static function in_form( string $page, array $attrs ): bool {
		return match ( $page ) {
			self::CATCHES  => 'all' === ( $attrs['source'] ?? 'featured' ) && ! empty( $attrs['showFilters'] ),
			self::SESSIONS => 'chosen' !== ( $attrs['source'] ?? 'latest' ) && ! empty( $attrs['loadMore'] ) && (int) ( $attrs['count'] ?? 3 ) > 0,
			self::MAP      => 'all' === ( $attrs['source'] ?? 'all' ),
			self::STATS    => 0 === Blocks::stats_year( $attrs ),
			default        => true,
		};
	}
}
