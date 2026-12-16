<?php
/**
 * Tests for the Like section.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Assets;
use Creel\Catches;

/**
 * The Like section is a ♥ button with a count, at the bottom of the catch and session layouts, just
 * before WordPress's comments, and the angler can place it in their theme's post layout too. The
 * page holds no count: its script loads the counts after the page (from the likes route), so a
 * page cache never freezes them, and shows the button once it has them.
 */
final class Like_Block_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->sign_in_as( 'administrator' );
	}

	public function test_a_catchs_page_has_a_like_button_just_before_its_comments_which_its_script_shows(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);

		wp_dequeue_script( Assets::LIKE );

		$page = $this->page_as_visitor( $catch_id );

		$section = $this->section( 'like', $page );
		$this->assertMatchesRegularExpression( '#^<div[^>]* hidden[ >]#', $section, 'The button should wait for its count.' );
		$this->assertStringContainsString( 'data-record-id="' . $catch_id . '"', $section );
		$this->assertStringContainsString( 'data-likes-route="' . rest_url( 'creel/v1/likes' ) . '"', $section );
		$this->assertMatchesRegularExpression( '#<button type="button"[^>]*aria-pressed="false"[^>]*>.*♥.*Like.*</button>#s', $section );
		$this->assertMatchesRegularExpression( '#wp-block-creel-like\b.*?</div>\s*<div[^>]*class="[^"]*wp-block-comments\b#s', $page, 'The Like section should come just before the comments.' );
		$this->assertTrue( wp_script_is( Assets::LIKE, 'enqueued' ), 'The page should load the script that shows the count.' );
	}

	public function test_a_sessions_page_has_a_like_button_just_before_its_comments(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );

		$page = $this->page_as_visitor( $session_id );

		$this->assertStringContainsString( 'data-record-id="' . $session_id . '"', $this->section( 'like', $page ) );
		$this->assertMatchesRegularExpression( '#wp-block-creel-like\b.*?</div>\s*<div[^>]*class="[^"]*wp-block-comments\b#s', $page );
	}

	public function test_placed_in_a_post_it_likes_the_post(): void {
		$post_id = self::factory()->post->create( array( 'post_content' => '<!-- wp:paragraph --><p>Spring recap.</p><!-- /wp:paragraph --><!-- wp:creel/like /-->' ) );

		$this->assertStringContainsString( 'data-record-id="' . $post_id . '"', $this->section( 'like', $this->page_as_visitor( $post_id ) ) );
	}

	public function test_it_prints_nothing_for_what_takes_no_likes_nor_in_feeds(): void {
		$like = '<!-- wp:creel/like /-->';
		$this->assertStringNotContainsString( 'wp-block-creel-like', $this->page_holding( $like ), 'A page takes no likes.' );

		$draft = Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
		$this->assertStringNotContainsString( 'wp-block-creel-like', $this->request_page( get_permalink( $draft ) )['html'], 'The owner\'s preview of a draft takes none.' );

		self::factory()->post->create(
			array(
				'post_title'   => 'Liked recap',
				'post_content' => '<!-- wp:paragraph --><p>Spring recap.</p><!-- /wp:paragraph -->' . $like,
			)
		);
		$feed = $this->request_feed( home_url( '/feed/' ) );
		$this->assertStringContainsString( 'Spring recap.', $feed, 'The check has to reach the post.' );
		$this->assertStringNotContainsString( 'creel-like', $feed, 'A feed reader runs no script.' );
	}

	public function test_an_editors_preview_shows_the_button(): void {
		$preview = $this->preview_block( 'creel/like' );

		$this->assertMatchesRegularExpression( '#<button type="button"[^>]*>.*♥.*Like.*</button>#s', $preview );
		$this->assertStringNotContainsString( ' hidden>', $preview );
	}
}
