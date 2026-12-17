<?php
/**
 * Tests for the photos and videos placed in a fishing session's story.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Imported_Ids;
use Creel\Story_Files;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * The classic editor's Add Media places a photo as an image whose wp-image-N class names it, maybe
 * linked and captioned, and a video as a [video] shortcode holding its address. A file taken out of
 * a story goes with its link, caption and paragraph, and the rest stays as written.
 */
final class Story_Files_Test extends TestCase {

	private const ADDRESS = 'http://example.org/wp-content/uploads/2026/12/';

	public function test_a_storys_photos_are_its_media_library_images_in_order(): void {
		$story = "Fog.\n\n" . self::linked( 12, 'second' ) . "\n\n<img src=\"https://elsewhere.example/fish.jpg\" />\n\n" . self::captioned( 7, 'first', 'At first light' ) . ' and ' . self::image( 12, 'second' );

		$this->assertSame( array( 12, 7, 12 ), Story_Files::photos( $story ) );
	}

	public function test_a_gallerys_photos_count_where_the_gallery_is_placed(): void {
		$story = "Fog.\n\n[gallery columns=\"2\" ids=\"21, 22\" size=\"medium\"]\n\n" . self::image( 7, 'after' ) . "\n\n[gallery link=\"file\"]\n\n[gallery ids='23']";

		$this->assertSame( array( 21, 22, 7, 23 ), Story_Files::photos( $story ) );
	}

	public function test_an_imported_storys_photos_are_named_by_their_ids_here_and_those_left_behind_by_none(): void {
		$story = "Fog.\n\n" . self::captioned( 7, 'first', 'At first light' ) . "\n\n" . self::image( 12, 'second' ) . "\n\n[gallery columns=\"2\" ids=\"12, 7\"]";
		$ids   = new Imported_Ids( array( 7 => 107 ) );

		$moved = Story_Files::after_import( $story, $ids );

		$this->assertSame( array( 107, 107 ), Story_Files::photos( $moved ), 'A photo that didn\'t come across is no longer named.' );
		$this->assertSame( "Fog.\n\n" . self::captioned( 107, 'first', 'At first light' ) . "\n\n" . str_replace( 'wp-image-12', '', self::image( 12, 'second' ) ) . "\n\n[gallery columns=\"2\" ids=\"107\"]", $moved, 'The rest stays as written.' );
	}

	public function test_a_storys_videos_are_its_video_shortcodes_addresses_in_order(): void {
		$story = self::video( 'release.mp4' ) . "\n\nThen:\n\n[video src=\"" . self::ADDRESS . 'jump.mp4?_=1" width="640"]' . "\n\n[video]\n\n" . self::video( 'release.mp4' );

		$this->assertSame(
			array( array( self::ADDRESS . 'release.mp4' ), array( self::ADDRESS . 'jump.mp4' ), array( self::ADDRESS . 'release.mp4' ) ),
			Story_Files::videos( $story )
		);
	}

	public function test_a_photo_taken_out_goes_with_its_link_and_paragraph(): void {
		$story = "Fog until nine.\n\n" . self::linked( 10, 'gone' ) . "\n\nThen this one:\n\n" . self::linked( 11, 'kept' ) . "\n\nHome by noon.";

		$this->assertSame(
			"Fog until nine.\n\nThen this one:\n\n" . self::linked( 11, 'kept' ) . "\n\nHome by noon.",
			Story_Files::without_photo( $story, 10 )
		);
	}

	public function test_a_captioned_photo_goes_with_its_caption(): void {
		$story = self::captioned( 10, 'gone', 'The <em>big</em> one' ) . "\n\nHome by noon.";

		$this->assertSame( 'Home by noon.', Story_Files::without_photo( $story, 10 ) );
	}

	public function test_a_photo_in_a_line_of_text_leaves_the_text(): void {
		$story = 'Look at ' . self::image( 10, 'gone' ) . ' this one.';

		$this->assertSame( 'Look at  this one.', Story_Files::without_photo( $story, 10 ) );
	}

	public function test_a_photo_in_a_paragraph_of_its_own_goes_with_it(): void {
		$story = "<p>Fog.</p>\n<p>" . self::image( 10, 'gone' ) . "</p>\n<p>Home.</p>";

		$this->assertSame( "<p>Fog.</p>\n\n<p>Home.</p>", Story_Files::without_photo( $story, 10 ) );
	}

	public function test_a_photo_placed_twice_goes_from_both_places_at_the_start_and_end(): void {
		$story = self::linked( 10, 'gone' ) . "\n\nFog.\n\n" . self::image( 10, 'gone' );

		$this->assertSame( 'Fog.', Story_Files::without_photo( $story, 10 ) );
	}

	public function test_only_that_photo_goes(): void {
		$story = self::image( 1, 'a' ) . "\n\n" . self::image( 100, 'b' ) . "\n\n" . self::image( 10, 'c' );

		$this->assertSame( self::image( 1, 'a' ) . "\n\n" . self::image( 100, 'b' ), Story_Files::without_photo( $story, 10 ) );
		$this->assertSame( $story, Story_Files::without_photo( $story, 2 ), 'A story without the photo stays as it is.' );
	}

	public function test_a_video_taken_out_goes_wherever_it_plays_that_address(): void {
		$story = "Let her go.\n\n" . self::video( 'release.mp4' ) . "\n\nThen:\n\n" . self::video( 'jump.mp4' ) . "\n\n[video src=\"https://example.org/wp-content/uploads/2026/12/release.mp4?_=2\"]\n\nHome.";

		$this->assertSame(
			"Let her go.\n\nThen:\n\n" . self::video( 'jump.mp4' ) . "\n\nHome.",
			Story_Files::without_video( $story, self::ADDRESS . 'release.mp4' ),
			'Over http or https, and whatever query it has.'
		);
	}

	/**
	 * A photo as Add Media places it, not linked.
	 *
	 * @param int    $id   Its attachment ID.
	 * @param string $name Its file's name, without .jpg.
	 */
	private static function image( int $id, string $name ): string {
		return '<img src="' . self::ADDRESS . $name . '-1024x768.jpg" alt="" width="1024" height="768" class="alignnone size-large wp-image-' . $id . '" />';
	}

	/**
	 * A photo as Add Media places it, linked to its file.
	 *
	 * @param int    $id   Its attachment ID.
	 * @param string $name Its file's name, without .jpg.
	 */
	private static function linked( int $id, string $name ): string {
		return '<a href="' . self::ADDRESS . $name . '.jpg">' . self::image( $id, $name ) . '</a>';
	}

	/**
	 * A photo as Add Media places it, linked and captioned.
	 *
	 * @param int    $id      Its attachment ID.
	 * @param string $name    Its file's name, without .jpg.
	 * @param string $caption Its caption.
	 */
	private static function captioned( int $id, string $name, string $caption ): string {
		return '[caption id="attachment_' . $id . '" align="alignnone" width="1024"]' . self::linked( $id, $name ) . ' ' . $caption . '[/caption]';
	}

	/**
	 * A video as Add Media places it.
	 *
	 * @param string $name Its file's name.
	 */
	private static function video( string $name ): string {
		return '[video poster="' . self::ADDRESS . 'poster.jpg" width="1920" height="1080" mp4="' . self::ADDRESS . $name . '"][/video]';
	}
}
