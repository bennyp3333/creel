<?php
/**
 * Catch_Gear_Screen_Test: a catch's gear on its edit screen and in the catch list.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Gear;

/**
 * The catch edit screen's Gear box: a combo whose parts are copied onto the catch, any part
 * swapped, one bait and any number of tackle items, picked from the angler's current gear or typed
 * as new. Gear carries over within a fishing session. The catch list sets gear in bulk.
 *
 * These tests send the form as a browser does without the box's script, which fills in the parts,
 * bait and tackle as the combo changes; the server does the same when they're left as they were.
 */
final class Catch_Gear_Screen_Test extends Journal_Test_Case {

	public function test_the_gear_box_offers_the_current_gear_of_each_fields_kind(): void {
		$this->sign_in_as( 'editor' );
		$this->gear( 'Combo 4', 'combo' );
		$this->gear( 'Tidecaster Rod', 'rod' );
		$this->gear(
			'Old Rod',
			'rod',
			array( 'retired' => true )
		);
		wp_trash_post( $this->gear( 'Trashed Rod', 'rod' ) );
		$this->gear( '20 lb Braid', 'line' );
		$this->gear( 'Glow Grub', 'bait' );
		$this->gear( '1/4 oz Jig Head', 'tackle' );

		$box = $this->gear_box( $this->catch_at( '2026-06-14' ) );

		$this->assertSame( array( 'Combo 4' ), $this->offered( $box, 'creel_gear[combo]' ) );
		$this->assertSame( array( 'Tidecaster Rod' ), $this->offered( $box, 'creel_gear[rod]' ), 'Retired and trashed gear is left out.' );
		$this->assertSame( array( '20 lb Braid' ), $this->offered( $box, 'creel_gear[main_line]' ) );
		$this->assertSame( array( '20 lb Braid' ), $this->offered( $box, 'creel_gear[leader]' ) );
		$this->assertSame( array( 'Glow Grub' ), $this->offered( $box, 'creel_gear[bait]' ) );
		$this->assertSame( array( '1/4 oz Jig Head' ), $this->offered( $box, 'creel_gear[tackle][0]' ) );
	}

	public function test_the_gear_picked_is_saved_and_the_combo_brings_its_parts(): void {
		$this->sign_in_as( 'editor' );
		$combo    = $this->combo_4();
		$grub     = $this->gear( 'Glow Grub', 'bait' );
		$jig      = $this->gear( '1/4 oz Jig Head', 'tackle' );
		$snap     = $this->gear( 'Duo Lock Snap', 'tackle' );
		$catch_id = $this->catch_at( '2026-06-14' );

		$this->submit_catch_form(
			$catch_id,
			array(
				'creel_gear[combo]'     => 'Combo 4',
				'creel_gear[bait]'      => 'Glow Grub',
				'creel_gear[tackle][0]' => '1/4 oz Jig Head',
				'creel_gear[tackle][1]' => 'Duo Lock Snap',
			)
		);

		$gear = Catches::get( $catch_id )->gear;
		$this->assertSame( $combo['combo'], $gear->combo );
		$this->assertSame( $combo['parts'], $gear->parts() );
		$this->assertSame( $grub, $gear->bait );
		$this->assertSame( array( $jig, $snap ), $gear->tackle );

		$form = $this->form_fields( $this->gear_box( $catch_id ) );
		$this->assertSame( 'Combo 4', $form['creel_gear[combo]'] );
		$this->assertSame( 'Tidecaster Rod', $form['creel_gear[rod]'] );
		$this->assertSame( '12 lb Fluoro Leader', $form['creel_gear[leader]'] );
		$this->assertSame( 'Duo Lock Snap', $form['creel_gear[tackle][1]'] );
		$this->assertSame( '', $form['creel_gear[tackle][2]'], 'An empty row adds one more.' );
	}

