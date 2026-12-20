<?php
/**
 * Catch_Gear_Test: the gear a catch records, through the data layer.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Gear;
use Creel\Gear_Carry_Over;

/**
 * A catch records the gear it was caught with: a combo with its own copy of the parts, one bait
 * and any number of terminal tackle items, all optional.
 */
final class Catch_Gear_Test extends Journal_Test_Case {

	public function test_a_catch_records_its_combo_with_a_copy_of_its_parts_one_bait_and_its_tackle(): void {
		$combo = $this->combo_4();
		$grub  = $this->gear( 'Glow Grub', 'bait' );
		$jig   = $this->gear( '1/4 oz Jig Head', 'tackle' );
		$snap  = $this->gear( 'Duo Lock Snap', 'tackle' );

		$catch_id = $this->catch_with(
			array(
				'combo'  => $combo['combo'],
				'bait'   => $grub,
				'tackle' => array( $jig, $snap ),
			)
		);

		$gear = Catches::get( $catch_id )->gear;
		$this->assertSame( $combo['combo'], $gear->combo );
		$this->assertSame( $combo['parts'], $gear->parts(), 'Picking the combo copies its parts onto the catch.' );
		$this->assertSame( $grub, $gear->bait );
		$this->assertSame( array( $jig, $snap ), $gear->tackle, 'Tackle keeps the order given.' );
	}

	public function test_editing_a_combo_later_changes_only_new_catches(): void {
		$combo  = $this->combo_4();
		$before = $this->catch_with( array( 'combo' => $combo['combo'] ) );

		// Re-spooled with new braid.
		$new_braid = $this->gear( '30 lb Braid', 'line' );
		$this->assertTrue( Gear::update( $combo['combo'], array( 'main_line' => $new_braid ) ) );
		$after = $this->catch_with( array( 'combo' => $combo['combo'] ) );

		$this->assertSame( $combo['parts']['main_line'], Catches::get( $before )->gear->main_line, 'The old catch keeps the line it was caught with.' );
		$this->assertSame( $new_braid, Catches::get( $after )->gear->main_line );
	}

	public function test_any_part_can_be_swapped_for_one_catch(): void {
		$combo    = $this->combo_4();
		$borrowed = $this->gear( 'Borrowed Rod', 'rod' );

		$swapped = $this->catch_with(
			array(
				'combo' => $combo['combo'],
				'rod'   => $borrowed,
			)
		);
		$this->assertSame( array_replace( $combo['parts'], array( 'rod' => $borrowed ) ), Catches::get( $swapped )->gear->parts(), 'A part given with the combo wins.' );

		$later = $this->catch_with( array( 'combo' => $combo['combo'] ) );
		$this->assertTrue( Catches::update( $later, array( 'leader' => 0 ) ) );
		$this->assertSame( array_replace( $combo['parts'], array( 'leader' => 0 ) ), Catches::get( $later )->gear->parts() );
		$this->assertSame( $combo['parts'], Gear::get( $combo['combo'] )->parts(), 'The combo itself is left as it is.' );
	}

	public function test_parts_can_be_picked_with_no_combo_and_emptying_the_combo_empties_its_parts(): void {
		$rod      = $this->gear( 'Ice Rod', 'rod' );
		$no_combo = $this->catch_with( array( 'rod' => $rod ) );
		$this->assertSame( 0, Catches::get( $no_combo )->gear->combo );
		$this->assertSame( $rod, Catches::get( $no_combo )->gear->rod );

		$combo    = $this->combo_4();
		$catch_id = $this->catch_with( array( 'combo' => $combo['combo'] ) );
		$this->assertTrue( Catches::update( $catch_id, array( 'combo' => 0 ) ) );
		$this->assertTrue( Catches::get( $catch_id )->gear->is_empty(), 'The combo\'s parts go with it.' );

		$this->assertTrue( Catches::update( $no_combo, array( 'combo' => 0 ) ) );
		$this->assertSame( $rod, Catches::get( $no_combo )->gear->rod, 'With no combo to take away, its parts stay.' );
	}

	public function test_gear_is_optional(): void {
		$gear = Catches::get( $this->catch_with( array() ) )->gear;

		$this->assertSame( 0, $gear->combo );
		$this->assertSame(
			array(
				'rod'       => 0,
				'reel'      => 0,
				'main_line' => 0,
				'leader'    => 0,
			),
			$gear->parts()
		);
		$this->assertSame( 0, $gear->bait );
		$this->assertSame( array(), $gear->tackle );
		$this->assertTrue( $gear->is_empty() );
	}

