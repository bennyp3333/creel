<?php
/**
 * Tests for photo import's Groups step: the group fixes and the fishing sessions.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Position;
use Creel\Record_Files;
use Creel\Sessions;

/**
 * Groups fixes the catches an upload made through creel's import routes (/creel/v1/import/...):
 * merge, split and move. Each is one step that keeps the catches' photo order, covers, times and
 * positions right. Every photo and position is made up.
 */
final class Photo_Import_Groups_Test extends Journal_Test_Case {

	public function test_splitting_puts_files_into_a_new_draft_catch_that_takes_its_time_and_position_from_them(): void {
		$this->sign_in_as( 'editor' );
		$catch  = Catches::create( array() );
		$first  = $this->add_file_to( $this->photo( '06:30:00', 12.1 ), 'a.jpg', $catch );
		$second = $this->add_file_to( $this->photo( '06:33:00' ), 'b.jpg', $catch );
		$third  = $this->add_file_to( $this->photo( '07:40:00', 12.3 ), 'c.jpg', $catch );

		$response = $this->rest( 'POST', '/creel/v1/import/split', array( 'files' => array( $second, $third ) ) );

		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );
		$split = $response->get_data()['catch'];
		$this->assertTrue( Catches::is_draft( $split ), 'The new catch should be a draft.' );
		$this->assertSame( array( $second, $third ), Catches::get( $split )->media );
		$this->assertSame( $second, Record_Files::cover( $split ) );
		$this->assertSame( '2026-06-14', Catches::get( $split )->local_date );
		$this->assertSame( '06:33', Catches::get( $split )->local_time, 'It should take its earliest file\'s time.' );
		$this->assertEqualsWithDelta( 12.3, Catches::position( $split )?->latitude, 0.0000001, 'It should take its first position.' );
		$this->assertSame( array( $first ), Catches::get( $catch )->media, 'The files should leave their catch.' );
		$this->assertSame( '06:30', Catches::get( $catch )->local_time );
	}

	public function test_a_catch_whose_first_file_leaves_takes_its_time_and_position_from_the_files_it_keeps(): void {
		$this->sign_in_as( 'editor' );
		$catch  = Catches::create( array() );
		$first  = $this->add_file_to( $this->photo( '06:30:00', 12.1 ), 'a.jpg', $catch );
		$second = $this->add_file_to( $this->photo( '06:33:00' ), 'b.jpg', $catch );
		$third  = $this->add_file_to( $this->photo( '06:35:00', 12.3 ), 'c.jpg', $catch );

		$response = $this->rest( 'POST', '/creel/v1/import/split', array( 'files' => array( $first ) ) );

		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );
		$this->assertSame( array( $second, $third ), Catches::get( $catch )->media );
		$this->assertSame( $second, Record_Files::cover( $catch ), 'Its next photo should be its cover.' );
		$this->assertSame( '06:33', Catches::get( $catch )->local_time );
		$this->assertEqualsWithDelta( 12.3, Catches::position( $catch )?->latitude, 0.0000001 );
	}

	public function test_a_time_and_position_typed_by_hand_stay_as_files_leave(): void {
		$this->sign_in_as( 'editor' );
		$catch = Catches::create( array() );
		$first = $this->add_file_to( $this->photo( '06:30:00', 12.1 ), 'a.jpg', $catch );
		$this->add_file_to( $this->photo( '06:33:00', 12.2 ), 'b.jpg', $catch );
		Catches::update(
			$catch,
			array(
				'local_time' => '06:20',
				'position'   => new Position( 12.9, -45.9 ),
			)
		);

		$this->rest( 'POST', '/creel/v1/import/split', array( 'files' => array( $first ) ) );

		$this->assertSame( '06:20', Catches::get( $catch )->local_time );
		$this->assertEqualsWithDelta( 12.9, Catches::position( $catch )?->latitude, 0.0000001 );
	}

	public function test_a_catch_left_without_a_file_with_a_position_has_none(): void {
		$this->sign_in_as( 'editor' );
		$catch = Catches::create( array() );
		$first = $this->add_file_to( $this->photo( '06:30:00', 12.1 ), 'a.jpg', $catch );
		$this->add_file_to( $this->photo( '06:33:00' ), 'b.jpg', $catch );

		$this->rest( 'POST', '/creel/v1/import/split', array( 'files' => array( $first ) ) );

		$this->assertNull( Catches::position( $catch ), 'It should be left for pinning by hand.' );
	}

	public function test_joining_merges_a_catchs_files_into_the_other_in_the_order_taken_and_deletes_it(): void {
		$this->sign_in_as( 'editor' );
		$catch  = Catches::create( array() );
		$second = $this->add_file_to( $this->photo( '06:33:00' ), 'b.jpg', $catch );
		$other  = Catches::create( array() );
		$first  = $this->add_file_to( $this->photo( '06:30:00', 12.1 ), 'a.jpg', $other );
		$third  = $this->add_file_to( $this->photo( '06:40:00' ), 'c.jpg', $other );

		$response = $this->rest(
			'POST',
			'/creel/v1/import/merge',
			array(
				'catch' => $catch,
				'from'  => $other,
			)
		);

		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );
		$this->assertSame(
			array(
				'catch'   => $catch,
				'deleted' => array( $other ),
			),
			$response->get_data()
		);
		$this->assertSame( array( $first, $second, $third ), Catches::get( $catch )->media );
		$this->assertSame( $first, Record_Files::cover( $catch ) );
		$this->assertSame( '06:30', Catches::get( $catch )->local_time );
		$this->assertEqualsWithDelta( 12.1, Catches::position( $catch )?->latitude, 0.0000001 );
		$this->assertNull( get_post( $other ), 'The draft merged away should be deleted for good.' );
	}

	public function test_moving_a_file_puts_it_among_the_other_catchs_files_in_the_order_taken(): void {
		$this->sign_in_as( 'editor' );
		$catch = Catches::create( array() );
		$first = $this->add_file_to( $this->photo( '06:30:00' ), 'a.jpg', $catch );
		$moved = $this->add_file_to( $this->photo( '06:33:00' ), 'b.jpg', $catch );
		$next  = Catches::create( array() );
		$last  = $this->add_file_to( $this->photo( '06:40:00' ), 'c.jpg', $next );

		$response = $this->rest(
			'POST',
			'/creel/v1/import/move',
			array(
				'files' => array( $moved ),
				'catch' => $next,
			)
		);

		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );
		$this->assertSame( array( $first ), Catches::get( $catch )->media );
		$this->assertSame( array( $moved, $last ), Catches::get( $next )->media );
		$this->assertSame( $moved, Record_Files::cover( $next ) );
		$this->assertSame( '06:33', Catches::get( $next )->local_time );
	}

	public function test_a_published_catch_left_with_no_files_goes_to_the_trash(): void {
		$this->sign_in_as( 'editor' );
		$catch     = Catches::create( array() );
		$published = $this->publish_catch(
			array(
				'species'    => 'Bluegill',
				'local_date' => '2026-06-14',
			)
		);
		$moved     = $this->add_file_to( $this->photo( '06:33:00' ), 'b.jpg', $published );

		$response = $this->rest(
			'POST',
			'/creel/v1/import/move',
			array(
				'files' => array( $moved ),
				'catch' => $catch,
			)
		);

		$this->assertSame( array( $published ), $response->get_data()['deleted'] );
		$this->assertSame( 'trash', get_post_status( $published ) );
	}

	public function test_a_published_catch_keeps_its_date_when_no_file_gives_one(): void {
		$this->sign_in_as( 'editor' );
		$published = $this->publish_catch(
			array(
				'species'    => 'Bluegill',
				'local_date' => '2026-06-14',
			)
		);
		$moved     = $this->add_file_to( $this->photo( '06:33:00' ), 'b.jpg', $published );
		$this->add_file_to( Sample_Image::jpeg( 40, 20 )->bytes(), 'no-date.jpg', $published );

		$response = $this->rest( 'POST', '/creel/v1/import/split', array( 'files' => array( $moved ) ) );

		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );
		$this->assertSame( '2026-06-14', Catches::get( $published )->local_date );
		$this->assertSame( 'publish', get_post_status( $published ) );
	}

	public function test_deleting_a_file_deletes_it_for_good_and_its_catch_takes_its_time_from_the_files_it_keeps(): void {
		$this->sign_in_as( 'editor' );
		$catch  = Catches::create( array() );
		$first  = $this->add_file_to( $this->photo( '06:30:00' ), 'a.jpg', $catch );
		$second = $this->add_file_to( $this->photo( '06:33:00' ), 'b.jpg', $catch );
		$alone  = Catches::create( array() );
		$last   = $this->add_file_to( $this->photo( '09:00:00' ), 'c.jpg', $alone );

		$response = $this->rest( 'POST', '/creel/v1/import/delete', array( 'files' => array( $first, $last ) ) );

		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );
		$this->assertSame( array( 'deleted' => array( $alone ) ), $response->get_data() );
		$this->assertNull( get_post( $first ), 'The file should be deleted for good.' );
		$this->assertSame( array( $second ), Catches::get( $catch )->media );
		$this->assertSame( '06:33', Catches::get( $catch )->local_time );
		$this->assertNull( get_post( $alone ), 'A draft left with no files should be deleted.' );
	}

	public function test_an_imported_file_on_its_way_to_a_catch_a_fix_deleted_goes_into_a_new_draft_catch(): void {
		$this->sign_in_as( 'editor' );
		$catch   = Catches::create( array() );
		$file    = $this->add_file_to( $this->photo( '06:30:00' ), 'a.jpg', $catch );
		$photo   = $this->photo( '06:33:00' );
		$started = $this->start_upload(
			$photo,
			'b.jpg',
			array(
				'record' => $catch,
				'import' => true,
			)
		)->get_data();
		$this->rest( 'POST', '/creel/v1/import/split', array( 'files' => array( $file ) ) );

		$response = $this->send_piece( $started['upload'], 0, $photo );

		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );
		$added = $response->get_data()['added'];
		$this->assertNotSame( $catch, $added['record'] );
		$this->assertTrue( Catches::is_draft( $added['record'] ), 'It should go into a new draft catch.' );
		$this->assertSame( array( $added['attachment'] ), Catches::get( $added['record'] )->media );
	}

	public function test_an_imported_file_that_arrives_after_a_fix_takes_its_place_in_the_order_taken(): void {
		$this->sign_in_as( 'editor' );
		$catch   = Catches::create( array() );
		$later   = $this->add_file_to( $this->photo( '06:40:00', 12.2 ), 'b.jpg', $catch );
		$photo   = $this->photo( '06:30:00', 12.1 );
		$started = $this->start_upload(
			$photo,
			'a.jpg',
			array(
				'record' => $catch,
				'import' => true,
			)
		)->get_data();

		$response = $this->send_piece( $started['upload'], 0, $photo );

		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );
		$earlier = $response->get_data()['added']['attachment'];
		$this->assertSame( array( $earlier, $later ), Catches::get( $catch )->media );
		$this->assertSame( $earlier, Record_Files::cover( $catch ) );
		$this->assertSame( '06:30', Catches::get( $catch )->local_time, 'It should take its earliest file\'s time.' );
		$this->assertEqualsWithDelta( 12.1, Catches::position( $catch )?->latitude, 0.0000001, 'It should take its first file\'s position.' );
	}

	public function test_only_files_of_catches_can_be_moved(): void {
		$this->sign_in_as( 'editor' );
		$catch  = Catches::create( array() );
		$loose  = $this->upload_to_media_library( Sample_Image::jpeg( 40, 20 )->bytes(), 'loose.jpg' )->get_data()['id'];
		$before = Catches::get( $catch )->media;

		$response = $this->rest(
			'POST',
			'/creel/v1/import/move',
			array(
				'files' => array( $loose ),
				'catch' => $catch,
			)
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'creel_not_catch_files', $response->as_error()->get_error_code() );
		$this->assertSame( $before, Catches::get( $catch )->media );
	}

	public function test_only_creels_editors_can_fix_catches(): void {
		$this->sign_in_as( 'editor' );
		$catch = Catches::create( array() );
		$file  = $this->add_file_to( $this->photo( '06:30:00' ), 'a.jpg', $catch );
		$this->sign_in_as( 'author' );

		$response = $this->rest( 'POST', '/creel/v1/import/split', array( 'files' => array( $file ) ) );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( array( $file ), Catches::get( $catch )->media );
	}

	public function test_groups_is_told_the_sessions_on_the_uploads_days(): void {
		$this->sign_in_as( 'editor' );
		$morning = Sessions::create(
			array(
				'local_date' => '2026-06-14',
				'start_time' => '05:30',
				'title'      => 'Made-up morning',
			)
		);
		$evening = $this->publish_session(
			array(
				'local_date' => '2026-06-14',
				'start_time' => '18:00',
			)
		);
		Sessions::create( array( 'local_date' => '2026-06-13' ) );
		$other_day = Sessions::create( array( 'local_date' => '2026-06-20' ) );

		$response = $this->rest( 'GET', '/creel/v1/import/sessions', array( 'dates' => array( '2026-06-14', '2026-06-20' ) ) );

		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );
		$sessions = $response->get_data()['sessions'];
		$this->assertSame( array( $morning, $evening, $other_day ), array_column( $sessions, 'id' ), 'They should come by day and start.' );
		$this->assertSame( 'Made-up morning', $sessions[0]['title'] );
		$this->assertSame( '2026-06-14', $sessions[0]['local_date'] );
		$this->assertSame( '05:30', $sessions[0]['start_time'] );
	}

	public function test_moving_on_creates_and_links_the_sessions_shown(): void {
		$this->sign_in_as( 'editor' );
		$existing = Sessions::create(
			array(
				'local_date' => '2026-06-14',
				'start_time' => '18:00',
			)
		);
		$first    = $this->dated_catch( '2026-06-13', '06:30' );
		$second   = $this->dated_catch( '2026-06-13', '07:10' );
		$evening  = $this->dated_catch( '2026-06-14', '19:20' );
		$alone    = $this->dated_catch( '2026-06-14', '21:00', $existing );

		$response = $this->rest(
			'POST',
			'/creel/v1/import/sessions',
			array(
				'sessions' => array(
					array(
						'session' => 0,
						'catches' => array( $first, $second ),
					),
					array(
						'session' => $existing,
						'catches' => array( $evening ),
					),
				),
				'none'     => array( $alone ),
			)
		);

		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );
		$made = $response->get_data()['sessions'];
		$this->assertCount( 2, $made );
		$this->assertSame( $existing, $made[1] );
		$new = Sessions::get( $made[0] );
		$this->assertSame( array( $first, $second ), $new->catches );
		$this->assertSame( '2026-06-13', $new->local_date, 'A new session should take its catches\' date.' );
		$this->assertSame( '06:30', $new->start_time );
		$this->assertSame( '07:10', $new->end_time );
		$this->assertSame( array( $evening ), Sessions::get( $existing )->catches );
		$this->assertSame( '19:20', Sessions::get( $existing )->end_time, 'An existing session should widen to its catches.' );
		$this->assertSame( 0, Catches::get( $alone )->session );
	}

	public function test_only_creels_editors_can_make_sessions_from_an_import(): void {
		$this->sign_in_as( 'editor' );
		$catch = $this->dated_catch( '2026-06-13', '06:30' );
		$this->sign_in_as( 'author' );

		$response = $this->rest(
			'POST',
			'/creel/v1/import/sessions',
			array(
				'sessions' => array(
					array(
						'session' => 0,
						'catches' => array( $catch ),
					),
				),
			)
		);

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 0, Catches::get( $catch )->session );
	}

	/**
	 * A draft catch on a day and at a time, as photo import makes them.
	 *
	 * @param string $date    Its date, as YYYY-MM-DD.
	 * @param string $time    Its time of day, as HH:MM.
	 * @param int    $session Its fishing session, or 0 for none.
	 * @return int The catch's ID.
	 */
	private function dated_catch( string $date, string $time, int $session = 0 ): int {
		$catch_id = Catches::create(
			array(
				'local_date' => $date,
				'local_time' => $time,
				'session'    => $session,
			)
		);
		$this->assertIsInt( $catch_id );

		return $catch_id;
	}

	/**
	 * A made-up catch photo with an image ID of its own.
	 *
	 * @param string     $time     When it was taken on 14 June 2026, as HH:MM:SS, by a clock at -05:00.
	 * @param float|null $latitude Where, at sea at longitude -45, or null for a photo with no position.
	 * @return string The photo.
	 */
	private function photo( string $time, ?float $latitude = null ): string {
		return $this->catch_photo( '2026:06:14 ' . $time, $latitude ?? 0.0, null === $latitude ? 0.0 : -45.0, strtoupper( md5( $time ) ) );
	}
}
