<?php
/**
 * Tests for the gear catalog: its items, kinds, types, combos and shop links.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Gear;
use Creel\Shop_Link;

/**
 * The angler's gear catalog: products they fish with, in fixed kinds, each with a name, a photo, a
 * note and shop links, kept in wp-admin only.
 */
final class Gear_Catalog_Test extends Journal_Test_Case {

	public function test_a_gear_item_has_a_name_a_kind_a_note_and_shop_links_in_order(): void {
		$gear_id = Gear::create(
			array(
				'name'       => 'Tidecaster 7\' Medium Spinning Rod',
				'kind'       => 'rod',
				'note'       => "Light tip, plenty of backbone.\nMy jig rod.",
				'shop_links' => array(
					array(
						'shop'      => 'Amazon',
						'address'   => 'https://www.amazon.com/dp/B0FAKE0001?tag=creel-20&th=1',
						'affiliate' => true,
					),
					array(
						'shop'      => 'Bass Pro Shops',
						'address'   => 'https://www.basspro.com/p/tidecaster-rod',
						'affiliate' => false,
					),
				),
			)
		);
		$this->assertIsInt( $gear_id );

		$gear = Gear::get( $gear_id );
		$this->assertSame( 'Tidecaster 7\' Medium Spinning Rod', $gear->name );
		$this->assertSame( 'rod', $gear->kind );
		$this->assertSame( "Light tip, plenty of backbone.\nMy jig rod.", $gear->note );
		$this->assertEquals(
			array(
				new Shop_Link( 'Amazon', 'https://www.amazon.com/dp/B0FAKE0001?tag=creel-20&th=1', true ),
				new Shop_Link( 'Bass Pro Shops', 'https://www.basspro.com/p/tidecaster-rod', false ),
			),
			$gear->shop_links
		);
		$this->assertFalse( $gear->retired );
		$this->assertSame( 0, $gear->photo );
	}

	public function test_kinds_are_fixed(): void {
		$refused = Gear::create(
			array(
				'name' => 'Landing net',
				'kind' => 'net',
			)
		);

		$this->assertWPError( $refused );
		$this->assertSame( 'other', Gear::get( $this->gear( 'Landing net' ) )->kind, 'A net is other gear.' );
	}

	public function test_a_bait_has_a_bait_type_and_typing_a_new_type_adds_it(): void {
		$grub  = $this->gear(
			'Glow Grub',
			array(
				'kind' => 'bait',
				'type' => 'Soft plastic',
			)
		);
		$spoon = $this->gear(
			'Silver Spoon',
			array(
				'kind' => 'bait',
				'type' => 'Spoon',
			)
		);
		$hook  = $this->gear(
			'Octopus hook',
			array(
				'kind' => 'tackle',
				'type' => 'hook',
			)
		);

		$this->assertSame( 'Soft plastic', Gear::get( $grub )->type->name );
		$this->assertSame( Gear::BAIT_TYPE, Gear::get( $spoon )->type->taxonomy );
		$this->assertSame( 'Spoon', Gear::get( $spoon )->type->name, 'Typing a new type adds it.' );
		$this->assertSame( Gear::TACKLE_TYPE, Gear::get( $hook )->type->taxonomy );
		$this->assertSame(
			1,
			(int) wp_count_terms(
				array(
					'taxonomy'   => Gear::BAIT_TYPE,
					'name'       => 'Spoon',
					'hide_empty' => false,
				)
			)
		);

		$this->assertTrue( Gear::update( $spoon, array( 'type' => 'spoon' ) ) );
		$this->assertSame(
			1,
			(int) wp_count_terms(
				array(
					'taxonomy'   => Gear::BAIT_TYPE,
					'hide_empty' => false,
					'search'     => 'spoon',
				)
			),
			'The same type in another case is the same type.'
		);
	}

	public function test_a_fresh_journal_starts_with_generic_bait_and_tackle_types_once(): void {
		$this->activate_fresh_journal();

		$this->assertSame( array( 'Hard bait', 'Natural bait', 'Soft plastic' ), $this->type_names( Gear::BAIT_TYPE ) );
		$this->assertSame( array( 'Hook', 'Jig head', 'Sinker', 'Snap', 'Swivel' ), $this->type_names( Gear::TACKLE_TYPE ) );

		// The angler's own changes stay: a type they delete isn't brought back.
		wp_delete_term( get_term_by( 'name', 'Snap', Gear::TACKLE_TYPE )->term_id, Gear::TACKLE_TYPE );
		do_action( 'activate_' . plugin_basename( CREEL_FILE ), false );
		$this->assertSame( array( 'Hook', 'Jig head', 'Sinker', 'Swivel' ), $this->type_names( Gear::TACKLE_TYPE ) );
	}

