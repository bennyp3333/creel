<?php
/**
 * Tests for what photo import's Fill in fills in on a catch as it opens.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Gear;
use Creel\Locations;
use Creel\Position;
use Creel\Sessions;

/**
 * As Fill in opens a catch, the prefill route (/wp-json/creel/v1/import/prefill) gives what's
 * filled in without a tap: the gear carried over from the fishing session's previous catch, the
 * gear each combo used earlier in the session comes back with, and the suggested location, drafts
 * included, so naming a location on one catch fills it in on the nearby catches after it. Photo
 * import's catches are made before they join a session, so they hold no gear until then.
 *
 * Every position is made up, out at sea.
 */
final class Photo_Import_Prefill_Test extends Journal_Test_Case {

	public function test_a_catch_with_no_gear_is_given_its_sessions_previous_catchs(): void {
		$this->sign_in_as( 'editor' );
		$combo    = $this->gear( 'Surf Combo', 'combo', array( 'rod' => $this->gear( 'Surf Rod', 'rod' ) ) );
		$previous = Catches::create(
			array(
				'local_date' => '2026-06-23',
				'local_time' => '06:00',
				'combo'      => $combo,
				'leader'     => $this->gear( '20 lb Fluoro Leader', 'line' ),
				'bait'       => $this->gear( 'Paddle Tail', 'bait' ),
				'tackle'     => array( $this->gear( 'Jig Head', 'tackle' ) ),
			)
		);
		$catch_id = $this->catch_at( '09:30' );
		Sessions::group( array( $previous, $catch_id ) );

		$prefill = $this->prefill( $catch_id );

		$this->assertSame( Catches::get( $previous )->gear->fields(), $prefill['gear'], 'It\'s given the previous catch\'s gear, a part swapped there included.' );
		$this->assertNull( $this->prefill( $previous )['gear'], 'The session\'s first catch has none to carry over.' );
	}

	public function test_a_catch_holding_gear_or_in_no_session_is_given_none(): void {
		$this->sign_in_as( 'editor' );
		$bait     = $this->gear( 'Paddle Tail', 'bait' );
		$previous = Catches::create(
			array(
				'local_date' => '2026-06-23',
				'local_time' => '06:00',
				'bait'       => $bait,
			)
		);
		$holding  = Catches::create(
			array(
				'local_date' => '2026-06-23',
				'local_time' => '09:30',
				'tackle'     => array( $this->gear( 'Jig Head', 'tackle' ) ),
			)
		);
		Sessions::group( array( $previous, $holding ) );

		$this->assertNull( $this->prefill( $holding )['gear'] );
		$this->assertNull( $this->prefill( $this->catch_at( '10:00' ) )['gear'], 'A stand-alone catch starts blank.' );
	}

	public function test_each_combo_used_earlier_in_the_session_is_recalled_with_its_latest_catchs_gear(): void {
		$this->sign_in_as( 'editor' );
		$combo_4 = $this->gear( 'Combo 4', 'combo' );
		$combo_2 = $this->gear( 'Combo 2', 'combo' );
		$catches = array(
			Catches::create( $this->caught( '06:00', $combo_4, 'Glow Grub' ) ),
			Catches::create( $this->caught( '07:00', $combo_4, 'Paddle Tail' ) ),
			Catches::create( $this->caught( '08:00', $combo_2, 'Ned Rig Worm' ) ),
			$this->catch_at( '09:00' ),
			Catches::create( $this->caught( '10:00', $combo_4, 'Spoon' ) ),
		);
		Sessions::group( $catches );

		$recalled = $this->prefill( $catches[3] )['recalled'];

		$this->assertSame(
			array(
				Catches::get( $catches[1] )->gear->fields(),
				Catches::get( $catches[2] )->gear->fields(),
			),
			$recalled,
			'Each combo comes back with its latest catch\'s gear before this one.'
		);
		$this->assertSame( array(), $this->prefill( $this->catch_at( '11:00' ) )['recalled'], 'A stand-alone catch recalls nothing.' );
	}

	public function test_a_location_named_on_one_catch_is_suggested_for_the_nearby_catch_after_it(): void {
		$this->sign_in_as( 'editor' );
		$named    = $this->catch_at( '06:00', array( 12.4471789, -45.6801123 ) );
		$nearby   = $this->catch_at( '09:30', array( 12.4481789, -45.6811123 ) );
		$far_away = $this->catch_at( '10:00', array( 12.5481789, -45.6811123 ) );
		$this->assertNull( $this->prefill( $nearby )['location'], 'No location is near yet.' );

		$response = $this->rest( 'POST', '/wp/v2/catches/' . $named, array( 'location_name' => 'Sample Jetty' ) );
		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );

		$location = $this->prefill( $nearby )['location'];
		$this->assertSame( 'Sample Jetty', $location['name'], 'A draft catch named nearby counts.' );
		$this->assertSame( Catches::get( $named )->location->term_id, $location['id'] );
		$this->assertEqualsWithDelta( 155, $location['distance'], 5, 'It says how far that catch is, in metres.' );
		$this->assertNull( $this->prefill( $far_away )['location'], 'A new place 11 km away doesn\'t quietly get an old name.' );
		$this->assertNull( $this->prefill( $named )['location'], 'A catch with a location is given none.' );
	}

	public function test_a_catch_with_no_position_is_given_its_sessions_location(): void {
		$this->sign_in_as( 'editor' );
		$jetty    = Locations::create( 'Sample Jetty' );
		$first    = Catches::create(
			array(
				'local_date' => '2026-06-23',
				'local_time' => '06:00',
				'location'   => $jetty,
			)
		);
		$catch_id = $this->catch_at( '09:30' );
		Sessions::group( array( $first, $catch_id ) );

		$location = $this->prefill( $catch_id )['location'];

		$this->assertSame( 'Sample Jetty', $location['name'] );
		$this->assertNull( $location['distance'], 'The session\'s location has no distance.' );
	}

	public function test_only_editors_who_may_edit_the_catch_ask(): void {
		$catch_id = $this->catch_at( '06:00' );

		$this->sign_in_as( 'author' );
		$this->assertSame( 403, $this->rest( 'GET', '/creel/v1/import/prefill', array( 'catch' => $catch_id ) )->get_status() );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->rest( 'GET', '/creel/v1/import/prefill', array( 'catch' => $catch_id ) )->get_status() );

		$this->sign_in_as( 'editor' );
		$session_id = Sessions::create( array( 'local_date' => '2026-06-23' ) );
		$this->assertSame( 404, $this->rest( 'GET', '/creel/v1/import/prefill', array( 'catch' => $session_id ) )->get_status(), 'A session is no catch.' );
	}

	/**
	 * What the prefill route gives for a catch.
	 *
	 * @param int $catch_id The catch.
	 * @return array<string, mixed> Its answer.
	 */
	private function prefill( int $catch_id ): array {
		$response = $this->rest( 'GET', '/creel/v1/import/prefill', array( 'catch' => $catch_id ) );
		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );

		return $response->get_data();
	}

	/**
	 * Adds a draft catch as photo import makes one: a date, a time and maybe a position, and no
	 * gear, species or location.
	 *
	 * @param string                    $time     Its local time, on 2026-06-23.
	 * @param array{0: float, 1: float} $position Its latitude and longitude, or none.
	 * @return int The catch's ID.
	 */
	private function catch_at( string $time, array $position = array() ): int {
		$catch_id = Catches::create(
			array(
				'local_date' => '2026-06-23',
				'local_time' => $time,
				'position'   => $position ? new Position( ...$position ) : null,
			)
		);
		$this->assertIsInt( $catch_id );

		return $catch_id;
	}

	/**
	 * A catch's fields with a combo and a bait.
	 *
	 * @param string $time  Its local time, on 2026-06-23.
	 * @param int    $combo The combo.
	 * @param string $bait  The bait's name, which adds it.
	 * @return array<string, mixed> The fields, as Catches::create() takes them.
	 */
	private function caught( string $time, int $combo, string $bait ): array {
		return array(
			'local_date' => '2026-06-23',
			'local_time' => $time,
			'combo'      => $combo,
			'bait'       => $bait,
		);
	}

	/**
	 * Adds a gear item.
	 *
	 * @param string               $name   Its name.
	 * @param string               $kind   Its kind.
	 * @param array<string, mixed> $fields More of its fields.
	 * @return int Its ID.
	 */
	private function gear( string $name, string $kind, array $fields = array() ): int {
		$gear_id = Gear::create(
			array(
				'name' => $name,
				'kind' => $kind,
			) + $fields
		);
		$this->assertIsInt( $gear_id );

		return $gear_id;
	}
}