	public function test_a_new_name_adds_an_item_of_the_fields_kind_and_a_known_name_finds_it(): void {
		$grub = $this->gear( 'Glow Grub', 'bait' );

		$catch_id = $this->catch_with(
			array(
				'bait'      => '  glow   GRUB ',
				'main_line' => '8 lb Mono',
				'tackle'    => array( 'Size 4 Octopus Hook', 'Split Shot' ),
			)
		);

		$gear = Catches::get( $catch_id )->gear;
		$this->assertSame( $grub, $gear->bait, 'A name is found whatever its case and spacing.' );
		$added = Gear::get( $gear->main_line );
		$this->assertSame( '8 lb Mono', $added->name );
		$this->assertSame( 'line', $added->kind, 'A new name makes an item of the field\'s kind.' );
		$this->assertSame( 'publish', get_post_status( $added->id ) );
		$this->assertSame( array( 'Size 4 Octopus Hook', 'Split Shot' ), array_map( static fn( int $id ): string => Gear::get( $id )->name, $gear->tackle ) );
		$this->assertSame( array( 'tackle', 'tackle' ), array_map( static fn( int $id ): string => Gear::get( $id )->kind, $gear->tackle ) );

		$again = Catches::get( $this->catch_with( array( 'main_line' => '8 LB MONO' ) ) )->gear;
		$this->assertSame( $added->id, $again->main_line, 'A name already added is found, not added twice.' );
	}

	public function test_a_name_finds_gear_only_of_the_fields_kind_and_the_current_item_first(): void {
		$rod_named_mono = $this->gear( 'Mono', 'rod' );
		$retired        = $this->gear(
			'Mono',
			'line',
			array( 'retired' => true )
		);
		$current        = $this->gear( 'Mono', 'line' );

		$gear = Catches::get( $this->catch_with( array( 'main_line' => 'Mono' ) ) )->gear;

		$this->assertNotSame( $rod_named_mono, $gear->main_line );
		$this->assertSame( $current, $gear->main_line, 'The line the angler fishes with now comes before a retired one.' );
		$this->assertSame( $retired, Catches::get( $this->catch_with( array( 'leader' => $retired ) ) )->gear->leader, 'Retired gear can still be given by its ID.' );
	}

	public function test_each_gear_field_takes_only_gear_of_its_kind(): void {
		$rod  = $this->gear( 'Tidecaster Rod', 'rod' );
		$grub = $this->gear( 'Glow Grub', 'bait' );

		foreach ( array(
			'combo'  => $rod,
			'reel'   => $rod,
			'bait'   => $rod,
			'rod'    => 99999,
			'tackle' => array( $grub ),
		) as $field => $value ) {
			$refused = Catches::create( array( $field => $value ) );
			$this->assertWPError( $refused, "{$field} takes only gear of its kind." );
			$this->assertSame( $field, $refused->get_error_data()['field'] );
		}
		$this->assertWPError( Catches::create( array( 'tackle' => $grub ) ), 'Tackle is a list.' );

		$trashed = $this->gear( 'Trashed Grub', 'bait' );
		wp_trash_post( $trashed );
		$this->assertWPError( Catches::create( array( 'bait' => $trashed ) ), 'Gear in the Trash isn\'t in the catalog.' );
	}

	public function test_a_new_catch_in_a_session_starts_with_the_previous_catchs_gear(): void {
		$combo      = $this->combo_4();
		$heavier    = $this->gear( '20 lb Fluoro Leader', 'line' );
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$this->catch_with(
			array(
				'session'    => $session_id,
				'local_time' => '06:30',
				'combo'      => $combo['combo'],
				'bait'       => $this->gear( 'Glow Grub', 'bait' ),
			)
		);
		$previous = $this->catch_with(
			array(
				'session'    => $session_id,
				'local_time' => '08:15',
				'combo'      => $combo['combo'],
				'leader'     => $heavier,
				'bait'       => $this->gear( 'Paddle Shad', 'bait' ),
				'tackle'     => array( $this->gear( '1/4 oz Jig Head', 'tackle' ) ),
			)
		);

		$new = Catches::get( $this->catch_with( array( 'session' => $session_id ) ) )->gear;

		$this->assertEquals( Catches::get( $previous )->gear, $new, 'It starts with the previous catch\'s gear, a part swapped there included.' );
		$this->assertSame( $heavier, $new->leader );

		$given = Catches::get(
			$this->catch_with(
				array(
					'session' => $session_id,
					'bait'    => 'Nightcrawler',
				)
			)
		)->gear;
		$this->assertSame( 0, $given->combo, 'A catch given its own gear starts with only that.' );
		$this->assertTrue( Catches::get( $this->catch_with( array() ) )->gear->is_empty(), 'A stand-alone catch starts blank.' );
	}

