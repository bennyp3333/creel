<?php
/**
 * Tests for a catch's photos.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Assets;
use Creel\Catches;
use Creel\Position;

/**
 * Photos go straight onto their catch through creel's uploader. A catch keeps them in order, and
 * its first photo is its cover, kept as WordPress's featured image.
 */
final class Catch_Photos_Test extends Journal_Test_Case {

	public function test_photos_are_kept_in_the_order_added_and_the_first_is_the_cover(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );

		$first  = $this->add_photo( $catch_id, '2026:06:14 06:32:10' );
		$second = $this->add_photo( $catch_id, '2026:06:14 06:33:10' );

		$this->assertSame( array( $first, $second ), $this->media_of( $catch_id ) );
		$this->assertSame( $first, get_post_thumbnail_id( $catch_id ), 'The first photo should be the cover.' );
	}

	public function test_the_edit_screen_shows_the_photos_in_order_and_labels_the_cover(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );
		$first    = $this->add_photo( $catch_id, '2026:06:14 06:32:10' );
		$second   = $this->add_photo( $catch_id, '2026:06:14 06:33:10' );
		$this->rest( 'PUT', "/wp/v2/catches/{$catch_id}", array( 'media' => array( $second, $first ) ) );

		$box = new WP_HTML_Tag_Processor( $this->catch_edit_screen_boxes( $catch_id ) );
		$this->assertTrue( $box->next_tag( array( 'class_name' => 'creel-photos' ) ), 'The edit screen should have a Photos & videos box.' );
		$this->assertSame( (string) $catch_id, $box->get_attribute( 'data-catch' ), 'The box should say which catch its photos join.' );

		$tiles  = array();
		$covers = array();
		while ( $box->next_tag() ) {
			if ( $box->has_class( 'creel-photo' ) ) {
				$tiles[] = (int) $box->get_attribute( 'data-attachment' );
			} elseif ( $box->has_class( 'creel-photo-cover' ) ) {
				$covers[] = end( $tiles );
			}
		}
		$this->assertSame( array( $second, $first ), $tiles );
		$this->assertSame( array( $second ), $covers, 'Only the first photo should be labelled the cover.' );
	}

	public function test_a_catch_without_photos_has_an_empty_photos_box(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );

		$box = new WP_HTML_Tag_Processor( $this->catch_edit_screen_boxes( $catch_id ) );
		$this->assertTrue( $box->next_tag( array( 'class_name' => 'creel-photos' ) ), 'The edit screen should have a Photos & videos box.' );
		$this->assertFalse( $box->next_tag( array( 'class_name' => 'creel-photo' ) ) );
	}

	public function test_photos_added_on_a_new_catchs_screen_stay_with_it(): void {
		$this->sign_in_as( 'editor' );
		// The catch wp-admin makes as Add New opens, before it's first saved.
		$catch_id = get_default_post_to_edit( Catches::POST_TYPE, true )->ID;

		$photo = $this->add_photo( $catch_id, '2026:06:14 06:32:10' );

		$this->assertSame( array( $photo ), $this->media_of( $catch_id ) );
		$this->assertSame( '2026-06-14', Catches::get( $catch_id )->local_date );
		$this->assertSame( 'draft', get_post_status( $catch_id ), 'A new catch holding a photo should be kept as a draft, not cleared away with unused new catches.' );
	}

	public function test_the_edit_screen_loads_the_uploader(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );
		set_current_screen( Catches::POST_TYPE );
		$GLOBALS['post'] = get_post( $catch_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The edit screen sets it too.

		do_action( 'admin_enqueue_scripts', 'post.php' );

		$this->assertTrue( wp_script_is( Assets::CATCH_PHOTOS ), 'The Photos & videos box should load its script.' );
		$this->assertTrue( wp_style_is( Assets::CATCH_PHOTOS ), 'The Photos & videos box should load its style.' );
	}

	public function test_photos_dragged_into_another_order_keep_it_and_the_new_first_is_the_cover(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );
		$first    = $this->add_photo( $catch_id, '2026:06:14 06:32:10' );
		$second   = $this->add_photo( $catch_id, '2026:06:14 06:33:10' );
		$third    = $this->add_photo( $catch_id, '2026:06:14 06:34:10' );

		$response = $this->rest( 'PUT', "/wp/v2/catches/{$catch_id}", array( 'media' => array( $third, $first, $second ) ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( $third, $first, $second ), $this->media_of( $catch_id ) );
		$this->assertSame( $third, get_post_thumbnail_id( $catch_id ) );
	}

	public function test_an_order_that_leaves_photos_out_or_names_others_keeps_every_photo_once(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );
		$first    = $this->add_photo( $catch_id, '2026:06:14 06:32:10' );
		$second   = $this->add_photo( $catch_id, '2026:06:14 06:33:10' );
		$third    = $this->add_photo( $catch_id, '2026:06:14 06:34:10' );
		$other    = $this->add_photo( Catches::create( array() ), '2026:06:14 06:35:10' );

		// Such as an order sent while another photo was still arriving.
		$this->rest( 'PUT', "/wp/v2/catches/{$catch_id}", array( 'media' => array( $third, $other, $first ) ) );

		$this->assertSame( array( $third, $first, $second ), $this->media_of( $catch_id ), 'Photos left out should follow, and another catch\'s photo should be ignored.' );
	}

	public function test_removing_a_photo_deletes_it_and_the_next_becomes_the_cover(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );
		$first    = $this->add_photo( $catch_id, '2026:06:14 06:32:10' );
		$second   = $this->add_photo( $catch_id, '2026:06:14 06:33:10' );
		$file     = get_attached_file( $first );

		$response = $this->rest( 'DELETE', "/wp/v2/media/{$first}", array( 'force' => true ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertFileDoesNotExist( $file );
		$this->assertSame( array( $second ), $this->media_of( $catch_id ) );
		$this->assertSame( $second, get_post_thumbnail_id( $catch_id ) );

		$this->rest( 'DELETE', "/wp/v2/media/{$second}", array( 'force' => true ) );

		$this->assertSame( array(), $this->media_of( $catch_id ) );
		$this->assertSame( 0, get_post_thumbnail_id( $catch_id ), 'A catch without photos should have no cover.' );
	}

	public function test_the_first_photo_with_a_time_and_position_fills_an_empty_catch(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );

		$this->add_photo( $catch_id, '2026:06:14 06:32:10', 12.3456 );
		$this->add_photo( $catch_id, '2026:06:14 09:15:00', 13.5791 );

		$fields = Catches::get( $catch_id );
		$this->assertSame( '2026-06-14', $fields->local_date );
		$this->assertSame( '06:32', $fields->local_time );
		$this->assertSame( '-05:00', $fields->utc_offset );
		$this->assertTrue( $fields->utc_offset_given, 'The photo\'s offset should be the catch\'s own.' );
		$this->assertEqualsWithDelta( 12.3456, Catches::position( $catch_id )?->latitude, 0.0000001, 'The first photo\'s position should stay.' );
		$this->assertSame( '2026-06-14 11:32:00', get_post( $catch_id )->post_date_gmt, 'The catch should sort by when its photo was taken.' );
	}

	public function test_a_photo_without_a_time_or_position_leaves_them_for_the_next(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );
		$plain    = $this->upload_file( Sample_Image::jpeg( 400, 200 )->bytes(), 'screenshot.jpg', array( 'record' => $catch_id ) );
		$this->assertSame( 200, $plain->get_status() );

		$this->add_photo( $catch_id, '2026:06:14 06:32:10', 12.3456 );

		$this->assertSame( '2026-06-14', Catches::get( $catch_id )->local_date );
		$this->assertNotNull( Catches::position( $catch_id ) );
	}

	public function test_a_photo_never_overwrites_what_was_typed_or_pinned(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create(
			array(
				'local_date' => '2026-06-10',
				'local_time' => '05:00',
				'utc_offset' => '+01:00',
				'position'   => new Position( 14.2461, -47.1351 ),
			)
		);

		$this->add_photo( $catch_id, '2026:06:14 06:32:10', 12.3456 );

		$fields = Catches::get( $catch_id );
		$this->assertSame( array( '2026-06-10', '05:00', '+01:00' ), array( $fields->local_date, $fields->local_time, $fields->utc_offset ) );
		$this->assertEqualsWithDelta( 14.2461, Catches::position( $catch_id )?->latitude, 0.0000001 );
	}

	public function test_a_photo_taken_on_the_catchs_date_fills_its_empty_time_and_offset(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array( 'local_date' => '2026-06-14' ) );

		$this->add_photo( $catch_id, '2026:06:14 06:32:10' );

		$fields = Catches::get( $catch_id );
		$this->assertSame( '06:32', $fields->local_time );
		$this->assertSame( '-05:00', $fields->utc_offset );
	}

	public function test_a_photo_taken_on_another_day_leaves_the_catchs_time_and_offset_empty(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array( 'local_date' => '2026-06-13' ) );

		$this->add_photo( $catch_id, '2026:06:14 06:32:10' );

		$fields = Catches::get( $catch_id );
		$this->assertSame( '', $fields->local_time );
		$this->assertFalse( $fields->utc_offset_given );
		$this->assertNotNull( Catches::position( $catch_id ), 'Its position should still fill the empty one.' );
	}

	public function test_the_uploader_is_told_what_a_photo_filled_in(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array( 'local_date' => '2026-06-14' ) );

		$response = $this->upload_file( $this->catch_photo(), 'catch.jpg', array( 'record' => $catch_id ) );

		$filled = $response->get_data()['added']['filled'];
		$this->assertSame(
			array(
				'local_time' => '06:32',
				'utc_offset' => '-05:00',
			),
			array_diff_key( $filled, array_flip( array( 'latitude', 'longitude' ) ) )
		);
		$this->assertEqualsWithDelta( 12.3456, $filled['latitude'], 0.0000001 );
		$this->assertEqualsWithDelta( -45.6789, $filled['longitude'], 0.0000001 );
	}

	public function test_an_editor_who_may_not_see_exact_positions_is_not_told_the_position_a_photo_filled_in(): void {
		$this->sign_in_as( 'editor' );
		wp_get_current_user()->add_cap( Creel\Permissions::SEE_EXACT_POSITIONS, false );
		$catch_id = Catches::create( array() );

		$response = $this->upload_file( $this->catch_photo(), 'catch.jpg', array( 'record' => $catch_id ) );

		$this->assertArrayNotHasKey( 'latitude', $response->get_data()['added']['filled'] );
		$this->assertStringNotContainsString( '12.345', (string) wp_json_encode( $response->get_data() ) );
		$this->assertNotNull( Catches::position( $catch_id ), 'The position should still fill the catch\'s.' );
	}

	public function test_a_photo_sent_to_a_new_catch_makes_a_draft_catch_when_it_arrives(): void {
		$this->sign_in_as( 'editor' );
		$photo  = $this->catch_photo();
		$upload = $this->start_upload( $photo, 'catch.jpg', array( 'new_catch' => true ) )->get_data()['upload'];
		$this->send_piece( $upload, 0, substr( $photo, 0, 1000 ) );

		$this->assertSame( array(), $this->catches(), 'No catch should be made before the file arrives.' );

		$added    = $this->send_piece( $upload, 1000, substr( $photo, 1000 ) )->get_data()['added'];
		$catch_id = $added['record'];
		$this->assertSame( array( $catch_id ), $this->catches() );
		$this->assertSame( 'draft', get_post_status( $catch_id ) );
		$this->assertSame( array( $added['attachment'] ), $this->media_of( $catch_id ) );
		$this->assertSame( '2026-06-14', Catches::get( $catch_id )->local_date, 'The photo should fill in the new catch.' );
	}

	public function test_a_refused_file_makes_no_new_catch(): void {
		$this->sign_in_as( 'editor' );

		$this->upload_file( substr( $this->catch_photo(), 0, 120 ), 'damaged.jpg', array( 'new_catch' => true ) );

		$this->assertSame( array(), $this->catches() );
	}

	public function test_permanently_deleting_a_catch_deletes_its_photos(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );
		$photo    = $this->add_photo( $catch_id, '2026:06:14 06:32:10' );
		$files    = $this->stored_files( $photo );
		$kept     = $this->add_photo( Catches::create( array() ), '2026:06:14 06:33:10' );

		wp_trash_post( $catch_id );

		$this->assertNotNull( get_post( $photo ), 'A catch in the Trash should keep its photos, so it can be restored.' );

		wp_delete_post( $catch_id, true );

		$this->assertNull( get_post( $photo ) );
		foreach ( $files as $file ) {
			$this->assertFileDoesNotExist( $file, 'No copy of a deleted catch\'s photo should stay reachable.' );
		}
		$this->assertNotNull( get_post( $kept ), 'Other catches\' photos should stay.' );
	}

	public function test_a_photo_added_to_two_catches_is_stored_twice(): void {
		$this->sign_in_as( 'editor' );
		$first  = Catches::create( array() );
		$second = Catches::create( array() );
		$photo  = $this->catch_photo();

		$on_first  = $this->upload_file( $photo, 'two-fish.jpg', array( 'record' => $first ) )->get_data()['added']['attachment'];
		$on_second = $this->upload_file( $photo, 'two-fish.jpg', array( 'record' => $second ) )->get_data()['added']['attachment'];

		$this->assertNotSame( $on_first, $on_second );
		$this->assertNotSame( get_attached_file( $on_first ), get_attached_file( $on_second ), 'Each catch should have its own copy.' );
		$this->assertSame( array( $on_second ), $this->media_of( $second ) );

		wp_delete_post( $first, true );

		$this->assertFileExists( get_attached_file( $on_second ), 'Deleting one catch should leave the other\'s copy.' );
	}

	public function test_a_copy_of_a_photo_already_on_the_catch_is_not_stored_again_but_fills_its_empty_position(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );
		// The phone's browser sends photos without their position.
		$from_phone = $this->upload_file( $this->catch_photo( '2026:06:14 06:32:10', 0.0, 0.0 ), 'catch.jpg', array( 'record' => $catch_id ) )->get_data()['added']['attachment'];
		$this->assertNull( Catches::position( $catch_id ) );

		// The same photo, from the PC's copy of the camera folder.
		$added = $this->upload_file( $this->catch_photo( '2026:06:14 06:32:10', 12.3456, -45.6789 ), 'catch.jpg', array( 'record' => $catch_id ) )->get_data()['added'];

		$this->assertTrue( $added['duplicate'] );
		$this->assertSame( $from_phone, $added['attachment'], 'The uploader should be told the copy creel already has.' );
		$this->assertSame( array( $from_phone ), $this->media_of( $catch_id ) );
		$this->assertCount( 1, get_children( array( 'post_parent' => $catch_id ) ), 'The copy should not be stored.' );
		$this->assertEqualsWithDelta( 12.3456, Catches::position( $catch_id )?->latitude, 0.0000001, 'Its position should fill the catch\'s.' );
	}

	public function test_a_file_with_the_same_contents_is_the_same_photo(): void {
		$this->sign_in_as( 'editor' );
		$catch_id   = Catches::create( array() );
		$screenshot = Sample_Image::png( 400, 200 )->bytes();
		$first      = $this->upload_file( $screenshot, 'screenshot.png', array( 'record' => $catch_id ) )->get_data()['added']['attachment'];

		$again = $this->upload_file( $screenshot, 'screenshot-copy.png', array( 'record' => $catch_id ) )->get_data()['added'];

		$this->assertTrue( $again['duplicate'] );
		$this->assertSame( $first, $again['attachment'] );
	}

	public function test_a_file_creel_already_has_sent_for_a_new_catch_makes_none(): void {
		$this->sign_in_as( 'editor' );
		$catch_id   = Catches::create( array() );
		$screenshot = Sample_Image::png( 400, 200 )->bytes();
		$first      = $this->upload_file( $screenshot, 'screenshot.png', array( 'record' => $catch_id ) )->get_data()['added']['attachment'];

		// With no time or image ID, the browser can't tell; the server knows it by its contents.
		$again = $this->upload_file( $screenshot, 'screenshot-copy.png', array( 'new_catch' => true ) )->get_data()['added'];

		$this->assertTrue( $again['duplicate'] );
		$this->assertSame( $first, $again['attachment'] );
		$this->assertSame( $catch_id, $again['record'], 'The uploader should be told the catch that has it.' );
		$this->assertSame( array( $catch_id ), $this->catches(), 'No new catch should be made.' );
		$this->assertSame( array( $first ), $this->media_of( $catch_id ) );
	}

	public function test_the_check_says_which_files_creel_already_has_and_on_which_catch(): void {
		$this->sign_in_as( 'editor' );
		$with_position    = Catches::create( array( 'position' => new Position( 14.2461, -47.1351 ) ) );
		$without_position = Catches::create( array() );
		$by_moment        = $this->upload_file( $this->catch_photo( '2026:06:14 06:32:10', 0.0, 0.0, '' ), 'a.jpg', array( 'record' => $with_position ) )->get_data()['added']['attachment'];
		$by_id            = $this->upload_file( $this->catch_photo( '2026:06:14 07:00:00', 0.0, 0.0, 'D00D00D00D00D00D' ), 'b.jpg', array( 'record' => $without_position ) )->get_data()['added']['attachment'];
		$trashed          = Catches::create( array() );
		$this->upload_file( $this->catch_photo( '2026:06:14 08:00:00', 0.0, 0.0, '' ), 'c.jpg', array( 'record' => $trashed ) );
		wp_trash_post( $trashed );

		$answers = $this->rest(
			'POST',
			'/creel/v1/uploads/check',
			array(
				'files' => array(
					array(
						'name'           => 'IMG_1.jpg',
						'size'           => 1000,
						'capture_moment' => '2026-06-14 06:32:10.47',
						'has_position'   => true,
					),
					array(
						'name'         => 'IMG_2.jpg',
						'size'         => 1000,
						'image_id'     => 'D00D00D00D00D00D',
						'has_position' => true,
					),
					array(
						'name'           => 'IMG_3.jpg',
						'size'           => 1000,
						'capture_moment' => '2026-06-14 06:32:11.47',
					),
					array(
						'name'           => 'IMG_4.jpg',
						'size'           => 1000,
						'capture_moment' => '2026-06-14 08:00:00.47',
					),
				),
			)
		)->get_data()['files'];

		$this->assertSame(
			array(
				'attachment' => $by_moment,
				'record'     => $with_position,
			),
			$answers[0]['existing'],
			'Found by when it was taken, to the hundredth of a second.'
		);
		$this->assertFalse( $answers[0]['fills_position'], 'Its catch has a position already.' );
		$this->assertSame(
			array(
				'attachment' => $by_id,
				'record'     => $without_position,
			),
			$answers[1]['existing'],
			'Found by the camera\'s ID for it.'
		);
		$this->assertTrue( $answers[1]['fills_position'], 'Its position would fill its catch\'s.' );
		$this->assertNull( $answers[2]['existing'], 'A photo taken a second later is another photo.' );
		$this->assertNull( $answers[3]['existing'], 'A photo on a catch in the Trash doesn\'t count.' );
	}

	public function test_the_check_points_to_the_copy_on_the_catch_asked_about(): void {
		$this->sign_in_as( 'editor' );
		$first  = Catches::create( array() );
		$second = Catches::create( array() );
		$this->upload_file( $this->catch_photo(), 'two-fish.jpg', array( 'record' => $first ) );
		$on_second = $this->upload_file( $this->catch_photo(), 'two-fish.jpg', array( 'record' => $second ) )->get_data()['added']['attachment'];

		$answer = $this->rest(
			'POST',
			'/creel/v1/uploads/check',
			array(
				'record' => $second,
				'files'  => array(
					array(
						'name'     => 'two-fish.jpg',
						'size'     => 1000,
						'image_id' => 'C0FFEE00C0FFEE00C0FFEE00C0FFEE00',
					),
				),
			)
		)->get_data()['files'][0];

		$this->assertSame(
			array(
				'attachment' => $on_second,
				'record'     => $second,
			),
			$answer['existing']
		);
	}

	public function test_catch_photos_are_left_out_of_wordpress_media_route(): void {
		$owner    = $this->sign_in_as( 'editor' );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
		$photo    = $this->add_photo( $catch_id, '2026:06:14 06:32:10' );
		$request  = new WP_REST_Request( 'POST', '/wp/v2/media' );
		$request->set_param( 'post', self::factory()->post->create() );
		$request->set_header( 'Content-Type', 'image/png' );
		$request->set_header( 'Content-Disposition', 'attachment; filename="chart.png"' );
		$request->set_body( Sample_Image::png( 400, 200 )->bytes() );
		$in_post = rest_do_request( $request )->get_data()['id'];

		foreach ( array(
			'a visitor' => 0,
			'the owner' => $owner,
		) as $who => $user_id ) {
			wp_set_current_user( $user_id );
			$listed = wp_list_pluck( $this->rest( 'GET', '/wp/v2/media', array( 'per_page' => 100 ) )->get_data(), 'id' );
			$this->assertContains( $in_post, $listed, "The media route should still list a post's image to {$who}." );
			$this->assertNotContains( $photo, $listed, "The media route should not list a catch's photo to {$who}." );
		}

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->rest( 'GET', "/wp/v2/media/{$photo}" )->get_status() );
		$this->sign_in_as( 'author' );
		$this->assertSame( 403, $this->rest( 'GET', "/wp/v2/media/{$photo}" )->get_status() );
		wp_set_current_user( $owner );
		$this->assertSame( 200, $this->rest( 'GET', "/wp/v2/media/{$photo}" )->get_status(), 'The catch\'s editors may still read it, such as when it\'s placed in a post.' );
	}

	public function test_the_catch_page_shows_its_photos_in_order(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
		$first    = $this->add_photo( $catch_id, '2026:06:14 06:32:10' );
		$second   = $this->add_photo( $catch_id, '2026:06:14 06:33:10' );
		$this->rest( 'PUT', "/wp/v2/catches/{$catch_id}", array( 'media' => array( $second, $first ) ) );
		wp_set_current_user( 0 );

		$photos = $this->section( 'photos-and-videos', $this->request_page( get_permalink( $catch_id ) )['html'] );

		$shown = array();
		foreach ( array( $first, $second ) as $photo ) {
			$name = pathinfo( get_attached_file( $photo ), PATHINFO_FILENAME );
			$this->assertStringContainsString( $name, $photos );
			$shown[ $photo ] = strpos( $photos, $name );
		}
		$this->assertLessThan( $shown[ $first ], $shown[ $second ], 'The photos should be shown in the angler\'s order.' );
		$this->assertStringContainsString( 'alt="', $photos, 'Each photo should say what it shows.' );
	}

	public function test_a_catch_without_photos_shows_no_photos_section(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);

		$this->assertStringNotContainsString( 'wp-block-creel-photos-and-videos', $this->request_page( get_permalink( $catch_id ) )['html'] );
	}

	public function test_in_the_site_editor_the_photos_section_shows_what_goes_there(): void {
		$this->sign_in_as( 'editor' );

		$preview = $this->rest( 'GET', '/wp/v2/block-renderer/creel/photos-and-videos', array( 'context' => 'edit' ) );

		$this->assertSame( 200, $preview->get_status() );
		$this->assertStringContainsString( 'wp-block-creel-photos-and-videos', $preview->get_data()['rendered'] );
	}

	/**
	 * Every catch, of any status.
	 *
	 * @return int[] Their IDs.
	 */
	private function catches(): array {
		return get_posts(
			array(
				'post_type'   => Catches::POST_TYPE,
				'post_status' => 'any',
				'fields'      => 'ids',
			)
		);
	}

	/**
	 * Every file WordPress stores for an attachment: the file, any original it was made from, and
	 * each smaller size.
	 *
	 * @param int $attachment_id The attachment.
	 * @return string[] The files' paths.
	 */
	private function stored_files( int $attachment_id ): array {
		$file     = get_attached_file( $attachment_id );
		$metadata = wp_get_attachment_metadata( $attachment_id );
		$files    = array( $file );
		foreach ( $metadata['sizes'] ?? array() as $size ) {
			$files[] = dirname( $file ) . '/' . $size['file'];
		}

		return $files;
	}

	/**
	 * Adds a photo to a catch through creel's uploader, as the signed-in user.
	 *
	 * @param int    $catch_id The catch.
	 * @param string $taken    When the photo was taken, as EXIF writes it.
	 * @param float  $latitude Where, or 0.0 for a photo with no position.
	 * @return int The photo's attachment ID.
	 */
	private function add_photo( int $catch_id, string $taken, float $latitude = 12.3456 ): int {
		$response = $this->upload_file( $this->catch_photo( $taken, $latitude, $latitude ? -45.6789 : 0.0, md5( $taken ) ), 'photo-' . substr( md5( $taken ), 0, 8 ) . '.jpg', array( 'record' => $catch_id ) );
		$this->assertSame( 200, $response->get_status(), 'The photo should upload.' );

		return $response->get_data()['added']['attachment'];
	}

	/**
	 * A catch's photos in order, as its editors get them through the catches route.
	 *
	 * @param int $catch_id The catch.
	 * @return int[] The photos' attachment IDs.
	 */
	private function media_of( int $catch_id ): array {
		return $this->rest( 'GET', "/wp/v2/catches/{$catch_id}" )->get_data()['media'];
	}
}
