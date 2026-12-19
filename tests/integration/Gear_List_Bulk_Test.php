<?php
/**
 * Gear_List_Bulk_Test: the Gear list's bulk actions.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Gear;

/**
 * The Gear list retires gear in bulk and brings it back, saying how much changed. Moving gear to
 * the Trash in bulk leaves gear in use, and offers to retire it instead. There's no Bulk edit.
 */
final class Gear_List_Bulk_Test extends Journal_Test_Case {

	use List_Screen_Reading;

	/**
	 * The gear added, by name.
	 *
	 * @var array<string, int>
	 */
	private array $gear = array();

	public function set_up(): void {
		parent::set_up();
		$this->sign_in_as( 'editor' );

		$this->gear['Tidecaster Rod'] = $this->gear( 'Tidecaster Rod', array( 'kind' => 'rod' ) );
		$this->gear['Glow Grub']      = $this->gear( 'Glow Grub', array( 'kind' => 'bait' ) );
		$this->gear['Deep Crank']     = $this->gear( 'Deep Crank', array( 'kind' => 'bait' ) );
	}

	public function test_the_list_offers_retire_and_un_retire_then_the_trash(): void {
		wp_trash_post( $this->gear( 'Broken Reel', array( 'kind' => 'reel' ) ) );

		$this->assertSame( array( 'Bulk actions', 'Retire', 'Un-retire', 'Move to Trash' ), $this->top_level_actions( $this->gear_list_screen() ), 'No Bulk edit: an item changes in its editor.' );
		$this->assertSame( array( 'Bulk actions', 'Restore', 'Delete permanently' ), $this->top_level_actions( $this->gear_list_screen( array( 'post_status' => 'trash' ) ) ), 'The Trash has only WordPress\'s own.' );
	}

	public function test_retiring_in_bulk_retires_the_gear_ticked_and_un_retiring_brings_it_back(): void {
		$rod   = $this->gear['Tidecaster Rod'];
		$grub  = $this->gear['Glow Grub'];
		$crank = $this->gear['Deep Crank'];
		$this->used_by_a_catch( $grub );

		$notices = $this->notices( $this->bulk_action( 'creel_retire', array( $rod, $grub ), Gear::POST_TYPE ) );

		$this->assertSame( array( true, true, false ), array_map( static fn( int $gear_id ): bool => Gear::get( $gear_id )->retired, array( $rod, $grub, $crank ) ), 'Gear in use retires too.' );
		$this->assertStringContainsString( '2 gear items retired.', $notices );

		$notices = $this->notices( $this->bulk_action( 'creel_unretire', array( $rod, $crank ), Gear::POST_TYPE ) );

		$this->assertSame( array( false, true, false ), array_map( static fn( int $gear_id ): bool => Gear::get( $gear_id )->retired, array( $rod, $grub, $crank ) ) );
		$this->assertStringContainsString( '1 gear item active again.', $notices, 'Only the item that was retired counts.' );
	}

	public function test_retiring_gear_already_retired_says_there_was_nothing_to_do(): void {
		$rod = $this->gear['Tidecaster Rod'];
		$this->assertTrue( Gear::update( $rod, array( 'retired' => true ) ) );

		$retired = $this->notices( $this->bulk_action( 'creel_retire', array( $rod ), Gear::POST_TYPE ) );
		$back    = $this->notices( $this->bulk_action( 'creel_unretire', array( $this->gear['Glow Grub'] ), Gear::POST_TYPE ) );

		$this->assertStringContainsString( 'Nothing to retire: the gear ticked is retired already.', $retired );
		$this->assertDoesNotMatchRegularExpression( '/\d+ gear items? retired/', $retired, 'No count of none.' );
		$this->assertStringContainsString( 'Nothing to un-retire: the gear ticked isn\'t retired.', $back );
	}

