<?php
/**
 * Tests for the Sessions page.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Sessions;

/**
 * The Sessions page, /sessions/, lists the published fishing sessions as cards, the newest first,
 * and pages through them with Load more, a real link that works without JavaScript.
 */
final class Sessions_Page_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->sign_in_as( 'administrator' );
	}

	public function test_the_sessions_page_lists_the_latest_published_sessions_and_pages_with_load_more(): void {
		$sessions = array();
		for ( $day = 1; $day <= 13; $day++ ) {
			$sessions[] = $this->publish_session( array( 'local_date' => sprintf( '2026-06-%02d', $day ) ) );
		}
		Sessions::create( array( 'local_date' => '2026-06-20' ) );
		$newest_first = array_reverse( $sessions );
		$address      = get_post_type_archive_link( Sessions::POST_TYPE );
		$this->assertSame( home_url( '/sessions/' ), $address );

		$first = $this->page_at( $address );
		$this->assertMatchesRegularExpression( '#<h1[^>]*>Fishing sessions</h1>#', $first );
		$this->assertSame( array_slice( $newest_first, 0, 12 ), $this->listed( $first ) );
		$this->assertSame( $address . '?pages=2#creel-session-' . $sessions[0], $this->load_more( $first ), 'It goes to the first session it adds.' );

		$second = $this->page_at( $address . '?pages=2' );
		$this->assertSame( $newest_first, $this->listed( $second ), 'It shows the sessions before too.' );
		$this->assertStringContainsString( 'id="creel-session-' . $sessions[0] . '"', $second );
		$this->assertSame( '', $this->load_more( $second ), 'With every session shown, there\'s no Load more.' );

		$this->assertSame( array_slice( $newest_first, 0, 12 ), $this->listed( $this->page_at( $address . '?pages=many' ) ), 'An address of no page is the first.' );
	}

	public function test_a_session_list_with_load_more_pages_at_its_own_pages_address(): void {
		$older   = $this->publish_session( array( 'local_date' => '2026-06-01' ) );
		$middle  = $this->publish_session( array( 'local_date' => '2026-06-02' ) );
		$newer   = $this->publish_session( array( 'local_date' => '2026-06-03' ) );
		$page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:creel/session-list {"count":2,"loadMore":true} /--><!-- wp:creel/session-list {"count":2} /-->',
			)
		);
		$address = get_permalink( $page_id );

		$first = $this->page_at( $address );
		$this->assertSame( array( $newer, $middle, $newer, $middle ), $this->listed( $first ) );
		$this->assertSame( $address . '?pages=2#creel-session-' . $older, $this->load_more( $first ) );
		$this->assertSame( 1, substr_count( $first, 'Load more' ), 'A list without Load more shows just its few.' );

		$this->assertSame( array( $newer, $middle, $older, $newer, $middle ), $this->listed( $this->page_at( $address . '?pages=2' ) ) );
	}

	/**
	 * Where a page's Load more links to.
	 *
	 * @param string $html The page.
	 * @return string The address, or '' if there's no Load more.
	 */
	private function load_more( string $html ): string {
		return preg_match( '#<a class="creel-session-more-link" href="([^"]+)">Load more</a>#', $html, $link ) ? html_entity_decode( $link[1] ) : '';
	}

	/**
	 * A page of the site as a visitor gets it.
	 *
	 * @param string $address The page's address.
	 * @return string The page's HTML.
	 */
	private function page_at( string $address ): string {
		wp_set_current_user( 0 );
		$page = $this->request_page( $address );
		$this->assertSame( 200, $page['status'], "{$address} should be found." );

		return $page['html'];
	}

	/**
	 * The sessions a page's cards link to, in order.
	 *
	 * @param string $html The page.
	 * @return int[] The sessions' IDs.
	 */
	private function listed( string $html ): array {
		preg_match_all( '#class="creel-session-card-title"><a href="([^"]+)"#', $html, $links );

		return array_map( static fn( string $link ): int => url_to_postid( html_entity_decode( $link ) ), $links[1] );
	}
}