	public function test_only_baits_and_tackle_have_a_type_and_a_new_kind_leaves_the_old_one_behind(): void {
		$this->assertWPError(
			Gear::create(
				array(
					'name' => 'Tidecaster Rod',
					'kind' => 'rod',
					'type' => 'Soft plastic',
				)
			)
		);

		$jig = $this->gear(
			'Ned rig jig head',
			array(
				'kind' => 'bait',
				'type' => 'Soft plastic',
			)
		);
		$this->assertTrue( Gear::update( $jig, array( 'kind' => 'tackle' ) ) );

		$this->assertNull( Gear::get( $jig )->type, 'A bait type stays with baits.' );
		$this->assertSame( array(), wp_get_object_terms( $jig, Gear::BAIT_TYPE ) );
	}

	public function test_a_combo_is_a_name_plus_any_of_a_rod_reel_main_line_and_leader_of_those_kinds(): void {
		$rod    = $this->gear( 'Tidecaster Rod', array( 'kind' => 'rod' ) );
		$reel   = $this->gear( 'Seawind 2500 Reel', array( 'kind' => 'reel' ) );
		$braid  = $this->gear( '10 lb braid', array( 'kind' => 'line' ) );
		$leader = $this->gear( '8 lb fluorocarbon', array( 'kind' => 'line' ) );

		$combo = $this->gear(
			'Combo 4',
			array(
				'kind'      => 'combo',
				'rod'       => $rod,
				'reel'      => $reel,
				'main_line' => $braid,
				'leader'    => $leader,
			)
		);
		$this->assertSame(
			array(
				'rod'       => $rod,
				'reel'      => $reel,
				'main_line' => $braid,
				'leader'    => $leader,
			),
			Gear::get( $combo )->parts()
		);

		// A combo needn't have every part.
		$this->assertTrue( Gear::update( $combo, array( 'leader' => 0 ) ) );
		$this->assertSame( 0, Gear::get( $combo )->leader );

		$this->assertWPError( Gear::update( $combo, array( 'rod' => $reel ) ), 'A rod is picked from rods.' );
		$this->assertWPError( Gear::update( $combo, array( 'main_line' => $rod ) ), 'A main line is picked from lines.' );
		$this->assertWPError( Gear::update( $reel, array( 'rod' => $rod ) ), 'Only a combo has parts.' );
		$this->assertSame( $rod, Gear::get( $combo )->rod );

		$this->assertTrue( Gear::update( $combo, array( 'kind' => 'other' ) ) );
		$this->assertSame( array_fill_keys( array( 'rod', 'reel', 'main_line', 'leader' ), 0 ), Gear::get( $combo )->parts(), 'Parts stay with combos.' );
	}

	public function test_a_part_changed_to_another_kind_leaves_its_combos(): void {
		$rod   = $this->gear( 'Tidecaster Rod', array( 'kind' => 'rod' ) );
		$combo = $this->gear(
			'Combo 4',
			array(
				'kind' => 'combo',
				'rod'  => $rod,
			)
		);

		$this->assertTrue( Gear::update( $rod, array( 'kind' => 'reel' ) ) );

		$this->assertSame( 0, Gear::get( $combo )->rod, 'A combo\'s rod is a rod.' );
		$this->assertTrue( Gear::update( $combo, array( 'reel' => $rod ) ), 'It can be picked as what it is now.' );
		$this->assertSame( $rod, Gear::get( $combo )->reel );
	}

	public function test_the_last_link_to_a_shop_is_the_one_given_last_whatever_was_changed_since(): void {
		$old  = $this->gear(
			'Tidecaster Rod',
			array(
				'shop_links' => array(
					array(
						'shop'      => 'Bass Pro Shops',
						'address'   => 'https://www.basspro.com/p/rod',
						'affiliate' => false,
					),
				),
			)
		);
		$reel = $this->gear(
			'Seawind Reel',
			array(
				'shop_links' => array(
					array(
						'shop'      => 'Bass Pro Shops',
						'address'   => 'https://www.basspro.com/p/reel',
						'affiliate' => true,
					),
				),
			)
		);

		// Given on different days, the reel's link last.
		foreach ( array(
			$old  => '2026-05-01 08:00:00',
			$reel => '2026-06-01 08:00:00',
		) as $gear_id => $day ) {
			$GLOBALS['wpdb']->update(
				$GLOBALS['wpdb']->posts,
				array(
					'post_modified'     => $day,
					'post_modified_gmt' => $day,
				),
				array( 'ID' => $gear_id )
			);
			clean_post_cache( $gear_id );
		}

		// Retiring the old item, renaming it and saving its links as they were give no link.
		$this->assertTrue( Gear::update( $old, array( 'retired' => true ) ) );
		$this->assertTrue( Gear::update( $old, array( 'name' => 'Tidecaster Rod (old)' ) ) );
		$this->assertTrue( Gear::update( $old, array( 'shop_links' => array_map( static fn( Shop_Link $link ): array => (array) $link, Gear::get( $old )->shop_links ) ) ) );

		$this->assertSame(
			array(
				array(
					'shop'      => 'Bass Pro Shops',
					'affiliate' => true,
				),
			),
			Gear::shops()
		);
	}

