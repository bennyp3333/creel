<?php
/**
 * Gear_List_Screen_Test: wp-admin's Gear list.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Gear;
use Creel\Starting_Content;

/**
 * The Gear list shows each item's photo, name, kind and the catches made with it, A to Z, opening
 * on the gear that isn't retired, with Retired and All beside it. It filters by kind and type, and
 * labels retired gear, retired and brought back in one click. Edit always opens the editor: there's
 * no Quick Edit or Bulk Edit.
 */
final class Gear_List_Screen_Test extends Journal_Test_Case {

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

	public function test_edit_always_opens_the_editor_as_there_is_no_quick_edit_or_bulk_edit(): void {
		$this->activate_fresh_journal();
		$rod  = $this->gear['Tidecaster Rod'];
		$grub = $this->gear['Glow Grub'];
		$this->used_by_a_catch( $grub );
		$spool = $this->gear( 'Spare Spool', array( 'kind' => 'reel' ) );
		wp_update_post(
			array(
				'ID'          => $spool,
				'post_status' => 'draft',
			)
		);

		$rows = $this->rows( $this->gear_list_screen( array() ) );

		$this->assertSame( array( 'Edit', 'Trash', 'View', 'Retire' ), $this->row_actions( $rows[ $rod ] ) );
		$this->assertSame( array( 'Edit', 'View', 'Retire' ), $this->row_actions( $rows[ $grub ] ), 'Gear in use can\'t go to the Trash.' );
		$this->assertSame( array( 'Edit', 'Trash', 'Retire' ), $this->row_actions( $rows[ $spool ] ), 'A draft isn\'t on the Gear page.' );
		$view = $this->find( $rows[ $rod ], './/span[' . $this->has_class( 'view' ) . ']/a' )[0];
		$this->assertSame( get_permalink( Starting_Content::gear_page() ), $view->getAttribute( 'href' ), 'View opens the Gear page, as the editor\'s does.' );
		$this->assertSame( array(), $this->find( $rows[ $rod ], './/*[@id="inline_' . $rod . '"]' ), 'No row holds Quick Edit\'s data.' );
		$this->assertNotContains( 'edit', array_keys( $this->bulk_actions( $this->gear_list_screen( array() ) ) ), 'No Bulk edit.' );

		// Sent anyway, neither changes an item.
		$this->assertNotSame( '', $this->quick_edit( $rod, array( 'post_title' => 'Tidecaster Rod II' ) ) );
		$this->assertSame( 'Tidecaster Rod', get_the_title( $rod ) );
		$this->assertNotSame( '', $this->bulk_edit( Gear::POST_TYPE, array( $spool ), array( '_status' => 'publish' ) ) );
		$this->assertSame( 'draft', get_post_status( $spool ) );
	}

	public function test_the_list_shows_photo_name_kind_and_catches(): void {
		$columns = $this->columns( $this->gear_list_screen( array() ) );

		$this->assertSame( array( 'Photo', 'Name', 'Kind', 'Catches' ), array_keys( $columns ), 'No date: when an item was added says nothing about it.' );
		$this->assertNotContains( false, $columns, 'Each shows.' );
	}

