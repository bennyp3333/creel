<?php
/**
 * Tests for a catch's photos and videos as visitors see them: the cover and strip.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Assets;
use Creel\Videos;

/**
 * The Photos & videos section shows the catch's cover big and whole, in a frame of its own shape
 * held between 4:5 and 16:9, with a "1 / 3" counter on it. Below it, a strip of small squares holds
 * every photo and video, the cover included and outlined as the current one. A catch with one photo
 * or video gets just the frame. The frame holds every photo and video, the others hidden until the
 * page's script lets them slide in, with the big photo's edges to step by. The big photo opens the
 * photo viewer, which the section brings.
 *
 * Videos play where they sit, showing their poster, and nothing of them downloads until play is
 * pressed. In the strip, a video's square shows its poster with a ▶ badge.
 *
 * The photos are made up (see Sample_Image) and the clips too (see Sample_Video). Video cases need
 * ffmpeg with libx264 on the path; CI's Debian runs set CREEL_TESTS_NEED_FFMPEG.
 */
final class Catch_Cover_And_Strip_Test extends Journal_Test_Case {

	public function test_several_photos_show_the_cover_in_the_frame_and_every_photo_as_a_square_in_the_strip(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = $this->published_catch();
		$this->add_photo( $catch_id, 'cover-photo.jpg', 600, 400 );
		$this->add_photo( $catch_id, 'tall-photo.jpg', 300, 400 );
		$this->add_photo( $catch_id, 'last-photo.jpg', 400, 400 );
		wp_set_current_user( 0 );

		$section = $this->photos_section( $catch_id );

		$items = $this->frame_items( $section );
		$this->assertCount( 3, $items, 'The frame holds every photo.' );
		$this->assertSame( array( 'cover-photo', 'tall-photo', 'last-photo' ), array_map( fn( DOMElement $item ): string => $this->file_shown( $item ), $items ) );
		$this->assertFalse( $items[0]->hasAttribute( 'hidden' ), 'The cover shows in the frame.' );
		$this->assertTrue( $items[1]->hasAttribute( 'hidden' ) && $items[2]->hasAttribute( 'hidden' ), 'The others wait for the page\'s script.' );
		$this->assertSame( '1 / 3', $this->text_of( $this->find( $section, './/*[' . $this->has_class( 'creel-media-count' ) . ']' )[0] ) );

		$edges = $this->edges( $section );
		$this->assertSame( array( 'Previous photo', 'Next photo' ), array_map( static fn( DOMElement $edge ): string => $edge->getAttribute( 'aria-label' ), $edges ), 'The big photo\'s edges step back and on, named for screen readers.' );
		foreach ( $edges as $edge ) {
			$this->assertSame( 'button', $edge->nodeName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
			$this->assertTrue( $edge->hasAttribute( 'hidden' ), 'Each waits for the page\'s script to step.' );
		}

		$squares = $this->squares( $section );
		$this->assertCount( 3, $squares, 'The strip holds every photo, the cover included.' );
		$this->assertSame( array( 'cover-photo', 'tall-photo', 'last-photo' ), array_map( fn( DOMElement $square ): string => $this->file_shown( $square ), $squares ) );
		$this->assertSame( array( 'true', 'false', 'false' ), array_map( static fn( DOMElement $square ): string => $square->getAttribute( 'aria-current' ), $squares ), 'The cover is the current one.' );
		foreach ( $squares as $square ) {
			$this->assertSame( 'button', $square->nodeName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
			$this->assertNotSame( '', $square->getAttribute( 'aria-label' ), 'Each square says what it shows.' );
		}
	}

	public function test_past_three_rows_the_last_square_shown_says_how_many_more_at_each_cut_off(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = $this->published_catch();
		foreach ( range( 1, 14 ) as $number ) {
			// Each its own size, so none is a copy of another.
			$this->add_photo( $catch_id, "photo-{$number}.jpg", 300 + $number, 200 );
		}
		wp_set_current_user( 0 );

		$section = $this->photos_section( $catch_id );

		$squares = $this->squares( $section );
		$this->assertCount( 14, $squares, 'The strip prints every photo\'s square: its style shows those that fit.' );
		$mores = $this->more_squares( $section );
		$this->assertSame(
			array(
				9  => '+5',
				12 => '+2',
			),
			array_combine(
				array_map( fn( DOMElement $more ): int => $this->place_in_strip( $more ), $mores ),
				array_map( fn( DOMElement $more ): string => $this->text_of( $more ), $mores )
			),
			'Both cut-offs are printed: the 9th square, the last of 3 rows of 3 on a phone, and the 12th, the last of 3 rows of 4 on a computer, each saying how many photos come after it.'
		);
		foreach ( array( array( 9, 5 ), array( 12, 2 ) ) as $index => list( $place, $after ) ) {
			$more = $mores[ $index ];
			$this->assertSame( 'button', $more->nodeName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
			$this->assertSame( 'dialog', $more->getAttribute( 'aria-haspopup' ), 'It opens the photo viewer.' );
			$this->assertSame( "photo-{$place}", $this->file_shown( $more ), 'At its own photo, which it shows, dimmed.' );
			$this->assertSame( "Open Walleye, photo {$place} of 14 full screen: {$after} more photos", $more->getAttribute( 'aria-label' ) );
			$this->assertSame( 'false', $more->getAttribute( 'aria-current' ), 'The cover is before it.' );
		}
		$this->assertCount( 1, $this->find( $section, './/dialog[' . $this->has_class( 'creel-viewer' ) . ']' ) );
	}

	public function test_a_strip_that_fits_a_computers_3_rows_says_how_many_more_on_a_phones_alone(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = $this->published_catch();
		foreach ( range( 1, 12 ) as $number ) {
			// Each its own size, so none is a copy of another.
			$this->add_photo( $catch_id, "photo-{$number}.jpg", 300 + $number, 200 );
		}
		wp_set_current_user( 0 );

		$mores = $this->more_squares( $this->photos_section( $catch_id ) );

		$this->assertCount( 1, $mores, 'A computer\'s 3 rows hold all 12.' );
		$this->assertSame( 9, $this->place_in_strip( $mores[0] ) );
		$this->assertSame( '+3', $this->text_of( $mores[0] ) );
		$this->assertSame( 'Open Walleye, photo 9 of 12 full screen: 3 more photos', $mores[0]->getAttribute( 'aria-label' ) );
	}

	public function test_a_more_square_says_whether_videos_are_among_those_after_it(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = $this->published_catch();
		foreach ( range( 1, 9 ) as $number ) {
			$this->add_photo( $catch_id, "photo-{$number}.jpg", 300 + $number, 200 );
		}
		$this->add_ready_clip( $catch_id, 'release.mp4' );
		$this->add_photo( $catch_id, 'photo-11.jpg', 311, 200 );
		$this->add_photo( $catch_id, 'photo-12.jpg', 312, 200 );
		// Its own size, so it isn't a copy of the first.
		$this->add_ready_clip( $catch_id, 'swimming-off.mp4', '192x108' );
		wp_set_current_user( 0 );

		$this->assertSame(
			array(
				'Open Walleye, photo 9 of 13 full screen: 4 more photos and videos',
				'Open Walleye, photo 12 of 13 full screen: 1 more video',
			),
			array_map( static fn( DOMElement $more ): string => $more->getAttribute( 'aria-label' ), $this->more_squares( $this->photos_section( $catch_id ) ) )
		);
	}

	public function test_a_catch_with_one_photo_gets_just_the_frame(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = $this->published_catch();
		$this->add_photo( $catch_id, 'only-photo.jpg', 600, 400 );
		wp_set_current_user( 0 );

		$section = $this->photos_section( $catch_id );

		$items = $this->frame_items( $section );
		$this->assertCount( 1, $items );
		$this->assertSame( 'only-photo', $this->file_shown( $items[0] ) );
		$this->assertFalse( $items[0]->hasAttribute( 'hidden' ) );
		$this->assertSame( array(), $this->squares( $section ), 'One photo needs no strip.' );
		$this->assertSame( array(), $this->find( $section, './/*[' . $this->has_class( 'creel-media-count' ) . ']' ), 'Nor a counter.' );
		$this->assertSame( array(), $this->edges( $section ), 'Nor edges to step by.' );
	}

	public function test_the_frame_takes_the_covers_shape_held_between_4_5_and_16_9(): void {
		$this->sign_in_as( 'editor' );
		$shapes = array();
		foreach ( array(
			'3:2'  => array( 600, 400 ),
			'1:1'  => array( 400, 400 ),
			'3:1'  => array( 900, 300 ),
			'9:16' => array( 270, 480 ),
		) as $name => list( $width, $height ) ) {
			$catch_id = $this->published_catch();
			$this->add_photo( $catch_id, "cover-{$width}.jpg", $width, $height );
			$this->add_photo( $catch_id, "second-{$width}.jpg", 400, 400 );
			wp_set_current_user( 0 );
			$frame           = $this->find( $this->photos_section( $catch_id ), './/*[' . $this->has_class( 'creel-media-frame' ) . ']' )[0];
			$shapes[ $name ] = preg_match( '/--creel-frame-shape:\s*([\d.]+)/', $frame->getAttribute( 'style' ), $shape ) ? round( (float) $shape[1], 3 ) : null;
			$this->sign_in_as( 'editor' );
		}

		$this->assertSame(
			array(
				'3:2'  => 1.5,
				'1:1'  => 1.0,
				'3:1'  => 1.778,
				'9:16' => 0.8,
			),
			$shapes,
			'A photo wider than 16:9 or taller than 4:5 sits whole inside a frame held at that shape.'
		);
	}

	public function test_the_big_photo_opens_the_photo_viewer_which_the_section_brings(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = $this->published_catch();
		$this->add_photo( $catch_id, 'cover-photo.jpg', 600, 400 );
		$this->add_photo( $catch_id, 'second-photo.jpg', 400, 400 );
		wp_set_current_user( 0 );

		wp_dequeue_script( Assets::PHOTO_VIEWER );
		wp_dequeue_style( Assets::PHOTO_VIEWER );
		$section = $this->photos_section( $catch_id );

		$opens = $this->find( $section, './/*[' . $this->has_class( 'creel-media-frame' ) . ']//button[' . $this->has_class( 'creel-media-open' ) . ']' );
		$this->assertCount( 2, $opens, 'Each photo in the frame opens the viewer.' );
		$this->assertSame( array(), $this->find( $section, './/a[@href]' ), 'No photo links to its bare file any more.' );
		$viewer = $this->find( $section, './/dialog[' . $this->has_class( 'creel-viewer' ) . ']' );
		$this->assertCount( 1, $viewer, 'The section brings the photo viewer, closed until a photo opens it.' );
		$this->assertFalse( $viewer[0]->hasAttribute( 'open' ) );
		$this->assertSame( 'Photos and videos', $viewer[0]->getAttribute( 'aria-label' ) );
		$this->assertSame( array( 'Close', 'Previous', 'Next' ), array_map( static fn( DOMElement $button ): string => $button->getAttribute( 'aria-label' ), $this->find( $viewer[0], './/button' ) ) );
		$this->assertTrue( wp_script_is( Assets::PHOTO_VIEWER, 'enqueued' ), 'The page loads the photo viewer\'s script.' );
		$this->assertTrue( wp_style_is( Assets::PHOTO_VIEWER, 'enqueued' ), 'And its look.' );
	}

	public function test_a_video_plays_where_it_sits_in_the_frame_and_shows_its_poster_with_a_play_badge_in_the_strip(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = $this->published_catch();
		$this->add_photo( $catch_id, 'cover-photo.jpg', 600, 400 );
		$video_id = $this->add_ready_clip( $catch_id, 'release.mp4' );
		wp_set_current_user( 0 );

		$section = $this->photos_section( $catch_id );

		$items = $this->frame_items( $section );
		$this->assertCount( 2, $items );
		$this->assertTrue( $items[1]->hasAttribute( 'hidden' ), 'The video waits to be swapped in.' );
		$player = $this->find( $items[1], './/video' );
		$this->assertCount( 1, $player, 'It plays where it sits, in the frame.' );
		$this->assertSame( wp_get_attachment_url( $video_id ), $player[0]->getAttribute( 'src' ) );
		$this->assertSame( wp_get_attachment_image_url( Videos::poster_of( $video_id ), 'large' ), $player[0]->getAttribute( 'poster' ), 'It shows its poster until it plays.' );
		$this->assertSame( 'none', $player[0]->getAttribute( 'preload' ), 'Nothing downloads until play is pressed.' );
		$this->assertTrue( $player[0]->hasAttribute( 'controls' ) && $player[0]->hasAttribute( 'playsinline' ), 'It plays with the browser\'s controls, in place on a phone too.' );
		$this->assertFalse( $player[0]->hasAttribute( 'autoplay' ), 'Nothing plays by itself.' );
		$this->assertSame( array(), $this->find( $items[1], './/button' ), 'A video opens no viewer from the frame: it plays there.' );

		$squares = $this->squares( $section );
		$this->assertCount( 2, $squares );
		$this->assertSame( pathinfo( get_attached_file( Videos::poster_of( $video_id ) ), PATHINFO_FILENAME ), $this->file_shown( $squares[1] ), 'The video\'s square shows its poster.' );
		$this->assertSame( array(), $this->find( $squares[1], './/video' ), 'Its square plays nothing.' );
		$this->assertCount( 1, $this->find( $squares[1], './/*[' . $this->has_class( 'creel-media-play' ) . ']' ), 'Its square has a ▶ badge.' );
		$this->assertSame( array(), $this->find( $squares[0], './/*[' . $this->has_class( 'creel-media-play' ) . ']' ), 'A photo\'s has none.' );
	}

	public function test_after_a_video_the_frame_starts_on_the_cover_the_first_photo(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = $this->published_catch();
		$this->add_ready_clip( $catch_id, 'release.mp4' );
		$this->add_photo( $catch_id, 'tall-photo.jpg', 300, 400 );
		$this->add_photo( $catch_id, 'wide-photo.jpg', 600, 400 );
		wp_set_current_user( 0 );

		$section = $this->photos_section( $catch_id );

		$items = $this->frame_items( $section );
		$this->assertSame( array( true, false, true ), array_map( static fn( DOMElement $item ): bool => $item->hasAttribute( 'hidden' ), $items ), 'The cover shows, the video and the other photo wait.' );
		$this->assertSame( 'tall-photo', $this->file_shown( $items[1] ) );
		$this->assertSame( '2 / 3', $this->text_of( $this->find( $section, './/*[' . $this->has_class( 'creel-media-count' ) . ']' )[0] ) );
		$this->assertSame( array( 'false', 'true', 'false' ), array_map( static fn( DOMElement $square ): string => $square->getAttribute( 'aria-current' ), $this->squares( $section ) ), 'The strip keeps the angler\'s order, the cover current.' );
		$frame = $this->find( $section, './/*[' . $this->has_class( 'creel-media-frame' ) . ']' )[0];
		$this->assertStringContainsString( '--creel-frame-shape:0.8000', $frame->getAttribute( 'style' ), 'The frame takes the cover\'s shape, 3:4 held at 4:5.' );
	}

	public function test_a_catch_with_only_videos_brings_no_photo_viewer(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = $this->published_catch();
		$this->add_ready_clip( $catch_id, 'release.mp4' );
		wp_set_current_user( 0 );

		$section = $this->photos_section( $catch_id );

		$this->assertSame( array(), $this->find( $section, './/dialog' ), 'Only a photo opens the viewer.' );
	}

	public function test_a_catch_with_one_video_gets_just_the_frame_in_its_posters_shape(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = $this->published_catch();
		$this->add_ready_clip( $catch_id, 'release.mp4', '160x120' );
		wp_set_current_user( 0 );

		$section = $this->photos_section( $catch_id );

		$items = $this->frame_items( $section );
		$this->assertCount( 1, $items );
		$this->assertCount( 1, $this->find( $items[0], './/video' ) );
		$this->assertSame( array(), $this->squares( $section ), 'One video needs no strip.' );
		$this->assertSame( array(), $this->edges( $section ), 'Nor edges to step by.' );
		$frame = $this->find( $section, './/*[' . $this->has_class( 'creel-media-frame' ) . ']' )[0];
		$this->assertStringContainsString( '--creel-frame-shape:1.3333', $frame->getAttribute( 'style' ), 'The frame takes its poster\'s shape, 4:3.' );
	}

	/**
	 * A published catch with no photo yet.
	 */
	private function published_catch(): int {
		return $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
	}

	/**
	 * Adds a photo to a catch through creel's uploader, as the signed-in user.
	 *
	 * @param int    $catch_id The catch.
	 * @param string $name     Its file's name.
	 * @param int    $width    Its width.
	 * @param int    $height   Its height.
	 * @return int The photo's attachment ID.
	 */
	private function add_photo( int $catch_id, string $name, int $width, int $height ): int {
		return $this->add_file_to( Sample_Image::jpeg( $width, $height )->bytes(), $name, $catch_id );
	}

	/**
	 * Adds a clip to a catch and makes its web version, so visitors see it.
	 *
	 * @param int    $catch_id The catch.
	 * @param string $name     Its file's name.
	 * @param string $size     Its frames' width and height.
	 * @return int The video's attachment ID.
	 */
	private function add_ready_clip( int $catch_id, string $name, string $size = '160x90' ): int {
		$video_id = $this->add_file_to( Sample_Video::encoded( $size, 60 )->bytes(), $name, $catch_id );
		$this->run_background_jobs();

		return $video_id;
	}

	/**
	 * The Photos & videos section of a catch's page, as a visitor gets it.
	 *
	 * @param int $catch_id The catch.
	 * @return DOMElement The section.
	 */
	private function photos_section( int $catch_id ): DOMElement {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->section( 'photos-and-videos', $this->request_page( get_permalink( $catch_id ) )['html'] ), LIBXML_NOERROR | LIBXML_NOWARNING );

		return $this->find( $document->documentElement, '//div[' . $this->has_class( 'wp-block-creel-photos-and-videos' ) . ']' )[0]; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
	}

	/**
	 * The frame's photos and videos, in order.
	 *
	 * @param DOMElement $section The section.
	 * @return array<int, DOMElement>
	 */
	private function frame_items( DOMElement $section ): array {
		return $this->find( $section, './/*[' . $this->has_class( 'creel-media-frame' ) . ']//*[' . $this->has_class( 'creel-media-item' ) . ']' );
	}

	/**
	 * The big photo's edges, the ‹ then the ›.
	 *
	 * @param DOMElement $section The section.
	 * @return array<int, DOMElement>
	 */
	private function edges( DOMElement $section ): array {
		return $this->find( $section, './/*[' . $this->has_class( 'creel-media-frame' ) . ']//button[' . $this->has_class( 'creel-media-edge' ) . ']' );
	}

	/**
	 * The strip's squares, in order.
	 *
	 * @param DOMElement $section The section.
	 * @return array<int, DOMElement>
	 */
	private function squares( DOMElement $section ): array {
		return $this->find( $section, './/ul[' . $this->has_class( 'creel-media-strip' ) . ']/li/button[' . $this->has_class( 'creel-media-pick' ) . ']' );
	}

	/**
	 * The strip's "+N" squares, in order.
	 *
	 * @param DOMElement $section The section.
	 * @return array<int, DOMElement>
	 */
	private function more_squares( DOMElement $section ): array {
		return $this->find( $section, './/ul[' . $this->has_class( 'creel-media-strip' ) . ']/li/button[' . $this->has_class( 'creel-media-more' ) . ']' );
	}

	/**
	 * Which of the strip's squares a button is, counted from 1.
	 *
	 * @param DOMElement $button The button.
	 * @return int Its place.
	 */
	private function place_in_strip( DOMElement $button ): int {
		return 1 + count( $this->find( $button, './parent::li/preceding-sibling::li' ) );
	}
}
