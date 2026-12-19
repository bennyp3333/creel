<?php
/**
 * Tests for what the Media Library and its windows list.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Sessions;
use Creel\Videos;

/**
 * creel's photos and videos are ordinary Media Library files, bar video posters: each video is
 * listed once, without its poster, in the Media Library's grid and list and in every media window,
 * such as a session story's Add Media window and the featured image box. A poster is reached
 * through its video, and a file asked for by its ID is found, poster or not.
 *
 * The photos and videos here are made up, with fake positions out at sea.
 */
final class Media_Library_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->sign_in_as( 'editor' );
	}

	public function test_the_grid_and_every_media_window_list_a_video_but_not_its_poster(): void {
		list( $photo_id, $video_id ) = $this->photo_and_video();
		$post_id                     = self::factory()->post->create();
		$session_id                  = Sessions::create( array( 'local_date' => '2026-12-11' ) );

		$windows = array(
			'the Media Library\'s grid'           => 0,
			'a post\'s windows'                   => $post_id,
			'a session story\'s Add Media window' => $session_id,
		);
		foreach ( $windows as $window => $record_id ) {
			$this->assertEqualsCanonicalizing( array( $photo_id, $video_id ), array_column( $this->media_window( $record_id ), 'id' ), "{$window} should list the video once." );
			$this->assertSame( array( $photo_id ), array_column( $this->media_window( $record_id, array( 'post_mime_type' => 'image' ) ), 'id' ), "{$window}'s images, as the featured image box lists them, should leave the poster out." );
		}
	}

	public function test_the_list_lists_a_video_but_not_its_poster(): void {
		list( $photo_id, $video_id ) = $this->photo_and_video();

		$this->assertEqualsCanonicalizing( array( $photo_id, $video_id ), $this->listed(), 'The list should show the video once.' );
		$this->assertSame( array( $photo_id ), $this->listed( array( 'attachment-filter' => 'post_mime_type:image' ) ), 'Its Images should leave the poster out.' );
	}

	public function test_the_block_editors_media_tab_lists_a_video_but_not_its_poster(): void {
		list( $photo_id, $video_id ) = $this->photo_and_video();

		// The Media tab of the block editor's inserter lists the media route's files.
		$listed = wp_list_pluck( $this->rest( 'GET', '/wp/v2/media', array( 'per_page' => 100 ) )->get_data(), 'id' );
		$images = wp_list_pluck( $this->rest( 'GET', '/wp/v2/media', array( 'media_type' => 'image' ) )->get_data(), 'id' );

		$this->assertEqualsCanonicalizing( array( $photo_id, $video_id ), $listed, 'The tab should list the video once.' );
		$this->assertSame( array( $photo_id ), $images, 'Its images should leave the poster out.' );
	}

	public function test_a_poster_asked_for_by_its_id_is_found(): void {
		list( $photo_id, $video_id ) = $this->photo_and_video();
		$poster_id                   = Videos::poster_of( $video_id );

		// As a gallery placed before posters were hidden loads its photos: the block editor's by
		// the media route, the classic editor's Edit Gallery by its window.
		$by_route  = wp_list_pluck( $this->rest( 'GET', '/wp/v2/media', array( 'include' => array( $photo_id, $poster_id ) ) )->get_data(), 'id' );
		$by_window = array_column( $this->media_window( 0, array( 'post__in' => array( $photo_id, $poster_id ) ) ), 'id' );

		$this->assertEqualsCanonicalizing( array( $photo_id, $poster_id ), $by_route, 'The media route should find both.' );
		$this->assertEqualsCanonicalizing( array( $photo_id, $poster_id ), $by_window, 'The window should find both.' );
	}

	/**
	 * The files the Media Library's list shows.
	 *
	 * @param array<string, string> $query What the list's address asks for besides the mode, such as a filter.
	 * @return int[] The files' attachment IDs, in the list's order.
	 */
	private function listed( array $query = array() ): array {
		preg_match_all( '#<tr id="post-(\d+)"#', $this->media_library_list( $query ), $rows );

		return array_map( 'intval', $rows[1] );
	}

	/**
	 * Uploads a photo and a video to the Media Library, as an editor does on its Add New screen.
	 *
	 * @return int[] The photo's and the video's attachment IDs.
	 */
	private function photo_and_video(): array {
		$this->needs_ffmpeg();
		$photo_id = $this->upload_to_media_library( $this->catch_photo( image_id: 'L1' ), 'pier.jpg' )->get_data()['id'];
		$video_id = $this->upload_to_media_library( Sample_Video::clip()->bytes(), 'release.mp4' )->get_data()['id'];
		$this->assertGreaterThan( 0, Videos::poster_of( $video_id ), 'The video should have a poster.' );

		return array( $photo_id, $video_id );
	}
}