	public function test_a_part_typed_over_is_swapped_for_this_catch_and_a_new_name_is_added(): void {
		$this->sign_in_as( 'editor' );
		$combo    = $this->combo_4();
		$catch_id = $this->catch_at( '2026-06-14' );

		$this->submit_catch_form(
			$catch_id,
			array(
				'creel_gear[combo]'  => 'Combo 4',
				'creel_gear[leader]' => '25 lb Fluoro Leader',
			)
		);

		$gear   = Catches::get( $catch_id )->gear;
		$leader = Gear::get( $gear->leader );
		$this->assertSame( '25 lb Fluoro Leader', $leader->name );
		$this->assertSame( 'line', $leader->kind, 'A new name in a part\'s field adds gear of its kind.' );
		$this->assertSame( array_replace( $combo['parts'], array( 'leader' => $leader->id ) ), $gear->parts() );
		$this->assertSame( $combo['parts']['leader'], Gear::get( $combo['combo'] )->leader, 'The combo keeps its own leader.' );
	}

	public function test_saving_the_form_untouched_keeps_the_gear_retired_gear_included(): void {
		$this->sign_in_as( 'editor' );
		$combo    = $this->combo_4();
		$old_jig  = $this->gear( 'Old Jig Head', 'tackle' );
		$catch_id = $this->catch_at(
			'2026-06-14',
			array(
				'combo'  => $combo['combo'],
				'rod'    => $this->gear( 'Borrowed Rod', 'rod' ),
				'tackle' => array( $old_jig ),
			)
		);
		$this->assertTrue( Gear::update( $combo['combo'], array( 'retired' => true ) ) );
		$this->assertTrue( Gear::update( $old_jig, array( 'retired' => true ) ) );
		$before = Catches::get( $catch_id )->gear;

		$this->submit_catch_form( $catch_id, array() );

		$this->assertEquals( $before, Catches::get( $catch_id )->gear, 'A swapped part stays, and retired gear stays on the catch.' );
	}

	public function test_emptying_the_combo_empties_its_parts_but_a_part_typed_stays(): void {
		$this->sign_in_as( 'editor' );
		$combo    = $this->combo_4();
		$catch_id = $this->catch_at( '2026-06-14', array( 'combo' => $combo['combo'] ) );

		$this->submit_catch_form(
			$catch_id,
			array(
				'creel_gear[combo]' => '',
				'creel_gear[rod]'   => 'Ice Rod',
			)
		);

		$gear = Catches::get( $catch_id )->gear;
		$this->assertSame( 0, $gear->combo );
		$this->assertSame( 'Ice Rod', Gear::get( $gear->rod )->name );
		$this->assertSame( array( 0, 0, 0 ), array( $gear->reel, $gear->main_line, $gear->leader ) );
	}

	public function test_a_catch_added_from_its_session_starts_with_the_previous_catchs_gear(): void {
		$this->sign_in_as( 'editor' );
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$previous   = $this->catch_at(
			'2026-06-14',
			array(
				'session' => $session_id,
				'combo'   => $this->combo_4()['combo'],
				'leader'  => $this->gear( '20 lb Fluoro Leader', 'line' ),
				'bait'    => $this->gear( 'Glow Grub', 'bait' ),
				'tackle'  => array( $this->gear( '1/4 oz Jig Head', 'tackle' ) ),
			)
		);

		// As the session's Add a catch link opens post-new.php.
		$_GET['creel_session'] = (string) $session_id;
		$catch_id              = get_default_post_to_edit( Catches::POST_TYPE, true )->ID;
		$form                  = $this->form_fields( $this->gear_box( $catch_id ) );
		unset( $_GET['creel_session'] );

		$this->assertSame( 'Combo 4', $form['creel_gear[combo]'] );
		$this->assertSame( '20 lb Fluoro Leader', $form['creel_gear[leader]'], 'A part swapped on the previous catch carries on.' );
		$this->assertSame( 'Glow Grub', $form['creel_gear[bait]'] );
		$this->assertSame( '1/4 oz Jig Head', $form['creel_gear[tackle][0]'] );

		// The browser sends the form as it was drawn.
		$this->submit_catch_form( $catch_id, $form );
		$this->assertEquals( Catches::get( $previous )->gear, Catches::get( $catch_id )->gear );
	}