	public function test_a_shop_link_needs_a_web_address_and_is_named_after_its_site_without_a_shop_name(): void {
		$rod = $this->gear( 'Tidecaster Rod', array( 'kind' => 'rod' ) );

		foreach ( array( 'www.basspro.com/rod', 'javascript:alert(1)', 'ftp://files.example/rod', 'https://', 'https://shop.example/a rod' ) as $address ) {
			$this->assertWPError(
				Gear::update(
					$rod,
					array(
						'shop_links' => array(
							array(
								'shop'    => 'Bass Pro Shops',
								'address' => $address,
							),
						),
					)
				),
				$address
			);
		}
		$this->assertSame( array(), Gear::get( $rod )->shop_links );

		$this->assertTrue( Gear::update( $rod, array( 'shop_links' => array( array( 'address' => ' https://www.tackleshack.example/rods/tidecaster ' ) ) ) ) );
		$this->assertEquals( array( new Shop_Link( 'tackleshack.example', 'https://www.tackleshack.example/rods/tidecaster', false ) ), Gear::get( $rod )->shop_links );
	}

	public function test_gear_can_be_retired_and_brought_back(): void {
		$reel = $this->gear( 'Seawind 2500 Reel', array( 'kind' => 'reel' ) );

		$this->assertTrue( Gear::update( $reel, array( 'retired' => true ) ) );
		$this->assertTrue( Gear::get( $reel )->retired );

		$this->assertTrue( Gear::update( $reel, array( 'retired' => false ) ) );
		$this->assertFalse( Gear::get( $reel )->retired );
	}

	public function test_a_gear_photo_is_stripped_like_every_image(): void {
		$this->sign_in_as( 'administrator' );
		$grub = $this->gear( 'Glow Grub', array( 'kind' => 'bait' ) );

		$request = new WP_REST_Request( 'POST', '/wp/v2/media' );
		$request->set_header( 'Content-Type', 'image/jpeg' );
		$request->set_header( 'Content-Disposition', 'attachment; filename="glow-grub.jpg"' );
		$request->set_param( 'post', $grub );
		$request->set_body( Sample_Image::jpeg( 300, 200 )->taken( '2026:05:02 18:20:00' )->at( 12.3456, -45.6789 )->bytes() );
		$uploaded = rest_do_request( $request );
		$this->assertSame( 201, $uploaded->get_status() );
		$photo = $uploaded->get_data()['id'];

		$this->assertTrue( Gear::update( $grub, array( 'photo' => $photo ) ) );

		$this->assertSame( $photo, Gear::get( $grub )->photo );
		$exif = @exif_read_data( get_attached_file( $photo ), null, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- It warns about files without EXIF.
		$this->assertArrayNotHasKey( 'GPS', (array) $exif );

		$this->assertWPError( Gear::update( $grub, array( 'photo' => $grub ) ), 'A photo is an image.' );
		$this->assertTrue( Gear::update( $grub, array( 'photo' => 0 ) ) );
		$this->assertSame( 0, Gear::get( $grub )->photo );
	}

	public function test_gear_has_no_page_of_its_own(): void {
		$rod = $this->gear( 'Tidecaster Rod', array( 'kind' => 'rod' ) );

		foreach ( array(
			get_permalink( $rod ),
			home_url( '/?p=' . $rod ),
			home_url( '/?post_type=' . Gear::POST_TYPE . '&p=' . $rod ),
			home_url( '/?' . Gear::POST_TYPE . '=tidecaster-rod' ),
			home_url( '/?s=tidecaster' ),
		) as $address ) {
			$page = $this->request_page( $address );
			$this->assertStringNotContainsString( 'Tidecaster', $page['html'], "{$address} shows the rod." );
		}
	}

	public function test_gears_rest_routes_answer_only_gears_editors(): void {
		$this->gear(
			'Glow Grub',
			array(
				'kind' => 'bait',
				'type' => 'Soft plastic',
			)
		);

		foreach ( array( '/wp/v2/gear', '/wp/v2/bait-types', '/wp/v2/tackle-types' ) as $route ) {
			wp_set_current_user( 0 );
			$this->assertSame( 401, $this->rest( 'GET', $route )->get_status(), "{$route} for visitors" );

			$this->sign_in_as( 'author' );
			$this->assertSame( 403, $this->rest( 'GET', $route )->get_status(), "{$route} for an author" );

			$this->sign_in_as( 'editor' );
			$this->assertSame( 200, $this->rest( 'GET', $route )->get_status(), "{$route} for an editor" );
		}
	}

	/**
	 * The names of a type taxonomy's types, A to Z.
	 *
	 * @param string $taxonomy The taxonomy.
	 * @return string[]
	 */
	private function type_names( string $taxonomy ): array {
		return get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'fields'     => 'names',
				'orderby'    => 'name',
			)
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
}
