<?php
/**
 * Catch_Gear_Bulk_Test: setting catches' gear in bulk from the catch list.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Gear;

/**
 * The catch list's Set combo, Set bait and Set terminal tackle bulk actions, each a group of the
 * angler's current gear of its kind. A combo set brings its parts; a bait or tackle set replaces
 * only that field.
 */
final class Catch_Gear_Bulk_Test extends Journal_Test_Case {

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
		$this->assertStringContainsString( 'Combo 4 set as the combo of 2 catches.', $this->list_notices( $back_to ) );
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
		$this->assertStringContainsString( 'Paddle Shad set as the bait of 1 catch.', $this->list_notices( $back_to ) );

		$back_to = $this->bulk_action( 'creel_set_tackle-' . $sinker, array( $catch_id ) );
		$gear    = Catches::get( $catch_id )->gear;
		$this->assertSame( array( $sinker ), $gear->tackle, 'The tackle picked becomes the catch\'s only tackle.' );
		$this->assertSame( $paddle, $gear->bait );
		$this->assertSame( $combo, $gear->combo );
		$this->assertStringContainsString( 'Split Shot set as the terminal tackle of 1 catch.', $this->list_notices( $back_to ) );
	}

	public function test_baits_and_tackle_of_the_same_name_are_told_apart_by_their_gear_notes(): void {
		$this->sign_in_as( 'editor' );
		$pumpkin = $this->gear( 'Sample Craw 2.5"', 'bait', array( 'note' => "Color: Green Pumpkin\n\n  Scented \n" ) );
		$mudbug  = $this->gear( 'Sample Craw 2.5"', 'bait', array( 'note' => 'Color: Mudbug' ) );
		wp_update_post(
			array(
				'ID'            => $pumpkin,
				'post_date'     => '2020-01-01 08:00:00',
				'post_date_gmt' => '2020-01-01 08:00:00',
				'edit_date'     => true,
			)
		);
		$hook     = $this->gear( 'Sample Hook', 'tackle', array( 'note' => 'Size: 1/0 <wide gap> & up' ) );
		$combo    = $this->gear( 'Combo 4', 'combo', array( 'note' => "7' medium\nFast action" ) );
		$catch_id = $this->catch_at( '2026-06-14' );

		$offered = $this->bulk_actions( $this->catch_list() );

		$this->assertSame(
			array(
				'creel_set_bait-' . $pumpkin => 'Sample Craw 2.5" - Color: Green Pumpkin, Scented',
				'creel_set_bait-' . $mudbug  => 'Sample Craw 2.5" - Color: Mudbug',
			),
			$offered['Set bait'] ?? null,
			'Baits of the same name are listed by their notes.'
		);
		$this->assertSame( array( 'creel_set_tackle-' . $hook => 'Sample Hook - Size: 1/0 <wide gap> & up' ), $offered['Set terminal tackle'] ?? null );
		$this->assertSame( array( 'creel_set_combo-' . $combo => 'Combo 4' ), $offered['Set combo'] ?? null, 'A combo\'s note can be a whole spec sheet.' );

		$notice = fn( string $action ): string => html_entity_decode( $this->list_notices( $this->bulk_action( $action, array( $catch_id ) ) ), ENT_QUOTES );
		$this->assertStringContainsString( 'Sample Craw 2.5" - Color: Mudbug set as the bait of 1 catch.', $notice( 'creel_set_bait-' . $mudbug ) );
		$this->assertStringContainsString( 'Sample Hook - Size: 1/0 <wide gap> & up set as the terminal tackle of 1 catch.', $notice( 'creel_set_tackle-' . $hook ) );
	}

	public function test_gear_not_of_the_actions_kind_is_never_set_in_bulk(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = $this->catch_at( '2026-06-14' );

		$back_to = $this->bulk_action( 'creel_set_combo-' . $this->gear( 'Glow Grub', 'bait' ), array( $catch_id ) );

		$this->assertTrue( Catches::get( $catch_id )->gear->is_empty() );
		$this->assertStringContainsString( 'No gear was set: that item is no longer in your gear.', $this->list_notices( $back_to ) );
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
}
