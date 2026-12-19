<?php
/**
 * Tests for the feed's dates: when each fishing session or catch was first published.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\First_Published;
use Creel\Sessions;

/**
 * A fishing session or catch takes its place in the main feed when it's first published, so a
 * newsletter tool sending what's new since its last email never skips one fished days before. It
 * keeps that moment for good, so unpublishing and publishing it again sends nothing twice. One
 * first published more than 30 days after it was fished is back-filled: on the site, never in the
 * feed. WordPress's own date for it stays when it was fished.
 *
 * The records here are made up, with no positions.
 */
final class Feed_Dates_Test extends Journal_Test_Case {

	public function test_first_publishing_sets_a_records_first_published_moment_and_publishing_again_keeps_it(): void {
		$this->sign_in_as( 'editor' );
		$session_id = Sessions::create( array( 'local_date' => '2026-12-11' ) );
		$catch_id   = Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-12-11',
			)
		);
		$this->assertIsInt( $session_id );
		$this->assertIsInt( $catch_id );
		$this->assertNull( First_Published::of( $session_id ), 'A draft has never been published.' );
		$this->assertNull( $this->catch_route( $catch_id )['first_published'], 'The catch editor gets none.' );

		$before = time();
		$this->assertTrue( Sessions::publish( $session_id ) );
		$this->assertTrue( Catches::publish( $catch_id ) );
		$after     = time();
		$published = array(
			'session' => First_Published::of( $session_id ),
			'catch'   => First_Published::of( $catch_id ),
		);
		foreach ( $published as $record => $moment ) {
			$this->assertInstanceOf( DateTimeImmutable::class, $moment, "The {$record} was first published." );
			$this->assertGreaterThanOrEqual( $before, $moment->getTimestamp(), "The {$record} was first published as it was published." );
			$this->assertLessThanOrEqual( $after, $moment->getTimestamp() );
		}
		$this->assertSame( $published['catch']->format( DATE_ATOM ), $this->catch_route( $catch_id )['first_published'], 'The catch editor gets it too.' );
		foreach ( array( $session_id, $catch_id ) as $record_id ) {
			$this->assertSame( '2026-12-11', wp_date( 'Y-m-d', get_post_timestamp( $record_id ) ), 'WordPress\'s date stays when it was fished.' );
		}

		// Unpublished and published again later, as the editors do.
		$this->wait_for_the_next_second();
		foreach ( array( "/wp/v2/sessions/{$session_id}", "/wp/v2/catches/{$catch_id}" ) as $route ) {
			$this->assertSame( 200, $this->rest( 'POST', $route, array( 'status' => 'draft' ) )->get_status() );
			$this->assertSame( 200, $this->rest( 'POST', $route, array( 'status' => 'publish' ) )->get_status() );
		}
		$this->assertSame( 'publish', get_post_status( $session_id ) );
		$this->assertSame( 'publish', get_post_status( $catch_id ) );
		$this->assertEquals( $published['session'], First_Published::of( $session_id ), 'Publishing again keeps the moment, so nothing goes out twice.' );
		$this->assertEquals( $published['catch'], First_Published::of( $catch_id ) );
	}

	public function test_the_main_feed_places_and_dates_a_session_when_it_was_first_published_among_posts_by_their_dates(): void {
		self::factory()->post->create(
			array(
				'post_title' => 'Ice-out plans',
				'post_date'  => wp_date( 'Y-m-d H:i:s', strtotime( '-2 days' ) ),
			)
		);
		$session_id = $this->publish_session(
			array(
				'local_date' => wp_date( 'Y-m-d', strtotime( '-5 days' ) ),
				'start_time' => '06:00',
				'location'   => 'Breakwater Light',
			)
		);
		// Published after the session, a second later or in the same second: the later added goes
		// first among items of the same moment.
		self::factory()->post->create( array( 'post_title' => 'A new reel' ) );
		$first_published = First_Published::of( $session_id );

		$items = $this->main_feed_items();
		$this->assertSame( array( 'A new reel', get_the_title( $session_id ), 'Ice-out plans' ), array_column( $items, 'title' ), 'Fished before the older post but published after it, the session comes before it, and after the post published since.' );
		$this->assertSame( $first_published->format( 'D, d M Y H:i:s +0000' ), $items[1]['date'], 'It\'s dated when it was first published, not when it was fished.' );

		$atom = simplexml_load_string( $this->request_feed( home_url( '/feed/atom/' ) ) );
		$this->assertSame( $first_published->format( 'Y-m-d\TH:i:s\Z' ), (string) $atom->entry[1]->published, 'Atom dates it so too.' );
		$rdf = $this->request_feed( home_url( '/feed/rdf/' ) );
		$this->assertStringContainsString( '<dc:date>' . $first_published->format( 'Y-m-d\TH:i:s\Z' ) . '</dc:date>', $rdf, 'And RDF.' );
		$this->assertSame( wp_date( 'Y-m-d', strtotime( '-5 days' ) ) . ' 06:00', wp_date( 'Y-m-d H:i', get_post_timestamp( $session_id ) ), 'WordPress\'s date stays when it was fished, so the site\'s lists sort as they did.' );
	}

	public function test_a_session_first_published_more_than_30_days_after_it_was_fished_is_back_filled_and_stays_out_of_the_feed(): void {
		$within = $this->publish_session( $this->fished( '-30 days +1 hour' ) + array( 'location' => 'Breakwater Light' ) );
		$past   = $this->publish_session( $this->fished( '-30 days -1 hour' ) + array( 'location' => 'Mill Pond' ) );

		$this->assertSame( array( get_the_title( $within ) ), array_column( $this->main_feed_items(), 'title' ), 'First published an hour short of 30 days after it was fished, a session goes out; an hour past, it doesn\'t.' );
		$this->assertSame( 'publish', get_post_status( $past ), 'The back-filled session is on the site.' );
		$this->assertNotNull( First_Published::of( $past ) );
	}

	/**
	 * A session's date and start, so long ago.
	 *
	 * @param string $ago How long ago it started, as strtotime() reads it, such as -30 days.
	 * @return array<string, string> Its local_date and start_time.
	 */
	private function fished( string $ago ): array {
		$start = (int) strtotime( $ago );

		return array(
			'local_date' => wp_date( 'Y-m-d', $start ),
			'start_time' => wp_date( 'H:i', $start ),
		);
	}

	/**
	 * A catch as the catch editor reads it.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return array<string, mixed> The catches route's answer.
	 */
	private function catch_route( int $catch_id ): array {
		$response = $this->rest( 'GET', "/wp/v2/catches/{$catch_id}", array( 'context' => 'edit' ) );
		$this->assertSame( 200, $response->get_status() );

		return $response->get_data();
	}
}
