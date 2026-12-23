<?php
/**
 * Tests for the journal's pages: the Catches, Sessions, Map, Gear and Stats pages.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Sessions;
use Creel\Starting_Content;

/**
 * creel makes the Catches, Sessions, Map, Gear and Stats pages once, as ordinary Pages after the angler's
 * own in any menu that lists Pages. After that, any published Page holding the same block in the
 * same form is that page, and links to it follow it, or are left out when there's none.
 */
final class Journal_Pages_Test extends Journal_Test_Case {

	public function test_activation_makes_the_five_pages_which_a_page_list_shows_after_the_anglers_own(): void {
		$about = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'About me',
			)
		);

		$this->activate_fresh_journal();

		$this->assertSame(
			array(
				'About me' => get_permalink( $about ),
				'Catches'  => home_url( '/catches/' ),
				'Sessions' => home_url( '/sessions/' ),
				'Map'      => home_url( '/map/' ),
				'Gear'     => home_url( '/gear/' ),
				'Stats'    => home_url( '/stats/' ),
			),
			$this->page_list()
		);
		$this->assertSame(
			array(
				'Catches'  => 1,
				'Sessions' => 2,
				'Map'      => 3,
				'Gear'     => 4,
				'Stats'    => 5,
			),
			array_map( static fn( int $page_id ): int => (int) get_post_field( 'menu_order', $page_id ), $this->made_pages() ),
			'Their Page Order puts them in that order.'
		);
		$this->sign_in_as( 'administrator' );
		$catch_id   = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$catches    = $this->page_as_visitor( Starting_Content::catches_page() );
		$this->assertTrue( str_contains( $catches, 'class="creel-catch-filters"' ) && str_contains( $catches, 'href="' . get_permalink( $catch_id ) . '"' ), 'The Catches page shows every catch, with its filters.' );
		$this->assertTrue( str_contains( $this->page_as_visitor( Starting_Content::sessions_page() ), 'href="' . get_permalink( $session_id ) . '"' ), 'The Sessions page shows every session.' );
		$this->assertStringContainsString( '<select name="year">', $this->page_as_visitor( Starting_Content::stats_page() ), 'The Stats page counts them, with its year drop-down.' );
	}

	public function test_a_site_that_made_some_pages_before_gets_only_the_others_and_none_is_made_twice_or_again(): void {
		$this->activate_fresh_journal();
		$made = $this->made_pages();
		// A site whose older creel made only the Map and Gear pages, and whose angler deleted the Gear page.
		wp_delete_post( $made['Catches'], true );
		wp_delete_post( $made['Sessions'], true );
		wp_delete_post( $made['Gear'], true );
		wp_delete_post( $made['Stats'], true );
		update_option(
			Starting_Content::OPTION,
			array(
				'gear_types' => true,
				'gear_page'  => $made['Gear'],
				'map_page'   => $made['Map'],
			)
		);

		do_action( 'activate_' . plugin_basename( CREEL_FILE ), false );
		do_action( 'activate_' . plugin_basename( CREEL_FILE ), false );

		$this->assertSame(
			array(
				'Catches'  => 1,
				'Sessions' => 1,
				'Map'      => 1,
				'Gear'     => 0,
				'Stats'    => 1,
			),
			array_map( fn( string $title ): int => count( $this->pages_titled( $title ) ), array_combine( array_keys( $made ), array_keys( $made ) ) )
		);
		$this->assertSame( $made['Map'], Starting_Content::map_page(), 'The Map page made before is kept.' );
		$this->assertSame( 'publish', get_post_status( Starting_Content::catches_page() ) );
		$this->assertSame( 'publish', get_post_status( Starting_Content::sessions_page() ) );
	}

	public function test_all_pages_labels_the_pages_found_whichever_pages_hold_them(): void {
		$this->activate_fresh_journal();
		$made = $this->made_pages();
		$this->assertSame(
			array(
				$made['Catches']  => array( 'Catches Page' ),
				$made['Sessions'] => array( 'Sessions Page' ),
				$made['Map']      => array( 'Map Page' ),
				$made['Gear']     => array( 'Gear Page' ),
				$made['Stats']    => array( 'Stats Page' ),
			),
			$this->labels( $made )
		);

		// The angler trashes creel's Catches and Sessions pages and makes their own, the blocks in a
		// group; a Catch list of featured catches, a Session list without Load more and a draft don't count.
		wp_trash_post( $made['Catches'] );
		wp_trash_post( $made['Sessions'] );
		$not_them = array(
			$this->page( 'Featured', '<!-- wp:creel/catch-list {"source":"featured","showFilters":true} /-->' ),
			$this->page( 'Latest', '<!-- wp:creel/session-list {"count":3} /-->' ),
			$this->page( 'Draft', '<!-- wp:creel/catch-list {"source":"all","showFilters":true} /--><!-- wp:creel/session-list {"loadMore":true} /-->', 'draft' ),
		);
		$catches  = $this->page( 'Our catches', '<!-- wp:group --><div class="wp-block-group"><!-- wp:creel/catch-list {"source":"all","showFilters":true} /--></div><!-- /wp:group -->' );
		$sessions = $this->page( 'Our trips', '<!-- wp:creel/session-list {"loadMore":true} /-->' );
		$this->page( 'Catches again', '<!-- wp:creel/catch-list {"source":"all","showFilters":true} /-->' );

		$labels = $this->labels( array( $catches, $sessions, ...$not_them ) );
		$this->assertSame( array( 'Catches Page' ), $labels[ $catches ] );
		$this->assertSame( array( 'Sessions Page' ), $labels[ $sessions ] );
		$this->assertSame( array( array(), array(), array( 'Draft' ) ), array_values( array_intersect_key( $labels, array_flip( $not_them ) ) ), 'Only the first Page found is that page.' );

		// A Stats block fixed to one year, as in a season recap, isn't the Stats page; one with the
		// visitor's choice is, at any width (creel's own is Wide), in any group.
		wp_trash_post( $made['Stats'] );
		$recap = $this->page( '2026 recap', '<!-- wp:creel/stats {"year":"2026"} /-->' );
		$stats = $this->page( 'Our numbers', '<!-- wp:group --><div class="wp-block-group"><!-- wp:creel/stats {"year":"","align":"full"} /--></div><!-- /wp:group -->' );

		$labels = $this->labels( array( $recap, $stats ) );
		$this->assertSame( array( array(), array( 'Stats Page' ) ), array( $labels[ $recap ], $labels[ $stats ] ) );
	}

	public function test_a_page_is_found_behind_many_older_pages_holding_its_block_in_another_form(): void {
		for ( $page = 1; $page <= 25; $page++ ) {
			$this->page( "Featured {$page}", '<!-- wp:creel/catch-list {"source":"featured"} /--><!-- wp:creel/session-list /-->' );
		}

		$this->activate_fresh_journal();

		$this->assertSame( array( home_url( '/catches/' ), home_url( '/sessions/' ) ), array_slice( array_values( $this->journal_home_links() ), 0, 2 ) );
	}

	public function test_the_map_and_journal_home_link_to_the_catches_and_sessions_pages_found_or_leave_the_links_out(): void {
		$this->activate_fresh_journal();
		$this->sign_in_as( 'administrator' );
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'position'   => new Creel\Position( 12.3451357, -45.6781357 ),
			)
		);
		$walleye_map = $this->page( 'Walleye map', '<!-- wp:creel/map {"source":"species","speciesId":' . Creel\Species::named( 'Walleye' ) . '} /-->' );
		wp_update_post(
			array(
				'ID'        => Starting_Content::catches_page(),
				'post_name' => 'our-catches',
			)
		);
		wp_update_post(
			array(
				'ID'        => Starting_Content::sessions_page(),
				'post_name' => 'our-trips',
			)
		);

		$this->assertSame( home_url( '/our-catches/?species=walleye' ), $this->map_data( $this->page_as_visitor( $walleye_map ) )['list'], 'A popup\'s "See all N in the list" opens the Catches page.' );
		$this->assertSame( array( home_url( '/our-catches/' ), home_url( '/our-trips/' ), home_url( '/map/' ), home_url( '/stats/' ) ), array_values( $this->journal_home_links() ) );

		wp_trash_post( Starting_Content::catches_page() );
		wp_trash_post( Starting_Content::sessions_page() );

		$this->assertSame( '', $this->map_data( $this->page_as_visitor( $walleye_map ) )['list'], 'With no Catches page, a popup has no "See all N in the list".' );
		$map_page = $this->page_as_visitor( Starting_Content::map_page() );
		$this->assertTrue( str_contains( $map_page, 'Filter the map' ) && ! str_contains( $map_page, 'creel-map-list-link' ), 'Nor has the Map page\'s filters "List them".' );
		$this->assertSame( array( 'Map', 'Stats' ), array_keys( $this->journal_home_links() ), 'Journal home links to the pages there are.' );
	}

	public function test_records_keep_their_addresses_whatever_the_pages_addresses(): void {
		$this->activate_fresh_journal();
		$this->sign_in_as( 'administrator' );
		$catch_id   = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$this->assertSame( home_url( '/catches/walleye-2026-06-14/' ), get_permalink( $catch_id ) );
		$this->assertSame( home_url( '/sessions/2026-06-14/' ), get_permalink( $session_id ) );
		$this->assertFalse( get_post_type_archive_link( Catches::POST_TYPE ), 'Catches have no list of their own.' );
		$this->assertFalse( get_post_type_archive_link( Sessions::POST_TYPE ), 'Nor have sessions.' );
		$this->assertSame( array( 200, 200, 200, 200 ), $this->statuses( '/catches/', '/catches/walleye-2026-06-14/', '/sessions/', '/sessions/2026-06-14/' ) );

		foreach ( array(
			Starting_Content::catches_page()  => 'our-catches',
			Starting_Content::sessions_page() => 'our-trips',
		) as $page_id => $slug ) {
			wp_update_post(
				array(
					'ID'        => $page_id,
					'post_name' => $slug,
				)
			);
		}

		$this->assertSame( home_url( '/catches/walleye-2026-06-14/' ), get_permalink( $catch_id ) );
		$this->assertSame( home_url( '/sessions/2026-06-14/' ), get_permalink( $session_id ) );
		$this->assertSame( array( 200, 200, 200, 200 ), $this->statuses( '/our-catches/', '/catches/walleye-2026-06-14/', '/our-trips/', '/sessions/2026-06-14/' ) );
	}

	public function test_add_new_pages_choose_a_pattern_window_offers_each_page_as_creel_makes_it(): void {
		$this->sign_in_as( 'administrator' );
		$patterns = array_column( $this->rest( 'GET', '/wp/v2/block-patterns/patterns' )->get_data(), null, 'name' );

		$offered = array();
		foreach ( array( 'creel/catches-page', 'creel/sessions-page', 'creel/map-page', 'creel/gear-page', 'creel/stats-page' ) as $name ) {
			$this->assertArrayHasKey( $name, $patterns );
			$this->assertContains( 'core/post-content', $patterns[ $name ]['block_types'], "{$name} is offered as a new page starts." );
			$this->assertContains( 'page', $patterns[ $name ]['post_types'] ?? array( 'page' ), "{$name} is offered for pages." );
			$offered[ $patterns[ $name ]['title'] ] = $patterns[ $name ]['content'];
		}
		$this->assertSame(
			array(
				'Catches page'  => '<!-- wp:creel/catch-list {"source":"all","count":24,"showFilters":true,"align":"wide"} /-->',
				'Sessions page' => '<!-- wp:creel/session-list {"count":12,"loadMore":true,"align":"wide"} /-->',
				'Map page'      => '<!-- wp:creel/map {"fillScreen":true,"align":"full"} /-->',
				'Gear page'     => '<!-- wp:creel/gear-list {"align":"wide"} /-->',
				'Stats page'    => '<!-- wp:creel/stats {"align":"wide"} /-->',
			),
			$offered
		);
	}

	public function test_the_lists_follow_the_themes_page_look_with_no_layouts_of_their_own(): void {
		$layouts = array_column( get_block_templates(), 'slug' );

		$this->assertContains( 'single-creel_catch', $layouts, 'creel\'s layouts are offered.' );
		$this->assertSame( array(), array_values( array_intersect( array( 'archive-creel_catch', 'archive-creel_session' ), $layouts ) ) );
	}

	/**
	 * The Pages a Page List block shows a visitor, in order.
	 *
	 * @return array<string, string> Their addresses, by their titles.
	 */
	private function page_list(): array {
		wp_set_current_user( 0 );
		preg_match_all( '#<a class="wp-block-pages-list__item__link[^"]*" href="([^"]+)"[^>]*>([^<]+)</a>#', do_blocks( '<!-- wp:page-list /-->' ), $links, PREG_SET_ORDER );

		return array_combine( array_column( $links, 2 ), array_column( $links, 1 ) );
	}

	/**
	 * Adds a Page, as the angler does.
	 *
	 * @param string $title  Its title.
	 * @param string $blocks Its blocks.
	 * @param string $status Its status.
	 * @return int The Page's ID.
	 */
	private function page( string $title, string $blocks, string $status = 'publish' ): int {
		return self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => $title,
				'post_content' => $blocks,
				'post_status'  => $status,
			)
		);
	}

	/**
	 * The labels Pages › All Pages shows after some pages' titles, such as "— Catches Page".
	 *
	 * @param int[] $page_ids The pages.
	 * @return array<int, string[]> Their labels, by their IDs.
	 */
	private function labels( array $page_ids ): array {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		set_current_screen( 'edit-page' );
		$server                 = $_SERVER;
		$_SERVER['REQUEST_URI'] = '/wp-admin/edit.php?post_type=page';
		$_SERVER['PHP_SELF']    = '/wp-admin/edit.php';
		$_GET                   = array(
			'post_type'   => 'page',
			'post_status' => 'all',
		);
		$_REQUEST               = $_GET;
		try {
			$table = _get_list_table( 'WP_Posts_List_Table', array( 'screen' => get_current_screen() ) );
			$table->prepare_items();
			ob_start();
			$table->display();
			$list = (string) ob_get_clean();
		} finally {
			$_SERVER  = $server; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- Put back as it was.
			$_GET     = array();
			$_REQUEST = array();
		}

		$labels = array();
		foreach ( $page_ids as $page_id ) {
			$this->assertSame( 1, preg_match( '#<tr id="post-' . $page_id . '".*?</tr>#s', $list, $row ), "All Pages should list page {$page_id}." );
			preg_match_all( '#<span class=[\'"]post-state[\'"]>([^<]+)</span>#', $row[0], $states );
			$labels[ $page_id ] = $states[1];
		}

		return $labels;
	}

	/**
	 * The links Journal home's pattern holds, as an editor asking for patterns gets it.
	 *
	 * @return array<string, string> Their addresses, by their words.
	 */
	private function journal_home_links(): array {
		Creel\Patterns::register();
		$content = WP_Block_Patterns_Registry::get_instance()->get_registered( 'creel/journal-home' )['content'];
		preg_match_all( '#<a class="wp-block-button__link wp-element-button" href="([^"]+)">([^<]+)</a>#', $content, $links, PREG_SET_ORDER );

		return array_combine( array_column( $links, 2 ), array_map( 'html_entity_decode', array_column( $links, 1 ) ) );
	}

	/**
	 * Whether some addresses answer a visitor.
	 *
	 * @param string ...$paths The addresses' paths.
	 * @return int[] Their statuses, in order.
	 */
	private function statuses( string ...$paths ): array {
		wp_set_current_user( 0 );

		return array_map( fn( string $path ): int => $this->request_page( home_url( $path ) )['status'], $paths );
	}

	/**
	 * The pages of a title, in any status.
	 *
	 * @param string $title The title.
	 * @return WP_Post[] The pages.
	 */
	private function pages_titled( string $title ): array {
		return get_posts(
			array(
				'post_type'   => 'page',
				'post_status' => array( 'publish', 'draft', 'trash' ),
				'title'       => $title,
				'numberposts' => -1,
			)
		);
	}

	/**
	 * The pages creel has made, by their titles as creel made them.
	 *
	 * @return array<string, int> Their IDs.
	 */
	private function made_pages(): array {
		return array(
			'Catches'  => Starting_Content::catches_page(),
			'Sessions' => Starting_Content::sessions_page(),
			'Map'      => Starting_Content::map_page(),
			'Gear'     => Starting_Content::gear_page(),
			'Stats'    => Starting_Content::stats_page(),
		);
	}
}
