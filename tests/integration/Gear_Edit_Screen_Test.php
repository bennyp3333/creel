<?php
/**
 * Tests for a gear item's edit screen.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Gear;
use Creel\Shop_Link;

/**
 * A gear item is edited on WordPress's classic edit screen: its name as the title, its photo in
 * the Photo box, and creel's Kind, Note and Shop links boxes, with a Retired tick by Publish.
 */
final class Gear_Edit_Screen_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->sign_in_as( 'editor' );
	}

	public function test_gear_is_edited_on_the_classic_edit_screen_with_a_photo_box(): void {
		$this->assertFalse( use_block_editor_for_post_type( Gear::POST_TYPE ) );
		$this->assertTrue( post_type_supports( Gear::POST_TYPE, 'thumbnail' ) );
		$this->assertSame( 'Photo', get_post_type_object( Gear::POST_TYPE )->labels->featured_image );
	}

	public function test_the_form_saves_the_kind_type_note_and_shop_links(): void {
		$gear_id = $this->gear(
			'Glow Grub',
			array(
				'shop_links' => array(
					array(
						'shop'    => 'Amazon',
						'address' => 'https://www.amazon.com/dp/B0FAKE0002',
					),
				),
			)
		);

		$this->submit_edit_form(
			$gear_id,
			array(
				'creel_gear_kind'                => 'bait',
				'creel_bait_type'                => 'Glow plastic',
				'creel_gear_note'                => "Glows in murky water.\nRig it weedless.",
				// The first link's address emptied takes it away; the empty row added one.
				'creel_shop_links[0][address]'   => '',
				'creel_shop_links[1][shop]'      => 'Tackle Shack',
				'creel_shop_links[1][address]'   => 'https://www.tackleshack.example/grub?colour=glow&size=3%22',
				'creel_shop_links[1][affiliate]' => '1',
				'creel_retired'                  => '1',
			)
		);

		$gear = Gear::get( $gear_id );
		$this->assertSame( 'bait', $gear->kind );
		$this->assertSame( 'Glow plastic', $gear->type->name, 'Typing a new type adds it.' );
		$this->assertSame( "Glows in murky water.\nRig it weedless.", $gear->note );
		$this->assertEquals( array( new Shop_Link( 'Tackle Shack', 'https://www.tackleshack.example/grub?colour=glow&size=3%22', true ) ), $gear->shop_links );
		$this->assertTrue( $gear->retired );
	}

	public function test_saving_the_form_untouched_changes_nothing(): void {
		$rod     = $this->gear( 'Tidecaster Rod', array( 'kind' => 'rod' ) );
		$braid   = $this->gear( '10 lb Braid', array( 'kind' => 'line' ) );
		$gear_id = $this->gear(
			'Combo 4',
			array(
				'kind'       => 'combo',
				'rod'        => $rod,
				'main_line'  => $braid,
				'note'       => 'Rigged for jigging.',
				'shop_links' => array(
					array(
						'shop'      => 'Amazon',
						'address'   => 'https://amzn.to/3FakeCombo',
						'affiliate' => true,
					),
					array(
						'shop'    => 'Bass Pro Shops',
						'address' => 'https://www.basspro.com/p/combo',
					),
				),
			)
		);
		$grub    = $this->gear(
			'Glow Grub',
			array(
				'kind' => 'bait',
				'type' => 'Soft plastic',
			)
		);
		$before  = array( Gear::get( $gear_id ), Gear::get( $grub ) );

		$this->submit_edit_form( $gear_id, array() );
		$this->submit_edit_form( $grub, array() );

		$this->assertEquals( $before, array( Gear::get( $gear_id ), Gear::get( $grub ) ) );
	}

	public function test_a_combos_parts_are_picked_from_current_gear_of_their_kind(): void {
		$rod     = $this->gear( 'Tidecaster Rod', array( 'kind' => 'rod' ) );
		$old_rod = $this->gear(
			'Old Rod',
			array(
				'kind'    => 'rod',
				'retired' => true,
			)
		);
		$reel    = $this->gear( 'Seawind 2500 Reel', array( 'kind' => 'reel' ) );
		$braid   = $this->gear( '10 lb Braid', array( 'kind' => 'line' ) );
		$fluoro  = $this->gear( '8 lb Fluorocarbon', array( 'kind' => 'line' ) );
		$combo   = $this->gear( 'Combo 4', array( 'kind' => 'combo' ) );

		$boxes = $this->edit_screen_boxes( $combo );
		$this->assertSame( array( '', (string) $rod ), $this->options( $boxes, 'creel_rod' ), 'Retired gear leaves the pick lists.' );
		$this->assertSame( array( '', (string) $reel ), $this->options( $boxes, 'creel_reel' ) );
		$this->assertSame( array( '', (string) $fluoro, (string) $braid ), $this->options( $boxes, 'creel_main_line' ), 'In natural order: 8 lb before 10 lb.' );
		$this->assertSame( array( '', (string) $fluoro, (string) $braid ), $this->options( $boxes, 'creel_leader' ) );

		$this->submit_edit_form(
			$combo,
			array(
				'creel_rod'       => (string) $rod,
				'creel_reel'      => (string) $reel,
				'creel_main_line' => (string) $braid,
				'creel_leader'    => (string) $fluoro,
			)
		);
		$this->assertSame(
			array(
				'rod'       => $rod,
				'reel'      => $reel,
				'main_line' => $braid,
				'leader'    => $fluoro,
			),
			Gear::get( $combo )->parts()
		);

		// A part retired since it was picked stays picked, and is still offered.
		$this->assertTrue( Gear::update( $combo, array( 'rod' => $old_rod ) ) );
		$this->assertSame( array( '', (string) $rod, (string) $old_rod ), $this->options( $this->edit_screen_boxes( $combo ), 'creel_rod' ) );
		$this->submit_edit_form( $combo, array() );
		$this->assertSame( $old_rod, Gear::get( $combo )->rod );
	}

	public function test_shop_names_used_before_are_suggested_with_whether_their_last_link_was_an_affiliate_link(): void {
		$this->gear(
			'Tidecaster Rod',
			array(
				'shop_links' => array(
					array(
						'shop'      => 'Amazon',
						'address'   => 'https://amzn.to/3FakeRod',
						'affiliate' => true,
					),
					array(
						'shop'      => 'Bass Pro Shops',
						'address'   => 'https://www.basspro.com/p/rod',
						'affiliate' => true,
					),
				),
			)
		);
		// The last link to Bass Pro Shops wasn't ticked.
		$this->gear(
			'Seawind Reel',
			array(
				'shop_links' => array(
					array(
						'shop'    => 'bass pro shops',
						'address' => 'https://www.basspro.com/p/reel',
					),
				),
			)
		);
		$new = $this->gear( 'Glow Grub' );

		$boxes = $this->edit_screen_boxes( $new );

		preg_match_all( '#<option value="([^"]*)"#', $this->between( $boxes, '<datalist id="creel-shop-names">', '</datalist>' ), $suggested );
		$this->assertSame( array( 'Amazon', 'bass pro shops' ), $suggested[1] );
		preg_match( '#data-last-ticked="([^"]*)"#', $boxes, $memory );
		$this->assertSame(
			array(
				array(
					'shop'      => 'Amazon',
					'affiliate' => true,
				),
				array(
					'shop'      => 'bass pro shops',
					'affiliate' => false,
				),
			),
			json_decode( html_entity_decode( $memory[1] ), true )
		);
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
	 * The values a select offers, in order.
	 *
	 * @param string $html The form's HTML.
	 * @param string $name The select's name.
	 * @return string[]
	 */
	private function options( string $html, string $name ): array {
		preg_match( '#<select[^>]*name="' . preg_quote( $name, '#' ) . '"[^>]*>(.*?)</select>#s', $html, $select );
		$this->assertNotEmpty( $select, "The form should have a {$name} field." );
		preg_match_all( '#<option value="([^"]*)"#', $select[1], $values );

		return $values[1];
	}

	/**
	 * The part of some HTML between two markers.
	 *
	 * @param string $html  The HTML.
	 * @param string $start Where it starts.
	 * @param string $end   Where it ends.
	 */
	private function between( string $html, string $start, string $end ): string {
		$from = strpos( $html, $start );
		$this->assertNotFalse( $from, "The form should hold {$start}." );

		return substr( $html, $from, (int) strpos( $html, $end, $from ) - $from );
	}
}
