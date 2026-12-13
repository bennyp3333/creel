<?php
/**
 * Tests for changing the cell size.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Position;

/**
 * Each catch keeps the cell its position falls in. Changing the cell size in Settings › creel
 * makes every catch's cell again: a small journal's at once, a big journal's in batches in the
 * background, while pages already show cells of the new size or bigger.
 *
 * The positions here are made up, out at sea.
 */
final class Cell_Size_Test extends Journal_Test_Case {

	public function test_changing_the_cell_size_makes_a_small_journals_cells_again_at_once(): void {
		$this->set_cell_size( '1km' );
		$draft       = Catches::create( array( 'position' => new Position( 12.3456789, -45.6789123 ) ) );
		$published   = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'position'   => new Position( -20.5, 60.25 ),
			)
		);
		$no_position = Catches::create( array( 'species' => 'Walleye' ) );

		$this->set_cell_size( '5km' );

		$this->assertSame( '5km', Catches::cell( $draft )->size );
		$this->assertSame( '5km', Catches::cell( $published )->size );
		$this->assertNull( Catches::cell( $no_position ) );
	}

	public function test_a_big_journals_cells_are_made_again_in_batches_in_the_background(): void {
		$this->set_cell_size( '250m' );
		$catch_ids = $this->catches_at_sea( 150 );

		$this->set_cell_size( '1km' );
		$this->assertNotSame( array(), $this->catches_with_cells_of( '250m', $catch_ids ), 'Not every cell should be made in the request that saves the settings.' );

		$this->run_background_jobs();

		$this->assertSame( array(), $this->catches_with_cells_of( '250m', $catch_ids ) );
		$this->assertCount( 150, $this->catches_with_cells_of( '1km', $catch_ids ) );
	}

	public function test_until_its_cell_is_made_again_a_catchs_page_shows_the_bigger_cell_holding_it(): void {
		$this->set_privacy( array( 'default_level' => 'approximate' ) );
		$this->set_cell_size( '250m' );
		$catch_ids = $this->catches_at_sea( 150 );
		$this->set_cell_size( '1km' );
		$waiting = current( $this->catches_with_cells_of( '250m', $catch_ids ) );
		$this->assertTrue( Catches::publish( $waiting ) );
		$small = Catches::cell( $waiting )->bounds();

		$shown = $this->map_data( $this->request_page( get_permalink( $waiting ) )['html'] )['cell'];

		// The 1 km cell holding the 250 m one is 4 of them across.
		$this->assertEqualsWithDelta( 4 * ( $small['east'] - $small['west'] ), $shown['east'] - $shown['west'], 1e-9 );
		$this->assertTrue( $shown['west'] <= $small['west'] && $small['east'] <= $shown['east'] && $shown['south'] <= $small['south'] && $small['north'] <= $shown['north'] );
	}

	/**
	 * Adds draft catches at made-up positions along a line at sea, 0.001° apart.
	 *
	 * @param int $count How many.
	 * @return int[] Their IDs.
	 */
	private function catches_at_sea( int $count ): array {
		$catch_ids = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$catch_ids[] = Catches::create(
				array(
					'species'    => 'Walleye',
					'local_date' => '2026-06-14',
					'position'   => new Position( 12.3 + $i / 1000, -45.6 ),
				)
			);
		}

		return $catch_ids;
	}

	/**
	 * The catches whose saved cell is of a size.
	 *
	 * @param string $size      A cell size.
	 * @param int[]  $catch_ids The catches to look at.
	 * @return int[] Their IDs.
	 */
	private function catches_with_cells_of( string $size, array $catch_ids ): array {
		return array_values( array_filter( $catch_ids, static fn( int $catch_id ): bool => Catches::cell( $catch_id )?->size === $size ) );
	}

	/**
	 * Sets the cell size, as Settings › creel saves it.
	 *
	 * @param string $size A cell size.
	 */
	private function set_cell_size( string $size ): void {
		$this->set_privacy( array( 'cell_size' => $size ) );
	}
}
