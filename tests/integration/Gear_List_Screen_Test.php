<?php
/**
 * Tests for wp-admin's list of gear.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Gear;

/**
 * The Gear screen lists the catalog: filterable by kind and type, each item's kind beside its name,
 * and retired gear labelled, retired and brought back in one click. Moving gear to the Trash in
 * bulk leaves gear in use, and offers to retire it instead.
 */
final class Gear_List_Screen_Test extends Journal_Test_Case {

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
		$this->gear['Glow Grub']      = $this->gear(
			'Glow Grub',
			array(
				'kind' => 'bait',
				'type' => 'Soft plastic',
			)
		);
		$this->gear['Deep Crank']     = $this->gear(
			'Deep Crank',
			array(
				'kind' => 'bait',
				'type' => 'Hard bait',
			)
		);
		$this->gear['Octopus Hook']   = $this->gear(
			'Octopus Hook',
			array(
				'kind' => 'tackle',
				'type' => 'Hook',
			)
		);
		$this->gear['Landing Net']    = $this->gear( 'Landing Net' );
	}

	public function test_the_list_filters_by_kind(): void {
		$this->assertSame( array( 'Deep Crank', 'Glow Grub' ), $this->listed( array( 'creel_kind' => 'bait' ) ) );
		$this->assertSame( array( 'Landing Net' ), $this->listed( array( 'creel_kind' => 'other' ) ) );
		$this->assertSame( array( 'Deep Crank', 'Glow Grub', 'Landing Net', 'Octopus Hook', 'Tidecaster Rod' ), $this->listed( array( 'creel_kind' => '' ) ) );
	}

	public function test_the_list_filters_by_bait_or_tackle_type(): void {
		$soft_plastic = get_term_by( 'name', 'Soft plastic', Gear::BAIT_TYPE );
		$hook         = get_term_by( 'name', 'Hook', Gear::TACKLE_TYPE );

		$this->assertSame( array( 'Glow Grub' ), $this->listed( array( 'creel_type' => Gear::BAIT_TYPE . ':' . $soft_plastic->slug ) ) );
		$this->assertSame( array( 'Octopus Hook' ), $this->listed( array( 'creel_type' => Gear::TACKLE_TYPE . ':' . $hook->slug ) ) );
	}

	public function test_the_filters_offer_every_kind_and_type(): void {
		$list = $this->gear_list( array( 'creel_kind' => 'bait' ) );

		$this->assertSame( array( '', 'combo', 'rod', 'reel', 'line', 'bait', 'tackle', 'other' ), $this->options( $list, 'creel_kind' )['offered'] );
		$this->assertSame( array( 'bait' ), $this->options( $list, 'creel_kind' )['picked'] );
		$this->assertContains( Gear::BAIT_TYPE . ':' . get_term_by( 'name', 'Hard bait', Gear::BAIT_TYPE )->slug, $this->options( $list, 'creel_type' )['offered'] );
		$this->assertContains( Gear::TACKLE_TYPE . ':' . get_term_by( 'name', 'Hook', Gear::TACKLE_TYPE )->slug, $this->options( $list, 'creel_type' )['offered'] );
	}

	public function test_each_item_shows_its_kind_and_type(): void {
		$list = $this->gear_list( array() );

		$this->assertMatchesRegularExpression( '#<tr id="post-' . $this->gear['Glow Grub'] . '".*?<td[^>]*column-creel_kind[^>]*>Bait: Soft plastic</td>#s', $list );
		$this->assertMatchesRegularExpression( '#<tr id="post-' . $this->gear['Tidecaster Rod'] . '".*?<td[^>]*column-creel_kind[^>]*>Rod</td>#s', $list );
	}

	public function test_gear_is_retired_and_brought_back_from_the_list_and_labelled_while_retired(): void {
		$rod = $this->gear['Tidecaster Rod'];

		$this->follow_admin_link( $this->row_action( $this->gear_list( array() ), $rod, 'Retire' ) );
		$this->assertTrue( Gear::get( $rod )->retired );
		$this->assertMatchesRegularExpression( '#<tr id="post-' . $rod . '".*?post-state[\'"]>Retired</span>#s', $this->gear_list( array() ) );

		$this->follow_admin_link( $this->row_action( $this->gear_list( array() ), $rod, 'Un-retire' ) );
		$this->assertFalse( Gear::get( $rod )->retired );
	}

	public function test_only_gears_editors_may_retire_gear(): void {
		$rod  = $this->gear['Tidecaster Rod'];
		$link = $this->row_action( $this->gear_list( array() ), $rod, 'Retire' );

		$this->sign_in_as( 'author' );
		try {
			$this->follow_admin_link( $link );
			$this->fail( 'An author should be refused.' );
		} catch ( WPDieException $refused ) {
			$this->assertFalse( Gear::get( $rod )->retired );
		}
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

		$found = preg_match( '#name="_wp_http_referer" value="([^"]*)"#', $this->gear_list( array_diff_key( $query, array( 'post_type' => true ) ) ), $referer );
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
	 * The names of the gear the Gear screen lists, A to Z, with filters picked.
	 *
	 * @param array<string, string> $filters The filters, as the screen's form sends them.
	 * @return string[]
	 */
	private function listed( array $filters ): array {
		preg_match_all( '#<tr id="post-(\d+)"#', $this->gear_list( $filters ), $rows );
		$names = array_map( static fn( string $id ): string => get_the_title( (int) $id ), $rows[1] );
		sort( $names );

		return $names;
	}

	/**
	 * Draws the Gear screen's list as the signed-in user, as wp-admin/edit.php?post_type=creel_gear does
	 * once wp-admin/admin.php has fired load-edit.php.
	 *
	 * @param array<string, string> $query   The address's query, such as the filters the screen's form
	 *                                       sends.
	 * @return string The list's HTML.
	 */
	private function gear_list( array $query ): string {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		set_current_screen( 'edit-' . Gear::POST_TYPE );
		// The request wp-admin/edit.php answers, whatever an earlier test left.
		$server                 = $_SERVER;
		$_SERVER['REQUEST_URI'] = '/wp-admin/edit.php?' . http_build_query( array( 'post_type' => Gear::POST_TYPE ) + $query );
		$_SERVER['PHP_SELF']    = '/wp-admin/edit.php';
		$_GET                   = array( 'post_type' => Gear::POST_TYPE ) + $query;
		$_REQUEST               = $_GET;
		try {
			do_action( 'load-edit.php' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- WordPress's own hook.
			$table = _get_list_table( 'WP_Posts_List_Table', array( 'screen' => get_current_screen() ) );
			$table->prepare_items();
			ob_start();
			$table->display();

			return (string) ob_get_clean();
		} finally {
			$_SERVER  = $server; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- Put back as it was.
			$_GET     = array();
			$_REQUEST = array();
		}
	}

	/**
	 * The link of one of a row's actions.
	 *
	 * @param string $html    The list's HTML.
	 * @param int    $gear_id The row's item.
	 * @param string $action  The action's label, such as Retire.
	 */
	private function row_action( string $html, int $gear_id, string $action ): string {
		$found = preg_match( '#<tr id="post-' . $gear_id . '".*?<a href="([^"]+)"[^>]*>' . preg_quote( $action, '#' ) . '</a>#s', $html, $link );
		$this->assertSame( 1, $found, "The row should offer {$action}." );

		return html_entity_decode( $link[1] );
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

	/**
	 * The values a select offers, in order, and the one picked.
	 *
	 * @param string $html The form's HTML.
	 * @param string $name The select's name.
	 * @return array{offered: string[], picked: string[]}
	 */
	private function options( string $html, string $name ): array {
		preg_match( '#<select[^>]*name="' . preg_quote( $name, '#' ) . '"[^>]*>(.*?)</select>#s', $html, $select );
		$this->assertNotEmpty( $select, "The list should have a {$name} filter." );
		preg_match_all( '#<option[^>]*value="([^"]*)"[^>]*>#', $select[1], $options, PREG_SET_ORDER );

		return array(
			'offered' => array_column( $options, 1 ),
			'picked'  => array_column( array_filter( $options, static fn( array $option ): bool => str_contains( $option[0], 'selected' ) ), 1 ),
		);
	}
}
