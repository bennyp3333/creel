<?php
/**
 * Tests for when and where creel says a video was made.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\File_Facts;
use Creel\Video_File;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * A video's facts are when recording started, in local time at the water, and where. Android
 * phones write when recording ended, in UTC: creel takes the clip's length off it and turns it into
 * local time with a Samsung's UTC offset, or else goes by the time in the file's name
 * (YYYYMMDD_HHMMSS, as Samsung and other Android phones name clips), or else by the site's time
 * zone. An iPhone writes its local creation date, which is used as it is. creel never works out a
 * time zone from a position.
 */
final class File_Facts_Video_Test extends TestCase {

	public function test_a_samsung_clip_starts_its_length_before_it_ended_in_its_own_offset(): void {
		$clip = Sample_Video::skeleton()->recorded_until( '2026-06-14T11:32:15Z' )->at()->as_samsung( '-0400' );

		$facts = $this->facts( $clip, '20260614_073213.mp4' );

		$this->assertSame( '2026-06-14 07:32:13.00', $facts->capture_moment, 'Two seconds before 11:32:15 UTC, at -04:00.' );
		$this->assertSame( '-04:00', $facts->utc_offset );
		$this->assertEqualsWithDelta( 12.3456, $facts->position?->latitude, 0.0000001 );
		$this->assertEqualsWithDelta( -45.6789, $facts->position?->longitude, 0.0000001 );
		$this->assertSame( '', $facts->image_id );
	}

	public function test_an_iphones_local_creation_date_is_used_as_it_is(): void {
		$clip = Sample_Video::skeleton()->recorded_until( '2026-06-14T11:40:00Z' )->as_iphone( '2026-06-14T07:32:10-0400' );

		$facts = $this->facts( $clip, 'IMG_0001.MOV' );

		$this->assertSame( '2026-06-14 07:32:10.00', $facts->capture_moment );
		$this->assertSame( '-04:00', $facts->utc_offset );
	}

	public function test_without_an_offset_the_file_names_time_is_the_local_time(): void {
		$clip = Sample_Video::skeleton()->recorded_until( '2026-06-14T11:32:15Z' );

		$facts = $this->facts( $clip, '20260614_073213.mp4' );

		$this->assertSame( '2026-06-14 07:32:13.00', $facts->capture_moment );
		$this->assertSame( '', $facts->utc_offset, 'The name says no offset, so the catch keeps the site\'s time zone.' );
	}

	/**
	 * File names phones give clips, and the local time each says.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function file_names(): array {
		return array(
			'Samsung'                  => array( '20260614_073213.mp4', '2026-06-14 07:32:13.00' ),
			'older Android'            => array( 'VID_20260614_073213.mp4', '2026-06-14 07:32:13.00' ),
			'a copy saved twice'       => array( '20260614_073213(1).mp4', '2026-06-14 07:32:13.00' ),
			'renamed by the angler'    => array( 'big bass.mp4', '' ),
			'a Pixel\'s, which is UTC' => array( 'PXL_20260614_113213123.mp4', '' ),
			'not a real date'          => array( '20261340_073213.mp4', '' ),
		);
	}

	/**
	 * Each file name and the local time it says.
	 *
	 * @dataProvider file_names
	 *
	 * @param string $name   The clip's name.
	 * @param string $moment The local time it says, or '' for none.
	 */
	public function test_the_file_names_time_is_read_only_from_android_names( string $name, string $moment ): void {
		$facts = $this->facts( Sample_Video::skeleton(), $name );

		$this->assertSame( $moment, $facts->capture_moment );
	}

	public function test_without_an_offset_or_a_named_time_the_sites_time_zone_is_used(): void {
		$clip = Sample_Video::skeleton()->recorded_until( '2026-06-14T11:32:15Z' );

		$facts = $this->facts( $clip, 'clip.mp4', 'America/Chicago' );

		$this->assertSame( '2026-06-14 06:32:13.00', $facts->capture_moment, 'Chicago is at -05:00 in June.' );
		$this->assertSame( '', $facts->utc_offset );
	}

	public function test_a_fraction_of_a_second_in_the_clips_length_is_kept_to_the_hundredth(): void {
		$clip = Sample_Video::skeleton()->recorded_until( '2026-06-14T11:32:15Z' )->as_samsung( '+0930' )->bytes();
		// The skeleton's movie is 2000 of 1000ths: make it 5030.
		$clip = str_replace( pack( 'NN', 1000, 2000 ), pack( 'NN', 1000, 5030 ), $clip );

		$facts = File_Facts::of_video( 'hash', Video_File::from_bytes( $clip ), 'clip.mp4', new DateTimeZone( 'UTC' ) );

		$this->assertSame( '2026-06-14 21:02:09.97', $facts->capture_moment );
		$this->assertSame( '+09:30', $facts->utc_offset );
	}

	public function test_a_samsung_offset_creel_cant_read_is_left_for_the_file_name(): void {
		$clip = Sample_Video::skeleton()->recorded_until( '2026-06-14T11:32:15Z' )->as_samsung( 'somewhere' );

		$facts = $this->facts( $clip, '20260614_073213.mp4' );

		$this->assertSame( '2026-06-14 07:32:13.00', $facts->capture_moment );
		$this->assertSame( '', $facts->utc_offset );
	}

	public function test_a_clip_that_says_no_time_has_none(): void {
		$facts = $this->facts( Sample_Video::skeleton()->at(), 'clip.mp4' );

		$this->assertSame( '', $facts->capture_moment );
		$this->assertSame( '', $facts->utc_offset );
		$this->assertNotNull( $facts->position, 'Where it was made is still read.' );
	}

	public function test_a_video_creel_cant_read_still_has_its_hash_and_its_names_time(): void {
		$facts = File_Facts::of_video( 'abc123', null, '20260614_073213.webm', new DateTimeZone( 'UTC' ) );

		$this->assertSame( 'abc123', $facts->content_hash );
		$this->assertSame( '2026-06-14 07:32:13.00', $facts->capture_moment );
		$this->assertNull( $facts->position );
	}

	/**
	 * The facts creel reads from a clip.
	 *
	 * @param Sample_Video $clip      The clip.
	 * @param string       $name      Its file name.
	 * @param string       $time_zone The site's time zone.
	 */
	private function facts( Sample_Video $clip, string $name, string $time_zone = 'UTC' ): File_Facts {
		$video = Video_File::from_bytes( $clip->bytes() );
		$this->assertNotNull( $video );

		return File_Facts::of_video( 'hash', $video, $name, new DateTimeZone( $time_zone ) );
	}
}
