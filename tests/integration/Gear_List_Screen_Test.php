<?php
/**
 * Tests for wp-admin's list of gear.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Gear;

/**
 * The Gear screen lists the catalog: filterable by kind and type, each item's kind beside its name,
 * and retired gear labelled, retired and brought back in one click.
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
	 * Draws the Gear screen's list as the signed-in user, as wp-admin/edit.php?post_type=creel_gear does.
	 *
	 * @param array<string, string> $filters The filters, as the screen's form sends them.
	 * @return string The list's HTML.
	 */
	private function gear_list( array $filters ): string {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		set_current_screen( 'edit-' . Gear::POST_TYPE );
		// The request wp-admin/edit.php answers, whatever an earlier test left.
		$server                 = $_SERVER;
		$_SERVER['REQUEST_URI'] = '/wp-admin/edit.php?' . http_build_query( array( 'post_type' => Gear::POST_TYPE ) + $filters );
		$_SERVER['PHP_SELF']    = '/wp-admin/edit.php';
		$_GET                   = array( 'post_type' => Gear::POST_TYPE ) + $filters;
		$_REQUEST               = $_GET;
		try {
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
