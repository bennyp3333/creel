<?php
/**
 * Tests for a catch's and a fishing session's visibility: published or not, never WordPress's
 * Password protected or Private.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Sessions;
use Creel\Settings;
use Creel\Upgrades;

/**
 * A catch or fishing session is a draft or published. WordPress offers its posts a password or
 * Private besides, which creel doesn't: a privacy level is how a catch keeps where it was made to
 * itself. However either is asked for, the record is kept a draft with no password, so it stays
 * off the site.
 */
final class Record_Visibility_Test extends Journal_Test_Case {

	/**
	 * Each kind of record.
	 *
	 * @return array<string, array{string}>
	 */
	public static function records(): array {
		return array(
			'a catch'           => array( 'catch' ),
			'a fishing session' => array( 'session' ),
		);
	}

	/**
	 * Given a password in the Publish box, as an edit screen from before creel hid its Visibility sends it.
	 *
	 * @dataProvider records
	 *
	 * @param string $kind catch or session.
	 */
	public function test_on_the_edit_screen_a_password_keeps_a_record_a_draft_with_none( string $kind ): void {
		$this->sign_in_as( 'editor' );
		$record_id = $this->published( $kind );

		$this->submit_form(
			$kind,
			$record_id,
			array(
				'visibility'    => 'password',
				'post_password' => 'trout',
			)
		);

		$this->assertSame( 'draft', $this->status_of( $record_id ) );
		$this->assertSame( '', get_post_field( 'post_password', $record_id, 'raw' ) );
	}

	/**
	 * Made Private in the Publish box, as an edit screen from before creel hid its Visibility sends it.
	 *
	 * @dataProvider records
	 *
	 * @param string $kind catch or session.
	 */
	public function test_on_the_edit_screen_private_keeps_a_record_a_draft( string $kind ): void {
		$this->sign_in_as( 'editor' );
		$record_id = $this->published( $kind );

		$this->submit_form( $kind, $record_id, array( 'visibility' => 'private' ) );

		$this->assertSame( 'draft', $this->status_of( $record_id ) );
	}

	/**
	 * Given a password or ticked Private in Quick Edit, as a list from before creel hid them sends it.
	 *
	 * @dataProvider records
	 *
	 * @param string $kind catch or session.
	 */
	public function test_in_quick_edit_a_password_or_private_keeps_a_record_a_draft_with_no_password( string $kind ): void {
		$this->sign_in_as( 'editor' );
		$given_password = $this->published( $kind );
		$made_private   = $this->published( $kind );

		$this->quick_edit_catch( $given_password, array( 'post_password' => 'trout' ) );
		$this->quick_edit_catch( $made_private, array( 'keep_private' => 'private' ) );

		$this->assertSame( 'draft', $this->status_of( $given_password ) );
		$this->assertSame( '', get_post_field( 'post_password', $given_password, 'raw' ) );
		$this->assertSame( 'draft', $this->status_of( $made_private ) );
	}

	/**
	 * Asked for through the REST route.
	 *
	 * @dataProvider records
	 *
	 * @param string $kind catch or session.
	 */
	public function test_through_rest_a_password_or_private_is_refused_and_says_why( string $kind ): void {
		$this->sign_in_as( 'editor' );
		$record_id = $this->published( $kind );
		$route     = ( 'catch' === $kind ? '/wp/v2/catches/' : '/wp/v2/sessions/' ) . $record_id;

		foreach ( array( array( 'password' => 'trout' ), array( 'status' => 'private' ) ) as $asked ) {
			$response = $this->rest( 'POST', $route, $asked );

			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( 'creel_draft_or_published', $response->as_error()->get_error_code() );
			$this->assertStringContainsString( 'a draft or published', $response->as_error()->get_error_message() );
		}
		$this->assertSame( 'publish', $this->status_of( $record_id ), 'A refused save changes nothing.' );
		$this->assertSame( '', get_post_field( 'post_password', $record_id, 'raw' ) );
	}

