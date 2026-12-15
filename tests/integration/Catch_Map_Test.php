<?php
/**
 * Tests for the map on a catch's own page.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Position;

/**
 * A catch's page shows where it was made as far as its privacy level allows: an exact pin while
 * it's Exact, the cell its position falls in while it's Approximate, and no map below that. Only a
 * catch's own page ever holds its position, and the public site sends the logged-in owner exactly
 * what it sends visitors.
 *
 * The positions here are made up, out at sea.
 */
final class Catch_Map_Test extends Journal_Test_Case {

	/**
	 * The made-up position, as it would be written anywhere on a page: none of the cells around it
	 * start with these digits.
	 */
	private const LATITUDE  = '12.34567';
	private const LONGITUDE = '-45.67891';

	public function test_an_exact_catchs_page_shows_its_exact_pin(): void {
		$this->set_privacy( array( 'default_level' => 'exact' ) );
		$catch_id = $this->publish_catch_at_sea();

		$html = $this->request_page( get_permalink( $catch_id ) )['html'];

		$this->assertSame(
			array(
				'pin' => array(
					'latitude'  => 12.3456789,
					'longitude' => -45.6789123,
				),
			),
			$this->map_data( $html )
		);
		$this->assertStringContainsString( '12.3456789, -45.6789123', $html, 'Without JavaScript, the position is written out.' );
	}

	public function test_an_approximate_catchs_page_shows_its_cell_and_never_its_position(): void {
		$this->set_privacy( array( 'default_level' => 'approximate' ) );
		$catch_id = $this->publish_catch_at_sea();

		$html = $this->request_page( get_permalink( $catch_id ) )['html'];

		$this->assertNoPositionIn( $html );
		$cell = $this->map_data( $html )['cell'];
		$this->assertSame( array( 'south', 'west', 'north', 'east' ), array_keys( $cell ) );
		$this->assertTrue( $cell['south'] < 12.3456789 && 12.3456789 <= $cell['north'] && $cell['west'] <= -45.6789123 && -45.6789123 < $cell['east'], 'The cell should hold the position.' );
		$this->assertEqualsWithDelta( Catches::cell( $catch_id )->bounds(), $cell, 1e-9, 'The page should show the cell saved with the catch.' );
		$this->assertStringContainsString( 'about 1 km across', $html );
	}

	public function test_location_name_only_and_hidden_catches_have_no_map(): void {
		foreach ( array( 'location_name', 'hidden' ) as $level ) {
			$this->set_privacy( array( 'default_level' => $level ) );
			$catch_id = $this->publish_catch_at_sea();

			$html = $this->request_page( get_permalink( $catch_id ) )['html'];

			$this->assertStringNotContainsString( 'wp-block-creel-map', $html, $level );
			$this->assertNoPositionIn( $html );
		}
	}

	public function test_a_catch_with_no_position_has_no_map(): void {
		$this->set_privacy( array( 'default_level' => 'exact' ) );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);

