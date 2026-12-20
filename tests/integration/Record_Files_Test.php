<?php
/**
 * Tests for a record's files: a catch's or fishing session's photos and videos.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Record_Files;
use Creel\Sessions;

/**
 * Catches and fishing sessions hold their files the same way, through one module: a file added
 * becomes the record's own and joins its files in order, a catch's first photo is its cover, the
 * files follow the record to the Trash and are deleted with it, and a video's poster is found a
 * level down.
 *
 * The files here are made up, with no positions.
 */
final class Record_Files_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->sign_in_as( 'editor' );
	}

	/**
	 * A catch and a fishing session, each made by its data layer.
	 *
	 * @return array<string, array{0: callable(): int}>
	 */
	public static function records(): array {
		return array(
			'a catch'           => array( static fn(): int => Catches::create( array() ) ),
			'a fishing session' => array( static fn(): int => Sessions::create( array( 'local_date' => '2026-12-11' ) ) ),
		);
	}

	/**
	 * For a catch and a fishing session alike.
	 *
	 * @dataProvider records
	 *
	 * @param callable(): int $make Makes the record.
	 */
	public function test_a_file_added_becomes_the_records_own_after_its_others( callable $make ): void {
		$record_id = $make();
		$first     = $this->library_photo( 'first.jpg' );
		$second    = $this->library_photo( 'second.jpg' );

		$this->assertSame( array(), Record_Files::add( $record_id, $first ) );
		Record_Files::add( $record_id, $second );

		$this->assertSame( array( $first, $second ), Record_Files::of( $record_id ) );
		$this->assertSame( $record_id, wp_get_post_parent_id( $second ) );
	}

	/**
	 * For a catch and a fishing session alike.
	 *
	 * @dataProvider records
	 *
	 * @param callable(): int $make Makes the record.
	 */
	public function test_a_new_order_puts_the_files_given_first_and_the_rest_after_as_they_were( callable $make ): void {
		$record_id = $make();
		$files     = array( $this->library_photo( 'a.jpg' ), $this->library_photo( 'b.jpg' ), $this->library_photo( 'c.jpg' ) );
		foreach ( $files as $attachment_id ) {
			Record_Files::add( $record_id, $attachment_id );
		}
		$not_its_own = $this->library_photo( 'elsewhere.jpg' );

		Record_Files::put_in_order( $record_id, array( $files[2], $not_its_own, $files[2] ) );

		$this->assertSame( array( $files[2], $files[0], $files[1] ), Record_Files::of( $record_id ) );
	}

	public function test_a_catchs_cover_follows_its_files_order(): void {
		$catch_id = Catches::create( array() );
		$first    = $this->library_photo( 'first.jpg' );
		$second   = $this->library_photo( 'second.jpg' );
		Record_Files::add( $catch_id, $first );
		Record_Files::add( $catch_id, $second );

		Record_Files::put_in_order( $catch_id, array( $second, $first ) );

		$this->assertSame( $second, Record_Files::cover( $catch_id ) );
	}

	/**
	 * For a catch and a fishing session alike.
	 *
	 * @dataProvider records
	 *
	 * @param callable(): int $make Makes the record.
	 */
	public function test_files_take_their_records_status_the_trash_included( callable $make ): void {
		$record_id = $make();
		$photo     = $this->library_photo( 'fish.jpg' );
		Record_Files::add( $record_id, $photo );
		$this->assertSame( 'draft', get_post_status( $photo ) );

		wp_trash_post( $record_id );

		$this->assertSame( 'trash', get_post_status( $photo ), 'WordPress would give it the status the record had before.' );
	}

	/**
	 * For a catch and a fishing session alike.
	 *
	 * @dataProvider records
	 *
	 * @param callable(): int $make Makes the record.
	 */
	public function test_a_records_video_and_its_poster_are_private( callable $make ): void {
		$record_id          = $make();
		[ $video, $poster ] = $this->library_video( 'release.mp4' );
		Record_Files::add( $record_id, $video );
		wp_publish_post( $record_id );

		$this->assertSame( 'private', get_post_status( $video ), 'It plays only on its record\'s own page.' );
		$this->assertSame( 'private', get_post_status( $poster ), 'A poster has its video\'s status.' );
	}

	public function test_a_file_of_no_record_keeps_its_status(): void {
		$this->assertSame( 'publish', get_post_status( $this->library_photo( 'loose.jpg' ) ) );
	}

	/**
	 * For a catch and a fishing session alike.
	 *
	 * @dataProvider records
	 *
	 * @param callable(): int $make Makes the record.
	 */
	public function test_a_records_files_are_deleted_with_it_for_good_its_videos_posters_too( callable $make ): void {
		$record_id          = $make();
		$photo              = $this->library_photo( 'fish.jpg' );
		[ $video, $poster ] = $this->library_video( 'release.mp4' );
		Record_Files::add( $record_id, $photo );
		Record_Files::add( $record_id, $video );

		wp_delete_post( $record_id, true );

		$this->assertNull( get_post( $photo ) );
		$this->assertNull( get_post( $video ) );
		$this->assertNull( get_post( $poster ) );
	}

	/**
	 * For a catch and a fishing session alike.
	 *
	 * @dataProvider records
	 *
	 * @param callable(): int $make Makes the record.
	 */
	public function test_files_let_go_of_stay_in_the_media_library_as_their_record_is_deleted( callable $make ): void {
		$record_id = $make();
		$photo     = $this->library_photo( 'fish.jpg' );
		Record_Files::add( $record_id, $photo );

		Record_Files::let_go_of_all( $record_id );
		wp_delete_post( $record_id, true );

		$this->assertSame( 0, wp_get_post_parent_id( $photo ), 'It\'s attached to nothing.' );
	}

	/**
	 * For a catch and a fishing session alike.
	 *
	 * @dataProvider records
	 *
	 * @param callable(): int $make Makes the record.
	 */
	public function test_a_file_deleted_leaves_its_records_files( callable $make ): void {
		$record_id = $make();
		$first     = $this->library_photo( 'first.jpg' );
		$second    = $this->library_photo( 'second.jpg' );
		Record_Files::add( $record_id, $first );
		Record_Files::add( $record_id, $second );

		wp_delete_attachment( $first, true );

		$this->assertSame( array( $second ), Record_Files::of( $record_id ) );
	}

	public function test_a_catchs_next_photo_is_its_cover_once_the_first_is_deleted(): void {
		$catch_id = Catches::create( array() );
		$first    = $this->library_photo( 'first.jpg' );
		$second   = $this->library_photo( 'second.jpg' );
		Record_Files::add( $catch_id, $first );
		Record_Files::add( $catch_id, $second );

		wp_delete_attachment( $first, true );

		$this->assertSame( $second, Record_Files::cover( $catch_id ) );
	}

	/**
	 * For a catch and a fishing session alike.
	 *
	 * @dataProvider records
	 *
	 * @param callable(): int $make Makes the record.
	 */
	public function test_a_files_record_is_found_and_a_posters_a_level_up( callable $make ): void {
		$record_id          = $make();
		$photo              = $this->library_photo( 'fish.jpg' );
		[ $video, $poster ] = $this->library_video( 'release.mp4' );
		Record_Files::add( $record_id, $photo );
		Record_Files::add( $record_id, $video );

		$this->assertSame( $record_id, Record_Files::record_of( $photo ) );
		$this->assertSame( $record_id, Record_Files::record_of( $video ) );
		$this->assertSame( $record_id, Record_Files::record_of( $poster ), 'A poster is its video\'s own file.' );
		$this->assertSame( $record_id, Record_Files::record_of( $photo, (string) get_post_type( $record_id ) ) );
	}

	public function test_a_file_of_another_kind_of_record_or_none_has_no_record_found(): void {
		$session_id = Sessions::create( array( 'local_date' => '2026-12-11' ) );
		$photo      = $this->library_photo( 'dawn.jpg' );
		Record_Files::add( $session_id, $photo );
		[ $video, $poster ] = $this->library_video( 'loose.mp4' );

		$this->assertSame( 0, Record_Files::record_of( $photo, Catches::POST_TYPE ), 'It\'s a session\'s, not a catch\'s.' );
		$this->assertSame( 0, Record_Files::record_of( $this->library_photo( 'loose.jpg' ) ) );
		$this->assertSame( 0, Record_Files::record_of( $poster ), 'Its video belongs to no record.' );
		$this->assertSame( 0, Record_Files::record_of( $video ) );
	}

	public function test_files_moved_join_a_records_files_in_the_order_taken_and_leave_their_own(): void {
		$from   = Catches::create( array() );
		$to     = Catches::create( array() );
		$early  = $this->add_file_to( $this->taken_at( '06:00:00' ), 'early.jpg', $to );
		$late   = $this->add_file_to( $this->taken_at( '08:00:00' ), 'late.jpg', $to );
		$middle = $this->add_file_to( $this->taken_at( '07:00:00' ), 'middle.jpg', $from );
		$stays  = $this->add_file_to( $this->taken_at( '07:30:00' ), 'stays.jpg', $from );

		Record_Files::move( array( $middle ), $to );

		$this->assertSame( array( $early, $middle, $late ), Record_Files::of( $to ) );
		$this->assertSame( $to, Record_Files::record_of( $middle ) );
		$this->assertSame( array( $stays ), Record_Files::of( $from ) );
	}

	/**
	 * For a catch and a fishing session alike.
	 *
	 * @dataProvider record_types
	 *
	 * @param string $post_type The record's post type.
	 */
	public function test_a_record_add_new_made_becomes_a_draft_once_it_holds_a_file( string $post_type ): void {
		$record_id = self::factory()->post->create(
			array(
				'post_type'   => $post_type,
				'post_status' => 'auto-draft',
			)
		);

		Record_Files::add( $record_id, $this->library_photo( 'fish.jpg' ) );

		$this->assertSame( 'draft', get_post_status( $record_id ) );
	}

	/**
	 * The two record types.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function record_types(): array {
		return array(
			'a catch'           => array( Catches::POST_TYPE ),
			'a fishing session' => array( Sessions::POST_TYPE ),
		);
	}

	public function test_a_file_photo_import_sends_to_a_catch_goes_among_its_files_in_the_order_taken(): void {
		$catch_id = Catches::create( array() );
		$early    = $this->add_file_to( $this->taken_at( '06:00:00' ), 'early.jpg', $catch_id );
		$late     = $this->add_file_to( $this->taken_at( '08:00:00' ), 'late.jpg', $catch_id );

		$middle = $this->import_to( $this->taken_at( '07:00:00' ), 'middle.jpg', $catch_id );

		$this->assertSame( array( $early, $middle, $late ), Record_Files::of( $catch_id ) );
	}

	public function test_a_file_photo_import_sends_to_a_session_goes_last_whenever_it_was_taken(): void {
		$session_id = Sessions::create( array( 'local_date' => '2026-06-14' ) );
		$early      = $this->add_file_to( $this->taken_at( '06:00:00' ), 'early.jpg', $session_id );
		$late       = $this->add_file_to( $this->taken_at( '08:00:00' ), 'late.jpg', $session_id );

		$middle = $this->import_to( $this->taken_at( '07:00:00' ), 'middle.jpg', $session_id );

		$this->assertSame( array( $early, $late, $middle ), Record_Files::of( $session_id ) );
	}

	public function test_a_videos_poster_never_moves_to_another_catch_on_its_own(): void {
		$from               = Catches::create( array() );
		$to                 = Catches::create( array() );
		[ $video, $poster ] = $this->library_video( 'release.mp4' );
		Record_Files::add( $from, $video );
		Record_Files::add( $to, $this->library_photo( 'fish.jpg' ) );

		$response = $this->rest(
			'POST',
			'/creel/v1/import/move',
			array(
				'catch' => $to,
				'files' => array( $poster ),
			)
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( $video, wp_get_post_parent_id( $poster ), 'It stays its video\'s.' );
	}

	public function test_a_catchs_cover_is_its_first_photo_or_else_its_first_videos_poster(): void {
		$catch_id           = Catches::create( array() );
		[ $video, $poster ] = $this->library_video( 'release.mp4' );

		Record_Files::add( $catch_id, $video );
		$this->assertSame( $poster, Record_Files::cover( $catch_id ), 'With no photo, its video\'s poster is its cover.' );

		$photo = $this->library_photo( 'fish.jpg' );
		Record_Files::add( $catch_id, $photo );
		$this->assertSame( $photo, Record_Files::cover( $catch_id ), 'Its first photo is its cover, though a video comes first.' );
	}

	public function test_a_catchs_cover_follows_its_videos_new_poster(): void {
		$catch_id           = Catches::create( array() );
		[ $video, $poster ] = $this->library_video( 'release.mp4' );
		Record_Files::add( $catch_id, $video );
		$new_poster = $this->poster_for( $video );

		Record_Files::remake_cover( $catch_id );

		$this->assertNotSame( $poster, $new_poster );
		$this->assertSame( $new_poster, Record_Files::cover( $catch_id ) );
	}

	public function test_a_sessions_files_never_make_its_cover(): void {
		$session_id = Sessions::create( array( 'local_date' => '2026-12-11' ) );

		Record_Files::add( $session_id, $this->library_photo( 'dawn.jpg' ) );

		$this->assertSame( 0, Sessions::get( $session_id )->cover, 'A session\'s cover is the one the angler picks.' );
	}

	/**
	 * Sends a file to a record as photo import does, through creel's uploader, which must take it.
	 *
	 * @param string $bytes     The file.
	 * @param string $name      Its name.
	 * @param int    $record_id The catch's or session's ID.
	 * @return int The file's attachment ID.
	 */
	private function import_to( string $bytes, string $name, int $record_id ): int {
		$response = $this->upload_file(
			$bytes,
			$name,
			array(
				'record' => $record_id,
				'import' => true,
			)
		);
		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );

		return $response->get_data()['added']['attachment'];
	}

	/**
	 * A photo of its own, taken on a made-up day at sea.
	 *
	 * @param string $time When it was taken, as H:i:s.
	 * @return string The photo.
	 */
	private function taken_at( string $time ): string {
		return $this->catch_photo( '2026:06:14 ' . $time, 12.3456, -45.6789, md5( $time ) );
	}

	/**
	 * A photo in the Media Library that belongs to no record.
	 *
	 * @param string $name Its file's name.
	 * @return int Its attachment ID.
	 */
	private function library_photo( string $name ): int {
		return self::factory()->attachment->create(
			array(
				'post_mime_type' => 'image/jpeg',
				'file'           => $name,
			)
		);
	}

	/**
	 * A video in the Media Library that belongs to no record, with a poster as creel makes one.
	 * No clip is made: only the attachments.
	 *
	 * @param string $name Its file's name.
	 * @return array{0: int, 1: int} Its attachment ID and its poster's.
	 */
	private function library_video( string $name ): array {
		$video_id = self::factory()->attachment->create(
			array(
				'post_mime_type' => 'video/mp4',
				'file'           => $name,
			)
		);

		return array( $video_id, $this->poster_for( $video_id ) );
	}

	/**
	 * Gives a video a new poster, as creel makes one: a photo whose parent is the video, and the
	 * video's featured image.
	 *
	 * @param int $video_id The video's attachment ID.
	 * @return int The poster's attachment ID.
	 */
	private function poster_for( int $video_id ): int {
		$poster_id = self::factory()->attachment->create(
			array(
				'post_mime_type' => 'image/jpeg',
				'file'           => 'poster-' . $video_id . '-' . wp_generate_password( 6, false ) . '.jpg',
				'post_parent'    => $video_id,
			)
		);
		set_post_thumbnail( $video_id, $poster_id );

		return $poster_id;
	}
}
