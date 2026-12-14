<?php
/**
 * Tests for creel's uploads routes: files sent in pieces, resumed, given up and cleaned up.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Media_Pipeline;

/**
 * creel's uploader sends each file in pieces of up to 16 MB. The pieces wait in a private
 * temporary folder until the last arrives; then the file goes through the media pipeline onto its
 * catch. A failed upload resumes from the last piece the server holds, and unfinished uploads are
 * deleted after 24 hours.
 */
final class Uploads_Test extends Journal_Test_Case {

	/**
	 * Removes the pieces the test left waiting.
	 */
	public function tear_down(): void {
		array_map( 'unlink', $this->files_waiting() );
		parent::tear_down();
	}

	public function test_a_photo_sent_in_pieces_goes_onto_its_catch_without_its_metadata(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );
		$photo    = $this->catch_photo();

		$response = $this->upload_file( $photo, 'catch.jpg', array( 'record' => $catch_id ), 1000 );

		$this->assertSame( 200, $response->get_status(), 'The last piece should be taken.' );
		$attachment_id = $response->get_data()['added']['attachment'];
		$this->assertSame( $catch_id, wp_get_post_parent_id( $attachment_id ), 'The photo should belong to its catch.' );
		$this->assertSame( hash( 'sha256', $photo ), Media_Pipeline::facts( $attachment_id )?->content_hash, 'The media pipeline should read the whole file, as sent.' );
		$stored = (string) file_get_contents( get_attached_file( $attachment_id ) );
		$this->assertStringNotContainsString( 'Made-up', $stored, 'The stored file should hold none of the photo\'s metadata.' );
		$exif = @exif_read_data( get_attached_file( $attachment_id ), null, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- It warns about files without EXIF.
		$this->assertArrayNotHasKey( 'GPS', (array) $exif, 'The stored file should hold no position.' );
	}

	public function test_a_file_picked_again_resumes_from_the_last_piece_the_server_holds(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );
		$photo    = $this->catch_photo();
		$picked   = array(
			'name'     => 'catch.jpg',
			'size'     => strlen( $photo ),
			'modified' => 1781418730000,
		);
		$upload   = $this->start_upload( $photo, 'catch.jpg', array( 'record' => $catch_id ), array( 'modified' => $picked['modified'] ) )->get_data()['upload'];
		$this->send_piece( $upload, 0, substr( $photo, 0, 1000 ) );

		// The page is closed, then the same file is picked again.
		$checked = $this->rest(
			'POST',
			'/creel/v1/uploads/check',
			array(
				'record' => $catch_id,
				'files'  => array( $picked ),
			)
		);

