<?php
/**
 * Tests for the embed cards of catches.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Position;

/**
 * A catch's address pasted into another site shows WordPress's embed card: the catch's title, its
 * cover and the start of its notes. Never its position, its private note or a map, and nothing at
 * all of a catch that isn't published.
 *
 * The position here is made up, out at sea.
 */
final class Catch_Embed_Test extends Journal_Test_Case {

	/**
	 * Notes longer than an embed card holds.
	 */
	private const NOTES = 'Slow start on the flats, so we moved to the breakline at first light and worked it with jigs. The wind turned and the bite came on hard for an hour, mostly small fish, then this one on a slow lift near the rocks. Took a few photos and let it go right away. Tried the same spot again later in the afternoon with nothing to show, so the rest of the day went to the weed edge in the cove where the water was calmer and warmer than the main lake. Ended the day with the last words of these notes.';

	public function test_an_embed_card_shows_the_title_and_the_start_of_the_notes(): void {
		$this->set_privacy( array( 'default_level' => 'exact' ) );
		$catch_id = $this->publish_catch(
			array(
				'species'      => 'Walleye',
				'local_date'   => wp_date( 'Y-m-d' ),
				'title'        => 'First walleye of the spring',
				'notes'        => self::NOTES,
				'private_note' => 'Parked behind the old mill.',
				'position'     => new Position( 12.3456789, -45.6789123 ),
			)
		);

		$card = $this->request_page( get_post_embed_url( $catch_id ) );

		$this->assertSame( 200, $card['status'] );
		$this->assertStringContainsString( 'First walleye of the spring', $card['html'] );
		$this->assertStringContainsString( 'Slow start on the flats', $card['html'] );
		$this->assertStringNotContainsString( 'the last words of these notes', $card['html'], 'Only the start of the notes.' );
		$this->assertStringNotContainsString( 'old mill', $card['html'] );
		$this->assertStringNotContainsString( '12.345', $card['html'] );
		$this->assertStringNotContainsString( '45.678', $card['html'] );
		$this->assertStringNotContainsString( 'wp-block-creel', $card['html'], 'The card shows none of the catch page\'s sections.' );
	}

	public function test_another_site_gets_the_card_through_wordpress_embed_route(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'title'      => 'First walleye of the spring',
			)
		);

		$response = $this->rest( 'GET', '/oembed/1.0/embed', array( 'url' => get_permalink( $catch_id ) ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'First walleye of the spring', $response->get_data()['title'] );
		$this->assertStringContainsString( get_post_embed_url( $catch_id ), $response->get_data()['html'] );
	}

	public function test_a_catch_that_isnt_published_has_no_embed_card(): void {
		$catch_id = Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'title'      => 'Not ready to share',
			)
		);

		$card = $this->request_page( get_post_embed_url( $catch_id ) );

		$this->assertSame( 404, $card['status'] );
		$this->assertStringNotContainsString( 'Not ready to share', $card['html'] );
		$this->assertSame( 404, $this->rest( 'GET', '/oembed/1.0/embed', array( 'url' => get_permalink( $catch_id ) ) )->get_status() );
	}
}