	public function test_the_list_forgets_the_retire_notice_once_shown_so_the_next_goes_back_without_it(): void {
		$back_to = $this->bulk_action( 'creel_retire', array( $this->gear['Tidecaster Rod'] ), Gear::POST_TYPE );
		wp_parse_str( (string) wp_parse_url( $back_to, PHP_URL_QUERY ), $query );

		$this->assertStringContainsString( '1 gear item retired.', $this->notices( $back_to ) );
		$found = preg_match( '#name="_wp_http_referer" value="([^"]*)"#', $this->gear_list_screen( array_diff_key( $query, array( 'post_type' => true ) ) ), $referer );
		$this->assertSame( 1, $found, 'The list\'s bulk actions should say where to go back to.' );
		$this->assertStringContainsString( 'post_type=creel_gear', $referer[1] );
		$this->assertStringNotContainsString( 'creel_retired', $referer[1], 'The next bulk action goes back to the list without this one\'s notice.' );
	}

	public function test_only_gears_editors_retire_gear_in_bulk(): void {
		wp_get_current_user()->add_cap( 'creel_edit_gear', false );

		$this->assertNotContains( 'Retire', $this->top_level_actions( $this->gear_list_screen() ) );
		$this->expectException( WPDieException::class );
		$this->bulk_action( 'creel_retire', array( $this->gear['Tidecaster Rod'] ), Gear::POST_TYPE );
	}

	public function test_moving_gear_to_the_trash_in_bulk_leaves_gear_in_use_and_moves_the_rest(): void {
		$grub = $this->gear['Glow Grub'];
		$this->used_by_a_catch( $grub );

		$notices = $this->notices( $this->bulk_trash( array( $this->gear['Tidecaster Rod'], $grub, $this->gear['Deep Crank'] ) ) );

		$this->assertSame( 'trash', get_post_status( $this->gear['Tidecaster Rod'] ) );
		$this->assertSame( 'trash', get_post_status( $this->gear['Deep Crank'] ) );
		$this->assertNotSame( 'trash', get_post_status( $grub ) );
		$this->assertStringContainsString( 'Glow Grub wasn\'t moved to the Trash: catches use it.', $notices );
		$this->link( $notices, 'Retire it instead' );
	}

	public function test_moving_only_gear_in_use_to_the_trash_moves_nothing_and_offers_to_retire_it_instead(): void {
		$grub  = $this->gear['Glow Grub'];
		$crank = $this->gear['Deep Crank'];
		$this->used_by_a_catch( $grub );
		$this->used_by_a_catch( $crank );

		$notices = $this->notices( $this->bulk_trash( array( $grub, $crank ) ) );

		$this->assertNotSame( 'trash', get_post_status( $grub ) );
		$this->assertNotSame( 'trash', get_post_status( $crank ) );
		$this->assertStringContainsString( 'Nothing was moved to the Trash: catches use Glow Grub and Deep Crank.', $notices );

		$this->follow_admin_link( $this->link( $notices, 'Retire them instead' ) );
		$this->assertTrue( Gear::get( $grub )->retired );
		$this->assertTrue( Gear::get( $crank )->retired );
	}

	public function test_the_list_doesnt_name_the_gear_in_use_again_after_its_next_action(): void {
		$grub = $this->gear['Glow Grub'];
		$this->used_by_a_catch( $grub );
		$back_to = $this->bulk_trash( array( $grub ) );
		wp_parse_str( (string) wp_parse_url( $back_to, PHP_URL_QUERY ), $query );

		$found = preg_match( '#name="_wp_http_referer" value="([^"]*)"#', $this->gear_list_screen( array_diff_key( $query, array( 'post_type' => true ) ) ), $referer );
		$this->assertSame( 1, $found, 'The list\'s bulk actions should say where to go back to.' );
		$this->assertStringNotContainsString( 'creel_in_use', $referer[1] );

		// A browser without JavaScript keeps the address it came back to, and sends it as the referer.
		$this->assertStringNotContainsString( 'Glow Grub', $this->notices( $this->bulk_trash( array( $this->gear['Tidecaster Rod'] ), $back_to ) ) );
	}

