<?php
/**
 * Tests for who can reach catches.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;

/**
 * Administrators and Editors are creel's editors. Everyone else gets catch pages, never catch data
 * or creel's screens, so a guest writer never sees what the angler keeps to themselves.
 */
final class Catch_Access_Test extends Journal_Test_Case {

	/**
	 * creel's permissions.
	 */
	private const PERMISSIONS = array( 'creel_edit_catches', 'creel_edit_sessions', 'creel_edit_gear', 'creel_see_exact_positions' );

	public function test_on_activation_administrators_and_editors_get_creels_permissions(): void {
		foreach ( array( 'administrator', 'editor' ) as $role ) {
			foreach ( self::PERMISSIONS as $permission ) {
				get_role( $role )->remove_cap( $permission );
			}
		}

		do_action( 'activate_' . plugin_basename( CREEL_FILE ), false );

		foreach ( array( 'administrator', 'editor' ) as $role ) {
			foreach ( self::PERMISSIONS as $permission ) {
				$this->assertTrue( get_role( $role )->has_cap( $permission ), "{$role} should have {$permission}." );
			}
		}
		foreach ( array( 'author', 'contributor', 'subscriber' ) as $role ) {
			foreach ( self::PERMISSIONS as $permission ) {
				$this->assertFalse( get_role( $role )->has_cap( $permission ), "{$role} shouldn't have {$permission}." );
			}
		}
	}

	public function test_only_administrators_and_editors_can_open_the_catch_screens(): void {
		$catch_id     = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
		$capabilities = get_post_type_object( Catches::POST_TYPE )->cap;
		$may_open     = array(
			'administrator' => true,
			'editor'        => true,
			'author'        => false,
			'contributor'   => false,
			'subscriber'    => false,
		);

		foreach ( $may_open as $role => $expected ) {
			$user_id = self::factory()->user->create( array( 'role' => $role ) );
			// The checks wp-admin makes for the catch list, Add catch and a catch's edit screen.
			$this->assertSame( $expected, user_can( $user_id, $capabilities->edit_posts ), "Catch list for {$role}" );
			$this->assertSame( $expected, user_can( $user_id, $capabilities->create_posts ), "Add catch for {$role}" );
			$this->assertSame( $expected, user_can( $user_id, 'edit_post', $catch_id ), "Edit screen for {$role}" );
		}
	}

	public function test_the_catches_rest_route_answers_only_creels_editors(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);

		$this->assertSame( 401, $this->rest( 'GET', '/wp/v2/catches' )->get_status() );
		$this->assertSame( 401, $this->rest( 'GET', "/wp/v2/catches/{$catch_id}" )->get_status() );

		$this->sign_in_as( 'author' );
		$this->assertSame( 403, $this->rest( 'GET', '/wp/v2/catches' )->get_status() );
		$this->assertSame( 403, $this->rest( 'GET', "/wp/v2/catches/{$catch_id}" )->get_status() );

		$this->sign_in_as( 'editor' );
		$this->assertSame( 200, $this->rest( 'GET', '/wp/v2/catches' )->get_status() );
		$this->assertSame( 200, $this->rest( 'GET', "/wp/v2/catches/{$catch_id}" )->get_status() );
	}

	public function test_the_species_rest_route_answers_only_creels_editors(): void {
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
		$walleye = get_term_by( 'name', 'Walleye', Catches::SPECIES )->term_id;

		$this->assertSame( 401, $this->rest( 'GET', '/wp/v2/species' )->get_status() );
		$this->assertSame( 401, $this->rest( 'GET', "/wp/v2/species/{$walleye}" )->get_status() );

		$this->sign_in_as( 'author' );
		$this->assertSame( 403, $this->rest( 'GET', '/wp/v2/species' )->get_status() );

		$this->sign_in_as( 'editor' );
		$this->assertSame( 200, $this->rest( 'GET', "/wp/v2/species/{$walleye}" )->get_status() );
	}

	public function test_catches_are_edited_on_the_classic_edit_screen(): void {
		$this->assertFalse( use_block_editor_for_post_type( Catches::POST_TYPE ) );
	}

	public function test_a_deleted_catch_goes_to_the_trash_first(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
		$this->sign_in_as( 'editor' );

		$this->rest( 'DELETE', "/wp/v2/catches/{$catch_id}" );

		$this->assertSame( 'trash', get_post_status( $catch_id ) );
	}
}
