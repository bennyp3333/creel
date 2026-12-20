<?php
/**
 * Tests for merging species.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Species;

/**
 * Merging one species into another tidies a duplicate away: its catches move to the species kept,
 * its names become the kept species' other names, and its page and its catches' addresses
 * redirect to their new ones.
 */
final class Species_Merge_Test extends Journal_Test_Case {

	public function test_merging_moves_every_catch_and_keeps_the_names(): void {
		$kept      = Species::create(
			array(
				'name'            => 'Smallmouth Bass',
				'scientific_name' => 'Micropterus dolomieu',
				'other_names'     => array( 'Bronzeback' ),
			)
		);
		$merged    = Species::create(
			array(
				'name'        => 'Smallie',
				'other_names' => array( 'Brown Bass' ),
			)
		);
		$published = $this->publish_catch(
			array(
				'species'    => $merged,
				'local_date' => '2026-06-14',
			)
		);
		$draft     = Catches::create( array( 'species' => $merged ) );
		$trashed   = Catches::create( array( 'species' => $merged ) );
		wp_trash_post( $trashed );

		$this->assertTrue( Species::merge( $merged, $kept ) );

		$this->assertNull( Species::get( $merged ) );
		foreach ( array( $published, $draft, $trashed ) as $catch_id ) {
			$this->assertSame( $kept, Catches::get( $catch_id )->species->term_id );
		}
		$this->assertSame( array( 'Bronzeback', 'Smallie', 'Brown Bass' ), Species::get( $kept )->other_names );
		$this->assertSame( 'Micropterus dolomieu', Species::get( $kept )->scientific_name );
		$this->assertSame( $kept, Species::named( 'Smallie' ), 'The picker should find the species kept by the merged name.' );
	}

	public function test_a_moved_catch_gets_a_new_title_and_address_and_its_old_one_redirects(): void {
		$kept     = Species::create( array( 'name' => 'Smallmouth Bass' ) );
		$merged   = Species::create( array( 'name' => 'Smallie' ) );
		$catch_id = $this->publish_catch(
			array(
				'species'    => $merged,
				'local_date' => '2026-06-14',
			)
		);
		$this->assertSame( home_url( '/catches/smallie-2026-06-14/' ), get_permalink( $catch_id ) );

		Species::merge( $merged, $kept );

		$this->assertSame( home_url( '/catches/smallmouth-bass-2026-06-14/' ), get_permalink( $catch_id ) );
		$this->assertSame( 'Smallmouth Bass', get_the_title( $catch_id ) );
		$old_address = $this->request_page( home_url( '/catches/smallie-2026-06-14/' ) );
		$this->assertSame( 301, $old_address['status'] );
		$this->assertSame( get_permalink( $catch_id ), $old_address['location'] );
	}

	public function test_a_trashed_catch_follows_its_new_species_once_restored(): void {
		$kept     = Species::create( array( 'name' => 'Smallmouth Bass' ) );
		$merged   = Species::create( array( 'name' => 'Smallie' ) );
		$catch_id = $this->publish_catch(
			array(
				'species'    => $merged,
				'local_date' => '2026-06-14',
			)
		);
		wp_trash_post( $catch_id );

		Species::merge( $merged, $kept );
		wp_untrash_post( $catch_id );

		$this->assertSame( 'Smallmouth Bass', get_the_title( $catch_id ) );
		$this->assertTrue( Catches::publish( $catch_id ) );
		$this->assertSame( 'smallmouth-bass-2026-06-14', get_post_field( 'post_name', $catch_id ) );
	}

	public function test_merging_is_not_giving_the_species_to_a_catch(): void {
		$user_id = $this->sign_in_as( 'editor' );
		$kept    = Species::create( array( 'name' => 'Smallmouth Bass' ) );
		$merged  = Species::create( array( 'name' => 'Smallie' ) );
		Catches::create( array( 'species' => $merged ) );
		$before = Species::last_used( $user_id );

		Species::merge( $merged, $kept );

		$this->assertArrayNotHasKey( $kept, Species::last_used( $user_id ), 'The angler\'s recent species should stay as they were.' );
		$this->assertArrayHasKey( $merged, $before );
	}

	public function test_a_species_is_never_merged_into_itself_or_a_species_that_is_not_there(): void {
		$kept = Species::create( array( 'name' => 'Smallmouth Bass' ) );

		$this->assertWPError( Species::merge( $kept, $kept ) );
		$this->assertWPError( Species::merge( $kept, $kept + 1000 ) );
		$this->assertNotNull( Species::get( $kept ) );
	}
}