	public function test_gear_emptied_on_a_catch_added_from_its_session_stays_empty(): void {
		$this->sign_in_as( 'editor' );
		$combo      = $this->combo_4();
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$this->catch_at(
			'2026-06-14',
			array(
				'session' => $session_id,
				'combo'   => $combo['combo'],
				'leader'  => 0,
				'bait'    => $this->gear( 'Glow Grub', 'bait' ),
				'tackle'  => array( $this->gear( '1/4 oz Jig Head', 'tackle' ) ),
			)
		);
		$_GET['creel_session'] = (string) $session_id;
		$catch_id              = get_default_post_to_edit( Catches::POST_TYPE, true )->ID;
		$form                  = $this->form_fields( $this->gear_box( $catch_id ) );
		$all_emptied           = get_default_post_to_edit( Catches::POST_TYPE, true )->ID;
		$all_form              = $this->form_fields( $this->gear_box( $all_emptied ) );
		unset( $_GET['creel_session'] );

		$this->submit_catch_form(
			$catch_id,
			array(
				'creel_gear[reel]'      => '',
				'creel_gear[bait]'      => '',
				'creel_gear[tackle][0]' => '',
			) + $form
		);

		$gear = Catches::get( $catch_id )->gear;
		$this->assertSame( $combo['combo'], $gear->combo );
		$this->assertSame(
			array_replace(
				$combo['parts'],
				array(
					'reel'   => 0,
					'leader' => 0,
				)
			),
			$gear->parts(),
			'Neither the reel emptied nor the leader the previous catch went without comes back from the combo.'
		);
		$this->assertSame( 0, $gear->bait, 'The bait emptied doesn\'t come back from the previous catch.' );
		$this->assertSame( array(), $gear->tackle );

		$emptied = array();
		foreach ( $all_form as $name => $value ) {
			$emptied[ $name ] = str_starts_with( $name, 'creel_gear[' ) && 'creel_gear[shown]' !== $name ? '' : $value;
		}
		$this->submit_catch_form( $all_emptied, $emptied );
		$this->assertTrue( Catches::get( $all_emptied )->gear->is_empty(), 'A box emptied by hand is saved empty.' );
	}

	public function test_with_the_boxs_script_the_box_is_saved_as_it_shows(): void {
		$this->sign_in_as( 'editor' );
		$combo      = $this->combo_4();
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$this->catch_at(
			'2026-06-14',
			array(
				'session'    => $session_id,
				'local_time' => '07:45',
				'combo'      => $combo['combo'],
				'bait'       => $this->gear( 'Paddle Shad', 'bait' ),
			)
		);
		$catch_id = $this->catch_at(
			'2026-06-14',
			array(
				'session'    => $session_id,
				'local_time' => '09:10',
				'bait'       => $this->gear( 'Ned Rig Worm', 'bait' ),
			)
		);

		// The script filled in Combo 4's parts and its latest catch's bait; the angler emptied the reel and kept their bait.
		$this->submit_catch_form(
			$catch_id,
			array(
				'creel_gear[script]'    => '1',
				'creel_gear[combo]'     => 'Combo 4',
				'creel_gear[rod]'       => 'Tidecaster Rod',
				'creel_gear[reel]'      => '',
				'creel_gear[main_line]' => '20 lb Braid',
				'creel_gear[leader]'    => '12 lb Fluoro Leader',
			)
		);

		$gear = Catches::get( $catch_id )->gear;
		$this->assertSame( array_replace( $combo['parts'], array( 'reel' => 0 ) ), $gear->parts() );
		$this->assertSame( 'Ned Rig Worm', Gear::get( $gear->bait )->name );
	}

