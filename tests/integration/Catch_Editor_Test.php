<?php
/**
 * Tests for the catch editor's screen.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Gear;
use Creel\Record_Editor_Screen;
use Creel\Sessions;

/**
 * Add New and Edit for a catch open creel's editor in place of WordPress's edit screen, at
 * WordPress's own addresses. A new catch opened from its fishing session's Add a catch link starts
 * in that session, on its date. Sessions and gear keep WordPress's screen.
 */
final class Catch_Editor_Test extends Journal_Test_Case {

	public function test_a_new_catch_opens_the_editor_with_what_fill_in_takes(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = get_default_post_to_edit( Catches::POST_TYPE, true )->ID;

		$settings = $this->editor_settings( $catch_id );

		$this->assertSame( $catch_id, $settings['catch'] );
		$this->assertTrue( $settings['isNew'] );
		$this->assertSame( 'Add New Catch', $settings['heading'] );
		$this->assertSame( 'Edit Catch', $settings['editHeading'], 'Once saved, it should be under Edit Catch, as at its Edit address.' );
		$this->assertSame( rest_url( 'creel/v1/uploads' ), $settings['uploadsUrl'], 'It should add files through creel\'s uploader, as Fill in does.' );
		$this->assertSame( admin_url( 'edit.php?post_type=creel_catch' ), $settings['listUrl'] );
		$this->assertSame( admin_url( 'post-new.php?post_type=creel_catch' ), $settings['addNewUrl'] );
		$this->assertNull( $settings['session'] );
	}

	public function test_a_catch_saved_before_opens_as_edit_catch(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array( 'species' => 'Walleye' ) );

		$settings = $this->editor_settings( $catch_id );
		$this->assertFalse( $settings['isNew'] );
		$this->assertSame( 'Edit Catch', $settings['heading'] );
	}

	public function test_a_catch_added_from_its_session_starts_in_it_on_its_date(): void {
		$this->sign_in_as( 'editor' );
		$session_id = Sessions::create(
			array(
				'title'      => 'Made-up evening session',
				'local_date' => '2026-12-11',
			)
		);

		// As the session's Add a catch link opens post-new.php.
		$_GET['creel_session'] = (string) $session_id;
		$catch_id              = get_default_post_to_edit( Catches::POST_TYPE, true )->ID;
		$settings              = $this->editor_settings( $catch_id );
		unset( $_GET['creel_session'] );

		$this->assertSame(
			array(
				'id'    => $session_id,
				'title' => 'Made-up evening session',
				'draft' => true,
				'date'  => '2026-12-11',
			),
			$settings['session']
		);
	}

	public function test_only_a_new_catch_starts_in_the_session_asked_for(): void {
		$this->sign_in_as( 'editor' );
		$session_id = Sessions::create( array( 'local_date' => '2026-12-11' ) );
		$catch_id   = Catches::create( array( 'species' => 'Walleye' ) );

		$_GET['creel_session'] = (string) $session_id;
		$settings              = $this->editor_settings( $catch_id );
		unset( $_GET['creel_session'] );

		$this->assertNull( $settings['session'] );
	}

	public function test_working_out_a_catchs_edit_screen_prints_nothing(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array( 'species' => 'Walleye' ) );

		// As wp-admin/admin.php does on post.php, before the page starts: WP_Screen asks whether
		// the editor is replaced, to know whether it's the block editor.
		$_GET['post']           = (string) $catch_id;
		$GLOBALS['hook_suffix'] = 'post.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As wp-admin/admin.php sets it.
		ob_start();
		$screen  = WP_Screen::get();
		$printed = ob_get_clean();
		unset( $_GET['post'], $GLOBALS['hook_suffix'] );

		$this->assertSame( '', $printed, 'The editor should be drawn once, where post.php asks for it.' );
		$this->assertSame( 'post', $screen->base );
		$this->assertFalse( $screen->is_block_editor() );
	}

	public function test_sessions_and_gear_keep_wordpresss_edit_screen(): void {
		$this->sign_in_as( 'editor' );
		$session_id = Sessions::create( array( 'local_date' => '2026-12-11' ) );
		$gear_id    = Gear::create(
			array(
				'kind' => 'bait',
				'name' => 'Made-up spinner',
			)
		);

		foreach ( array( $session_id, $gear_id ) as $post_id ) {
			ob_start();
			$replaced = apply_filters( 'replace_editor', false, get_post( $post_id ) );
			$this->assertSame( '', ob_get_clean() );
			$this->assertFalse( $replaced, get_post_type( $post_id ) . ' should keep WordPress\'s edit screen.' );
		}
	}

	/**
	 * What the editor is told of a catch, as its screen prints it.
	 *
	 * @param int $catch_id The catch.
	 * @return array<string, mixed> The settings.
	 */
	private function editor_settings( int $catch_id ): array {
		ob_start();
		Record_Editor_Screen::print_editor( get_post( $catch_id ) );
		$screen = new WP_HTML_Tag_Processor( (string) ob_get_clean() );
		$this->assertTrue( $screen->next_tag( array( 'class_name' => 'creel-record-editor' ) ), 'The screen should hold the editor.' );
		$this->assertSame( 'catch', $screen->get_attribute( 'data-record' ) );

		return json_decode( (string) $screen->get_attribute( 'data-settings' ), true );
	}
}
