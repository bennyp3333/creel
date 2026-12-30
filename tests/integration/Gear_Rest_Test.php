<?php
/**
 * Tests for creel's fields on the gear route.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Gear;
use Creel\Shop_Link;

/**
 * The gear editor reads and saves a gear item through WordPress's gear route (/wp/v2/gear), with
 * creel's fields: its kind, a bait's or tackle's type, a combo's parts, its note, whether it's
 * retired and its shop links, written through the data layer; its photo as the featured image, and,
 * read only, the photo's picture and how many catches use the item. A gear item needs a name to be
 * published.
 */
final class Gear_Rest_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->sign_in_as( 'editor' );
	}

	public function test_the_route_saves_the_name_kind_type_note_and_shop_links(): void {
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

		$saved = $this->save(
			$gear_id,
			array(
				'title'      => '  Glow Grub, chartreuse ',
				'kind'       => 'bait',
				'type'       => 'Glow plastic',
				'note'       => "Glows in murky water.\nRig it weedless.",
				'shop_links' => array(
					array(
						'shop'      => 'Tackle Shack',
						'address'   => 'https://www.tackleshack.example/grub?colour=glow&size=3%22',
						'affiliate' => true,
					),
				),
			)
		);

		$gear = Gear::get( $gear_id );
		$this->assertSame( 'Glow Grub, chartreuse', $gear->name );
		$this->assertSame( 'bait', $gear->kind );
		$this->assertSame( 'Glow plastic', $gear->type->name, 'Typing a new type adds it.' );
		$this->assertSame( "Glows in murky water.\nRig it weedless.", $gear->note );
		$this->assertEquals( array( new Shop_Link( 'Tackle Shack', 'https://www.tackleshack.example/grub?colour=glow&size=3%22', true ) ), $gear->shop_links, 'The address should be kept exactly as pasted.' );

		$this->assertSame( 'Glow Grub, chartreuse', $saved['title']['raw'] );
		$this->assertSame( 'bait', $saved['kind'] );
		$this->assertSame( 'Glow plastic', $saved['type'] );
		$this->assertSame( "Glows in murky water.\nRig it weedless.", $saved['note'] );
		$this->assertSame(
			array(
				array(
					'shop'      => 'Tackle Shack',
					'address'   => 'https://www.tackleshack.example/grub?colour=glow&size=3%22',
					'affiliate' => true,
				),
			),
			$saved['shop_links']
		);
	}

	public function test_gear_is_retired_and_brought_back_through_the_route(): void {
		$gear_id = $this->gear( 'Glow Grub' );

		$this->assertTrue( $this->save( $gear_id, array( 'retired' => true ) )['retired'] );
		$this->assertTrue( Gear::get( $gear_id )->retired );

		$this->assertFalse( $this->save( $gear_id, array( 'retired' => false ) )['retired'] );
		$this->assertFalse( Gear::get( $gear_id )->retired );
	}

	public function test_a_combos_parts_are_saved_through_the_route_each_of_its_own_kind(): void {
		$rod    = $this->gear( 'Tidecaster Rod', array( 'kind' => 'rod' ) );
		$reel   = $this->gear( 'Seawind 2500 Reel', array( 'kind' => 'reel' ) );
		$braid  = $this->gear( '10 lb Braid', array( 'kind' => 'line' ) );
		$fluoro = $this->gear( '8 lb Fluorocarbon', array( 'kind' => 'line' ) );
		$combo  = get_default_post_to_edit( Gear::POST_TYPE, true )->ID;
		$parts  = array(
			'rod'       => $rod,
			'reel'      => $reel,
			'main_line' => $braid,
			'leader'    => $fluoro,
		);

		$saved = $this->save(
			$combo,
			array(
				'title'  => 'Combo 4',
				'kind'   => 'combo',
				'parts'  => $parts,
				'status' => 'draft',
			)
		);

		$this->assertSame( $parts, $saved['parts'] );
		$this->assertSame( $parts, Gear::get( $combo )->parts() );

		$refused = $this->rest( 'POST', "/wp/v2/gear/{$combo}", array( 'parts' => array( 'reel' => $rod ) ) );
		$this->assertSame( 400, $refused->get_status(), 'A combo\'s reel is a reel.' );
		$this->assertSame( $reel, Gear::get( $combo )->reel );

		$refused = $this->rest( 'POST', "/wp/v2/gear/{$rod}", array( 'type' => 'Soft plastic' ) );
		$this->assertSame( 400, $refused->get_status(), 'Only baits and terminal tackle have a type.' );
	}

	public function test_a_save_sending_some_fields_keeps_the_others(): void {
		$rod     = $this->gear( 'Tidecaster Rod', array( 'kind' => 'rod' ) );
		$gear_id = $this->gear(
			'Combo 4',
			array(
				'kind'       => 'combo',
				'rod'        => $rod,
				'note'       => 'Rigged for jigging.',
				'retired'    => true,
				'shop_links' => array(
					array(
						'shop'      => 'Amazon',
						'address'   => 'https://amzn.to/3FakeCombo',
						'affiliate' => true,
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

		$this->save( $gear_id, array( 'title' => 'Combo 4' ) );
		$this->save( $grub, array( 'note' => '' ) );

		$this->assertEquals( $before, array( Gear::get( $gear_id ), Gear::get( $grub ) ) );
	}

	public function test_a_gear_item_needs_a_name_to_be_published(): void {
		$gear_id = get_default_post_to_edit( Gear::POST_TYPE, true )->ID;

		$refused = $this->rest(
			'POST',
			"/wp/v2/gear/{$gear_id}",
			array(
				'title'  => '  ',
				'kind'   => 'bait',
				'status' => 'publish',
			)
		);
		$this->assertSame( 400, $refused->get_status() );
		$this->assertSame( 'A gear item needs a name to be published.', $refused->get_data()['message'] );
		$this->assertSame( 'auto-draft', get_post_status( $gear_id ) );
		$this->assertSame( 'other', Gear::get( $gear_id )->kind, 'Nothing should be saved.' );

		$this->assertSame( 'draft', $this->save( $gear_id, array( 'status' => 'draft' ) )['status'], 'A draft needs no name.' );
		$this->assertSame(
			'publish',
			$this->save(
				$gear_id,
				array(
					'title'  => 'Glow Grub',
					'status' => 'publish',
				)
			)['status']
		);

		$refused = $this->rest( 'POST', "/wp/v2/gear/{$gear_id}", array( 'title' => '' ) );
		$this->assertSame( 400, $refused->get_status(), 'Nor can a published item lose its name.' );
		$this->assertSame( 'Glow Grub', Gear::get( $gear_id )->name );
	}

	public function test_a_new_item_saved_without_a_name_has_none(): void {
		$gear_id = get_default_post_to_edit( Gear::POST_TYPE, true )->ID;

		$saved = $this->save( $gear_id, array( 'status' => 'draft' ) );

		$this->assertSame( '', $saved['title']['raw'], 'WordPress\'s "Auto Draft" shouldn\'t become its name.' );
		$this->assertSame( '', Gear::get( $gear_id )->name );
	}

	public function test_a_shop_link_needs_a_web_address(): void {
		$gear_id = $this->gear( 'Glow Grub' );

		$refused = $this->rest(
			'POST',
			"/wp/v2/gear/{$gear_id}",
			array(
				'note'       => 'Glows.',
				'shop_links' => array(
					array(
						'shop'    => 'Tackle Shack',
						'address' => 'tackleshack.example/grub',
					),
				),
			)
		);

		$this->assertSame( 400, $refused->get_status() );
		$this->assertSame( 'A shop link needs a full web address, starting with https:// or http://.', $refused->get_data()['message'] );
		$this->assertSame( '', Gear::get( $gear_id )->note, 'Nothing should be saved.' );
	}

	public function test_the_route_counts_the_catches_using_an_item_which_keep_it_out_of_the_trash(): void {
		$rod   = $this->gear( 'Tidecaster Rod', array( 'kind' => 'rod' ) );
		$combo = $this->gear(
			'Combo 4',
			array(
				'kind' => 'combo',
				'rod'  => $rod,
			)
		);
		$grub  = $this->gear( 'Glow Grub', array( 'kind' => 'bait' ) );
		$this->assertSame( 0, $this->read( $grub )['catches_using'] );

		$this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
				'combo'      => $combo,
				'bait'       => $grub,
			)
		);
		$draft = Catches::create( array( 'bait' => $grub ) );
		$this->assertIsInt( $draft );
		$trashed = Catches::create( array( 'bait' => $grub ) );
		$this->assertIsInt( $trashed );
		wp_trash_post( $trashed );

		$this->assertSame( 3, $this->read( $grub )['catches_using'], 'Drafts and catches in the Trash count, as they keep it out of the Trash.' );
		$this->assertSame( 1, $this->read( $combo )['catches_using'] );
		$this->assertSame( 1, $this->read( $rod )['catches_using'], 'A catch keeps its combo\'s parts.' );
		$this->assertSame( 403, $this->rest( 'DELETE', "/wp/v2/gear/{$grub}" )->get_status() );
		$this->assertArrayNotHasKey( 'catches_using', $this->rest( 'GET', "/wp/v2/gear/{$grub}" )->get_data(), 'Only in the edit context.' );
	}

	public function test_retired_gear_a_catch_holds_is_read_as_the_pick_lists_show_it(): void {
		$label = fn( string $kind ): string => $this->read(
			$this->gear(
				'Sample Item',
				array(
					'kind'    => $kind,
					'note'    => "Color: Mudbug\r\nScented",
					'retired' => true,
				)
			)
		)['label'];

		$this->assertSame( 'Sample Item - Color: Mudbug, Scented', $label( 'bait' ) );
		$this->assertSame( 'Sample Item - Color: Mudbug, Scented', $label( 'tackle' ) );
		foreach ( array( 'combo', 'rod', 'reel', 'line' ) as $kind ) {
			$this->assertSame( 'Sample Item', $label( $kind ), "A {$kind} goes by its name alone." );
		}
	}

	public function test_the_photo_is_picked_as_the_featured_image_and_read_as_a_picture(): void {
		$gear_id  = $this->gear( 'Glow Grub' );
		$uploaded = $this->upload_to_media_library( Sample_Image::jpeg( 300, 200 )->bytes(), 'glow-grub.jpg', $gear_id );
		$this->assertSame( 201, $uploaded->get_status(), $this->refusal( $uploaded ) );
		$photo = $uploaded->get_data()['id'];
		$this->assertNull( $this->read( $gear_id )['photo'] );

		$saved = $this->save( $gear_id, array( 'featured_media' => $photo ) );

		$this->assertSame( $photo, Gear::get( $gear_id )->photo );
		$this->assertSame( $photo, $saved['photo']['id'] );
		$this->assertSame( wp_get_attachment_image_url( $photo, 'medium' ), $saved['photo']['url'] );

		$this->assertNull( $this->save( $gear_id, array( 'featured_media' => 0 ) )['photo'], 'Remove takes it away.' );
		$this->assertSame( 0, Gear::get( $gear_id )->photo );
	}

	/**
	 * Reads a gear item through the route as the gear editor does, in the edit context.
	 *
	 * @param int $gear_id The item.
	 * @return array<string, mixed> The item, as the route answers.
	 */
	private function read( int $gear_id ): array {
		$response = $this->rest( 'GET', "/wp/v2/gear/{$gear_id}", array( 'context' => 'edit' ) );
		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );

		return $response->get_data();
	}

	/**
	 * Saves a gear item through the route as the gear editor does, in the edit context, and checks
	 * it's saved.
	 *
	 * @param int                  $gear_id The item.
	 * @param array<string, mixed> $changes What the editor sends.
	 * @return array<string, mixed> The item, as the route answers.
	 */
	private function save( int $gear_id, array $changes ): array {
		$response = $this->rest( 'POST', "/wp/v2/gear/{$gear_id}", $changes + array( 'context' => 'edit' ) );
		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );

		return $response->get_data();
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
