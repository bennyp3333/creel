<?php
/**
 * Tests for the private map.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Assets;
use Creel\Catches;
use Creel\Locations;
use Creel\Position;
use Creel\Private_Map_Screen;

/**
 * Catches › Private map: the angler's own map of every catch at its exact position, published or
 * not, each pin linking to its catch's edit screen. Only those who may see exact positions can
 * open it. The positions are made up, out at sea.
 */
final class Private_Map_Test extends Journal_Test_Case {

	public function test_it_pins_every_catch_with_a_position_at_that_position_linking_to_its_edit_screen(): void {
		$this->sign_in_as( 'administrator' );
		$published = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'position'   => new Position( 12.3456, -45.6789 ),
			)
		);
		$draft     = Catches::create( array( 'position' => new Position( -23.4561, 67.8911 ) ) );
		Catches::create( array( 'species' => 'Rock Bass' ) );
		wp_trash_post( Catches::create( array( 'position' => new Position( 34.5671, -56.7891 ) ) ) );

		$pins = $this->pins();

		$this->assertSame( array( get_edit_post_link( $draft, 'raw' ), get_edit_post_link( $published, 'raw' ) ), array_column( $pins, 'link' ), 'Every catch with a position, newest first, but those in the Trash.' );
		$this->assertEqualsWithDelta( -23.4561, $pins[0]['latitude'], 0.0000001 );
		$this->assertEqualsWithDelta( 67.8911, $pins[0]['longitude'], 0.0000001 );
		$this->assertEqualsWithDelta( 12.3456, $pins[1]['latitude'], 0.0000001 );
		$this->assertEqualsWithDelta( -45.6789, $pins[1]['longitude'], 0.0000001 );
	}

	public function test_a_pin_says_which_catch_it_is_and_whether_it_is_published(): void {
		$this->sign_in_as( 'administrator' );
		$location  = Locations::create( 'Hushwater Pond', array( 'privacy_level' => 'hidden' ) );
		$published = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'title'      => 'Dawn walleye',
				'location'   => $location,
				'position'   => new Position( 12.3456, -45.6789 ),
			)
		);
		$this->add_file_to( $this->catch_photo(), 'dawn-walleye.jpg', $published );
		$draft = Catches::create( array( 'position' => new Position( -23.4561, 67.8911 ) ) );

		$pins = array_column( $this->pins(), null, 'link' );

		$pin = $pins[ get_edit_post_link( $published, 'raw' ) ];
		$this->assertSame( 'Dawn walleye', $pin['title'] );
		$this->assertSame( 'June 14, 2026', $pin['date'] );
		$this->assertSame( 'Hushwater Pond', $pin['location'], 'Even a Hidden location: the map is the angler\'s own.' );
		$this->assertStringEndsWith( '/dawn-walleye-150x150.jpg', $pin['cover'] );
		$this->assertSame( '', $pin['state'] );
		$pin = $pins[ get_edit_post_link( $draft, 'raw' ) ];
		$this->assertSame( '(no title)', $pin['title'], 'As wp-admin names it.' );
		$this->assertSame( '', $pin['date'] );
		$this->assertSame( '', $pin['location'] );
		$this->assertSame( '', $pin['cover'] );
		$this->assertSame( 'Draft', $pin['state'] );
	}

	public function test_with_no_catch_placed_yet_it_says_how_to_place_one(): void {
		$this->sign_in_as( 'administrator' );
		Catches::create( array( 'species' => 'Rock Bass' ) );

		$screen = $this->catches_screen( Private_Map_Screen::PAGE );

		$this->assertStringNotContainsString( 'creel-private-map', $screen, 'An empty map shows nothing.' );
		$this->assertStringContainsString( 'No catch has a position yet.', $screen );
	}

	public function test_it_is_drawn_in_the_sites_map_settings(): void {
		$this->sign_in_as( 'administrator' );
		Catches::create( array( 'position' => new Position( 12.3456, -45.6789 ) ) );
		update_option( 'creel_settings', array( 'base_map' => 'opentopomap' ) + (array) get_option( 'creel_settings', array() ) );

		$screen = new WP_HTML_Tag_Processor( $this->catches_screen( Private_Map_Screen::PAGE ) );
		$this->assertTrue( $screen->next_tag( array( 'class_name' => 'creel-private-map' ) ) );
		$look = json_decode( (string) $screen->get_attribute( 'data-creel-look' ), true );

		$this->assertSame( 'opentopomap', $look['base']['id'] );
		$this->assertTrue( $look['wheelZoom'] );
		$this->assertTrue( $look['fullScreen'] );
		$this->assertTrue( wp_script_is( Assets::PRIVATE_MAP, 'enqueued' ), 'The map\'s script should load.' );
		$this->assertTrue( wp_style_is( Assets::PRIVATE_MAP, 'enqueued' ), 'Its style should load.' );
	}

	public function test_only_those_who_may_see_exact_positions_can_open_it(): void {
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'position'   => new Position( 12.3456, -45.6789 ),
			)
		);

		foreach ( array( 'administrator', 'editor' ) as $role ) {
			$this->sign_in_as( $role );
			$this->assertTrue( $this->can_open(), "An {$role} sees exact positions, so can open the private map." );
		}

		// An editor the permission was taken from, and the roles that never had it.
		wp_get_current_user()->add_cap( Creel\Permissions::SEE_EXACT_POSITIONS, false );
		$this->assertFalse( $this->can_open(), 'An editor who may not see exact positions can\'t open it.' );
		foreach ( array( 'author', 'contributor', 'subscriber' ) as $role ) {
			$this->sign_in_as( $role );
			$this->assertFalse( $this->can_open(), "An {$role} can't open it." );
		}
	}

	public function test_the_screen_prints_no_position_to_those_who_may_not_see_them(): void {
		$this->sign_in_as( 'editor' );
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'position'   => new Position( 12.3456, -45.6789 ),
			)
		);
		wp_get_current_user()->add_cap( Creel\Permissions::SEE_EXACT_POSITIONS, false );

		ob_start();
		Private_Map_Screen::render();
		$screen = (string) ob_get_clean();

		$this->assertStringNotContainsString( '12.345', $screen );
		$this->assertStringNotContainsString( '45.678', $screen );
	}

	/**
	 * Whether the signed-in user can open the private map, as wp-admin/admin.php asks before it
	 * opens a plugin's screen under the Catches menu.
	 */
	private function can_open(): bool {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		$parent = 'edit.php?post_type=' . Catches::POST_TYPE;
		// What wp-admin/admin.php sets for a plugin's screen under a post type's menu, and what
		// wp-admin/menu.php puts in the menu for the post type before admin_menu, afresh for the user.
		$request = array(
			'pagenow'            => 'edit.php',
			'plugin_page'        => Private_Map_Screen::PAGE,
			'typenow'            => Catches::POST_TYPE,
			'menu'               => array( 26 => array( 'Catches', Creel\Permissions::EDIT_CATCHES, $parent, '', 'menu-top', 'menu-posts-' . Catches::POST_TYPE, 'none' ) ),
			'submenu'            => array(),
			'_wp_submenu_nopriv' => array(),
			'_registered_pages'  => array(),
		);
		$before  = array();
		foreach ( $request as $name => $value ) {
			$before[ $name ]  = $GLOBALS[ $name ] ?? null;
			$GLOBALS[ $name ] = $value; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As wp-admin sets it.
		}

		try {
			do_action( 'admin_menu' );

			return user_can_access_admin_page();
		} finally {
			foreach ( $before as $name => $value ) {
				$GLOBALS[ $name ] = $value; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Putting back what was there.
			}
		}
	}

	/**
	 * The pins the private map is drawn from, as the signed-in user opens it.
	 *
	 * @return array<int, array<string, mixed>> The pins.
	 */
	private function pins(): array {
		$screen = new WP_HTML_Tag_Processor( $this->catches_screen( Private_Map_Screen::PAGE ) );
		$this->assertTrue( $screen->next_tag( array( 'class_name' => 'creel-private-map' ) ), 'The screen should hold the map.' );

		return json_decode( (string) $screen->get_attribute( 'data-creel-pins' ), true );
	}
}