	public function test_a_combo_used_earlier_in_the_session_comes_back_with_its_latest_catchs_gear(): void {
		$combo_4     = $this->combo_4();
		$combo_2     = $this->gear( 'Combo 2', 'combo', array( 'rod' => $this->gear( 'Finesse Rod', 'rod' ) ) );
		$session_id  = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$fields      = static fn( string $time, array $gear ): array => array(
			'session'    => $session_id,
			'local_time' => $time,
		) + $gear;
		$first       = $this->catch_with(
			$fields(
				'06:30',
				array(
					'combo' => $combo_4['combo'],
					'bait'  => $this->gear( 'Glow Grub', 'bait' ),
				)
			)
		);
		$latest_on_4 = $this->catch_with(
			$fields(
				'07:45',
				array(
					'combo'  => $combo_4['combo'],
					'leader' => $this->gear( '20 lb Fluoro Leader', 'line' ),
					'bait'   => $this->gear( 'Paddle Shad', 'bait' ),
					'tackle' => array( $this->gear( '3/8 oz Jig Head', 'tackle' ) ),
				)
			)
		);
		$on_2        = $this->catch_with(
			$fields(
				'09:10',
				array(
					'combo' => $combo_2,
					'bait'  => $this->gear( 'Ned Rig Worm', 'bait' ),
				)
			)
		);

		$recalled = Gear_Carry_Over::recalled_by_combo( $session_id, $on_2 );
		$this->assertEquals( Catches::get( $latest_on_4 )->gear, $recalled[ $combo_4['combo'] ], 'Switching back to Combo 4 brings back its gear as on its latest catch.' );
		$this->assertArrayNotHasKey( $this->gear( 'Combo 7', 'combo' ), $recalled, 'A combo not used in the session brings nothing back.' );
		$this->assertArrayNotHasKey( $combo_2, $recalled, 'The catch switching doesn\'t count.' );
		$this->assertSame( array(), Gear_Carry_Over::recalled_by_combo( $this->publish_session( array( 'local_date' => '2026-06-15' ) ) ), 'Only the same session counts.' );
		$this->assertArrayNotHasKey( $combo_2, Gear_Carry_Over::recalled_by_combo( $session_id, $first ), 'Only catches caught before it count.' );
		$this->assertEquals( Catches::get( $first )->gear, Gear_Carry_Over::recalled_by_combo( $session_id, $latest_on_4 )[ $combo_4['combo'] ] );
		$this->assertEquals( Catches::get( $first )->gear, Gear_Carry_Over::carried_over( $session_id, $latest_on_4 ), 'A catch\'s previous catch is the one caught before it.' );
		$this->assertTrue( Gear_Carry_Over::carried_over( $session_id, $first )->is_empty() );
	}

	public function test_gear_any_catch_uses_cant_be_deleted(): void {
		$this->sign_in_as( 'editor' );
		$combo    = $this->combo_4();
		$jig      = $this->gear( '1/4 oz Jig Head', 'tackle' );
		$unused   = $this->gear( 'Never Used Spoon', 'bait' );
		$catch_id = $this->catch_with(
			array(
				'combo'  => $combo['combo'],
				'tackle' => array( $jig ),
			)
		);
		// Even a catch in the Trash keeps its gear, so it could come back with it.
		wp_trash_post( $catch_id );

		foreach ( array( $combo['combo'], $combo['parts']['main_line'], $jig ) as $gear_id ) {
			$name = get_the_title( $gear_id );
			$this->assertFalse( current_user_can( 'delete_post', $gear_id ), "{$name} has no Trash or Delete link." );
			$this->assertSame( 403, $this->rest( 'DELETE', "/wp/v2/gear/{$gear_id}" )->get_status(), "{$name} can't be deleted through REST." );
			$this->assertFalse( wp_trash_post( $gear_id ), "{$name} can't be trashed by any route." );
			$this->assertFalse( wp_delete_post( $gear_id, true ), "{$name} can't be deleted for good by any route." );
			$this->assertSame( 'publish', get_post_status( $gear_id ) );
		}

		$this->assertTrue( current_user_can( 'delete_post', $unused ), 'Gear no catch uses can be deleted.' );
		$this->assertInstanceOf( WP_Post::class, wp_trash_post( $unused ) );

		wp_delete_post( $catch_id, true );
		$this->assertTrue( current_user_can( 'delete_post', $jig ), 'Once no catch uses it, it can be deleted.' );
		$this->assertInstanceOf( WP_Post::class, wp_delete_post( $jig, true ) );
	}