	public function test_each_row_shows_the_photo_the_kind_with_its_type_and_the_catches_made_with_it(): void {
		$rod   = $this->gear['Tidecaster Rod'];
		$grub  = $this->gear['Glow Grub'];
		$combo = $this->gear(
			'Surf Combo',
			array(
				'kind' => 'combo',
				'rod'  => $rod,
			)
		);
		$this->assertTrue( Gear::update( $grub, array( 'photo' => $this->upload_to_media_library( $this->catch_photo(), 'glow-grub.jpg' )->get_data()['id'] ) ) );
		// Picked directly, a draft and a published catch both count; the Trash doesn't.
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'bait'       => $grub,
			)
		);
		$this->assertIsInt( Catches::create( array( 'bait' => $grub ) ) );
		wp_trash_post( Catches::create( array( 'bait' => $grub ) ) );
		// The rod counts the catches made with a combo that held it then, even once it's swapped out.
		$this->assertIsInt( Catches::create( array( 'combo' => $combo ) ) );
		$this->assertIsInt( Catches::create( array( 'rod' => $rod ) ) );
		$this->assertTrue( Gear::update( $combo, array( 'rod' => 0 ) ) );
		$this->assertIsInt( Catches::create( array( 'combo' => $combo ) ) );

		$rows  = $this->rows( $this->gear_list_screen( array() ) );
		$shown = array();
		foreach ( array(
			'Tidecaster Rod' => $rod,
			'Glow Grub'      => $grub,
			'Surf Combo'     => $combo,
			'Landing Net'    => $this->gear['Landing Net'],
		) as $name => $gear_id ) {
			$shown[ $name ] = array(
				'kind'    => $this->text_of( $this->cell( $rows[ $gear_id ], 'creel_kind' ) ),
				'catches' => $this->text_of( $this->cell( $rows[ $gear_id ], 'creel_catches' ) ),
			);
		}

		$this->assertSame(
			array(
				'Tidecaster Rod' => array(
					'kind'    => 'Rod',
					'catches' => '2',
				),
				'Glow Grub'      => array(
					'kind'    => 'Bait · Soft plastic',
					'catches' => '2',
				),
				'Surf Combo'     => array(
					'kind'    => 'Combo',
					'catches' => '2',
				),
				'Landing Net'    => array(
					'kind'    => 'Other',
					'catches' => '0',
				),
			),
			$shown
		);
		$this->assertSame( 'glow-grub', $this->file_shown( $this->cell( $rows[ $grub ], 'creel_photo' ) ) );
		$photo_link = $this->find( $this->cell( $rows[ $grub ], 'creel_photo' ), './a' )[0] ?? null;
		$this->assertSame( get_edit_post_link( $grub, 'url' ), $photo_link?->getAttribute( 'href' ), 'The photo opens the editor, as the name does.' );
		$this->assertSame( '', $this->file_shown( $this->cell( $rows[ $rod ], 'creel_photo' ) ), 'An item with no photo shows none.' );
	}

	public function test_the_list_counts_catches_for_every_row_in_one_query(): void {
		foreach ( array(
			array( 'rod' => $this->gear['Tidecaster Rod'] ),
			array( 'bait' => $this->gear['Glow Grub'] ),
			array( 'bait' => $this->gear['Deep Crank'] ),
			array( 'tackle' => array( $this->gear['Octopus Hook'] ) ),
		) as $gear ) {
			$this->assertIsInt( Catches::create( $gear ) );
		}
		$asked = array();
		$note  = static function ( string $query ) use ( &$asked ): string {
			$asked[] = $query;

			return $query;
		};

		add_filter( 'query', $note );
		try {
			$rows = $this->rows( $this->gear_list_screen( array() ) );
		} finally {
			remove_filter( 'query', $note );
		}

		$counts = array();
		foreach ( $rows as $gear_id => $row ) {
			$counts[ get_the_title( $gear_id ) ] = $this->text_of( $this->cell( $row, 'creel_catches' ) );
		}
		ksort( $counts );
		$this->assertSame(
			array(
				'Deep Crank'     => '1',
				'Glow Grub'      => '1',
				'Landing Net'    => '0',
				'Octopus Hook'   => '1',
				'Tidecaster Rod' => '1',
			),
			$counts
		);
		// The others each ask whether one item is in use, for its row's Trash link.
		$counting = array_filter( preg_grep( '/_creel_bait/', $asked ), static fn( string $query ): bool => ! preg_match( "/meta_value = '\\d+'/", $query ) );
		$this->assertCount( 1, $counting, 'One query counts every row\'s catches.' );
	}

	public function test_the_list_is_a_to_z_by_name_drafts_too(): void {
		global $wpdb;
		$spool = $this->gear( 'spare Spool', array( 'kind' => 'reel' ) );
		wp_update_post(
			array(
				'ID'          => $spool,
				'post_status' => 'draft',
			)
		);
		// The draft was edited last, which WordPress's Drafts view would put first.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Sets when the item was last edited, which no API takes.
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_modified'     => '2026-12-02 09:00:00',
				'post_modified_gmt' => '2026-12-02 09:00:00',
			),
			array( 'ID' => $spool )
		);
		clean_post_cache( $spool );
		$names = fn( array $query ): array => array_map( 'get_the_title', array_keys( $this->rows( $this->gear_list_screen( $query ) ) ) );

		$list = $this->gear_list_screen( array() );

		$this->assertSame( array( 'Deep Crank', 'Glow Grub', 'Landing Net', 'Octopus Hook', 'spare Spool', 'Tidecaster Rod' ), $names( array() ), 'Whatever the case.' );
		$this->assertSame( array( 'spare Spool' ), $names( array( 'post_status' => 'draft' ) ) );
		$this->assertSame(
			array( 'Tidecaster Rod', 'spare Spool', 'Octopus Hook', 'Landing Net', 'Glow Grub', 'Deep Crank' ),
			$names(
				array(
					'orderby' => 'title',
					'order'   => 'desc',
				)
			)
		);
		$name = $this->heading( $list, 'title' );
		$this->assertSame( 'ascending', $name->getAttribute( 'aria-sort' ), 'The list starts sorted by Name.' );
	}

	public function test_the_list_opens_on_active_gear_with_retired_and_all_beside_it(): void {
		$this->assertTrue( Gear::update( $this->gear['Tidecaster Rod'], array( 'retired' => true ) ) );
		wp_update_post(
			array(
				'ID'          => $this->gear(
					'Old Reel',
					array(
						'kind'    => 'reel',
						'retired' => true,
					)
				),
				'post_status' => 'draft',
			)
		);
		wp_trash_post( $this->gear['Landing Net'] );
		$names = fn( array $query ): array => array_map( 'get_the_title', array_keys( $this->rows( $this->gear_list_screen( $query ) ) ) );

		$list  = $this->gear_list_screen( array() );
		$views = $this->views( $list );

		$this->assertSame( array( 'Active (3)', 'Retired (2)', 'All (5)', 'Published (4)', 'Draft (1)', 'Trash (1)' ), array_keys( $views ) );
		$this->assertSame( array( 'Active (3)' ), array_keys( $views, true, true ) );
		$this->assertSame( array( 'Deep Crank', 'Glow Grub', 'Octopus Hook' ), $names( array() ) );

		$retired = $this->gear_list_screen( $this->query_of( $this->links( $list )['Retired (2)'] ) );
		$this->assertSame( array( 'Old Reel', 'Tidecaster Rod' ), array_map( 'get_the_title', array_keys( $this->rows( $retired ) ) ) );
		$this->assertSame( array( 'Retired (2)' ), array_keys( $this->views( $retired ), true, true ) );

		$all = $this->gear_list_screen( $this->query_of( $this->links( $list )['All (5)'] ) );
		$this->assertSame( array( 'Deep Crank', 'Glow Grub', 'Octopus Hook', 'Old Reel', 'Tidecaster Rod' ), array_map( 'get_the_title', array_keys( $this->rows( $all ) ) ) );
		$this->assertSame( array( 'All (5)' ), array_keys( $this->views( $all ), true, true ) );

		$this->assertSame( array( 'Old Reel' ), $names( array( 'post_status' => 'draft' ) ), 'A status lists its gear, retired or not.' );
		$this->assertSame( array( 'Published (4)' ), array_keys( $this->views( $this->gear_list_screen( array( 'post_status' => 'publish' ) ) ), true, true ) );
	}

	public function test_filtering_or_searching_keeps_to_the_view(): void {
		$this->assertTrue( Gear::update( $this->gear['Tidecaster Rod'], array( 'retired' => true ) ) );
		$this->gear( 'Telescopic Rod', array( 'kind' => 'rod' ) );
		$names = fn( array $query ): array => array_map( 'get_the_title', array_keys( $this->rows( $this->gear_list_screen( $query ) ) ) );

		$this->assertStringContainsString( '<input type="hidden" name="creel_view" value="retired"', $this->gear_list_screen( array( 'creel_view' => 'retired' ) ) );
		// As the list's form sends them, with WordPress's post_status=all.
		$filtered = array(
			'post_status' => 'all',
			'creel_kind'  => 'rod',
		);
		$this->assertSame( array( 'Telescopic Rod' ), $names( $filtered ) );
		$this->assertSame( array( 'Tidecaster Rod' ), $names( $filtered + array( 'creel_view' => 'retired' ) ) );
		$this->assertSame( array( 'Telescopic Rod', 'Tidecaster Rod' ), $names( $filtered + array( 'creel_view' => 'all' ) ) );
		$this->assertSame( array( 'Telescopic Rod' ), $names( array( 's' => 'Rod' ) ) );
		$this->assertSame( array( 'Active (5)' ), array_keys( $this->views( $this->gear_list_screen( $filtered ) ), true, true ) );
	}

	public function test_retired_shows_while_no_gear_is_retired_so_the_angler_knows_where_it_goes(): void {
		$this->assertSame( array( 'Active (5)', 'Retired (0)', 'All (5)', 'Published (5)' ), array_keys( $this->views( $this->gear_list_screen( array() ) ) ) );
	}

	public function test_the_kind_and_type_filters_stay_beside_wordpresss_month(): void {
		$this->assertSame( array( 'm', 'creel_kind', 'creel_type' ), array_keys( $this->filters( $this->gear_list_screen( array() ) ) ) );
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
		$list = $this->gear_list_screen( array( 'creel_kind' => 'bait' ) );

		$this->assertSame( array( '', 'combo', 'rod', 'reel', 'line', 'bait', 'tackle', 'other' ), $this->options( $list, 'creel_kind' )['offered'] );
		$this->assertSame( array( 'bait' ), $this->options( $list, 'creel_kind' )['picked'] );
		$this->assertContains( Gear::BAIT_TYPE . ':' . get_term_by( 'name', 'Hard bait', Gear::BAIT_TYPE )->slug, $this->options( $list, 'creel_type' )['offered'] );
		$this->assertContains( Gear::TACKLE_TYPE . ':' . get_term_by( 'name', 'Hook', Gear::TACKLE_TYPE )->slug, $this->options( $list, 'creel_type' )['offered'] );
	}

	public function test_gear_is_retired_and_brought_back_from_the_list_and_labelled_while_retired(): void {
		$rod = $this->gear['Tidecaster Rod'];

		$this->follow_admin_link( $this->row_action( $this->gear_list_screen( array() ), $rod, 'Retire' ) );
		$this->assertTrue( Gear::get( $rod )->retired );
		$retired = $this->gear_list_screen( array( 'creel_view' => 'retired' ) );
		$this->assertMatchesRegularExpression( '#<tr id="post-' . $rod . '".*?post-state[\'"]>Retired</span>#s', $retired );

		$this->follow_admin_link( $this->row_action( $retired, $rod, 'Un-retire' ) );
		$this->assertFalse( Gear::get( $rod )->retired );
	}

	public function test_only_gears_editors_may_retire_gear(): void {
		$rod  = $this->gear['Tidecaster Rod'];
		$link = $this->row_action( $this->gear_list_screen( array() ), $rod, 'Retire' );

		$this->sign_in_as( 'author' );
		try {
			$this->follow_admin_link( $link );
			$this->fail( 'An author should be refused.' );
		} catch ( WPDieException $refused ) {
			$this->assertFalse( Gear::get( $rod )->retired );
		}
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
		preg_match_all( '#<tr id="post-(\d+)"#', $this->gear_list_screen( $filters ), $rows );
		$names = array_map( static fn( string $id ): string => get_the_title( (int) $id ), $rows[1] );
		sort( $names );

		return $names;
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
	 * The query an address asks, by name.
	 *
	 * @param string $url The address.
	 * @return array<string, string>
	 */
	private function query_of( string $url ): array {
		wp_parse_str( (string) wp_parse_url( html_entity_decode( $url ), PHP_URL_QUERY ), $query );

		return array_diff_key( $query, array( 'post_type' => true ) );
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
