<?php
/**
 * Tests for photo import's Fill in step.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Gear;
use Creel\Locations;
use Creel\Photo_Import_Screen;
use Creel\Species;
use Creel\Web_Versions;

/**
 * Fill in reads and saves each catch through WordPress's catches route (/wp/v2/catches), with
 * creel's fields: each file as the screen shows it, whether the title is the angler's own, and
 * the location by name, which adds a location when the name is new. The import screen prints the
 * gear, locations and units it offers. Every photo and position is made up.
 */
final class Photo_Import_Fill_In_Test extends Journal_Test_Case {

	public function test_the_route_gives_each_photo_in_order_with_its_address(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );
		$first    = $this->add_file_to( $this->catch_photo( '2026:06:14 06:30:00' ), 'first.jpg', $catch_id );
		$second   = $this->add_file_to( $this->catch_photo( '2026:06:14 06:31:00', 12.4, -45.1, 'B2' ), 'second.jpg', $catch_id );
		Catches::update( $catch_id, array( 'media' => array( $second, $first ) ) );

		$files = $this->read_catch( $catch_id )['files'];

		$this->assertSame( array( $second, $first ), array_column( $files, 'id' ) );
		$this->assertSame( array( 'photo', 'photo' ), array_column( $files, 'kind' ) );
		$this->assertStringContainsString( '/wp-content/uploads/', $files[0]['url'] );
		$this->assertSame( '', $files[0]['poster'] );
		$this->assertSame( '', $files[0]['web_version'] );
	}

	public function test_a_video_comes_with_its_poster_and_where_its_web_version_stands(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = Catches::create( array() );
		$video_id = $this->add_file_to( Sample_Video::encoded( rate: 60 )->bytes(), 'release.mp4', $catch_id );

		$file = $this->read_catch( $catch_id )['files'][0];

		$this->assertSame( $video_id, $file['id'] );
		$this->assertSame( 'video', $file['kind'] );
		$this->assertSame( Web_Versions::WAITING, $file['web_version'] );
		$this->assertStringEndsWith( '.jpg', $file['poster'], 'A video should come with its poster.' );
		$this->assertSame( wp_get_attachment_url( $video_id ), $file['url'] );

		$this->run_background_jobs();
		$this->assertSame( Web_Versions::READY, $this->read_catch( $catch_id )['files'][0]['web_version'] );
	}

	public function test_files_are_only_in_the_edit_context(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );
		$this->add_file_to( $this->catch_photo(), 'photo.jpg', $catch_id );

		$response = $this->rest( 'GET', '/wp/v2/catches/' . $catch_id );

		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );
		$this->assertArrayNotHasKey( 'files', $response->get_data() );
	}

	public function test_title_given_says_whether_the_title_is_the_anglers_own(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array( 'species' => 'Smallmouth Bass' ) );
		$this->assertFalse( $this->read_catch( $catch_id )['title_given'], 'A made title isn\'t the angler\'s own.' );

		$response = $this->rest( 'POST', '/wp/v2/catches/' . $catch_id, array( 'title' => 'The one by the pier' ) );

		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );
		$this->assertTrue( $response->get_data()['title_given'] );
		$this->assertSame( 'The one by the pier', $response->get_data()['title']['raw'] );
	}

	public function test_a_location_named_is_the_location_using_that_name(): void {
		$this->sign_in_as( 'editor' );
		$pier     = Locations::create( 'Rock & Pier' );
		$catch_id = Catches::create( array() );
		$before   = count( Locations::all() );

		$response = $this->rest( 'POST', '/wp/v2/catches/' . $catch_id, array( 'location_name' => 'Rock & Pier' ) );

		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );
		$this->assertSame( $pier, Catches::get( $catch_id )->location?->term_id );
		$this->assertCount( $before, Locations::all(), 'No location should be added.' );
		$this->assertSame( 'Rock & Pier', $response->get_data()['location_name'], 'The name should read as it was typed.' );
		$this->assertSame( array( $pier ), $response->get_data()['locations'] );
	}

	public function test_a_new_name_adds_a_location(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );

		$response = $this->rest( 'POST', '/wp/v2/catches/' . $catch_id, array( 'location_name' => '  North Breakwater ' ) );

		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );
		$location = Catches::get( $catch_id )->location;
		$this->assertSame( 'North Breakwater', $location?->name );
		$this->assertSame( array( 'North Breakwater' ), array_column( Locations::all(), 'name' ) );
	}

	public function test_an_empty_name_takes_the_location_away(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array( 'location' => Locations::create( 'North Breakwater' ) ) );

		$response = $this->rest( 'POST', '/wp/v2/catches/' . $catch_id, array( 'location_name' => ' ' ) );

		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );
		$this->assertNull( Catches::get( $catch_id )->location );
		$this->assertSame( '', $response->get_data()['location_name'] );
	}

	public function test_a_location_name_must_be_text(): void {
		$this->sign_in_as( 'editor' );
		$pier     = Locations::create( 'Pier' );
		$catch_id = Catches::create( array() );

		$response = $this->rest( 'POST', '/wp/v2/catches/' . $catch_id, array( 'location_name' => $pier ) );

		$this->assertSame( 400, $response->get_status(), 'A location\'s ID is not its name.' );
		$this->assertNull( Catches::get( $catch_id )->location );
	}

	public function test_a_catch_filled_in_through_the_route_is_published_by_the_same_rule(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );
		$species  = Species::create( array( 'name' => 'Smallmouth Bass' ) );

		$refused = $this->rest(
			'POST',
			'/wp/v2/catches/' . $catch_id,
			array(
				'species' => array( $species ),
				'status'  => 'publish',
			)
		);
		$this->assertSame( 400, $refused->get_status(), 'A catch with no date should not be published.' );
		$this->assertTrue( Catches::is_draft( $catch_id ) );

		$response = $this->rest(
			'POST',
			'/wp/v2/catches/' . $catch_id,
			array(
				'species'       => array( $species ),
				'local_date'    => '2026-06-14',
				'local_time'    => '06:30',
				'length_cm'     => 46.99,
				'location_name' => 'North Breakwater',
				'status'        => 'publish',
			)
		);

		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );
		$this->assertSame( 'publish', get_post_status( $catch_id ) );
		$this->assertSame( 'North Breakwater', Catches::get( $catch_id )->location?->name );
	}

	public function test_the_screen_prints_the_gear_locations_and_units_fill_in_offers(): void {
		$this->sign_in_as( 'administrator' );
		$rod   = Gear::create(
			array(
				'name' => 'Sample Surf Rod',
				'kind' => 'rod',
				'note' => 'Medium heavy, fast action',
			)
		);
		$combo = Gear::create(
			array(
				'name' => 'Sample Surf Combo',
				'kind' => 'combo',
				'rod'  => $rod,
			)
		);
		Gear::create(
			array(
				'name'    => 'Old Paddle Tail',
				'kind'    => 'bait',
				'type'    => 'Soft plastic',
				'retired' => true,
			)
		);
		$mudbug = Gear::create(
			array(
				'name' => 'Sample Craw',
				'kind' => 'bait',
				'note' => 'Color: Mudbug',
			)
		);
		$pier   = Locations::create( 'Rock & Pier' );

		$settings = $this->import_settings();

		$this->assertSame(
			array(
				array(
					'id'    => $combo,
					'name'  => 'Sample Surf Combo',
					'label' => 'Sample Surf Combo',
					'parts' => array(
						'rod'       => $rod,
						'reel'      => 0,
						'main_line' => 0,
						'leader'    => 0,
					),
				),
			),
			$settings['gear']['combo'],
			'A combo comes with its own parts, which mark the ones a catch changes.'
		);
		$this->assertSame(
			array(
				array(
					'id'    => $rod,
					'name'  => 'Sample Surf Rod',
					'label' => 'Sample Surf Rod',
				),
			),
			$settings['gear']['rod'],
			'A combo\'s parts are changed for a catch from the rods, reels and lines.'
		);
		$this->assertSame(
			array(
				array(
					'id'    => $mudbug,
					'name'  => 'Sample Craw',
					'label' => 'Sample Craw - Color: Mudbug',
				),
			),
			$settings['gear']['bait'],
			'A bait is offered with its gear note. Retired gear isn\'t offered.'
		);
		$this->assertSame( array( 'combo', 'rod', 'reel', 'line', 'bait', 'tackle' ), array_keys( $settings['gear'] ) );
		$this->assertSame(
			array(
				array(
					'id'     => $pier,
					'name'   => 'Rock & Pier',
					'hidden' => false,
				),
			),
			$settings['locations']
		);
		$this->assertSame( 'imperial', $settings['units'] );
		$this->assertTrue( $settings['seesPositions'] );
		$this->assertSame( array( '', 'approximate', 'location_name', 'hidden' ), array_column( $settings['privacyLevels'], 'value' ) );
		$this->assertSame( array( 'released', 'kept' ), array_keys( $settings['keptOrReleased'] ) );
		$this->assertStringContainsString( 'species-list.json', $settings['speciesList'] );
	}

	public function test_the_screen_prints_the_sites_map_look_for_the_pin_map(): void {
		$this->sign_in_as( 'administrator' );
		update_option( 'creel_settings', array( 'base_map' => 'opentopomap' ) + (array) get_option( 'creel_settings', array() ) );

		$look = $this->import_settings()['mapLook'];

		$this->assertSame( 'opentopomap', $look['base']['id'] );
		$this->assertTrue( $look['zoomButtons'] );
		$this->assertFalse( $look['wheelZoom'] );
		$this->assertFalse( $look['fullScreen'] );
	}

	/**
	 * What the import screen prints for photo import.
	 *
	 * @return array<string, mixed> The settings.
	 */
	private function import_settings(): array {
		ob_start();
		Photo_Import_Screen::render();
		$screen = new WP_HTML_Tag_Processor( (string) ob_get_clean() );
		$this->assertTrue( $screen->next_tag( array( 'class_name' => 'creel-photo-import' ) ) );

		return json_decode( (string) $screen->get_attribute( 'data-settings' ), true );
	}
}