	public function test_editors_set_and_read_a_catchs_gear_through_rest(): void {
		$this->sign_in_as( 'editor' );
		$combo = $this->combo_4();
		$grub  = $this->gear( 'Glow Grub', 'bait' );
		$jig   = $this->gear( '1/4 oz Jig Head', 'tackle' );

		$created = $this->rest(
			'POST',
			'/wp/v2/catches',
			array(
				'combo'  => $combo['combo'],
				'bait'   => $grub,
				'tackle' => array( $jig ),
			)
		);

		$this->assertSame( 201, $created->get_status() );
		$read = $this->rest( 'GET', '/wp/v2/catches/' . $created->get_data()['id'], array( 'context' => 'edit' ) )->get_data();
		$this->assertSame( $combo['combo'], $read['combo'] );
		$this->assertSame( $combo['parts'], array_intersect_key( $read, $combo['parts'] ), 'The combo\'s parts are copied.' );
		$this->assertSame( $grub, $read['bait'] );
		$this->assertSame( array( $jig ), $read['tackle'] );

		$this->assertSame( 400, $this->rest( 'POST', '/wp/v2/catches', array( 'bait' => $combo['combo'] ) )->get_status(), 'Only a bait is a bait.' );
		$this->assertSame( 400, $this->rest( 'POST', '/wp/v2/catches', array( 'bait' => 'Glow Grub' ) )->get_status(), 'The route takes gear by its ID.' );
		$this->assertSame( 400, $this->rest( 'POST', '/wp/v2/catches', array( 'tackle' => array( $grub ) ) )->get_status() );
	}

	public function test_a_catch_made_through_rest_in_a_session_starts_with_the_previous_catchs_gear(): void {
		$this->sign_in_as( 'editor' );
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$previous   = $this->catch_with(
			array(
				'session' => $session_id,
				'combo'   => $this->combo_4()['combo'],
				'bait'    => $this->gear( 'Glow Grub', 'bait' ),
			)
		);

		$created = $this->rest( 'POST', '/wp/v2/catches', array( 'session' => $session_id ) );

		$this->assertSame( 201, $created->get_status() );
		$this->assertEquals( Catches::get( $previous )->gear, Catches::get( $created->get_data()['id'] )->gear );
	}

	/**
	 * A combo of a rod, a reel, a main line and a leader, each in the catalog.
	 *
	 * @return array{combo: int, parts: array<string, int>} The combo and its parts, by part.
	 */
	private function combo_4(): array {
		$parts = array(
			'rod'       => $this->gear( 'Tidecaster Rod', 'rod' ),
			'reel'      => $this->gear( 'Driftline 2500 Reel', 'reel' ),
			'main_line' => $this->gear( '20 lb Braid', 'line' ),
			'leader'    => $this->gear( '12 lb Fluoro Leader', 'line' ),
		);

		return array(
			'combo' => $this->gear( 'Combo 4', 'combo', $parts ),
			'parts' => $parts,
		);
	}

	/**
	 * Adds a gear item to the catalog through the data layer, published.
	 *
	 * @param string               $name   Its name.
	 * @param string               $kind   Its kind.
	 * @param array<string, mixed> $fields More of its fields.
	 * @return int The item's ID.
	 */
	private function gear( string $name, string $kind, array $fields = array() ): int {
		$gear_id = Gear::create(
			array(
				'name' => $name,
				'kind' => $kind,
			) + $fields
		);
		$this->assertIsInt( $gear_id );

		return $gear_id;
	}

	/**
	 * Adds a draft catch of a walleye, with some fields.
	 *
	 * @param array<string, mixed> $fields Its fields, as Catches::create() takes them.
	 * @return int The catch's ID.
	 */
	private function catch_with( array $fields ): int {
		$catch_id = Catches::create( $fields + array( 'species' => 'Walleye' ) );
		$this->assertIsInt( $catch_id );

		return $catch_id;
	}
}
