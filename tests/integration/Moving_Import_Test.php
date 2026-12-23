<?php
/**
 * Moving_Import_Test: a journal moved to another site with Tools › Export and the WordPress Importer.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\First_Published;
use Creel\Gear;
use Creel\Mentions;
use Creel\Plugin;
use Creel\Position;
use Creel\Record_Files;
use Creel\Sessions;
use Creel\Settings;
use Creel\Settings_Screen;
use Creel\Starting_Content;
use Creel\Story_Files;
use Creel\Upgrades;
use Creel\Videos;
use Creel\Web_Versions;

/**
 * A whole journal moves into a fresh site, with creel active there first: WordPress's importer
 * brings the records, and creel fixes what it leaves.
 *
 * Each test runs in a process of its own, as WordPress's export runs once per request.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class Moving_Import_Test extends Journal_Test_Case {

	public function test_a_moved_catch_keeps_its_address_exact_position_and_private_note(): void {
		$this->sign_in_as( 'administrator' );
		$catch_id = $this->publish_catch(
			array(
				'species'      => 'Walleye',
				'local_date'   => '2026-06-14',
				'local_time'   => '06:32',
				'length_cm'    => 51,
				'position'     => new Position( 12.3456789, -45.6789123 ),
				'private_note' => 'Off the second buoy.',
			)
		);
		$address  = get_permalink( $catch_id );

		$this->move_journal();

		$moved = url_to_postid( $address );
		$this->assertNotSame( 0, $moved, 'The catch should be at its old address.' );
		$this->assertNotSame( $catch_id, $moved, 'The fresh site gives it a new ID.' );
		$this->assertSame( 'publish', get_post_status( $moved ) );
		$this->assertSame( 'Walleye', Catches::get( $moved )->species->name );
		$this->assertSame( '2026-06-14', Catches::get( $moved )->local_date );
		$this->assertEquals( new Position( 12.3456789, -45.6789123 ), Catches::position( $moved ) );
		$this->assertSame( 'Off the second buoy.', Catches::private_note( $moved ) );
	}

	public function test_a_moved_catch_keeps_its_fishing_session_and_gear(): void {
		$this->sign_in_as( 'administrator' );
		$parts           = array(
			'rod'       => $this->gear( 'Tidecaster Rod', 'rod' ),
			'reel'      => $this->gear( 'Driftline 2500 Reel', 'reel' ),
			'main_line' => $this->gear( '20 lb Braid', 'line' ),
			'leader'    => $this->gear( '12 lb Fluoro Leader', 'line' ),
		);
		$combo           = $this->gear( 'Combo 4', 'combo', $parts );
		$session_id      = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$catch_id        = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'session'    => $session_id,
				'combo'      => $combo,
				'bait'       => $this->gear( 'Glow Grub', 'bait' ),
				'tackle'     => array( $this->gear( '1/4 oz Jig Head', 'tackle' ), $this->gear( 'Duo Lock Snap', 'tackle' ) ),
			)
		);
		$catch_address   = get_permalink( $catch_id );
		$session_address = get_permalink( $session_id );

		$this->move_journal();

		$moved = Catches::get( url_to_postid( $catch_address ) );
		$this->assertSame( url_to_postid( $session_address ), $moved->session, 'The catch should be in its moved session.' );
		$this->assertSame( 'Combo 4', get_the_title( $moved->gear->combo ) );
		$this->assertSame( array( 'Tidecaster Rod', 'Driftline 2500 Reel', '20 lb Braid', '12 lb Fluoro Leader' ), array_values( array_map( 'get_the_title', $moved->gear->parts() ) ), 'The catch keeps its copy of the parts.' );
		$this->assertSame( 'Glow Grub', get_the_title( $moved->gear->bait ) );
		$this->assertSame( array( '1/4 oz Jig Head', 'Duo Lock Snap' ), array_map( 'get_the_title', $moved->gear->tackle ), 'Tackle keeps its order.' );
		$this->assertSame( array( 'Tidecaster Rod', 'Driftline 2500 Reel', '20 lb Braid', '12 lb Fluoro Leader' ), array_values( array_map( 'get_the_title', Gear::get( $moved->gear->combo )->parts() ) ), 'The combo keeps its parts.' );
	}

	public function test_moved_records_keep_when_they_were_first_published_so_the_feed_sends_nothing_again(): void {
		$this->sign_in_as( 'administrator' );
		$fished          = wp_date( 'Y-m-d', strtotime( '-2 days' ) );
		$session_id      = $this->publish_session(
			array(
				'local_date' => $fished,
				'location'   => 'Breakwater Light',
			)
		);
		$catch_id        = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => $fished,
			)
		);
		$first_published = array(
			get_permalink( $session_id ) => First_Published::of( $session_id ),
			get_permalink( $catch_id )   => First_Published::of( $catch_id ),
		);
		$this->assertNotContains( null, $first_published );
		// The import is later, to the second.
		$this->wait_for_the_next_second();

		$this->move_journal();

		foreach ( $first_published as $address => $moment ) {
			$moved = url_to_postid( $address );
			$this->assertNotSame( 0, $moved, "{$address} should have moved." );
			$this->assertEquals( $moment, First_Published::of( $moved ), "{$address} keeps when it was first published." );
		}
		wp_set_current_user( 0 );
		$items = array_column( $this->main_feed_items(), 'date', 'link' );
		$this->assertSame( reset( $first_published )->format( 'D, d M Y H:i:s +0000' ), $items[ key( $first_published ) ] ?? null, 'The moved session is in the feed where it was, not sent out again.' );
	}

	public function test_importing_the_file_again_leaves_the_moved_records_as_the_first_import_left_them(): void {
		$this->sign_in_as( 'administrator' );
		$rod             = $this->gear( 'Tidecaster Rod', 'rod' );
		$session_id      = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$catch_id        = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'session'    => $session_id,
				'rod'        => $rod,
				'tackle'     => array( $this->gear( '1/4 oz Jig Head', 'tackle' ), $this->gear( 'Duo Lock Snap', 'tackle' ) ),
				'position'   => new Position( 12.3456789, -45.6789123 ),
			)
		);
		$post_id         = self::factory()->post->create(
			array(
				'post_title'   => 'June on the pier',
				'post_content' => sprintf( '<!-- wp:creel/catch-list {"catchIds":[%d]} /-->', $catch_id ),
			)
		);
		$catch_address   = get_permalink( $catch_id );
		$session_address = get_permalink( $session_id );
		$post_address    = get_permalink( $post_id );
		$file            = $this->export_journal();
		$this->move_to_fresh_site( $file );
		// The rod and the session swap IDs: each record's ID here was another's on the old site.
		$this->import_journal(
			$file,
			true,
			array(
				$rod        => $session_id,
				$session_id => $rod,
			)
		);

		// As after an import that stopped partway and was started again.
		$this->import_journal( $file );

		$moved = Catches::get( url_to_postid( $catch_address ) );
		$this->assertCount( 1, get_posts( array( 'post_type' => Catches::POST_TYPE ) ), 'The catch is there once.' );
		$this->assertSame( url_to_postid( $session_address ), $moved->session, 'The catch is still in its moved session.' );
		$this->assertSame( 'Tidecaster Rod', get_the_title( $moved->gear->rod ) );
		$this->assertSame( array( '1/4 oz Jig Head', 'Duo Lock Snap' ), array_map( 'get_the_title', $moved->gear->tackle ), 'The tackle is there once each.' );
		$this->assertEquals( new Position( 12.3456789, -45.6789123 ), Catches::position( url_to_postid( $catch_address ) ) );
		$this->assertStringContainsString( sprintf( '{"catchIds":[%d]}', url_to_postid( $catch_address ) ), get_post_field( 'post_content', url_to_postid( $post_address ) ), 'The post\'s Catch list still shows the catch.' );
	}

	public function test_importing_the_file_again_after_an_import_stopped_partway_fixes_what_that_one_left(): void {
		$this->sign_in_as( 'administrator' );
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$catch_id   = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'session'    => $session_id,
				'tackle'     => array( $this->gear( '1/4 oz Jig Head', 'tackle' ) ),
			)
		);
		$post_id    = self::factory()->post->create(
			array(
				'post_title'   => 'June on the pier',
				'post_content' => sprintf( '<!-- wp:creel/catch-list {"catchIds":[%d]} /-->', $catch_id ),
			)
		);
		$addresses  = array_map( 'get_permalink', array( $catch_id, $session_id, $post_id ) );
		$file       = $this->export_journal();
		$this->move_to_fresh_site( $file );
		$this->import_stopping_before_its_end( $file );

		$this->import_journal( $file );

		list( $catch, $session, $post ) = array_map( 'url_to_postid', $addresses );
		$this->assertSame( $session, Catches::get( $catch )->session );
		$this->assertSame( array( '1/4 oz Jig Head' ), array_map( 'get_the_title', Catches::get( $catch )->gear->tackle ) );
		$this->assertStringContainsString( sprintf( '{"catchIds":[%d]}', $catch ), get_post_field( 'post_content', $post ) );
	}

	public function test_a_site_with_a_journal_of_its_own_is_asked_even_while_creels_settings_there_are_as_it_started(): void {
		$this->sign_in_as( 'administrator' );
		$this->set_privacy( array( 'default_level' => 'exact' ) );
		$file = $this->export_journal();
		$this->move_to_fresh_site( $file );
		$this->publish_catch(
			array(
				'species'    => 'Northern Pike',
				'local_date' => '2026-07-01',
			)
		);

		$this->import_journal( $file );

		$this->assertSame( 'approximate', Settings::privacy()->default_level, 'The catches here are kept as private as they were.' );
		$this->assertStringContainsString( 'differ from creel\'s here: Default privacy level.', $this->notices() );
	}

	public function test_moved_photos_keep_their_order_and_their_records_keep_their_covers(): void {
		$this->sign_in_as( 'administrator' );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
		$first    = $this->add_file_to( $this->catch_photo( '2026:06:14 06:32:10', 12.3456, -45.6789, 'A1' ), 'first.jpg', $catch_id );
		$second   = $this->add_file_to( $this->catch_photo( '2026:06:14 06:35:10', 12.3456, -45.6789, 'B2' ), 'second.jpg', $catch_id );
		$this->assertTrue( Catches::update( $catch_id, array( 'media' => array( $second, $first ) ) ) );

		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$dock       = $this->add_file_to( $this->catch_photo( '2026:06:14 05:50:10', 12.3456, -45.6789, 'C3' ), 'dock.jpg', $session_id );
		$this->assertTrue( Sessions::update( $session_id, array( 'cover' => $dock ) ) );

		$rod_photo = $this->upload_to_media_library( $this->catch_photo( '2026:05:01 12:00:00', 12.3456, -45.6789, 'D4' ), 'rod.jpg' )->get_data()['id'];
		$this->gear( 'Tidecaster Rod', 'rod', array( 'photo' => $rod_photo ) );

		$catch_address   = get_permalink( $catch_id );
		$session_address = get_permalink( $session_id );

		$this->move_journal();

		$moved_catch = url_to_postid( $catch_address );
		$this->assertSame( array( 'second', 'first' ), array_map( 'get_the_title', Catches::get( $moved_catch )->media ), 'The photos keep their order.' );
		$this->assertSame( 'second', get_the_title( Record_Files::cover( $moved_catch ) ), 'The cover is the first photo.' );
		$this->assertSame( 'dock', get_the_title( Sessions::get( url_to_postid( $session_address ) )->cover ), 'The session keeps the cover picked.' );
		$this->assertSame( 'rod', get_the_title( Gear::get( Gear::named( 'Tidecaster Rod', 'rod' ) )->photo ) );
	}

	public function test_a_moved_video_keeps_its_poster_which_stays_its_catchs_cover(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
		$this->add_file_to( Sample_Video::clip()->bytes(), 'clip.mp4', $catch_id );
		$this->run_background_jobs();
		$address = get_permalink( $catch_id );

		$this->move_journal();

		$moved = url_to_postid( $address );
		$video = Catches::get( $moved )->media[0] ?? 0;
		$this->assertSame( 'clip', get_the_title( $video ) );
		$poster = Videos::poster_of( $video );
		$this->assertNotSame( 0, $poster, 'The video keeps a poster.' );
		$this->assertSame( $video, wp_get_post_parent_id( $poster ), 'The poster is the video\'s own.' );
		$this->assertSame( $poster, Record_Files::cover( $moved ), 'With no photo, the poster is the catch\'s cover.' );
		$this->assertStringContainsString( '<video', $this->page_as_visitor( $moved ), 'The video plays on the catch\'s page.' );
	}

	public function test_a_moved_videos_kept_original_is_kept_beside_it_again(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		update_option( Settings::OPTION, array( 'keep_video_originals' => true ) + (array) get_option( Settings::OPTION, array() ) );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
		$this->add_file_to( Sample_Video::clip()->bytes(), 'clip.mp4', $catch_id );
		$this->run_background_jobs();
		$kept = Web_Versions::kept_original( Catches::get( $catch_id )->media[0] ?? 0 );
		$this->assertNotSame( '', $kept, 'The old site keeps the clip\'s original.' );
		$original = (string) file_get_contents( $kept ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		$address  = get_permalink( $catch_id );

		$this->move_journal();

		$video     = Catches::get( url_to_postid( $address ) )->media[0] ?? 0;
		$kept_here = Web_Versions::kept_original( $video );
		$this->assertNotSame( '', $kept_here, 'The moved video has its original kept again.' );
		$this->assertSame( $original, file_get_contents( $kept_here ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		$this->assertEqualsCanonicalizing(
			array( $video, Videos::poster_of( $video ) ),
			get_posts(
				array(
					'post_type'   => 'attachment',
					'post_status' => 'any',
					'fields'      => 'ids',
				)
			),
			'The original isn\'t a file of the Media Library.'
		);
	}

	public function test_a_kept_original_is_never_a_public_file_even_while_an_import_stops_partway(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		update_option( Settings::OPTION, array( 'keep_video_originals' => true ) + (array) get_option( Settings::OPTION, array() ) );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
		$this->add_file_to( Sample_Video::clip()->bytes(), 'clip.mp4', $catch_id );
		$this->run_background_jobs();
		$address = get_permalink( $catch_id );
		$file    = $this->export_journal();
		$this->move_to_fresh_site( $file );

		$this->import_stopping_before_its_end( $file );

		$library = array_map( 'get_attached_file', get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'fields' => 'ids' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- A test's query.
		$this->assertCount( 2, $library, 'The Media Library holds the video and its poster.' );
		$this->assertSame( array(), preg_grep( '/-original\.mp4$/', $library ), 'No file of the Media Library is an original.' );
		$this->assertSame( array(), $this->public_files_named( '-original.mp4' ) );
		$this->import_journal( $file );
		$video = Catches::get( url_to_postid( $address ) )->media[0] ?? 0;
		$this->assertNotSame( '', Web_Versions::kept_original( $video ), 'Imported again, the video has its original kept.' );
		$this->assertSame( array(), $this->public_files_named( '-original.mp4' ) );
	}

	public function test_a_moved_videos_poster_that_didnt_come_across_is_none_of_the_new_sites_files(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
		$this->add_file_to( Sample_Video::clip()->bytes(), 'clip.mp4', $catch_id );
		$this->run_background_jobs();
		$poster  = Videos::poster_of( Catches::get( $catch_id )->media[0] ?? 0 );
		$gone    = wp_get_attachment_url( $poster );
		$address = get_permalink( $catch_id );
		$file    = $this->export_journal();
		$this->move_to_fresh_site( $file );
		// The new site's own photo happens to have the ID the poster had.
		self::factory()->attachment->create_object(
			array(
				'import_id'      => $poster,
				'file'           => 'someone-elses.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);
		$lost = static fn( mixed $answer, array $args, string $url ): mixed => $url === $gone ? new WP_Error( 'http_request_failed', 'Not found.' ) : $answer;
		add_filter( 'pre_http_request', $lost, 20, 3 );

		$this->import_journal( $file );

		$video = Catches::get( url_to_postid( $address ) )->media[0] ?? 0;
		$this->assertNotSame( 0, $video, 'The video came across.' );
		$this->assertSame( 0, (int) get_post_thumbnail_id( $video ), 'WordPress shows no one else\'s image as its poster.' );
	}

	public function test_covers_whose_files_didnt_come_across_point_at_none_of_the_new_sites_files(): void {
		$this->sign_in_as( 'administrator' );
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$dock       = $this->add_file_to( $this->catch_photo( '2026:06:14 05:50:10', 12.3456, -45.6789, 'C3' ), 'dock.jpg', $session_id );
		$this->assertTrue( Sessions::update( $session_id, array( 'cover' => $dock ) ) );
		$rod_photo = $this->upload_to_media_library( $this->catch_photo( '2026:05:01 12:00:00', 12.3456, -45.6789, 'D4' ), 'rod.jpg' )->get_data()['id'];
		$this->gear( 'Tidecaster Rod', 'rod', array( 'photo' => $rod_photo ) );
		$address = get_permalink( $session_id );

		$file = $this->export_journal();
		$this->move_to_fresh_site( $file );
		// The new site's own photos happen to have the IDs the old site's had.
		foreach ( array( $dock, $rod_photo ) as $taken ) {
			self::factory()->attachment->create_object(
				array(
					'import_id'      => $taken,
					'file'           => 'someone-elses.jpg',
					'post_mime_type' => 'image/jpeg',
				)
			);
		}
		$this->import_journal( $file, false );

		$this->assertSame( 0, Sessions::get( url_to_postid( $address ) )->cover );
		$this->assertSame( 0, Gear::get( Gear::named( 'Tidecaster Rod', 'rod' ) )->photo );
	}

	public function test_a_moved_posts_blocks_keep_what_they_chose_and_the_post_its_mentions(): void {
		$this->sign_in_as( 'administrator' );
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$walleye    = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'session'    => $session_id,
			)
		);
		$pike       = $this->publish_catch(
			array(
				'species'    => 'Northern Pike',
				'local_date' => '2026-06-15',
				'location'   => 'Mill Pond',
			)
		);
		$rod        = $this->gear( 'Tidecaster Rod', 'rod' );
		$combo      = $this->gear( 'Combo 4', 'combo', array( 'rod' => $rod ) );
		$spare_rod  = $this->gear( 'Spare Rod', 'rod' );
		$species    = Catches::get( $walleye )->species->term_id;
		$location   = Catches::get( $pike )->location->term_id;
		$post_id    = self::factory()->post->create(
			array(
				'post_name'    => 'opening-weekend',
				'post_content' => implode(
					"\n\n",
					array(
						'<!-- wp:creel/catch-list {"source":"chosen","catchIds":[' . $pike . ',' . $walleye . ']} /-->',
						'<!-- wp:creel/catch-list {"source":"session","sessionId":' . $session_id . '} /-->',
						'<!-- wp:creel/map {"source":"species","speciesId":' . $species . '} /-->',
						'<!-- wp:creel/map {"source":"location","locationId":' . $location . '} /-->',
						'<!-- wp:creel/session-list {"source":"chosen","sessionIds":[' . $session_id . ']} /-->',
						'<!-- wp:creel/gear-card {"items":[{"id":' . $combo . ',"parts":{"rod":' . $spare_rod . '}}]} /-->',
					)
				),
			)
		);
		$this->assertCount( 3, Mentions::of_post( $post_id ) );
		$addresses = array_map(
			'get_permalink',
			array(
				'pike'    => $pike,
				'walleye' => $walleye,
				'session' => $session_id,
			)
		);

		$this->move_journal();

		$moved  = array_map( 'url_to_postid', $addresses );
		$post   = get_page_by_path( 'opening-weekend', OBJECT, 'post' );
		$blocks = array_values( array_filter( parse_blocks( $post->post_content ), static fn( array $block ): bool => null !== $block['blockName'] ) );
		$this->assertSame( array( $moved['pike'], $moved['walleye'] ), $blocks[0]['attrs']['catchIds'] );
		$this->assertSame( $moved['session'], $blocks[1]['attrs']['sessionId'] );
		$this->assertSame( get_term_by( 'slug', 'walleye', 'creel_species' )->term_id, $blocks[2]['attrs']['speciesId'] );
		$this->assertSame( get_term_by( 'slug', 'mill-pond', 'creel_location' )->term_id, $blocks[3]['attrs']['locationId'] );
		$this->assertSame( array( $moved['session'] ), $blocks[4]['attrs']['sessionIds'] );
		$this->assertSame(
			array(
				array(
					'id'    => Gear::named( 'Combo 4', 'combo' ),
					'parts' => array( 'rod' => Gear::named( 'Spare Rod', 'rod' ) ),
				),
			),
			$blocks[5]['attrs']['items']
		);
		$this->assertEqualsCanonicalizing( array_values( $moved ), Mentions::of_post( $post->ID ), 'The post mentions the moved catches and session, once each.' );
	}

	public function test_a_moved_sessions_story_places_its_moved_photos(): void {
		$this->sign_in_as( 'administrator' );
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$dock       = $this->add_file_to( $this->catch_photo( '2026:06:14 05:50:10', 12.3456, -45.6789, 'C3' ), 'dock.jpg', $session_id );
		$sunrise    = $this->add_file_to( $this->catch_photo( '2026:06:14 05:55:10', 12.3456, -45.6789, 'E5' ), 'sunrise.jpg', $session_id );
		$story      = "Calm at first light.\n\n" . $this->placed_in_story( $session_id, $dock ) . "\n\n[gallery ids=\"{$sunrise},{$dock}\"]";
		$this->assertTrue( Sessions::update( $session_id, array( 'story' => $story ) ) );
		$address = get_permalink( $session_id );

		$this->move_journal();

		$moved = get_post( url_to_postid( $address ) );
		$this->assertSame( array( 'dock', 'sunrise', 'dock' ), array_map( 'get_the_title', Story_Files::photos( $moved->post_content ) ) );
		$this->assertStringStartsWith( 'Calm at first light.', $moved->post_content );
	}

	public function test_the_moved_pages_take_the_place_of_those_creel_made_here(): void {
		$this->sign_in_as( 'administrator' );
		$this->pages_made_last_winter();
		wp_update_post(
			array(
				'ID'           => Starting_Content::map_page(),
				'post_content' => "<!-- wp:paragraph -->\n<p>Where I fished this year.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:creel/map {\"fillScreen\":true,\"align\":\"full\"} /-->",
			)
		);

		$this->move_journal();

		$map = get_page_by_path( 'map' );
		$this->assertSame( Starting_Content::map_page(), $map->ID ?? 0, 'The moved Map page is creel\'s Map page here, at /map/.' );
		$this->assertStringContainsString( 'Where I fished this year.', $map->post_content );
		$this->assertSame( Starting_Content::gear_page(), get_page_by_path( 'gear' )->ID ?? 0, 'The moved Gear page is creel\'s Gear page here, at /gear/.' );
		$this->assertSame( '2026-01-05 08:00:00', get_post_field( 'post_date', Starting_Content::gear_page() ) );
		$this->assertSame( Starting_Content::catches_page(), get_page_by_path( 'catches' )->ID ?? 0, 'The moved Catches page is creel\'s Catches page here, at /catches/.' );
		$this->assertSame( Starting_Content::sessions_page(), get_page_by_path( 'sessions' )->ID ?? 0, 'The moved Sessions page is creel\'s Sessions page here, at /sessions/.' );
		$this->assertSame( '2026-01-05 08:00:00', get_post_field( 'post_date', Starting_Content::catches_page() ) );
		$this->assertSame( 2, (int) get_post_field( 'menu_order', Starting_Content::sessions_page() ), 'It keeps its Page Order.' );
		$this->assertSame( Starting_Content::stats_page(), get_page_by_path( 'stats' )->ID ?? 0, 'The moved Stats page is creel\'s Stats page here, at /stats/.' );
		$this->assertCount( 5, get_posts( array( 'post_type' => 'page' ) ), 'The pages creel made here are gone.' );
	}

	public function test_a_page_creel_made_here_that_the_angler_changed_stays_creels_and_the_moved_one_keeps_another_address(): void {
		$this->sign_in_as( 'administrator' );
		$this->pages_made_last_winter();
		$file = $this->export_journal();
		$this->move_to_fresh_site( $file );
		$map_here = Starting_Content::map_page();
		wp_update_post(
			array(
				'ID'         => $map_here,
				'post_title' => 'Where I fish',
			)
		);

		$this->import_journal( $file );

		$this->assertSame( $map_here, Starting_Content::map_page() );
		$this->assertSame( $map_here, get_page_by_path( 'map' )->ID ?? 0 );
		$this->assertSame( 'Map', get_page_by_path( 'map-2' )->post_title ?? '', 'The moved Map page is kept, at another address.' );
		$this->assertSame( Starting_Content::gear_page(), get_page_by_path( 'gear' )->ID ?? 0 );
		$this->assertSame( '2026-01-05 08:00:00', get_post_field( 'post_date', Starting_Content::gear_page() ), 'The Gear page here was as creel made it, so the moved one takes its place.' );
	}

	public function test_a_file_from_a_newer_data_version_is_refused_before_anything_is_imported(): void {
		$this->sign_in_as( 'administrator' );
		$newer_creel = $this->creel_with_one_more_step();
		$this->journal_at_data_version( Upgrades::code_version() );
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'location'   => 'Mill Pond',
			)
		);
		$file = $this->export_journal();
		remove_filter( 'creel_upgrade_steps', $newer_creel );
		$this->move_to_fresh_site( $file );

		try {
			$this->import_journal( $file );
			$this->fail( 'The file should be refused.' );
		} catch ( WPDieException $refused ) {
			$this->assertSame( sprintf( 'This file comes from creel %1$s. Update creel here to %1$s or later first.', Plugin::release() ), $refused->getMessage() );
		}
		$this->assertSame( 0, Catches::count_all() );
		$this->assertSame(
			array(),
			get_terms(
				array(
					'taxonomy'   => array( 'creel_species', 'creel_location' ),
					'hide_empty' => false,
				)
			),
			'No species or location is added either.'
		);
	}

	public function test_a_file_from_an_older_data_version_is_imported_and_upgraded_by_the_normal_steps(): void {
		$this->sign_in_as( 'administrator' );
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
		$file = $this->export_journal();
		$step = new Test_Upgrade_Step();
		$this->creel_with_one_more_step( $step );
		$this->move_to_fresh_site( $file );
		$this->assertSame( Upgrades::code_version(), Upgrades::data_version(), 'The fresh site starts at its creel\'s data version.' );

		$this->import_journal( $file );
		$this->run_background_jobs();

		$moved = get_posts(
			array(
				'post_type' => Catches::POST_TYPE,
				'fields'    => 'ids',
			)
		);
		$this->assertSame( array( $moved[0] => 1 ), $step->upgrades(), 'The imported catch is upgraded once.' );
		$this->assertSame( Upgrades::code_version(), Upgrades::data_version() );
	}

	public function test_a_record_a_file_gives_a_password_or_private_is_imported_as_a_draft_with_none(): void {
		$this->sign_in_as( 'administrator' );
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'notes'      => 'Under the old bridge.',
			)
		);
		$this->publish_session( array( 'local_date' => '2026-06-14' ) );
		// As a file edited by hand would: creel's own export never gives either.
		$file = $this->with_field( $this->export_journal(), Catches::POST_TYPE, 'wp:post_password', 'trout' );
		$file = $this->with_field( $file, Sessions::POST_TYPE, 'wp:status', 'private' );
		$this->move_to_fresh_site( $file );

		$this->import_journal( $file );

		$moved = get_posts(
			array(
				'post_type'   => array( Catches::POST_TYPE, Sessions::POST_TYPE ),
				'post_status' => 'any',
			)
		);
		$this->assertCount( 2, $moved );
		foreach ( $moved as $record ) {
			$this->assertSame( 'draft', $record->post_status, "The moved {$record->post_type} is a draft." );
			$this->assertSame( '', $record->post_password );
		}
		$moved_catch = Catches::POST_TYPE === $moved[0]->post_type ? $moved[0] : $moved[1];
		$this->assertSame( 'Under the old bridge.', Catches::get( $moved_catch->ID )->notes, 'The catch is otherwise as it was.' );
	}

	public function test_where_creel_isnt_set_up_yet_the_moved_settings_are_used_and_a_notice_says_so(): void {
		$this->sign_in_as( 'administrator' );
		$this->set_privacy(
			array(
				'units'           => 'metric',
				'cell_size'       => '5km',
				'paid_link_label' => '(made-up label)',
				'delete_data'     => true,
			)
		);

		$this->move_journal();

		$this->assertSame( 'metric', Settings::units() );
		$this->assertSame( '5km', Settings::privacy()->cell_size );
		$this->assertSame( '(made-up label)', Settings::paid_link_label() );
		$this->assertFalse( Settings::deletes_data(), 'Whether deleting creel deletes its data is each site\'s own choice.' );
		$this->assertStringContainsString( 'creel here wasn\'t set up yet, so it now uses the settings that came with the imported journal.', $this->notices() );
		$this->assertStringNotContainsString( 'imported journal', $this->notices(), 'The notice is shown once.' );
	}

	public function test_where_creel_is_set_up_the_moved_settings_that_differ_are_listed_and_until_the_angler_chooses_the_more_private_of_each_is_used(): void {
		$this->sign_in_as( 'administrator' );
		$this->set_privacy(
			array(
				'units'         => 'metric',
				'default_level' => 'exact',
				'cell_size'     => '250m',
			)
		);
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'position'   => new Position( 12.3456789, -45.6789123 ),
			)
		);
		$file     = $this->export_journal();
		$this->move_to_fresh_site( $file );
		$this->set_privacy(
			array(
				'default_level' => 'location_name',
				'cell_size'     => '1km',
			)
		);

		$this->import_journal( $file );

		$privacy = Settings::privacy();
		$this->assertSame( 'location_name', $privacy->default_level, 'This site\'s default level is the more private.' );
		$this->assertSame( '1km', $privacy->cell_size, 'This site\'s cell is the bigger.' );
		$this->assertSame( 'imperial', Settings::units(), 'Settings that show the public nothing more stay this site\'s.' );
		$this->assertSame( '1km', Catches::cell( $this->moved( $catch_id ) )->size, 'The moved catch is shown as a cell of the size in use here.' );
		$notice = $this->notices();
		$this->assertStringContainsString( 'The imported journal\'s settings differ from creel\'s here: Units, Default privacy level, Cell size.', $notice );
		$this->assertStringContainsString( 'Until you choose, each privacy setting uses whichever is more private.', $notice );
		$this->assertNotSame( '', $this->notice_link( $notice, 'Use imported settings' ) );
		$this->assertNotSame( '', $this->notice_link( $notice, 'Keep these' ) );

		$this->sign_in_as( 'editor' );
		$this->assertStringNotContainsString( 'imported journal', $this->notices(), 'Only someone who can change creel\'s settings is asked.' );
	}

	public function test_the_filters_offered_move_with_the_journal_and_are_named_when_they_differ(): void {
		$this->sign_in_as( 'administrator' );
		$this->set_privacy(
			array(
				'filters_offered' => array(
					'month' => false,
					'sun'   => false,
				),
			)
		);
		$file = $this->export_journal();
		$this->move_to_fresh_site( $file );
		$this->set_privacy( array( 'default_level' => 'location_name' ) );

		$this->import_journal( $file );

		$this->assertStringContainsString( 'The imported journal\'s settings differ from creel\'s here: Filters offered, Default privacy level.', $this->notices() );
		$this->assertSame( array( 'species', 'location', 'year', 'month', 'sun', 'moon' ), Settings::filters_offered(), 'Until the angler chooses, this site\'s are offered.' );
		$this->follow_admin_link( $this->notice_link( $this->notices(), 'Use imported settings' ) );
		$this->assertSame( array( 'species', 'location', 'year', 'moon' ), Settings::filters_offered() );
	}

	public function test_using_the_imported_settings_makes_them_creels_settings_here(): void {
		$admin_id = $this->sign_in_as( 'administrator' );
		$this->set_privacy(
			array(
				'units'         => 'metric',
				'default_level' => 'exact',
				'cell_size'     => '250m',
			)
		);
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'position'   => new Position( 12.3456789, -45.6789123 ),
			)
		);
		$file     = $this->export_journal();
		$this->move_to_fresh_site( $file );
		$this->set_privacy(
			array(
				'default_level'   => 'location_name',
				'cell_size'       => '1km',
				'paid_link_label' => '(made-up label)',
				'delete_data'     => true,
			)
		);
		$this->import_journal( $file );
		$use = $this->notice_link( $this->notices(), 'Use imported settings' );

		$this->sign_in_as( 'editor' );
		try {
			$this->follow_admin_link( add_query_arg( '_wpnonce', wp_create_nonce( Settings_Screen::CHOOSE ), $use ) );
			$this->fail( 'An editor can\'t change creel\'s settings.' );
		} catch ( WPDieException $refused ) {
			$this->assertSame( 'You can\'t change creel\'s settings.', html_entity_decode( $refused->getMessage(), ENT_QUOTES ) );
			$this->assertSame( 'location_name', Settings::privacy()->default_level );
		}
		wp_set_current_user( $admin_id );
		$this->follow_admin_link( $use );

		$this->assertSame( 'metric', Settings::units() );
		$this->assertSame( 'exact', Settings::privacy()->default_level );
		$this->assertSame( '250m', Settings::privacy()->cell_size );
		$this->assertSame( '(paid link)', Settings::paid_link_label(), 'The imported journal had no label of its own.' );
		$this->assertTrue( Settings::deletes_data(), 'Whether deleting creel deletes its data is each site\'s own choice.' );
		$this->assertSame( '250m', Catches::cell( $this->moved( $catch_id ) )->size );
		$this->assertStringNotContainsString( 'imported journal', $this->notices() );
	}

	public function test_keeping_creels_settings_here_forgets_the_imported_ones(): void {
		$this->sign_in_as( 'administrator' );
		$this->set_privacy( array( 'cell_size' => '5km' ) );
		$file = $this->export_journal();
		$this->move_to_fresh_site( $file );
		$this->set_privacy( array( 'cell_size' => '250m' ) );
		$this->import_journal( $file );
		$this->assertSame( '5km', Settings::privacy()->cell_size );

		$this->follow_admin_link( $this->notice_link( $this->notices(), 'Keep these' ) );

		$this->assertSame( '250m', Settings::privacy()->cell_size );
		$this->assertStringNotContainsString( 'imported journal', $this->notices() );
	}

	/**
	 * Imports an export file as a request that ends before the importer's end does, as a page
	 * that times out, leaving creel's fixes undone.
	 *
	 * @param string $file The export file.
	 */
	private function import_stopping_before_its_end( string $file ): void {
		$stop = static function (): void {
			throw new RuntimeException( 'The request ended.' );
		};
		add_action( 'import_end', $stop, 0 );
		try {
			$this->import_journal( $file );
			$this->fail( 'The import should stop before its end.' );
		} catch ( RuntimeException $stopped ) {
			$this->assertSame( 'The request ended.', $stopped->getMessage() );
		} finally {
			remove_action( 'import_end', $stop, 0 );
		}
	}

	/**
	 * The files in the uploads folder, bar creel's private ones, whose names end in some text.
	 *
	 * @param string $ending The names' ending.
	 * @return string[] The files' paths in the uploads folder.
	 */
	private function public_files_named( string $ending ): array {
		$uploads = wp_normalize_path( wp_upload_dir()['basedir'] ) . '/';
		$found   = array();
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $uploads, FilesystemIterator::SKIP_DOTS ) ) as $upload ) {
			$path = substr( wp_normalize_path( $upload->getPathname() ), strlen( $uploads ) );
			if ( str_ends_with( $path, $ending ) && ! str_starts_with( $path, 'creel-originals/' ) ) {
				$found[] = $path;
			}
		}

		return $found;
	}

	/**
	 * Sets creel up on the old site last winter: the pages it made then aren't taken for the pages
	 * creel makes on the fresh site, as the importer takes a page of the same title and date for
	 * the same page.
	 */
	private function pages_made_last_winter(): void {
		$this->activate_fresh_journal();
		foreach ( Starting_Content::made_pages() as $page_id ) {
			wp_update_post(
				array(
					'ID'            => $page_id,
					'post_date'     => '2026-01-05 08:00:00',
					'post_date_gmt' => '2026-01-05 08:00:00',
				)
			);
		}
	}

	/**
	 * The catch a catch of the old site became.
	 *
	 * @param int $old_id The catch's ID on the old site.
	 */
	private function moved( int $old_id ): int {
		$moved = get_posts(
			array(
				'post_type'   => Catches::POST_TYPE,
				'post_status' => 'any',
				'fields'      => 'ids',
			)
		);
		$this->assertCount( 1, $moved, "Catch {$old_id} should be the only catch moved." );

		return $moved[0];
	}

	/**
	 * The notices at the top of wp-admin, with their HTML's characters as text.
	 */
	private function notices(): string {
		return html_entity_decode( $this->admin_notices(), ENT_QUOTES );
	}

	/**
	 * Where a notice's link goes, or '' if it has no such link.
	 *
	 * @param string $notices The notices.
	 * @param string $text    The link's text.
	 */
	private function notice_link( string $notices, string $text ): string {
		$found = preg_match( '#<a\s[^>]*href="([^"]+)"[^>]*>\s*' . preg_quote( $text, '#' ) . '\s*</a>#', $notices, $link );

		return $found ? $link[1] : '';
	}

	/**
	 * An export file with one field of each item of a post type changed, as editing it by hand would.
	 *
	 * @param string $file      The file.
	 * @param string $post_type The items' post type.
	 * @param string $field     The field's tag, such as wp:status.
	 * @param string $value     Its new value.
	 * @return string The file, changed.
	 */
	private function with_field( string $file, string $post_type, string $field, string $value ): string {
		$changed = (string) preg_replace_callback(
			'#<item>.*?</item>#s',
			static fn( array $item ): string => str_contains( $item[0], "<wp:post_type><![CDATA[{$post_type}]]></wp:post_type>" )
				? (string) preg_replace( "#<{$field}>.*?</{$field}>#s", "<{$field}><![CDATA[{$value}]]></{$field}>", $item[0] )
				: $item[0],
			$file
		);
		$this->assertNotSame( $file, $changed, "The file should hold a {$post_type} with a {$field}." );

		return $changed;
	}

	/**
	 * Has creel's code expect a data version one higher than now, with a step to bring a journal
	 * there, as an update does.
	 *
	 * @param Test_Upgrade_Step|null $step The step, or a new one.
	 * @return callable The filter that adds it.
	 */
	private function creel_with_one_more_step( ?Test_Upgrade_Step $step = null ): callable {
		$step    = $step ?? new Test_Upgrade_Step();
		$version = Upgrades::code_version() + 1;
		$filter  = static fn( array $steps ): array => $steps + array( $version => $step );
		add_filter( 'creel_upgrade_steps', $filter );

		return $filter;
	}

	/**
	 * Adds a gear item to the catalog through the data layer.
	 *
	 * @param string               $name   Its name.
	 * @param string               $kind   Its kind.
	 * @param array<string, mixed> $fields More of its fields.
	 * @return int The item's ID.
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

	/**
	 * Moves the journal to a fresh site: exports it, then imports the file there.
	 *
	 * @return string What the importer said.
	 */
	private function move_journal(): string {
		$file = $this->export_journal();
		$this->move_to_fresh_site( $file );

		return $this->import_journal( $file );
	}
}