		$this->assertStringNotContainsString( 'wp-block-creel-map', $this->request_page( get_permalink( $catch_id ) )['html'] );
	}

	public function test_a_catchs_own_level_makes_its_page_more_private_than_the_site_default(): void {
		$this->set_privacy( array( 'default_level' => 'exact' ) );
		$approximate = $this->publish_catch_at_sea( array( 'privacy_level' => 'approximate' ) );
		$hidden      = $this->publish_catch_at_sea( array( 'privacy_level' => 'hidden' ) );

		$approximate_page = $this->request_page( get_permalink( $approximate ) )['html'];
		$this->assertNoPositionIn( $approximate_page );
		$this->assertArrayHasKey( 'cell', $this->map_data( $approximate_page ) );

		$hidden_page = $this->request_page( get_permalink( $hidden ) )['html'];
		$this->assertNoPositionIn( $hidden_page );
		$this->assertStringNotContainsString( 'wp-block-creel-map', $hidden_page );
	}

	public function test_an_exact_catch_shows_its_cell_once_its_exact_period_is_over(): void {
		$this->set_privacy(
			array(
				'default_level'     => 'exact',
				'exact_period_days' => 30,
				'fade_to'           => 'approximate',
			)
		);
		$last_day = $this->publish_catch_at_sea( array( 'local_date' => wp_date( 'Y-m-d', strtotime( '-30 days' ) ) ) );
		$old      = $this->publish_catch_at_sea( array( 'local_date' => wp_date( 'Y-m-d', strtotime( '-31 days' ) ) ) );

		$this->assertArrayHasKey( 'pin', $this->map_data( $this->request_page( get_permalink( $last_day ) )['html'] ), 'A catch 30 days old is still in its 30-day period.' );

		$old_page = $this->request_page( get_permalink( $old ) )['html'];
		$this->assertNoPositionIn( $old_page );
		$this->assertArrayHasKey( 'cell', $this->map_data( $old_page ) );
	}

	public function test_a_catch_can_fade_to_no_map_at_all(): void {
		$this->set_privacy(
			array(
				'default_level'     => 'exact',
				'exact_period_days' => 30,
				'fade_to'           => 'location_name',
			)
		);
		$old = $this->publish_catch_at_sea( array( 'local_date' => wp_date( 'Y-m-d', strtotime( '-31 days' ) ) ) );

		$html = $this->request_page( get_permalink( $old ) )['html'];

		$this->assertStringNotContainsString( 'wp-block-creel-map', $html );
		$this->assertNoPositionIn( $html );
	}

	public function test_the_logged_in_owner_gets_exactly_what_visitors_get(): void {
		foreach ( array( 'exact', 'approximate', 'hidden' ) as $level ) {
			$this->set_privacy( array( 'default_level' => $level ) );
			$catch_id = $this->publish_catch_at_sea();
			wp_set_current_user( 0 );
			$visitors = $this->request_page( get_permalink( $catch_id ) )['html'];

			$this->sign_in_as( 'administrator' );
			$owners = $this->request_page( get_permalink( $catch_id ) )['html'];
			wp_set_current_user( 0 );

			$this->assertSame( $this->map_data( $visitors ), $this->map_data( $owners ), $level );
			if ( 'exact' !== $level ) {
				$this->assertNoPositionIn( $owners );
			}
		}
	}

	public function test_only_a_catchs_own_page_holds_its_position(): void {
		$this->set_privacy( array( 'default_level' => 'exact' ) );
		$this->publish_catch_at_sea();
		// A page listing catches, each with a map of that catch.
		$list_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:query {"queryId":1,"query":{"postType":"creel_catch","perPage":10,"inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:creel/map {"source":"catch"} /--><!-- /wp:post-template --></div><!-- /wp:query -->',
			)
		);

		$html = $this->request_page( get_permalink( $list_id ) )['html'];

		$this->assertNoPositionIn( $html );
		$this->assertArrayHasKey( 'cell', $this->map_data( $html ), 'Away from its own page, an Exact catch shows only its cell.' );
	}

	public function test_a_map_left_at_its_default_source_is_an_overview_map_of_cells(): void {
		$this->set_privacy( array( 'default_level' => 'exact' ) );
		$this->publish_catch_at_sea();
		// The default source is all catches, an overview map, so a saved block never changes meaning.
		$list_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:query {"queryId":1,"query":{"postType":"creel_catch","perPage":10,"inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:creel/map /--><!-- /wp:post-template --></div><!-- /wp:query -->',
			)
		);

		$html = $this->request_page( get_permalink( $list_id ) )['html'];

		$this->assertNoPositionIn( $html );
		$this->assertArrayNotHasKey( 'pin', $this->map_data( $html ) );
		$this->assertArrayHasKey( 'cells', $this->map_data( $html ), 'It maps every catch, never the one it sits on.' );
	}

	public function test_the_map_prints_nothing_outside_a_catch(): void {
		$post_id = self::factory()->post->create( array( 'post_content' => '<!-- wp:creel/map {"source":"catch"} /-->' ) );

		$page = $this->request_page( get_permalink( $post_id ) );

		$this->assertSame( 200, $page['status'] );
		$this->assertStringNotContainsString( 'wp-block-creel-map', $page['html'] );
	}

	public function test_in_the_site_editor_the_map_shows_what_goes_there(): void {
		$this->sign_in_as( 'administrator' );

		$preview = $this->rest(
			'GET',
			'/wp/v2/block-renderer/creel/map',
			array(
				'context'    => 'edit',
				'attributes' => array( 'source' => 'catch' ),
			)
		);

		$this->assertSame( 200, $preview->get_status() );
		$this->assertStringContainsString( 'wp-block-creel-map', $preview->get_data()['rendered'] );
		$this->assertNull( $this->map_data( $preview->get_data()['rendered'] ) );
	}

	/**
	 * Publishes a Walleye caught today at the made-up position.
	 *
	 * @param array<string, mixed> $fields Fields to change from those.
	 * @return int The catch's ID.
	 */
	private function publish_catch_at_sea( array $fields = array() ): int {
		return $this->publish_catch(
			$fields + array(
				'species'    => 'Walleye',
				'local_date' => wp_date( 'Y-m-d' ),
				'position'   => new Position( 12.3456789, -45.6789123 ),
			)
		);
	}

	/**
	 * Asserts that a page holds no trace of the made-up position.
	 *
	 * @param string $html The page.
	 */
	private function assertNoPositionIn( string $html ): void {
		$this->assertStringNotContainsString( self::LATITUDE, $html );
		$this->assertStringNotContainsString( self::LONGITUDE, $html );
	}
}
