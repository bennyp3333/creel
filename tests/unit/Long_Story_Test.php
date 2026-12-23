<?php
/**
 * Tests for the long story rule.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Long_Story;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * A long story (decided in #184) is a fishing session's story over about 100 words, counted in its
 * text alone (without HTML, shortcodes or captions), or one with a photo or video placed in it.
 * Its session's page takes the long-story layout.
 */
final class Long_Story_Test extends TestCase {

	public function test_a_story_over_100_words_is_long_and_one_of_100_isnt(): void {
		$this->assertFalse( Long_Story::is_long( self::story_of( 100 ) ) );
		$this->assertTrue( Long_Story::is_long( self::story_of( 101 ) ) );
	}

	public function test_html_isnt_counted_but_parts_words(): void {
		$story = '<p>Fog <a href="https://example.org/lake" title="The lake on a calm morning">on the water</a>.</p><p><strong>Calm</strong>&nbsp;&mdash; then wind.</p>';

		$this->assertSame( 7, Long_Story::words( $story ) );
	}

	public function test_captions_and_shortcodes_arent_counted_but_a_bracketed_aside_is(): void {
		$story = "Fog.\n\n[caption id=\"attachment_7\" align=\"alignnone\" width=\"1024\"]<img src=\"walleye.jpg\" class=\"wp-image-7\" /> A walleye at first light[/caption]\n\n"
			. "[gallery ids=\"21,22\" columns=\"2\"]\n\n[video mp4=\"release.mp4\"]Your browser can't play it.[/video]\n\n"
			. "[embed]https://example.org/clip[/embed] [audio src=\"reel.mp3\"][playlist ids=\"3\"]\n\n"
			. '<figure class="wp-caption"><img src="pike.jpg" /><figcaption class="wp-caption-text">A pike off the point</figcaption></figure>'
			. "\n\nIt [sic] bit twice.";

		$this->assertSame( 5, Long_Story::words( $story ) );
	}

	public function test_a_short_story_with_a_photo_or_video_placed_in_it_is_long(): void {
		foreach ( array(
			'a photo'   => '<img src="walleye-1024x768.jpg" alt="" class="alignnone size-large wp-image-7" />',
			'a gallery' => '[gallery ids="21,22"]',
			'a video'   => '[video mp4="http://example.org/wp-content/uploads/release.mp4"][/video]',
		) as $placed => $markup ) {
			$this->assertTrue( Long_Story::is_long( "Fog.\n\n{$markup}\n\nThen wind." ), $placed );
		}
	}

	public function test_a_short_story_with_an_image_from_elsewhere_isnt_long(): void {
		$this->assertFalse( Long_Story::is_long( "Fog.\n\n<img src=\"https://elsewhere.example/fish.jpg\" />\n\n[gallery]" ) );
	}

	/**
	 * A story of so many words, in sentences of ten over paragraphs, as the classic editor saves it.
	 *
	 * @param int $count How many words.
	 */
	private static function story_of( int $count ): string {
		$words = array();
		for ( $word = 1; $word <= $count; $word++ ) {
			$words[] = 0 === $word % 10 ? "fog.\n\n" : 'fog';
		}

		return trim( implode( ' ', $words ) );
	}
}
