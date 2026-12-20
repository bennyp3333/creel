<?php
/**
 * Tests for the Journal home pattern.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Patterns;
use Creel\Starting_Content;

/**
 * The Journal home pattern builds the angler's home page in one step: a landscape photo behind the
 * site title, their featured catches, their latest fishing sessions, and links to the Catches,
 * Sessions, Map and Stats pages.
 */
final class Journal_Home_Pattern_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->activate_fresh_journal();
		$this->sign_in_as( 'administrator' );
	}

	public function test_it_holds_a_landscape_photo_behind_the_site_title_featured_catches_the_latest_sessions_and_links(): void {
		$pattern = $this->pattern();
		$this->assertSame( 'Journal home', $pattern['title'] );
		$this->assertContains( 'core/post-content', $pattern['blockTypes'], 'It\'s offered as a new page starts.' );

		$blocks = $this->blocks_in( parse_blocks( $pattern['content'] ) );
		$names  = array_column( $blocks, 'blockName' );

		$cover = $blocks[ array_search( 'core/cover', $names, true ) ];
		$this->assertSame( '16/9', $cover['attrs']['style']['dimensions']['aspectRatio'], 'The photo is landscape.' );
		$this->assertSame( array( 'core/site-title' ), array_column( $this->blocks_in( $cover['innerBlocks'] ), 'blockName' ) );

		$catches = $blocks[ array_search( 'creel/catch-list', $names, true ) ];
		$this->assertSame( 'featured', $catches['attrs']['source'] );
		$this->assertSame( 'cards', $catches['attrs']['display'] ?? 'cards' );
		$this->assertSame( 8, $catches['attrs']['count'], 'Eight fill rows of 2 and 4.' );
		$this->assertSame( 4, $catches['attrs']['columns'] ?? 4 );

		$sessions = array_search( 'creel/session-list', $names, true );
		$this->assertSame( 'latest', $blocks[ $sessions ]['attrs']['source'] ?? 'latest' );
		$this->assertSame( 4, $blocks[ $sessions ]['attrs']['count'], 'The latest four fill a row.' );
		$this->assertSame( 4, $blocks[ $sessions ]['attrs']['columns'] ?? 4 );
		$this->assertStringContainsString( 'Latest fishing sessions', $blocks[ $sessions - 1 ]['innerHTML'], 'A heading says what they are.' );

		$this->assertSame(
			array(
				'Catches'  => get_permalink( Starting_Content::catches_page() ),
				'Sessions' => get_permalink( Starting_Content::sessions_page() ),
				'Map'      => get_permalink( Starting_Content::map_page() ),
				'Stats'    => get_permalink( Starting_Content::stats_page() ),
			),
			$this->links( $pattern['content'] )
		);
	}

	public function test_without_a_map_page_it_links_to_the_catches_sessions_and_stats_pages(): void {
		wp_trash_post( Starting_Content::map_page() );

		$links = $this->links( $this->pattern()['content'] );

		$this->assertSame( array( 'Catches', 'Sessions', 'Stats' ), array_keys( $links ) );
	}

	public function test_a_page_built_from_it_shows_visitors_the_site_title_featured_catches_and_latest_sessions(): void {
		update_option( 'blogname', 'Made-up Fishing Journal' );
		$featured   = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'featured'   => true,
			)
		);
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );

		$page = $this->page_holding( $this->pattern()['content'] );

		$this->assertMatchesRegularExpression( '#<div class="wp-block-cover[^"]*"[^>]*>.*Made-up Fishing Journal#s', $page );
		$this->assertStringContainsString( 'class="creel-catch-card-link" href="' . get_permalink( $featured ) . '"', $page );
		$this->assertStringContainsString( 'class="creel-session-card-link" href="' . get_permalink( $session_id ) . '"', $page );
	}

	/**
	 * The pattern as an editor asking for patterns gets it. WordPress reads its file once a
	 * request, so it's registered afresh, as a new request would find it.
	 *
	 * @return array<string, mixed> The pattern.
	 */
	private function pattern(): array {
		$this->assertTrue( WP_Block_Patterns_Registry::get_instance()->is_registered( 'creel/journal-home' ), 'creel should offer the pattern.' );
		Patterns::register();

		return WP_Block_Patterns_Registry::get_instance()->get_registered( 'creel/journal-home' );
	}

	/**
	 * Every block among some blocks, inner blocks included, in order.
	 *
	 * @param array<int, array<string, mixed>> $blocks The blocks, as parse_blocks() gives them.
	 * @return array<int, array<string, mixed>> The blocks with names.
	 */
	private function blocks_in( array $blocks ): array {
		$found = array();
		foreach ( $blocks as $block ) {
			if ( $block['blockName'] ) {
				$found[] = $block;
			}
			array_push( $found, ...$this->blocks_in( $block['innerBlocks'] ) );
		}

		return $found;
	}

	/**
	 * The pattern's links, by their words.
	 *
	 * @param string $content The pattern's block markup.
	 * @return array<string, string> Their addresses.
	 */
	private function links( string $content ): array {
		preg_match_all( '#<a class="wp-block-button__link wp-element-button" href="([^"]+)">([^<]+)</a>#', $content, $links, PREG_SET_ORDER );

		return array_combine( array_column( $links, 2 ), array_map( 'html_entity_decode', array_column( $links, 1 ) ) );
	}
}
