<?php
/**
 * Tests for grouping catches into fishing sessions after the fact.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Locations;
use Creel\Sessions;

/**
 * Catches can be grouped into a new session, or added to an existing one, from the catch list. The
 * session takes its date and times from its catches.
 */
final class Session_Grouping_Test extends Journal_Test_Case {

	public function test_grouped_catches_make_a_draft_session_dated_and_timed_by_them(): void {
		$first  = $this->catch_at( '2026-12-11', '07:10' );
		$last   = $this->catch_at( '2026-12-11', '10:45' );
		$middle = $this->catch_at( '2026-12-11', '08:30' );

		$session_id = Sessions::group( array( $last, $first, $middle ) );

		$this->assertIsInt( $session_id );
		$fields = Sessions::get( $session_id );
		$this->assertSame( 'draft', get_post_status( $session_id ) );
		$this->assertSame( '2026-12-11', $fields->local_date );
		$this->assertSame( '07:10', $fields->start_time );
		$this->assertSame( '10:45', $fields->end_time );
		$this->assertSame( array( $first, $middle, $last ), $fields->catches );
		foreach ( array( $first, $middle, $last ) as $catch_id ) {
			$this->assertSame( $session_id, Catches::get( $catch_id )->session );
		}
	}

	public function test_a_night_sessions_end_is_on_the_next_day(): void {
		$session_id = Sessions::group(
			array(
				$this->catch_at( '2026-12-12', '01:15' ),
				$this->catch_at( '2026-12-11', '22:30' ),
			)
		);

		$fields = Sessions::get( $session_id );
		$this->assertSame( '2026-12-11', $fields->local_date );
		$this->assertSame( '22:30', $fields->start_time );
		$this->assertSame( '01:15', $fields->end_time );
	}

	public function test_a_grouped_session_takes_the_first_catchs_offset_and_location(): void {
		$marina = Locations::create( 'McKinley Marina' );
		$first  = $this->catch_at( '2026-12-11', '07:10', array( 'utc_offset' => '-06:00' ) );
		$later  = $this->catch_at( '2026-12-11', '08:00', array( 'location' => $marina ) );

		$session_id = Sessions::group( array( $later, $first ) );

		$fields = Sessions::get( $session_id );
		$this->assertSame( '-06:00', $fields->utc_offset );
		$this->assertTrue( $fields->utc_offset_given );
		$this->assertSame( $marina, $fields->location->term_id, 'The first catch with a location gives its own.' );
		$this->assertSame( 'McKinley Marina · 11 Dec 2026', get_the_title( $session_id ) );
	}

	public function test_catches_with_no_time_give_only_the_date(): void {
		$session_id = Sessions::group( array( $this->catch_at( '2026-12-11', '' ) ) );

		$fields = Sessions::get( $session_id );
		$this->assertSame( '2026-12-11', $fields->local_date );
		$this->assertSame( '', $fields->start_time );
		$this->assertSame( '', $fields->end_time );
	}