		$this->assertSame( 200, $checked->get_status() );
		$this->assertSame(
			array(
				'upload'   => $upload,
				'received' => 1000,
			),
			$checked->get_data()['files'][0]['resume']
		);
		$finished = $this->send_piece( $upload, 1000, substr( $photo, 1000 ) );
		$this->assertSame( hash( 'sha256', $photo ), Media_Pipeline::facts( $finished->get_data()['added']['attachment'] )?->content_hash, 'The file should be whole.' );
	}

	/**
	 * Files that aren't the one half uploaded, though they may share its name.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function other_files(): array {
		return array(
			'another size'           => array( array( 'size' => 999 ) ),
			'changed since'          => array( array( 'modified' => 1781418799000 ) ),
			'another name'           => array( array( 'name' => 'other.jpg' ) ),
			'for another catch'      => array( array( 'record' => 'another' ) ),
			'by someone else'        => array( array( 'user' => 'editor' ) ),
			'given up'               => array( array( 'given_up' => true ) ),
			'left for over 24 hours' => array( array( 'hours' => 25 ) ),
		);
	}

	/**
	 * A file that isn't the one half uploaded starts afresh.
	 *
	 * @dataProvider other_files
	 *
	 * @param array<string, mixed> $other How it differs.
	 */
	public function test_another_file_does_not_resume_an_upload( array $other ): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );
		$photo    = $this->catch_photo();
		$upload   = $this->start_upload( $photo, 'catch.jpg', array( 'record' => $catch_id ), array( 'modified' => 1781418730000 ) )->get_data()['upload'];
		$this->send_piece( $upload, 0, substr( $photo, 0, 1000 ) );
		if ( isset( $other['given_up'] ) ) {
			$this->assertSame( 200, $this->rest( 'DELETE', "/creel/v1/uploads/{$upload}" )->get_status() );
		}
		if ( isset( $other['hours'] ) ) {
			$this->let_hours_pass( $other['hours'] );
		}
		if ( isset( $other['user'] ) ) {
			$this->sign_in_as( $other['user'] );
		}

		$checked = $this->rest(
			'POST',
			'/creel/v1/uploads/check',
			array(
				'record' => 'another' === ( $other['record'] ?? '' ) ? Catches::create( array() ) : $catch_id,
				'files'  => array(
					array(
						'name'     => $other['name'] ?? 'catch.jpg',
						'size'     => $other['size'] ?? strlen( $photo ),
						'modified' => $other['modified'] ?? 1781418730000,
					),
				),
			)
		);

		$this->assertNull( $checked->get_data()['files'][0]['resume'] );
	}

	public function test_a_piece_sent_again_after_a_lost_answer_is_taken_again(): void {
		$this->sign_in_as( 'editor' );
		$photo  = $this->catch_photo();
		$upload = $this->start_upload( $photo, 'catch.jpg', array( 'record' => Catches::create( array() ) ) )->get_data()['upload'];
		$this->send_piece( $upload, 0, substr( $photo, 0, 1000 ) );
		$this->send_piece( $upload, 1000, substr( $photo, 1000, 1000 ) );

		// The answer to the second piece was lost, so the uploader sends it again.
		$again = $this->send_piece( $upload, 1000, substr( $photo, 1000, 1000 ) );

		$this->assertSame( 2000, $again->get_data()['received'] );
		$finished = $this->send_piece( $upload, 2000, substr( $photo, 2000 ) );
		$this->assertSame( hash( 'sha256', $photo ), Media_Pipeline::facts( $finished->get_data()['added']['attachment'] )?->content_hash, 'The file should be whole.' );
	}

	public function test_a_piece_beyond_what_the_server_holds_is_refused_saying_where_to_go_on(): void {
		$this->sign_in_as( 'editor' );
		$photo  = $this->catch_photo();
		$upload = $this->start_upload( $photo, 'catch.jpg', array( 'record' => Catches::create( array() ) ) )->get_data()['upload'];
		$this->send_piece( $upload, 0, substr( $photo, 0, 1000 ) );

		$skipped = $this->send_piece( $upload, 2000, substr( $photo, 2000, 1000 ) );

		$this->assertSame( 409, $skipped->get_status() );
		$this->assertSame( 1000, $skipped->as_error()->get_error_data()['received'] );
	}

	public function test_pieces_wait_in_a_private_folder_outside_the_uploads_folder(): void {
		$this->sign_in_as( 'editor' );
		$photo  = $this->catch_photo();
		$upload = $this->start_upload( $photo, 'catch.jpg', array( 'record' => Catches::create( array() ) ) )->get_data()['upload'];
		$this->send_piece( $upload, 0, substr( $photo, 0, 1000 ) );

		$this->assertNotEmpty( $this->files_waiting() );
		$uploads_folder = wp_normalize_path( wp_upload_dir()['basedir'] );
		foreach ( $this->files_waiting() as $file ) {
			$this->assertStringStartsNotWith( $uploads_folder, wp_normalize_path( $file ), 'Pieces still hold where a photo was taken, so they never wait where the site serves files.' );
		}
		$this->assertFileExists( dirname( $this->files_waiting()[0] ) . '/index.php', 'The folder should list nothing, should it be reachable.' );
	}

	public function test_the_pieces_are_deleted_once_the_file_is_on_its_catch_or_given_up(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );
		$this->upload_file( $this->catch_photo(), 'catch.jpg', array( 'record' => $catch_id ), 1000 );
		$photo    = $this->catch_photo( '2026:06:14 07:00:00' );
		$given_up = $this->start_upload( $photo, 'other.jpg', array( 'record' => $catch_id ) )->get_data()['upload'];
		$this->send_piece( $given_up, 0, substr( $photo, 0, 1000 ) );

		$this->assertSame( 200, $this->rest( 'DELETE', "/creel/v1/uploads/{$given_up}" )->get_status() );

		$this->assertSame( array(), $this->files_waiting() );
		$this->assertSame( 404, $this->send_piece( $given_up, 1000, substr( $photo, 1000 ) )->get_status(), 'An upload given up should take no more pieces.' );
	}

	public function test_unfinished_uploads_are_deleted_24_hours_after_their_last_piece(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );
		$photo    = $this->catch_photo();
		$first    = $this->start_upload( $photo, 'first.jpg', array( 'record' => $catch_id ) )->get_data()['upload'];
		$this->send_piece( $first, 0, substr( $photo, 0, 1000 ) );
		$this->let_hours_pass( 20 );
		$second = $this->start_upload( $photo, 'second.jpg', array( 'record' => $catch_id ) )->get_data()['upload'];
		$this->send_piece( $second, 0, substr( $photo, 0, 1000 ) );

		$this->let_hours_pass( 5 );
		$this->run_background_jobs();

		$this->assertSame( 404, $this->send_piece( $first, 1000, substr( $photo, 1000 ) )->get_status(), 'The upload left for 25 hours should be gone.' );
		$this->assertCount( 2, $this->files_waiting(), 'The upload left for 5 hours should wait on.' );

		$this->let_hours_pass( 20 );
		$this->run_background_jobs();

		$this->assertSame( array(), $this->files_waiting(), 'The second upload should go once it\'s been left for 24 hours too.' );
	}

	public function test_only_creels_editors_who_may_upload_files_can_upload(): void {
		$catch_id = Catches::create( array() );
		$photo    = $this->catch_photo();

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->start_upload( $photo, 'catch.jpg', array( 'record' => $catch_id ) )->get_status() );
		$this->sign_in_as( 'author' );
		$this->assertSame( 403, $this->start_upload( $photo, 'catch.jpg', array( 'record' => $catch_id ) )->get_status() );
		$this->assertSame( 403, $this->rest( 'POST', '/creel/v1/uploads/check', array( 'files' => array() ) )->get_status() );

		$this->sign_in_as( 'editor' );
		$upload = $this->start_upload( $photo, 'catch.jpg', array( 'record' => $catch_id ) )->get_data()['upload'];
		$this->sign_in_as( 'editor' );
		$this->assertSame( 404, $this->send_piece( $upload, 0, $photo )->get_status(), 'Another editor should not be able to send pieces of someone else\'s upload.' );
		$this->assertSame( 404, $this->rest( 'DELETE', "/creel/v1/uploads/{$upload}" )->get_status(), 'Another editor should not be able to give up someone else\'s upload.' );
	}

	/**
	 * Things an upload can't start with.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: int}>
	 */
	public static function refused_starts(): array {
		return array(
			'a WebM video, which phones don\'t record' => array( 'clip.webm', array( 'record' => 'catch' ), 415 ),
			'a document'                               => array( 'notes.pdf', array( 'record' => 'catch' ), 415 ),
			'a post, which isn\'t a catch'             => array( 'catch.jpg', array( 'record' => 'post' ), 400 ),
			'no catch at all'                          => array( 'catch.jpg', array(), 400 ),
			'a catch and a new catch at once'          => array(
				'catch.jpg',
				array(
					'record'    => 'catch',
					'new_catch' => true,
				),
				400,
			),
		);
	}

	/**
	 * Each thing an upload can't start with is refused before any piece is sent.
	 *
	 * @dataProvider refused_starts
	 *
	 * @param string               $name   The file's name.
	 * @param array<string, mixed> $target What it would join.
	 * @param int                  $status The HTTP status of the refusal.
	 */
	public function test_an_upload_that_cannot_go_onto_a_catch_is_refused_before_it_starts( string $name, array $target, int $status ): void {
		$this->sign_in_as( 'editor' );
		if ( isset( $target['record'] ) ) {
			$target['record'] = 'catch' === $target['record'] ? Catches::create( array() ) : self::factory()->post->create();
		}

		$response = $this->start_upload( str_repeat( 'x', 2000 ), $name, $target );

		$this->assertSame( $status, $response->get_status() );
		$this->assertSame( array(), $this->files_waiting() );
	}

	public function test_a_file_the_media_pipeline_refuses_is_refused_saying_why_and_its_pieces_go(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );

		$response = $this->upload_file( substr( $this->catch_photo(), 0, 120 ), 'damaged.jpg', array( 'record' => $catch_id ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertStringContainsString( 'damaged', $response->as_error()->get_error_message() );
		$this->assertSame( array(), $this->files_waiting() );
		$this->assertSame( array(), get_children( array( 'post_parent' => $catch_id ) ), 'Nothing should be added to the catch.' );
	}

	/**
	 * Makes it as if some hours had passed since the unfinished uploads' last pieces arrived and
	 * creel's background jobs were scheduled.
	 *
	 * @param int $hours How many hours.
	 */
	private function let_hours_pass( int $hours ): void {
		foreach ( $this->files_waiting() as $file ) {
			clearstatcache( true, $file );
			touch( $file, filemtime( $file ) - $hours * HOUR_IN_SECONDS );
		}

		$schedule = array();
		foreach ( _get_cron_array() as $timestamp => $hooks ) {
			foreach ( $hooks as $hook => $events ) {
				$at                       = str_starts_with( $hook, 'creel_' ) ? $timestamp - $hours * HOUR_IN_SECONDS : $timestamp;
				$schedule[ $at ][ $hook ] = array_merge( $schedule[ $at ][ $hook ] ?? array(), $events );
			}
		}
		ksort( $schedule );
		_set_cron_array( $schedule );
	}

	/**
	 * The files in creel's private folder where pieces wait.
	 *
	 * @return string[] Their paths.
	 */
	private function files_waiting(): array {
		$folder = trailingslashit( get_temp_dir() ) . 'creel-uploads/';

		return array( ...(array) glob( $folder . '*.part' ), ...(array) glob( $folder . '*.json' ) );
	}
}