	public function test_a_new_catch_whose_session_is_picked_takes_the_previous_catchs_gear_if_its_box_is_left_empty(): void {
		$this->sign_in_as( 'editor' );
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$previous   = $this->catch_at(
			'2026-06-14',
			array(
				'session' => $session_id,
				'combo'   => $this->combo_4()['combo'],
				'bait'    => $this->gear( 'Glow Grub', 'bait' ),
			)
		);

		$empty = get_default_post_to_edit( Catches::POST_TYPE, true )->ID;
		$this->submit_catch_form( $empty, array( 'creel_session' => (string) $session_id ) );
		$this->assertEquals( Catches::get( $previous )->gear, Catches::get( $empty )->gear );

		$typed = get_default_post_to_edit( Catches::POST_TYPE, true )->ID;
		$this->submit_catch_form(
			$typed,
			array(
				'creel_session'    => (string) $session_id,
				'creel_gear[bait]' => 'Nightcrawler',
			)
		);
		$this->assertSame( 0, Catches::get( $typed )->gear->combo, 'Gear typed in is all the catch gets.' );

		$later = $this->catch_at( '2026-06-14' );
		$this->submit_catch_form( $later, array( 'creel_session' => (string) $session_id ) );
		$this->assertTrue( Catches::get( $later )->gear->is_empty(), 'Only a new catch starts with the previous catch\'s gear.' );
	}

	public function test_switching_to_a_combo_used_earlier_in_the_session_brings_back_its_latest_catchs_gear(): void {
		$this->sign_in_as( 'editor' );
		$combo_4    = $this->combo_4();
		$combo_2    = $this->gear( 'Combo 2', 'combo', array( 'rod' => $this->gear( 'Finesse Rod', 'rod' ) ) );
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$on_4       = $this->catch_at(
			'2026-06-14',
			array(
				'session'    => $session_id,
				'local_time' => '07:45',
				'combo'      => $combo_4['combo'],
				'leader'     => $this->gear( '20 lb Fluoro Leader', 'line' ),
				'bait'       => $this->gear( 'Paddle Shad', 'bait' ),
				'tackle'     => array( $this->gear( '3/8 oz Jig Head', 'tackle' ) ),
			)
		);
		$switching  = $this->catch_at(
			'2026-06-14',
			array(
				'session'    => $session_id,
				'local_time' => '09:10',
				'combo'      => $combo_2,
				'bait'       => $this->gear( 'Ned Rig Worm', 'bait' ),
			)
		);

		$this->submit_catch_form( $switching, array( 'creel_gear[combo]' => 'Combo 4' ) );
		$this->assertEquals( Catches::get( $on_4 )->gear, Catches::get( $switching )->gear, 'Combo 4 comes back rigged as on its latest catch.' );

		$this->submit_catch_form(
			$switching,
			array(
				'creel_gear[combo]' => 'Combo 2',
				'creel_gear[bait]'  => 'Glow Grub',
			)
		);
		$gear = Catches::get( $switching )->gear;
		$this->assertSame( $combo_2, $gear->combo );
		$this->assertSame( 'Glow Grub', Gear::get( $gear->bait )->name, 'What\'s typed over wins.' );
	}

	public function test_the_catch_list_offers_to_set_each_current_combo_bait_and_tackle_item_in_bulk(): void {
		$this->sign_in_as( 'editor' );
		$combo  = $this->gear( 'Combo 4', 'combo' );
		$old    = $this->gear( 'Combo 1', 'combo', array( 'retired' => true ) );
		$bait   = $this->gear( 'Glow Grub', 'bait' );
		$tackle = $this->gear( '1/4 oz Jig Head', 'tackle' );
		$rod    = $this->gear( 'Tidecaster Rod', 'rod' );
		$this->catch_at( '2026-06-14' );

		$offered = $this->bulk_actions( $this->catch_list() );

		$this->assertSame( array( 'creel_set_combo-' . $combo => 'Combo 4' ), $offered['Set combo'] ?? null, 'Retired gear is left out.' );
		$this->assertSame( array( 'creel_set_bait-' . $bait => 'Glow Grub' ), $offered['Set bait'] ?? null );
		$this->assertSame( array( 'creel_set_tackle-' . $tackle => '1/4 oz Jig Head' ), $offered['Set terminal tackle'] ?? null );
		$this->assertArrayNotHasKey( 'creel_set_combo-' . $old, $offered[''] );
		$this->assertArrayNotHasKey( 'creel_set_rod-' . $rod, $offered[''], 'Parts are set with their combo.' );

		wp_get_current_user()->add_cap( 'creel_edit_catches', false );
		$this->assertStringNotContainsString( 'creel_set_', $this->catch_list(), 'Only those who may edit catches set their gear.' );
	}

