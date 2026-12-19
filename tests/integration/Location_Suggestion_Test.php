<?php
/**
 * Tests for suggesting a location from a position.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Locations;
use Creel\Position;

/**
 * For a position, locations are listed by the distance to each one's nearest catch, drafts
 * included. The nearest is suggested only if it's within the suggestion distance (Settings ›
 * creel › Privacy, 2 km by default), so a new place never quietly gets an old name.
 *
 * The positions here are made up, out at sea, and lie due north of HERE, so each distance is its
 * difference in latitude along the Earth's mean radius.
 */
final class Location_Suggestion_Test extends Journal_Test_Case {

	/**
	 * Where the angler asks from.
	 */
	private const HERE = array( 12.3456, -45.6789 );

	/**
	 * The Earth's mean radius in metres.
	 */
	private const EARTH_RADIUS = 6371008.8;

	public function test_locations_are_listed_by_the_distance_to_their_nearest_catch(): void {
		$far        = $this->catch_at( 'Far Shoal', 0.1044 );
		$reef       = $this->catch_at( 'The Reef', 0.0144 );
		$breakwater = $this->catch_at( 'Breakwater', 0.0045, 'draft' );
		$this->catch_at( 'The Reef', 0.0544 );
		$unplaced = Locations::create( 'Somewhere Unplaced' );
		Catches::create( array( 'location' => $unplaced ) );

		$listed = Locations::by_distance( new Position( ...self::HERE ) );

		$this->assertSame( array( $breakwater, $reef, $far, $unplaced ), array_map( static fn( array $one ): int => $one['location']->term_id, $listed ) );
		$this->assertEqualsWithDelta( $this->metres( 0.0045 ), $listed[0]['distance'], 1.0 );
		$this->assertEqualsWithDelta( $this->metres( 0.0144 ), $listed[1]['distance'], 1.0, 'A location\'s distance is to its nearest catch.' );
		$this->assertEqualsWithDelta( $this->metres( 0.1044 ), $listed[2]['distance'], 1.0 );
		$this->assertNull( $listed[3]['distance'], 'A location with no catch placed has no distance.' );
	}

	public function test_the_nearest_location_is_suggested_within_2_km_drafts_included(): void {
		$reef = $this->catch_at( 'The Reef', 0.0144, 'draft' );
		$this->catch_at( 'Far Shoal', 0.1044 );

		$suggestion = Locations::suggestion( new Position( ...self::HERE ) );

		$this->assertSame( $reef, $suggestion['location']->term_id );
	}

	public function test_nothing_is_suggested_beyond_2_km(): void {
		$this->catch_at( 'Far Shoal', 0.0190 );

		$this->assertNull( Locations::suggestion( new Position( ...self::HERE ) ) );
	}

	public function test_the_suggestion_distance_is_a_privacy_setting(): void {
		$this->catch_at( 'The Reef', 0.0144 );
		$this->set_privacy( array( 'suggestion_distance_km' => 1.5 ) );

		$this->assertNull( Locations::suggestion( new Position( ...self::HERE ) ) );

		$this->set_privacy( array( 'suggestion_distance_km' => 1.7 ) );

		$this->assertNotNull( Locations::suggestion( new Position( ...self::HERE ) ) );
	}

	public function test_catches_in_the_trash_count_for_nothing(): void {
		wp_trash_post( $this->catch_id_at( 'The Reef', 0.0144 ) );

		$this->assertNull( Locations::suggestion( new Position( ...self::HERE ) ) );
	}

	public function test_editors_ask_creels_route_for_the_suggestion_and_the_locations_by_distance(): void {
		$reef = $this->catch_at( 'The Reef', 0.0144, 'draft' );
		$far  = $this->catch_at( 'Far Shoal', 0.1044 );
		$this->sign_in_as( 'editor' );

		$answer = $this->rest( 'GET', '/creel/v1/locations/suggest', $this->here() );

		$this->assertSame( 200, $answer->get_status() );
		$data = $answer->get_data();
		$this->assertSame( $reef, $data['suggestion']['id'] );
		$this->assertSame( 'The Reef', $data['suggestion']['name'] );
		$this->assertEqualsWithDelta( $this->metres( 0.0144 ), $data['suggestion']['distance'], 1.0 );
		$this->assertSame( array( $reef, $far ), wp_list_pluck( $data['locations'], 'id' ) );
	}

	public function test_the_route_suggests_nothing_beyond_the_suggestion_distance(): void {
		$this->catch_at( 'Far Shoal', 0.1044 );
		$this->sign_in_as( 'editor' );

		$data = $this->rest( 'GET', '/creel/v1/locations/suggest', $this->here() )->get_data();

		$this->assertNull( $data['suggestion'] );
		$this->assertSame( array( 'Far Shoal' ), wp_list_pluck( $data['locations'], 'name' ) );
	}

