<?php
/**
 * Tests for the likes routes.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Gear;
use Creel\Sessions;

/**
 * Visitors like and unlike published catches, fishing sessions and posts through creel's public
 * likes routes, with no sign-in and no nonce, and a page's script loads their counts. creel stores
 * only each count, never who liked.
 */
final class Likes_Routes_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->sign_in_as( 'administrator' );
	}

	public function tear_down(): void {
		// WordPress's test case resets the visitor's address, but not their browser.
		unset( $_SERVER['HTTP_USER_AGENT'] );
		parent::tear_down();
	}

	public function test_a_visitor_likes_a_published_catch_and_gets_the_new_count(): void {
		$catch_id = $this->a_catch();
		wp_set_current_user( 0 );

		$liked = $this->rest( 'POST', "/creel/v1/likes/{$catch_id}" );

		$this->assertSame( 200, $liked->get_status(), $this->refusal( $liked ) );
		$this->assertSame( array( 'count' => 1 ), $liked->get_data() );
	}

	public function test_a_visitor_unlikes_and_gets_the_new_count_never_below_none(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		wp_set_current_user( 0 );
		$this->rest( 'POST', "/creel/v1/likes/{$session_id}" );
		$this->rest( 'POST', "/creel/v1/likes/{$session_id}" );

		$unliked = $this->rest( 'DELETE', "/creel/v1/likes/{$session_id}" );

		$this->assertSame( 200, $unliked->get_status(), $this->refusal( $unliked ) );
		$this->assertSame( array( 'count' => 1 ), $unliked->get_data() );
		$this->rest( 'DELETE', "/creel/v1/likes/{$session_id}" );
		$this->assertSame( array( 'count' => 0 ), $this->rest( 'DELETE', "/creel/v1/likes/{$session_id}" )->get_data() );
	}

	public function test_a_published_post_takes_likes(): void {
		$post_id = self::factory()->post->create();
		wp_set_current_user( 0 );

		$this->assertSame( array( 'count' => 1 ), $this->rest( 'POST', "/creel/v1/likes/{$post_id}" )->get_data() );
		$this->assertSame( array( 'count' => 0 ), $this->rest( 'DELETE', "/creel/v1/likes/{$post_id}" )->get_data() );
	}

	public function test_only_published_catches_sessions_and_posts_take_likes(): void {
		$refused = $this->what_visitors_cant_like();
		wp_set_current_user( 0 );

		foreach ( $refused as $what => $record_id ) {
			$meta = get_post_meta( $record_id );
			foreach ( array( 'POST', 'DELETE' ) as $method ) {
				$answer = $this->rest( $method, "/creel/v1/likes/{$record_id}" );
				$this->assertSame( 404, $answer->get_status(), "{$method} on {$what} should be refused." );
				$this->assertSame( 'rest_post_invalid_id', $answer->as_error()->get_error_code(), "{$method} on {$what} should be refused." );
			}
			$this->assertSame( $meta, get_post_meta( $record_id ), "Nothing should be stored with {$what}." );
		}
	}

	public function test_a_page_loads_the_counts_of_what_it_shows_sent_as_uncacheable(): void {
		$catch_id   = $this->a_catch();
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$post_id    = self::factory()->post->create();
		wp_set_current_user( 0 );
		$this->rest( 'POST', "/creel/v1/likes/{$catch_id}" );
		$this->rest( 'POST', "/creel/v1/likes/{$catch_id}" );
		$this->rest( 'POST', "/creel/v1/likes/{$post_id}" );

		$counts = $this->rest( 'GET', '/creel/v1/likes', array( 'ids' => "{$catch_id},{$session_id},{$post_id}" ) );

		$this->assertSame( 200, $counts->get_status(), $this->refusal( $counts ) );
		$this->assertSame(
			array(
				$catch_id   => 2,
				$session_id => 0,
				$post_id    => 1,
			),
			$counts->get_data()
		);
		$this->assertStringContainsString( 'no-store', $counts->get_headers()['Cache-Control'] ?? '', 'Caches should never keep a count.' );
	}

	public function test_a_like_stores_only_the_count_never_who_liked(): void {
		global $wpdb;
		$catch_id = $this->a_catch();
		$meta     = get_post_meta( $catch_id );
		wp_set_current_user( 0 );
		$_SERVER['REMOTE_ADDR']     = '203.0.113.77';
		$_SERVER['HTTP_USER_AGENT'] = 'Leakcheck Browser/1.0';

		$this->rest( 'POST', "/creel/v1/likes/{$catch_id}" );

		$this->assertSame( array( '_creel_likes' => array( '1' ) ), array_diff_key( get_post_meta( $catch_id ), $meta ), 'Only the count should be added.' );
		foreach ( array( $wpdb->options, $wpdb->postmeta, $wpdb->usermeta, $wpdb->comments, $wpdb->commentmeta ) as $table ) {
			foreach ( array( '203.0.113.77', 'Leakcheck Browser' ) as $who ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Every column of creel's own tables, as stored.
				$found = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE CONCAT_WS( ' ', " . implode( ', ', $wpdb->get_col( "SHOW COLUMNS FROM {$table}" ) ) . ' ) LIKE %s', '%' . $wpdb->esc_like( $who ) . '%' ) );
				$this->assertSame( '0', $found, "{$table} should never hold who liked." );
			}
		}
	}

	public function test_the_counts_leave_out_what_visitors_cant_like(): void {
		$catch_id = $this->a_catch();
		$refused  = $this->what_visitors_cant_like();
		wp_set_current_user( 0 );

		$counts = $this->rest( 'GET', '/creel/v1/likes', array( 'ids' => implode( ',', array( $catch_id, ...array_values( $refused ) ) ) ) );

		$this->assertSame( array( $catch_id => 0 ), $counts->get_data() );
	}

	public function test_the_counts_are_refused_without_ids_or_with_more_than_a_page_shows(): void {
		wp_set_current_user( 0 );

		foreach ( array(
			'no IDs'            => array(),
			'an empty list'     => array( 'ids' => '' ),
			'a word'            => array( 'ids' => 'walleye' ),
			'a negative ID'     => array( 'ids' => '-4' ),
			'more than 100 IDs' => array( 'ids' => implode( ',', range( 1, 101 ) ) ),
		) as $what => $params ) {
			$this->assertSame( 400, $this->rest( 'GET', '/creel/v1/likes', $params )->get_status(), "Counts for {$what} should be refused." );
		}
		$this->assertSame( 200, $this->rest( 'GET', '/creel/v1/likes', array( 'ids' => implode( ',', range( 1, 100 ) ) ) )->get_status(), 'A hundred is allowed.' );
	}

	/**
	 * Records visitors can't like, by what they are: catches, sessions and posts that aren't
	 * published, other kinds of post, and an ID with no record.
	 *
	 * @return array<string, int>
	 */
	private function what_visitors_cant_like(): array {
		$draft_catch = Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-15',
			)
		);
		$trashed     = $this->a_catch( array( 'local_date' => '2026-06-16' ) );
		wp_trash_post( $trashed );
		$draft_session = Sessions::create( array( 'local_date' => '2026-06-17' ) );
		$gear          = Gear::create(
			array(
				'name' => 'Seaspray rod',
				'kind' => 'rod',
			)
		);
		$records       = array(
			'a draft catch'        => $draft_catch,
			'a catch in the Trash' => $trashed,
			'a draft session'      => $draft_session,
			'a draft post'         => self::factory()->post->create( array( 'post_status' => 'draft' ) ),
			'a private post'       => self::factory()->post->create( array( 'post_status' => 'private' ) ),
			'a scheduled post'     => self::factory()->post->create(
				array(
					'post_status' => 'future',
					'post_date'   => '2099-01-01 09:00:00',
				)
			),
			'a page'               => self::factory()->post->create( array( 'post_type' => 'page' ) ),
			'gear'                 => $gear,
			'a photo'              => self::factory()->attachment->create( array( 'post_mime_type' => 'image/jpeg' ) ),
			'an ID with no record' => 999999,
		);
		foreach ( $records as $what => $record_id ) {
			$this->assertIsInt( $record_id, "{$what} should be made." );
			$this->assertNotSame( 0, $record_id, "{$what} should be made." );
		}

		return $records;
	}

	/**
	 * Publishes a catch through creel's data layer.
	 *
	 * @param array<string, mixed> $fields Fields besides the species and date.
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
}