	public function test_setting_a_combo_in_bulk_copies_its_parts_onto_the_catches_ticked_and_leaves_the_rest_of_their_gear(): void {
		$this->sign_in_as( 'editor' );
		$combo   = $this->combo_4();
		$bait    = $this->gear( 'Glow Grub', 'bait' );
		$tackle  = $this->gear( '1/4 oz Jig Head', 'tackle' );
		$ticked  = array(
			$this->catch_at( '2026-06-14', array( 'bait' => $bait ) ),
			$this->catch_at(
				'2026-06-15',
				array(
					'combo'  => $this->gear( 'Combo 2', 'combo', array( 'rod' => $this->gear( 'Finesse Rod', 'rod' ) ) ),
					'tackle' => array( $tackle ),
				)
			),
		);
		$left    = $this->catch_at( '2026-06-16' );
		$trashed = $this->catch_at( '2026-06-17' );
		wp_trash_post( $trashed );

		$back_to = $this->bulk_action( 'creel_set_combo-' . $combo['combo'], array( ...$ticked, $trashed ) );

		foreach ( $ticked as $catch_id ) {
			$gear = Catches::get( $catch_id )->gear;
			$this->assertSame( $combo['combo'], $gear->combo );
			$this->assertSame( $combo['parts'], $gear->parts() );
		}
		$this->assertSame( $bait, Catches::get( $ticked[0] )->gear->bait, 'Setting the combo leaves the bait.' );
		$this->assertSame( array( $tackle ), Catches::get( $ticked[1] )->gear->tackle, 'Setting the combo leaves the tackle.' );
		$this->assertTrue( Catches::get( $left )->gear->is_empty() );
		$this->assertTrue( Catches::get( $trashed )->gear->is_empty(), 'A catch in the Trash is left alone.' );
		$this->assertStringContainsString( 'Combo 4 set as the combo of 2 catches.', $this->catch_list_notices( $back_to ) );
	}

	public function test_setting_a_bait_or_tackle_in_bulk_replaces_only_that_field(): void {
		$this->sign_in_as( 'editor' );
		$combo    = $this->combo_4()['combo'];
		$jig      = $this->gear( '1/4 oz Jig Head', 'tackle' );
		$catch_id = $this->catch_at(
			'2026-06-14',
			array(
				'combo'  => $combo,
				'bait'   => $this->gear( 'Glow Grub', 'bait' ),
				'tackle' => array( $jig, $this->gear( 'Barrel Swivel', 'tackle' ) ),
			)
		);
		$paddle   = $this->gear( 'Paddle Shad', 'bait' );
		$sinker   = $this->gear( 'Split Shot', 'tackle' );

		$back_to = $this->bulk_action( 'creel_set_bait-' . $paddle, array( $catch_id ) );
		$this->assertSame( $paddle, Catches::get( $catch_id )->gear->bait );
		$this->assertCount( 2, Catches::get( $catch_id )->gear->tackle );
		$this->assertStringContainsString( 'Paddle Shad set as the bait of 1 catch.', $this->catch_list_notices( $back_to ) );

		$back_to = $this->bulk_action( 'creel_set_tackle-' . $sinker, array( $catch_id ) );
		$gear    = Catches::get( $catch_id )->gear;
		$this->assertSame( array( $sinker ), $gear->tackle, 'The tackle picked becomes the catch\'s only tackle.' );
		$this->assertSame( $paddle, $gear->bait );
		$this->assertSame( $combo, $gear->combo );
		$this->assertStringContainsString( 'Split Shot set as the terminal tackle of 1 catch.', $this->catch_list_notices( $back_to ) );
	}

