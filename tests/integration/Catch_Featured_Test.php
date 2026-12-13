<?php
/**
 * Tests for featured catches.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;

/**
 * The angler features a catch to show it off, such as on their home page: with a tick on its edit
 * screen, or in one click from the catch list.
 */
final class Catch_Featured_Test extends Journal_Test_Case {

	public function test_the_featured_tick_on_the_edit_screen_features_a_catch_and_unticking_stops_it(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Lake Trout',
				'local_date' => '2026-08-01',
			)
		);

		$this->submit_catch_form( $catch_id, array( 'creel_featured' => '1' ), 'save' );
		$ticked = Catches::get( $catch_id )->featured;
		$this->submit_catch_form( $catch_id, array( 'creel_featured' => null ), 'save' );

		$this->assertTrue( $ticked );
		$this->assertFalse( Catches::get( $catch_id )->featured );
	}

	public function test_the_catch_list_features_a_catch_in_one_click_and_says_so(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Lake Trout',
				'local_date' => '2026-08-01',
			)
		);

		$back_to = $this->click_list_action( $catch_id, 'Feature' );

		$this->assertTrue( Catches::get( $catch_id )->featured );
		$this->assertSame( admin_url( 'edit.php?post_type=' . Catches::POST_TYPE ), $back_to );
		$this->assertContains( 'Featured', $this->list_states( $catch_id ) );

		$this->click_list_action( $catch_id, 'Stop featuring' );

		$this->assertFalse( Catches::get( $catch_id )->featured );
		$this->assertNotContains( 'Featured', $this->list_states( $catch_id ) );
	}

	/**
	 * Clicks one of a catch's row actions in wp-admin's catch list, and follows it.
	 *
	 * @param int    $catch_id The catch's ID.
	 * @param string $label    The action's link text.
	 * @return string Where WordPress goes back to afterwards.
	 */
	private function click_list_action( int $catch_id, string $label ): string {
		$actions = apply_filters( 'post_row_actions', array(), get_post( $catch_id ) );
		$link    = null;
		foreach ( $actions as $action ) {
			$found = new WP_HTML_Tag_Processor( $action );
			if ( $found->next_tag( 'a' ) && wp_strip_all_tags( $action ) === $label ) {
				$link = html_entity_decode( (string) $found->get_attribute( 'href' ) );
			}
		}
		$this->assertNotNull( $link, "The catch list should offer {$label}." );

		wp_parse_str( (string) wp_parse_url( $link, PHP_URL_QUERY ), $_GET );
		$_REQUEST = $_GET;
		add_filter( 'wp_redirect', array( Redirect_Exception::class, 'raise' ), PHP_INT_MAX, 2 );
		try {
			do_action( 'admin_post_' . $_GET['action'] );
			$this->fail( 'The action should go back to the catch list.' );
		} catch ( Redirect_Exception $redirect ) {
			return $redirect->location;
		} finally {
			remove_filter( 'wp_redirect', array( Redirect_Exception::class, 'raise' ), PHP_INT_MAX );
			$_GET     = array();
			$_REQUEST = array();
		}
	}

	/**
	 * The labels wp-admin's catch list shows after a catch's title, such as Draft.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return string[] The labels.
	 */
	private function list_states( int $catch_id ): array {
		return array_values( apply_filters( 'display_post_states', array(), get_post( $catch_id ) ) );
	}
}
