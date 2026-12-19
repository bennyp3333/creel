<?php
/**
 * Tests for a catch's notes and private note.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;

/**
 * A catch's notes are public plain text, kept as the post's content so WordPress search finds them.
 * Its private note is for the angler only: it's seen in wp-admin and nowhere public.
 */
final class Catch_Notes_Test extends Journal_Test_Case {

	public function test_notes_typed_in_the_editor_are_the_catch_content_so_search_finds_them(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
			)
		);

		$this->save_catch(
			$catch_id,
			array(
				'notes'  => "Took a tube jig\r\noff the rock pile.",
				'status' => 'publish',
			)
		);

		$this->assertSame( "Took a tube jig\noff the rock pile.", get_post_field( 'post_content', $catch_id ) );
		$this->assertSame( array( $catch_id ), $this->search_as_a_visitor( 'rock pile' ) );
	}

	public function test_the_catch_page_shows_the_notes_in_paragraphs_with_links(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
				'notes'      => "Slow morning.\n\nThe tides at https://example.com/tides were <b>late</b>.",
			)
		);

		$notes = $this->section( 'notes', $this->request_page( get_permalink( $catch_id ) )['html'] );

		$this->assertSame( 2, substr_count( $notes, '<p>' ) );
		$this->assertStringContainsString( '<a href="https://example.com/tides"', $notes );
		$this->assertStringContainsString( 'were &lt;b&gt;late&lt;/b&gt;.', $notes, 'Notes are plain text, shown as typed.' );
	}

	public function test_feeds_show_the_notes_as_typed_without_shortcodes_or_embeds(): void {
		$this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
				'notes'      => "More photos in [gallery] later.\n\nhttps://example.com/tides",
			)
		);
		// The address embeds, as a video site's would, without the network.
		wp_embed_register_handler( 'creel_test_tides', '#^https://example\.com/tides$#', static fn(): string => '<iframe src="https://example.com/tides/embed"></iframe>' );

		try {
			$feed = $this->request_feed( home_url( '/?post_type=creel_catch&feed=rss2' ) );
		} finally {
			wp_embed_unregister_handler( 'creel_test_tides' );
		}

		$this->assertSame( 1, preg_match( '#<content:encoded><!\[CDATA\[(.*?)\]\]></content:encoded>#s', $feed, $content ) );
		$this->assertStringContainsString( '<a href="https://example.com/tides"', $content[1] );
		$this->assertStringContainsString( 'More photos in [gallery] later.', html_entity_decode( $content[1] ) );
	}

	public function test_the_private_note_is_kept_off_the_page_feeds_and_search(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-05-02',
			)
		);

		$this->save_catch(
			$catch_id,
			array(
				'notes'        => 'Trolled <b>crankbaits</b> at dusk.',
				'private_note' => 'Behind the old dam, east bank.',
				'status'       => 'publish',
			)
		);
		$saved = Catches::private_note( $catch_id );
		wp_set_current_user( 0 );
		$page = $this->request_page( get_permalink( $catch_id ) )['html'];
		$feed = $this->request_feed( home_url( '/?post_type=creel_catch&feed=rss2' ) );

		$this->assertSame( 'Behind the old dam, east bank.', $saved );
		$this->assertStringContainsString( 'Trolled &lt;b&gt;crankbaits&lt;/b&gt; at dusk.', $page );
		$this->assertStringNotContainsString( 'old dam', $page );
		$this->assertStringContainsString( 'Trolled &lt;b&gt;crankbaits&lt;/b&gt; at dusk.', $feed, 'The feed shows the notes as plain text.' );
		$this->assertStringNotContainsString( 'old dam', $feed );
		$this->assertSame( array(), $this->search_as_a_visitor( 'old dam' ) );
	}

	public function test_the_private_note_is_in_rest_only_for_editing(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create(
			array(
				'species'      => 'Walleye',
				'private_note' => 'Behind the old dam, east bank.',
			)
		);

		$viewed = $this->rest( 'GET', "/wp/v2/catches/{$catch_id}" )->get_data();
		$edited = $this->rest( 'GET', "/wp/v2/catches/{$catch_id}", array( 'context' => 'edit' ) )->get_data();

		$this->assertArrayNotHasKey( 'private_note', $viewed );
		$this->assertSame( 'Behind the old dam, east bank.', $edited['private_note'] );
	}

	public function test_the_private_note_is_written_only_through_the_catch_screens_and_routes(): void {
		$catch_id = Catches::create( array( 'species' => 'Walleye' ) );
		self::factory()->user->create(
			array(
				'role'       => 'editor',
				'user_login' => 'guide',
				'user_pass'  => 'guide-password',
			)
		);

		$this->edit_with_xmlrpc(
			'guide',
			'guide-password',
			$catch_id,
			array(
				'custom_fields' => array(
					array(
						'key'   => '_creel_private_note',
						'value' => 'Behind the old dam, east bank.',
					),
				),
			)
		);

		$this->assertSame( '', Catches::private_note( $catch_id ) );
	}

	/**
	 * Edits a post through XML-RPC's wp.editPost, as a desktop or phone app does.
	 *
	 * @param string               $username The user's login.
	 * @param string               $password The user's password.
	 * @param int                  $post_id  The post's ID.
	 * @param array<string, mixed> $content  What the app sends, such as custom_fields.
	 */
	private function edit_with_xmlrpc( string $username, string $password, int $post_id, array $content ): void {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . WPINC . '/class-IXR.php';
		require_once ABSPATH . WPINC . '/class-wp-xmlrpc-server.php';

		$result = ( new wp_xmlrpc_server() )->wp_editPost( array( 1, $username, $password, $post_id, $content ) );

		$this->assertTrue( $result, 'XML-RPC should accept the edit.' );
	}

	/**
	 * Searches the site as a visitor does, with its search box.
	 *
	 * @param string $words The words searched for.
	 * @return int[] The IDs of what it finds.
	 */
	private function search_as_a_visitor( string $words ): array {
		wp_set_current_user( 0 );
		$this->go_to( home_url( '/?s=' . rawurlencode( $words ) ) );

		return wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' );
	}
}