	public function test_gear_not_of_the_actions_kind_is_never_set_in_bulk(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = $this->catch_at( '2026-06-14' );

		$back_to = $this->bulk_action( 'creel_set_combo-' . $this->gear( 'Glow Grub', 'bait' ), array( $catch_id ) );

		$this->assertTrue( Catches::get( $catch_id )->gear->is_empty() );
		$this->assertStringContainsString( 'No gear was set: that item is no longer in your gear.', $this->catch_list_notices( $back_to ) );
	}

	public function test_only_those_who_may_edit_catches_set_their_gear_in_bulk(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = $this->catch_at( '2026-06-14' );
		$combo    = $this->combo_4()['combo'];
		wp_get_current_user()->add_cap( 'creel_edit_catches', false );

		$this->expectException( WPDieException::class );
		$this->bulk_action( 'creel_set_combo-' . $combo, array( $catch_id ) );
	}

	/**
	 * The bulk actions a list offers, in their groups.
	 *
	 * @param string $html The list's HTML.
	 * @return array<string, array<string, string>> The actions' labels by value, by the label of
	 *                                              their group, '' for those in none.
	 */
	private function bulk_actions( string $html ): array {
		$tags    = new WP_HTML_Tag_Processor( $html );
		$offered = array();
		$group   = null;
		while ( $tags->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$tag = $tags->get_tag();
			if ( 'SELECT' === $tag ) {
				$group = ! $tags->is_tag_closer() && 'action' === $tags->get_attribute( 'name' ) ? '' : null;
			} elseif ( null === $group ) {
				continue;
			} elseif ( 'OPTGROUP' === $tag ) {
				$group = $tags->is_tag_closer() ? '' : (string) $tags->get_attribute( 'label' );
			} elseif ( 'OPTION' === $tag && ! $tags->is_tag_closer() ) {
				$value = (string) $tags->get_attribute( 'value' );
				$tags->next_token();
				$offered[ $group ][ $value ] = html_entity_decode( $tags->get_modifiable_text() );
			}
		}

		return $offered;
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
	 * Adds a draft catch of a walleye.
	 *
	 * @param string               $local_date Its date.
	 * @param array<string, mixed> $fields     More of its fields.
	 * @return int The catch's ID.
	 */
	private function catch_at( string $local_date, array $fields = array() ): int {
		$catch_id = Catches::create(
			$fields + array(
				'species'    => 'Walleye',
				'local_date' => $local_date,
			)
		);
		$this->assertIsInt( $catch_id );

		return $catch_id;
	}

	/**
	 * A catch's edit screen's boxes, the Gear box among them.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return string The boxes' HTML.
	 */
	private function gear_box( int $catch_id ): string {
		$boxes = $this->catch_edit_screen_boxes( $catch_id );
		$this->assertStringContainsString( 'id="creel-catch-gear"', $boxes, 'The edit screen should have a Gear box.' );

		return $boxes;
	}

	/**
	 * The gear a field offers as the angler types: the names in its list.
	 *
	 * @param string $html  The box's HTML.
	 * @param string $field The field's name.
	 * @return string[] The names, in order.
	 */
	private function offered( string $html, string $field ): array {
		$tags  = new WP_HTML_Tag_Processor( $html );
		$lists = array();
		$list  = null;
		$wants = null;
		while ( $tags->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			if ( 'DATALIST' === $tags->get_tag() ) {
				$list = $tags->is_tag_closer() ? null : $tags->get_attribute( 'id' );
			} elseif ( $tags->is_tag_closer() ) {
				continue;
			} elseif ( 'INPUT' === $tags->get_tag() && $field === $tags->get_attribute( 'name' ) ) {
				$wants = $tags->get_attribute( 'list' );
			} elseif ( 'OPTION' === $tags->get_tag() && $list ) {
				$lists[ $list ][] = (string) $tags->get_attribute( 'value' );
			}
		}
		$this->assertIsString( $wants, "The box should have a {$field} field with a list." );

		return $lists[ $wants ] ?? array();
	}
}