	/**
	 * Bulk Edit's Status, which WordPress lets creel choose.
	 *
	 * @dataProvider records
	 *
	 * @param string $kind catch or session.
	 */
	public function test_bulk_edit_offers_no_private_status( string $kind ): void {
		$this->sign_in_as( 'editor' );
		$record_id = $this->published( $kind );

		$forms = $this->quick_and_bulk_edit( $record_id );

		$this->assertStringContainsString( 'id="bulk-edit"', $forms, 'The check has to reach Bulk Edit.' );
		$this->assertStringContainsString( '<option value="draft">', $forms, 'The check has to reach the status choices.' );
		$this->assertStringNotContainsString( '<option value="private">', $forms );
	}

	public function test_after_an_update_a_record_with_a_password_or_private_is_a_draft_with_none(): void {
		$given_password = $this->published( 'catch' );
		$made_private   = $this->published( 'session' );
		$trashed        = $this->published( 'catch' );
		$left_as_it_was = $this->published( 'catch' );
		// As an older creel let WordPress save them.
		$this->journal_at_data_version( 1 );
		$this->hide_as_wordpress_did( $given_password, array( 'post_password' => 'trout' ) );
		$this->hide_as_wordpress_did( $made_private, array( 'post_status' => 'private' ) );
		wp_trash_post( $trashed );
		$this->hide_as_wordpress_did( $trashed, array( 'post_password' => 'trout' ) );

		$this->start_a_request();
		$this->run_background_jobs();

		$this->assertSame( Upgrades::code_version(), Settings::data_version() );
		$this->assertSame( 'draft', $this->status_of( $given_password ) );
		$this->assertSame( '', get_post_field( 'post_password', $given_password, 'raw' ) );
		$this->assertSame( 'draft', $this->status_of( $made_private ) );
		$this->assertSame( 'trash', $this->status_of( $trashed ), 'A record in the Trash stays there.' );
		$this->assertSame( '', get_post_field( 'post_password', $trashed, 'raw' ) );
		$this->assertSame( 'publish', $this->status_of( $left_as_it_was ) );
		$this->assertSame( 'Rock Bass', Catches::get( $given_password )->species->name, 'The catch is otherwise as it was.' );
	}

	/**
	 * Gives a record WordPress's Password protected or Private straight into the database, as an
	 * older creel let WordPress save it.
	 *
	 * @param int                   $record_id The record's ID.
	 * @param array<string, string> $fields    The post fields to write, such as post_password.
	 */
	private function hide_as_wordpress_did( int $record_id, array $fields ): void {
		global $wpdb;

		$wpdb->update( $wpdb->posts, $fields, array( 'ID' => $record_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- As an older creel left it.
		clean_post_cache( $record_id );
	}

	/**
	 * A record's status as saved, as wp-admin shows it: public outputs see one that has a password
	 * as a draft.
	 *
	 * @param int $record_id The record's ID.
	 */
	private function status_of( int $record_id ): string {
		return (string) get_post_field( 'post_status', $record_id, 'raw' );
	}

	/**
	 * Adds a published record.
	 *
	 * @param string $kind catch or session.
	 * @return int Its ID.
	 */
	private function published( string $kind ): int {
		return 'catch' === $kind
			? $this->publish_catch(
				array(
					'species'    => 'Rock Bass',
					'local_date' => '2026-07-04',
				)
			)
			: $this->publish_session( array( 'local_date' => '2026-07-04' ) );
	}

	/**
	 * The Quick Edit and Bulk Edit forms of a list of records, as wp-admin/edit.php draws them for
	 * the signed-in user under the list.
	 *
	 * @param int $listed The last record the list shows.
	 * @return string The forms' HTML.
	 */
	private function quick_and_bulk_edit( int $listed ): string {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		$GLOBALS['post'] = get_post( $listed ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As the list's loop leaves it.
		set_current_screen( 'edit-' . get_post_type( $listed ) );
		$table = _get_list_table( 'WP_Posts_List_Table', array( 'screen' => get_current_screen() ) );
		ob_start();
		$table->inline_edit();

		return (string) ob_get_clean();
	}

	/**
	 * Fills in a record's edit screen and presses Update.
	 *
	 * @param string                 $kind      catch or session.
	 * @param int                    $record_id The record's ID.
	 * @param array<string, ?string> $typed     What the user types or picks, by field name.
	 */
	private function submit_form( string $kind, int $record_id, array $typed ): void {
		if ( 'catch' === $kind ) {
			$this->submit_catch_form( $record_id, $typed );
		} else {
			$this->submit_session_form( $record_id, $typed );
		}
	}
}
