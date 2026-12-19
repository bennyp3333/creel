<?php
/**
 * Tests for the gear editor's screen.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Gear;
use Creel\Starting_Content;

/**
 * Add New and Edit for a gear item open creel's editor in place of WordPress's edit screen, at
 * WordPress's own addresses, and tell it what it needs: the item, the headings, where All Gear, Add
 * Gear Item and the Gear page are, the kinds with their icons, the types, the gear a combo's parts
 * are picked from, and the shops linked to before.
 */
final class Gear_Editor_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->sign_in_as( 'editor' );
	}

	public function test_a_new_gear_item_opens_the_editor_with_what_it_needs(): void {
		$this->gear(
			'Glow Grub',
			array(
				'kind' => 'bait',
				'type' => 'Glow plastic',
			)
		);
		$gear_id = get_default_post_to_edit( Gear::POST_TYPE, true )->ID;

		$settings = $this->gear_editor_settings( $gear_id );

		$this->assertSame( $gear_id, $settings['gear'] );
		$this->assertSame( 'Add Gear Item', $settings['heading'] );
		$this->assertSame( 'Edit Gear Item', $settings['editHeading'], 'Once saved, it should be under Edit Gear Item, as at its Edit address.' );
		$this->assertSame( admin_url( 'edit.php?post_type=creel_gear' ), $settings['listUrl'] );
		$this->assertSame( admin_url( 'post-new.php?post_type=creel_gear' ), $settings['addNewUrl'] );
		$this->assertSame(
			array(
				array( 'combo', 'Combo' ),
				array( 'rod', 'Rod' ),
				array( 'reel', 'Reel' ),
				array( 'line', 'Line' ),
				array( 'bait', 'Bait' ),
				array( 'tackle', 'Terminal tackle' ),
				array( 'other', 'Other' ),
			),
			array_map( static fn( array $kind ): array => array( $kind['kind'], $kind['label'] ), $settings['kinds'] ),
			'The seven kinds, in order.'
		);
		foreach ( $settings['kinds'] as $kind ) {
			$this->assertStringContainsString( 'creel-icon-' . $kind['kind'], $kind['icon'], "{$kind['label']}'s tile should show creel's icon." );
		}
		$this->assertContains( 'Glow plastic', $settings['types']['bait'] );
		$this->assertNotContains( 'Glow plastic', $settings['types']['tackle'] );
	}

	public function test_working_out_a_gear_items_edit_screen_prints_nothing(): void {
		$gear_id = $this->gear( 'Glow Grub' );

		// As wp-admin/admin.php does on post.php, before the page starts: WP_Screen asks whether
		// the editor is replaced, to know whether it's the block editor.
		$_GET['post']           = (string) $gear_id;
		$GLOBALS['hook_suffix'] = 'post.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As wp-admin/admin.php sets it.
		ob_start();
		$screen  = WP_Screen::get();
		$printed = ob_get_clean();
		unset( $_GET['post'], $GLOBALS['hook_suffix'] );

		$this->assertSame( '', $printed, 'The editor should be drawn once, where post.php asks for it.' );
		$this->assertSame( 'post', $screen->base );
		$this->assertFalse( $screen->is_block_editor() );
		$this->assertTrue( apply_filters( 'replace_editor', false, get_post( $gear_id ) ), 'creel\'s editor should take the place of WordPress\'s.' );
		$this->assertSame( 'Edit Gear Item', $this->gear_editor_settings( $gear_id )['heading'] );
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

		$parts = $this->parts_offered( $combo );

		$this->assertSame( array( 'rod', 'reel', 'main_line', 'leader' ), array_keys( $parts ) );
		$this->assertSame( array( 'Rod', 'Reel', 'Main line', 'Leader' ), array_column( $parts, 'label' ) );
		$this->assertSame( array( $rod => 'Tidecaster Rod' ), $parts['rod']['options'], 'Retired gear leaves the pick lists.' );
		$this->assertSame( array( $reel => 'Seawind 2500 Reel' ), $parts['reel']['options'] );
		$this->assertSame( array( $fluoro, $braid ), array_keys( $parts['main_line']['options'] ), 'In natural order: 8 lb before 10 lb.' );
		$this->assertSame( array( $fluoro, $braid ), array_keys( $parts['leader']['options'] ) );

		// A part retired since it was picked stays picked, and is still offered.
		$this->assertTrue( Gear::update( $combo, array( 'rod' => $old_rod ) ) );
		$this->assertSame(
			array(
				$rod     => 'Tidecaster Rod',
				$old_rod => 'Old Rod (retired)',
			),
			$this->parts_offered( $combo )['rod']['options']
		);
	}

	public function test_shop_names_used_before_are_offered_with_whether_their_last_link_was_an_affiliate_link(): void {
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
		$new = get_default_post_to_edit( Gear::POST_TYPE, true )->ID;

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
			$this->gear_editor_settings( $new )['shops']
		);
	}

	public function test_view_on_the_gear_page_goes_to_the_gear_page_while_there_is_one(): void {
		$this->activate_fresh_journal();
		$gear_id = $this->gear( 'Glow Grub' );

		$this->assertSame( get_permalink( Starting_Content::gear_page() ), $this->gear_editor_settings( $gear_id )['gearPageUrl'] );

		wp_delete_post( Starting_Content::gear_page(), true );
		$this->assertSame( '', $this->gear_editor_settings( $gear_id )['gearPageUrl'], 'With no Gear page, there\'s nowhere to view it.' );
	}

	/**
	 * The parts the gear editor offers for a combo, by part: each label, and its options as names
	 * by ID, in order.
	 *
	 * @param int $gear_id The item.
	 * @return array<string, array{label: string, options: array<int, string>}>
	 */
	private function parts_offered( int $gear_id ): array {
		$offered = array();
		foreach ( $this->gear_editor_settings( $gear_id )['parts'] as $part ) {
			$offered[ $part['part'] ] = array(
				'label'   => $part['label'],
				'options' => array_column( $part['options'], 'name', 'id' ),
			);
		}

		return $offered;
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
}