	public function test_catches_added_to_a_session_widen_its_times(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'start_time' => '07:00',
				'end_time'   => '09:00',
				'location'   => 'Milwaukee River',
			)
		);

		$this->assertTrue(
			Sessions::add_catches(
				$session_id,
				array(
					$this->catch_at( '2026-12-11', '06:20' ),
					$this->catch_at( '2026-12-11', '08:00' ),
					$this->catch_at( '2026-12-11', '11:05' ),
				)
			)
		);

		$fields = Sessions::get( $session_id );
		$this->assertSame( '06:20', $fields->start_time );
		$this->assertSame( '11:05', $fields->end_time );
		$this->assertCount( 3, $fields->catches );
		$this->assertSame( 'Milwaukee River', $fields->location->name, 'A session keeps its own location.' );
		$this->assertSame( 'publish', get_post_status( $session_id ) );
	}

	public function test_a_catch_on_another_day_joins_but_leaves_the_times_alone(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'start_time' => '07:00',
				'end_time'   => '09:00',
			)
		);
		$catch_id   = $this->catch_at( '2026-12-14', '08:00' );

		$this->assertTrue( Sessions::add_catches( $session_id, array( $catch_id ) ) );

		$fields = Sessions::get( $session_id );
		$this->assertSame( '07:00', $fields->start_time );
		$this->assertSame( '09:00', $fields->end_time );
		$this->assertSame( $session_id, Catches::get( $catch_id )->session );
		$this->assertTrue( Sessions::is_outside_times( $catch_id ), 'It gets a warning instead.' );
	}

	public function test_only_catches_can_be_grouped(): void {
		$this->assertWPError( Sessions::group( array( self::factory()->post->create() ) ) );
		$this->assertWPError( Sessions::group( array() ) );
	}

	public function test_the_catch_list_offers_grouping_and_the_sessions_near_its_catches(): void {
		$this->sign_in_as( 'editor' );
		$this->catch_at( '2026-12-11', '07:10' );
		$this->catch_at( '2026-12-13', '08:00' );
		$near    = $this->publish_session(
			array(
				'local_date' => '2026-12-14',
				'location'   => 'Milwaukee River',
			)
		);
		$far     = $this->publish_session(
			array(
				'local_date' => '2026-12-20',
				'location'   => 'Far Lake',
			)
		);
		$earlier = $this->publish_session(
			array(
				'local_date' => '2026-12-10',
				'location'   => 'Breakwater',
			)
		);

		$list = $this->catch_list();

		$this->assertStringContainsString( 'value="creel_group_into_session"', $list );
		$this->assertStringContainsString( '<optgroup label="Add to session">', $list );
		$this->assertStringContainsString( 'value="creel_add_to_session-' . $near . '"', $list );
		$this->assertStringContainsString( 'value="creel_add_to_session-' . $earlier . '"', $list );
		$this->assertStringNotContainsString( 'value="creel_add_to_session-' . $far . '"', $list, 'Only sessions within a day of the listed catches are offered.' );
	}

	public function test_grouping_from_the_catch_list_goes_back_to_it_with_a_link_to_the_new_session(): void {
		$this->sign_in_as( 'editor' );
		$catches = array( $this->catch_at( '2026-12-11', '07:10' ), $this->catch_at( '2026-12-11', '09:40' ) );

		$back_to = $this->bulk_action( 'creel_group_into_session', $catches );

		$session_id = Catches::get( $catches[0] )->session;
		$this->assertNotSame( 0, $session_id );
		$this->assertSame( $session_id, Catches::get( $catches[1] )->session );
		$this->assertStringStartsWith( admin_url( 'edit.php?post_type=creel_catch' ), $back_to );
		$notices = $this->catch_list_notices( $back_to );
		$this->assertStringContainsString( '2 catches grouped into a new draft session', $notices );
		// As a browser reads it: WordPress newer than 7.0 writes the link's & as &#38;, 7.0 as &amp;.
		$this->assertStringContainsString( "post.php?post={$session_id}&action=edit\">Edit the session</a>", html_entity_decode( $notices, ENT_QUOTES | ENT_HTML5 ) );
		$this->assertStringContainsString( '11 Dec 2026', $this->catch_list(), 'The list shows each catch\'s session.' );
	}

	public function test_adding_from_the_catch_list_puts_catches_in_an_existing_session(): void {
		$this->sign_in_as( 'editor' );
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$catch_id   = $this->catch_at( '2026-12-11', '07:10' );

		$back_to = $this->bulk_action( 'creel_add_to_session-' . $session_id, array( $catch_id ) );

		$this->assertSame( $session_id, Catches::get( $catch_id )->session );
		$this->assertSame( '07:10', Sessions::get( $session_id )->start_time );
		$this->assertStringContainsString( '1 catch added to the session', $this->catch_list_notices( $back_to ) );
	}

	public function test_only_those_who_may_edit_sessions_group_catches(): void {
		$this->sign_in_as( 'editor' );
		wp_get_current_user()->add_cap( 'creel_edit_sessions', false );
		$catch_id = $this->catch_at( '2026-12-11', '07:10' );

		$this->assertStringNotContainsString( 'creel_group_into_session', $this->catch_list() );

		$this->expectException( WPDieException::class );
		$this->bulk_action( 'creel_group_into_session', array( $catch_id ) );
	}

	/**
	 * The catch list as wp-admin/edit.php draws it for the signed-in user.
	 *
	 * @return string The list's HTML, with its bulk actions.
	 */
	private function catch_list(): string {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		set_current_screen( 'edit-' . Catches::POST_TYPE );
		// The request wp-admin/edit.php answers, whatever an earlier test left.
		$server                 = $_SERVER;
		$_SERVER['REQUEST_URI'] = '/wp-admin/edit.php?post_type=' . Catches::POST_TYPE;
		$_SERVER['PHP_SELF']    = '/wp-admin/edit.php';
		$_GET                   = array( 'post_type' => Catches::POST_TYPE );
		$_REQUEST               = $_GET;
		try {
			$table = _get_list_table( 'WP_Posts_List_Table', array( 'screen' => get_current_screen() ) );
			$table->prepare_items();
			ob_start();
			$table->display();

			return (string) ob_get_clean();
		} finally {
			$_SERVER  = $server; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- Put back as it was.
			$_GET     = array();
			$_REQUEST = array();
		}
	}

	/**
	 * Runs one of the catch list's bulk actions on some catches as the signed-in user, as
	 * wp-admin/edit.php does.
	 *
	 * @param string $action    The action picked.
	 * @param int[]  $catch_ids The catches ticked.
	 * @return string Where WordPress goes back to afterwards.
	 */
	private function bulk_action( string $action, array $catch_ids ): string {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		set_current_screen( 'edit-' . Catches::POST_TYPE );

		return apply_filters( 'handle_bulk_actions-edit-' . Catches::POST_TYPE, admin_url( 'edit.php?post_type=' . Catches::POST_TYPE ), $action, $catch_ids ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- WordPress's own hook.
	}

	/**
	 * The notices at the top of the catch list WordPress goes back to.
	 *
	 * @param string $url The list's address.
	 */
	private function catch_list_notices( string $url ): string {
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $_GET );
		set_current_screen( 'edit-' . Catches::POST_TYPE );
		ob_start();
		do_action( 'admin_notices' );
		$_GET = array();

		return (string) ob_get_clean();
	}

	/**
	 * Adds a draft catch caught at a date and time.
	 *
	 * @param string               $local_date The catch's date.
	 * @param string               $local_time Its time of day, or ''.
	 * @param array<string, mixed> $fields     More of its fields.
	 * @return int The catch's ID.
	 */
	private function catch_at( string $local_date, string $local_time, array $fields = array() ): int {
		$catch_id = Catches::create(
			$fields + array(
				'species'    => 'Walleye',
				'local_date' => $local_date,
				'local_time' => $local_time,
			)
		);
		$this->assertIsInt( $catch_id );

		return $catch_id;
	}
}