	/**
	 * Makes a draft catch that uses a gear item as its bait.
	 *
	 * @param int $gear_id The item.
	 */
	private function used_by_a_catch( int $gear_id ): void {
		$this->assertIsInt( Catches::create( array( 'bait' => $gear_id ) ) );
	}

	/**
	 * Moves the gear ticked to the Trash from the Gear screen as the signed-in user, as
	 * wp-admin/edit.php's bulk Move to Trash does once wp-admin/admin.php has fired load-edit.php:
	 * it stops on WordPress's error page at the first item the user may not delete.
	 *
	 * @param int[]  $gear_ids The gear ticked.
	 * @param string $from     The list's address the form was sent from, its referer.
	 * @return string Where WordPress goes back to afterwards.
	 */
	private function bulk_trash( array $gear_ids, string $from = '' ): string {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		set_current_screen( 'edit-' . Gear::POST_TYPE );
		$_GET                   = array(
			'post_type' => Gear::POST_TYPE,
			'action'    => 'trash',
			'post'      => array_map( 'strval', $gear_ids ),
		);
		$_REQUEST               = $_GET;
		$server                 = $_SERVER;
		$_SERVER['REQUEST_URI'] = '/wp-admin/edit.php?' . http_build_query( $_GET );
		$_SERVER['PHP_SELF']    = '/wp-admin/edit.php';
		add_filter( 'wp_redirect', array( Redirect_Exception::class, 'raise' ), PHP_INT_MAX, 2 );
		try {
			do_action( 'load-edit.php' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- WordPress's own hook.

			$back_to  = remove_query_arg( array( 'trashed', 'untrashed', 'deleted', 'locked', 'ids' ), $from ? $from : admin_url( 'edit.php?post_type=' . Gear::POST_TYPE ) );
			$back_to  = add_query_arg( 'paged', 1, $back_to );
			$post_ids = empty( $_REQUEST['post'] ) ? array() : array_map( 'intval', $_REQUEST['post'] );
			if ( $post_ids ) {
				foreach ( $post_ids as $post_id ) {
					if ( ! current_user_can( 'delete_post', $post_id ) ) {
						wp_die( 'Sorry, you are not allowed to move this item to the Trash.' );
					}
					$this->assertNotFalse( wp_trash_post( $post_id ) );
				}
				$back_to = add_query_arg(
					array(
						'trashed' => count( $post_ids ),
						'ids'     => implode( ',', $post_ids ),
						'locked'  => 0,
					),
					$back_to
				);
			}
			wp_redirect( $back_to ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- As edit.php does.
			$this->fail( 'Moving gear to the Trash should go back to the list.' );
		} catch ( Redirect_Exception $redirect ) {
			return $redirect->location;
		} finally {
			remove_filter( 'wp_redirect', array( Redirect_Exception::class, 'raise' ), PHP_INT_MAX );
			$_SERVER  = $server; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- Put back as it was.
			$_GET     = array();
			$_REQUEST = array();
		}
	}

	/**
	 * The notices at the top of the Gear screen WordPress goes back to, as the angler reads them.
	 *
	 * @param string $url The screen's address.
	 */
	private function notices( string $url ): string {
		return html_entity_decode( $this->list_notices( $url ), ENT_QUOTES );
	}

	/**
	 * Adds a published gear item to the catalog through the data layer.
	 *
	 * @param string               $name   Its name.
	 * @param array<string, mixed> $fields More of its fields.
	 * @return int The item's ID.
	 */
	private function gear( string $name, array $fields = array() ): int {
		$gear_id = Gear::create( array( 'name' => $name ) + $fields );
		$this->assertIsInt( $gear_id );

		return $gear_id;
	}

	/**
	 * The address of a link.
	 *
	 * @param string $html  The HTML holding it.
	 * @param string $label The link's words.
	 */
	private function link( string $html, string $label ): string {
		$found = preg_match( '#<a href="([^"]+)"[^>]*>' . preg_quote( $label, '#' ) . '</a>#', $html, $link );
		$this->assertSame( 1, $found, "There should be a link to {$label}." );

		return html_entity_decode( $link[1] );
	}
}
