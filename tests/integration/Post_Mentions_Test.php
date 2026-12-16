<?php
/**
 * Tests for mentions and the Posts section.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Mentions;
use Creel\Privacy_Rules;
use Creel\Sessions;

/**
 * When a post is saved, creel works out which catches and fishing sessions it mentions: those a
 * Catch list, Map or Session list in it has chosen, the session a Catch list or Map in it is set
 * to, and those its text links to. The Posts section of a catch's or session's page lists the
 * published posts that mention it, newest first, by title and date, and a catch's lists those
 * that mention its session too.
 */
final class Post_Mentions_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		update_option( 'date_format', 'F j, Y' );
		$this->sign_in_as( 'administrator' );
	}

	public function test_a_post_whose_catch_list_has_a_catch_chosen_is_listed_on_the_catchs_page_by_title_and_date(): void {
		$catch_id = $this->a_catch();
		$post_id  = $this->write_post(
			'Spring recap',
			$this->block(
				'catch-list',
				array(
					'source'   => 'chosen',
					'catchIds' => array( $catch_id ),
				)
			),
			'2026-06-20 09:00:00'
		);

		$section = $this->section( 'posts', $this->page_of( $catch_id ) );

		$this->assertStringContainsString( '<a href="' . get_permalink( $post_id ) . '">Spring recap</a>', $section );
		$this->assertStringContainsString( '<time datetime="2026-06-20">June 20, 2026</time>', $section );
	}

	public function test_a_post_with_no_title_is_listed_as_no_title(): void {
		$catch_id = $this->a_catch();
		$this->write_post(
			'',
			$this->block(
				'catch-list',
				array(
					'source'   => 'chosen',
					'catchIds' => array( $catch_id ),
				)
			)
		);

		$this->assertSame( array( '(no title)' ), $this->listed_on( $catch_id ) );
	}

	public function test_a_post_whose_map_has_a_catch_chosen_is_listed_on_the_catchs_page_even_inside_another_block(): void {
		$catch_id = $this->a_catch();
		$this->write_post(
			'Where they bit',
			'<!-- wp:group --><div class="wp-block-group">' . $this->block(
				'map',
				array(
					'source'   => 'chosen',
					'catchIds' => array( $catch_id ),
				)
			) . '</div><!-- /wp:group -->'
		);

		$this->assertSame( array( 'Where they bit' ), $this->listed_on( $catch_id ) );
	}

	public function test_a_post_whose_session_list_has_a_session_chosen_is_listed_on_the_sessions_page(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$other      = $this->publish_session( array( 'local_date' => '2026-06-15' ) );
		$this->write_post(
			'Two good mornings',
			$this->block(
				'session-list',
				array(
					'source'     => 'chosen',
					'sessionIds' => array( $other, $session_id ),
				)
			)
		);

		$this->assertSame( array( 'Two good mornings' ), $this->listed_on( $session_id ) );
		$this->assertSame( array( 'Two good mornings' ), $this->listed_on( $other ) );
	}

	public function test_a_post_whose_catch_list_or_map_is_set_to_a_session_is_listed_on_the_sessions_page(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$this->write_post(
			'The catches of a morning',
			$this->block(
				'catch-list',
				array(
					'source'    => 'session',
					'sessionId' => $session_id,
				)
			),
			'2026-06-20 09:00:00'
		);
		$this->write_post(
			'The map of a morning',
			$this->block(
				'map',
				array(
					'source'    => 'session',
					'sessionId' => $session_id,
				)
			),
			'2026-06-21 09:00:00'
		);

		$this->assertSame( array( 'The map of a morning', 'The catches of a morning' ), $this->listed_on( $session_id ) );
	}

	public function test_a_post_whose_text_links_to_a_catchs_or_sessions_page_is_listed_on_it(): void {
		$catch_id   = $this->a_catch();
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$elsewhere  = $this->a_catch( array( 'local_date' => '2026-06-15' ) );
		$this->write_post(
			'Linked up',
			'<!-- wp:paragraph --><p>The <a href="' . esc_url( get_permalink( $catch_id ) ) . '#photos">big one</a> came on <a href="' . esc_url( wp_make_link_relative( get_permalink( $session_id ) ) ) . '">a foggy morning</a>.</p><!-- /wp:paragraph -->'
				. '<!-- wp:paragraph --><p>More at <a href="https://fishing.example/catches/walleye-2026-06-15/">another site</a> and <a href="' . esc_url( home_url( '/about/' ) ) . '">about me</a>.</p><!-- /wp:paragraph -->'
		);

		$this->assertSame( array( 'Linked up' ), $this->listed_on( $catch_id ), 'An absolute address with an anchor.' );
		$this->assertSame( array( 'Linked up' ), $this->listed_on( $session_id ), 'An address on this site, without its host.' );
		$this->assertSame( array(), $this->listed_on( $elsewhere ), 'Another site\'s address mentions nothing here.' );
	}

	public function test_featured_species_location_and_every_catch_sources_mention_nothing(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$catch_id   = $this->a_catch(
			array(
				'location' => 'Breakwater Light',
				'featured' => true,
				'session'  => $session_id,
			)
		);
		$catch      = Catches::get( $catch_id );
		$blocks     = array();
		foreach ( array( 'catch-list', 'map' ) as $name ) {
			$blocks[] = $this->block( $name );
			$blocks[] = $this->block( $name, array( 'source' => 'featured' ) );
			$blocks[] = $this->block( $name, array( 'source' => 'all' ) );
			$blocks[] = $this->block(
				$name,
				array(
					'source'    => 'species',
					'speciesId' => $catch->species->term_id,
				)
			);
			$blocks[] = $this->block(
				$name,
				array(
					'source'     => 'location',
					'locationId' => $catch->location->term_id,
				)
			);
			// Set to the session whose page it's on, or to chosen catches with none chosen.
			$blocks[] = $this->block( $name, array( 'source' => 'session' ) );
			$blocks[] = $this->block( $name, array( 'source' => 'chosen' ) );
			// A source changed from chosen catches keeps them, but no longer shows them.
			$blocks[] = $this->block(
				$name,
				array(
					'source'    => 'featured',
					'catchIds'  => array( $catch_id ),
					'sessionId' => $session_id,
				)
			);
		}
		$blocks[] = $this->block( 'session-list' );
		$blocks[] = $this->block(
			'session-list',
			array(
				'count'      => 0,
				'sessionIds' => array( $session_id ),
			)
		);
		$post_id  = $this->write_post( 'Everything at once', implode( '', $blocks ) );

		$this->assertSame( array(), Mentions::of_post( $post_id ) );
		$this->assertSame( array(), $this->listed_on( $catch_id ) );
		$this->assertSame( array(), $this->listed_on( $session_id ) );
	}

	public function test_only_published_posts_are_listed_newest_first(): void {
		$catch_id = $this->a_catch();
		$chosen   = $this->block(
			'catch-list',
			array(
				'source'   => 'chosen',
				'catchIds' => array( $catch_id ),
			)
		);
		$this->write_post( 'Early season', $chosen, '2026-05-01 09:00:00' );
		$this->write_post( 'Late season', $chosen, '2026-09-01 09:00:00' );
		$this->write_post( 'Midsummer', $chosen, '2026-07-01 09:00:00' );
		$this->write_post( 'Still a draft', $chosen, '2026-08-01 09:00:00', 'draft' );
		$this->write_post( 'Waiting for review', $chosen, '2026-08-01 09:00:00', 'pending' );
		$this->write_post( 'Only for me', $chosen, '2026-08-01 09:00:00', 'private' );
		$this->write_post( 'Coming soon', $chosen, '2099-08-01 09:00:00', 'future' );
		wp_trash_post( $this->write_post( 'Thrown away', $chosen, '2026-08-01 09:00:00' ) );

		$this->assertSame( array( 'Late season', 'Midsummer', 'Early season' ), $this->listed_on( $catch_id ) );
	}

	public function test_a_catch_lists_the_posts_that_mention_it_or_its_session_once_each(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$catch_id   = $this->a_catch( array( 'session' => $session_id ) );
		$this->write_post(
			'About the fish',
			$this->block(
				'catch-list',
				array(
					'source'   => 'chosen',
					'catchIds' => array( $catch_id ),
				)
			),
			'2026-06-20 09:00:00'
		);
		$this->write_post(
			'About the morning',
			$this->block(
				'session-list',
				array(
					'source'     => 'chosen',
					'sessionIds' => array( $session_id ),
				)
			),
			'2026-06-21 09:00:00'
		);
		$this->write_post(
			'About both',
			$this->block(
				'map',
				array(
					'source'    => 'session',
					'sessionId' => $session_id,
				)
			) . $this->block(
				'catch-list',
				array(
					'source'   => 'chosen',
					'catchIds' => array( $catch_id ),
				)
			),
			'2026-06-22 09:00:00'
		);

		$this->assertSame( array( 'About both', 'About the morning', 'About the fish' ), $this->listed_on( $catch_id ) );
		$this->assertSame( array( 'About both', 'About the morning' ), $this->listed_on( $session_id ), 'A session doesn\'t list the posts about its catches.' );
	}

	public function test_a_hidden_catch_doesnt_list_the_posts_that_mention_its_session(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$hidden     = $this->a_catch(
			array(
				'session'       => $session_id,
				'privacy_level' => Privacy_Rules::HIDDEN,
			)
		);
		$this->write_post(
			'About the morning',
			$this->block(
				'session-list',
				array(
					'source'     => 'chosen',
					'sessionIds' => array( $session_id ),
				)
			)
		);
		$this->write_post(
			'About the secret fish',
			$this->block(
				'catch-list',
				array(
					'source'   => 'chosen',
					'catchIds' => array( $hidden ),
				)
			)
		);

		$this->assertSame( array( 'About the secret fish' ), $this->listed_on( $hidden ), 'A Hidden catch keeps its session to itself.' );
	}

	public function test_a_catch_doesnt_list_the_posts_that_mention_its_unpublished_session(): void {
		$session_id = Sessions::create( array( 'local_date' => '2026-06-14' ) );
		$catch_id   = $this->a_catch( array( 'session' => $session_id ) );
		$this->write_post(
			'About the morning',
			$this->block(
				'map',
				array(
					'source'    => 'session',
					'sessionId' => $session_id,
				)
			)
		);

		$this->assertSame( array(), $this->listed_on( $catch_id ) );
	}

	public function test_a_post_saved_again_mentions_only_what_it_holds_then(): void {
		$first   = $this->a_catch();
		$second  = $this->a_catch( array( 'local_date' => '2026-06-15' ) );
		$post_id = $this->write_post(
			'Changing my mind',
			$this->block(
				'catch-list',
				array(
					'source'   => 'chosen',
					'catchIds' => array( $first ),
				)
			)
		);

		$saved = $this->rest(
			'POST',
			'/wp/v2/posts/' . $post_id,
			array(
				'content' => $this->block(
					'catch-list',
					array(
						'source'   => 'chosen',
						'catchIds' => array( $second ),
					)
				),
			)
		);
		$this->assertSame( 200, $saved->get_status(), $this->refusal( $saved ) );

		$this->assertSame( array( $second ), Mentions::of_post( $post_id ) );
		$this->assertSame( array(), $this->listed_on( $first ) );
		$this->assertSame( array( 'Changing my mind' ), $this->listed_on( $second ) );
	}

	public function test_species_and_location_pages_list_no_posts(): void {
		$catch_id = $this->a_catch( array( 'location' => 'Breakwater Light' ) );
		$this->write_post(
			'About the fish',
			$this->block(
				'catch-list',
				array(
					'source'   => 'chosen',
					'catchIds' => array( $catch_id ),
				)
			)
		);
		$catch = Catches::get( $catch_id );
		wp_set_current_user( 0 );

		foreach ( array( get_term_link( $catch->species ), get_term_link( $catch->location ) ) as $address ) {
			$page = $this->request_page( $address );
			$this->assertSame( 200, $page['status'] );
			$this->assertStringContainsString( get_the_title( $catch_id ), $page['html'], 'The page lists the catch.' );
			$this->assertStringNotContainsString( 'About the fish', $page['html'], $address );
		}
	}

	public function test_the_site_editors_preview_shows_what_goes_where(): void {
		$preview = $this->preview_block( 'creel/posts' );

		$this->assertStringContainsString( '<h2>Posts</h2>', $preview );
		$this->assertStringContainsString( 'The published posts that mention the catch or session', $preview );
	}

	/**
	 * Publishes a catch, a walleye unless the fields say otherwise.
	 *
	 * @param array<string, mixed> $fields Its fields, as Catches::create() takes them.
	 * @return int The catch's ID.
	 */
	private function a_catch( array $fields = array() ): int {
		return $this->publish_catch(
			$fields + array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
	}

	/**
	 * Writes a post as the signed-in user, as the block editor saves it.
	 *
	 * @param string $title   The post's title.
	 * @param string $content Its block markup.
	 * @param string $date    When it's dated, in the site's time zone.
	 * @param string $status  publish, draft, private, future or pending.
	 * @return int The post's ID.
	 */
	private function write_post( string $title, string $content, string $date = '2026-07-01 09:00:00', string $status = 'publish' ): int {
		$saved = $this->rest(
			'POST',
			'/wp/v2/posts',
			array(
				'title'   => $title,
				'content' => $content,
				'date'    => str_replace( ' ', 'T', $date ),
				'status'  => $status,
			)
		);
		$this->assertSame( 201, $saved->get_status(), $this->refusal( $saved ) );

		return $saved->get_data()['id'];
	}

	/**
	 * One of creel's blocks, as the block editor saves it in a post.
	 *
	 * @param string               $name       The block's name without creel/, such as catch-list.
	 * @param array<string, mixed> $attributes Its settings.
	 */
	private function block( string $name, array $attributes = array() ): string {
		return '<!-- wp:creel/' . $name . ( $attributes ? ' ' . wp_json_encode( $attributes ) : '' ) . ' /-->';
	}

	/**
	 * The posts a catch's or session's page lists in its Posts section, as a visitor gets it.
	 *
	 * @param int $record_id The catch or session.
	 * @return string[] The posts' titles, in order, or none when the page has no Posts section.
	 */
	private function listed_on( int $record_id ): array {
		$page = $this->page_of( $record_id );
		if ( ! str_contains( $page, 'wp-block-creel-posts' ) ) {
			return array();
		}
		preg_match_all( '#<li><a href="[^"]*">([^<]*)</a>#', $this->section( 'posts', $page ), $titles );

		return array_map( static fn( string $title ): string => html_entity_decode( $title, ENT_QUOTES ), $titles[1] );
	}

	/**
	 * A catch's or session's page, as a visitor gets it.
	 *
	 * @param int $record_id The catch or session.
	 * @return string The page's HTML.
	 */
	private function page_of( int $record_id ): string {
		$user = get_current_user_id();
		wp_set_current_user( 0 );
		$page = $this->request_page( get_permalink( $record_id ) );
		wp_set_current_user( $user );
		$this->assertSame( 200, $page['status'] );

		return $page['html'];
	}
}