	public function test_the_route_answers_only_editors_who_may_see_exact_positions(): void {
		$this->catch_at( 'The Reef', 0.0144 );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->rest( 'GET', '/creel/v1/locations/suggest', $this->here() )->get_status() );

		$this->sign_in_as( 'author' );
		$this->assertSame( 403, $this->rest( 'GET', '/creel/v1/locations/suggest', $this->here() )->get_status() );

		// Distances to a location's nearest catch would show where its catches are.
		$this->sign_in_as( 'editor' );
		wp_get_current_user()->add_cap( 'creel_see_exact_positions', false );
		$this->assertSame( 403, $this->rest( 'GET', '/creel/v1/locations/suggest', $this->here() )->get_status() );
	}

	public function test_the_editor_fills_an_empty_location_with_the_suggestion(): void {
		$reef     = $this->catch_at( 'The Reef', 0.0144 );
		$catch_id = $this->catch_here();
		$this->sign_in_as( 'editor' );

		$suggested = $this->editor_suggestion( $catch_id );

		$this->assertSame( $reef, $suggested['id'] ?? null );
		$this->assertEqualsWithDelta( $this->metres( 0.0144 ), $suggested['distance'] ?? null, 1.0 );
	}

	public function test_the_editor_leaves_the_location_empty_with_nothing_near(): void {
		$this->catch_at( 'Far Shoal', 0.1044 );
		$catch_id = $this->catch_here();
		$this->sign_in_as( 'editor' );

		$this->assertNull( $this->editor_suggestion( $catch_id ) );
	}

	public function test_the_editor_suggests_nothing_to_those_who_may_not_see_the_position(): void {
		$this->catch_at( 'The Reef', 0.0144 );
		$catch_id = $this->catch_here();
		$this->sign_in_as( 'editor' );
		wp_get_current_user()->add_cap( 'creel_see_exact_positions', false );

		$this->assertNull( $this->editor_suggestion( $catch_id ), 'A suggestion would tell where the catch was made.' );
	}

	/**
	 * Adds a catch at HERE, with no location.
	 *
	 * @return int The catch's ID.
	 */
	private function catch_here(): int {
		return Catches::create(
			array(
				'species'  => 'Walleye',
				'position' => new Position( ...self::HERE ),
			)
		);
	}

	/**
	 * The location the catch editor fills in for a catch as it opens, as Fill in's prefill route
	 * gives it to the signed-in user.
	 *
	 * @param int $catch_id The catch.
	 * @return array<string, mixed>|null The location suggested, or null for none.
	 */
	private function editor_suggestion( int $catch_id ): ?array {
		$response = $this->rest( 'GET', '/creel/v1/import/prefill', array( 'catch' => $catch_id ) );
		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );

		return $response->get_data()['location'];
	}

	/**
	 * HERE, as the route takes it.
	 *
	 * @return array{latitude: float, longitude: float}
	 */
	private function here(): array {
		return array(
			'latitude'  => self::HERE[0],
			'longitude' => self::HERE[1],
		);
	}

	/**
	 * Adds a catch due north of HERE, at a location found or added by name.
	 *
	 * @param string $location The location's name.
	 * @param float  $north    How far north, in degrees of latitude.
	 * @param string $status   publish or draft.
	 * @return int The location's term ID.
	 */
	private function catch_at( string $location, float $north, string $status = 'publish' ): int {
		return Catches::get( $this->catch_id_at( $location, $north, $status ) )->location->term_id;
	}

	/**
	 * Adds a catch due north of HERE, at a location found or added by name.
	 *
	 * @param string $location The location's name.
	 * @param float  $north    How far north, in degrees of latitude.
	 * @param string $status   publish or draft.
	 * @return int The catch's ID.
	 */
	private function catch_id_at( string $location, float $north, string $status = 'publish' ): int {
		$fields = array(
			'species'    => 'Walleye',
			'local_date' => '2026-06-14',
			'location'   => $location,
			'position'   => new Position( self::HERE[0] + $north, self::HERE[1] ),
		);

		return 'publish' === $status ? $this->publish_catch( $fields ) : Catches::create( $fields );
	}

	/**
	 * How far apart two points due north of each other are, along the Earth's mean radius.
	 *
	 * @param float $degrees Their difference in latitude.
	 */
	private function metres( float $degrees ): float {
		return deg2rad( $degrees ) * self::EARTH_RADIUS;
	}
}
