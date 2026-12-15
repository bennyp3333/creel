<?php
/**
 * Tests for creel's privacy rules.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Cell;
use Creel\Position;
use Creel\Privacy_Rules;
use Creel\Privacy_Settings;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * How much the public sees of where a catch was made: the most private of the catch's own level,
 * its location's level (or else the site's default) and, once its exact period is over, the
 * fade-to level. An Approximate catch is shown as the cell its position falls in: a fixed grid,
 * the same for every site, whose cells nest.
 */
final class Privacy_Rules_Test extends TestCase {

	/**
	 * The effective level for each mix of a catch's own level and the level it would otherwise
	 * have: its location's, or the site's default.
	 *
	 * @return array<string, array{string, string, string}> The catch's own level ('' for none), the
	 *                                                      level it would otherwise have, and what applies.
	 */
	public static function levels(): array {
		return array(
			'no level of its own, Exact otherwise'       => array( '', 'exact', 'exact' ),
			'no level of its own, Approximate otherwise' => array( '', 'approximate', 'approximate' ),
			'no level of its own, Location name only'    => array( '', 'location_name', 'location_name' ),
			'no level of its own, Hidden otherwise'      => array( '', 'hidden', 'hidden' ),
			'Approximate, Exact otherwise'               => array( 'approximate', 'exact', 'approximate' ),
			'Approximate, Approximate otherwise'         => array( 'approximate', 'approximate', 'approximate' ),
			'Approximate, Location name only otherwise'  => array( 'approximate', 'location_name', 'location_name' ),
			'Approximate, Hidden otherwise'              => array( 'approximate', 'hidden', 'hidden' ),
			'Location name only, Exact otherwise'        => array( 'location_name', 'exact', 'location_name' ),
			'Location name only, Approximate otherwise'  => array( 'location_name', 'approximate', 'location_name' ),
			'Location name only, Hidden otherwise'       => array( 'location_name', 'hidden', 'hidden' ),
			'Hidden, Exact otherwise'                    => array( 'hidden', 'exact', 'hidden' ),
			'Hidden, Approximate otherwise'              => array( 'hidden', 'approximate', 'hidden' ),
			'Hidden, Location name only otherwise'       => array( 'hidden', 'location_name', 'hidden' ),
		);
	}

	/**
	 * Runs for each mix of levels.
	 *
	 * @dataProvider levels
	 *
	 * @param string $catch_level The catch's own level, or '' for none.
	 * @param string $otherwise   The level it would otherwise have.
	 * @param string $expected    The level that applies.
	 */
	public function test_a_catchs_own_level_only_makes_it_more_private_than_the_site_default( string $catch_level, string $otherwise, string $expected ): void {
		$site = $this->site( default_level: $otherwise );

		$this->assertSame( $expected, Privacy_Rules::effective_level( $site, $catch_level, '', '2026-06-14', '2026-06-14' ) );
	}

	/**
	 * Runs for each mix of levels.
	 *
	 * @dataProvider levels
	 *
	 * @param string $catch_level The catch's own level, or '' for none.
	 * @param string $otherwise   The level it would otherwise have.
	 * @param string $expected    The level that applies.
	 */
	public function test_a_catchs_own_level_only_makes_it_more_private_than_its_location( string $catch_level, string $otherwise, string $expected ): void {
		// The site's default doesn't count once the location has a level of its own.
		$site = $this->site( default_level: 'approximate' );

		$this->assertSame( $expected, Privacy_Rules::effective_level( $site, $catch_level, $otherwise, '2026-06-14', '2026-06-14' ) );
	}

	public function test_a_location_can_be_looser_than_the_site_default(): void {
		$site = $this->site( default_level: 'hidden' );

		$this->assertSame( 'exact', Privacy_Rules::effective_level( $site, '', 'exact', '2026-06-14', '2026-06-14' ) );
	}

	public function test_an_exact_catch_stays_exact_through_its_exact_period(): void {
		$site = $this->site( default_level: 'exact', exact_period_days: 30 );

		// Caught on 1 November: it's 30 days old on 1 December, and older only after that.
		$this->assertSame( 'exact', Privacy_Rules::effective_level( $site, '', '', '2026-11-01', '2026-11-01' ) );
		$this->assertSame( 'exact', Privacy_Rules::effective_level( $site, '', '', '2026-11-01', '2026-12-01' ) );
	}

	public function test_once_its_exact_period_is_over_a_catch_fades_to_approximate(): void {
		$site = $this->site( default_level: 'exact', exact_period_days: 30, fade_to: 'approximate' );

		$this->assertSame( 'approximate', Privacy_Rules::effective_level( $site, '', '', '2026-11-01', '2026-12-02' ) );
		$this->assertSame( 'approximate', Privacy_Rules::effective_level( $site, '', '', '2026-11-01', '2029-03-15' ) );
	}

	public function test_a_one_day_exact_period_ends_after_the_day_after_the_catch(): void {
		$site = $this->site( default_level: 'exact', exact_period_days: 1 );

		$this->assertSame( 'exact', Privacy_Rules::effective_level( $site, '', '', '2026-12-31', '2026-12-31' ) );
		$this->assertSame( 'exact', Privacy_Rules::effective_level( $site, '', '', '2026-12-31', '2027-01-01' ) );
		$this->assertSame( 'approximate', Privacy_Rules::effective_level( $site, '', '', '2026-12-31', '2027-01-02' ) );
	}

	public function test_a_catch_can_fade_to_location_name_only(): void {
		$site = $this->site( default_level: 'exact', exact_period_days: 30, fade_to: 'location_name' );

		$this->assertSame( 'location_name', Privacy_Rules::effective_level( $site, '', '', '2026-11-01', '2026-12-02' ) );
		$this->assertSame( 'location_name', Privacy_Rules::effective_level( $site, 'approximate', '', '2026-11-01', '2026-12-02' ) );
	}

	public function test_fading_never_makes_a_catch_less_private(): void {
		$site = $this->site( default_level: 'exact', exact_period_days: 30, fade_to: 'approximate' );

		$this->assertSame( 'location_name', Privacy_Rules::effective_level( $site, 'location_name', '', '2026-11-01', '2026-12-02' ) );
		$this->assertSame( 'hidden', Privacy_Rules::effective_level( $site, '', 'hidden', '2026-11-01', '2026-12-02' ) );
	}

	public function test_with_the_exact_period_off_a_catch_never_fades(): void {
		$site = $this->site( default_level: 'exact', exact_period_days: 0 );

		$this->assertSame( 'exact', Privacy_Rules::effective_level( $site, '', '', '2016-05-01', '2026-12-13' ) );
	}

	public function test_a_catch_with_no_date_doesnt_fade(): void {
		$site = $this->site( default_level: 'exact', exact_period_days: 30 );

		$this->assertSame( 'exact', Privacy_Rules::effective_level( $site, '', '', '', '2026-12-13' ) );
	}

	/**
	 * Made-up positions, out at sea and spread over the globe, with some on or near grid lines.
	 *
	 * @return array<string, array{float, float}> Latitude and longitude.
	 */
	public static function positions(): array {
		return array(
			'mid-Atlantic'             => array( 12.3456, -45.6789 ),
			'North Pacific'            => array( 45.1234567, -160.7654321 ),
			'Southern Ocean'           => array( -58.9876, 72.4321 ),
			'just north of 0, 0'       => array( 0.0000001, 0.0000001 ),
			'just south-west of 0'     => array( -0.0000001, -0.0000001 ),
			'on the equator'           => array( 0.0, -25.5 ),
			'by the antimeridian'      => array( 22.5, 179.9999999 ),
			'west by the antimeridian' => array( -22.5, -180.0 ),
			'Arctic Ocean'             => array( 84.9, 10.0 ),
		);
	}

	/**
	 * Runs for each made-up position.
	 *
	 * @dataProvider positions
	 *
	 * @param float $latitude  The position's latitude.
	 * @param float $longitude The position's longitude.
	 */
	public function test_a_position_falls_inside_its_cell_at_every_size( float $latitude, float $longitude ): void {
		foreach ( Privacy_Rules::CELL_SIZES as $size ) {
			$bounds = Privacy_Rules::cell( new Position( $latitude, $longitude ), $size )->bounds();

			// A position on a line between cells falls in the cell south or east of it.
			$this->assertLessThan( $latitude, $bounds['south'], $size );
			$this->assertGreaterThanOrEqual( $latitude, $bounds['north'], $size );
			$this->assertLessThanOrEqual( $longitude, $bounds['west'], $size );
			$this->assertGreaterThan( $longitude, $bounds['east'], $size );
		}
	}

	public function test_cells_are_about_the_size_they_are_named_at_45_degrees(): void {
		$position = new Position( 45.0001, -30.0001 );

		foreach ( array(
			'250m' => 250,
			'1km'  => 1000,
			'5km'  => 5000,
		) as $size => $metres ) {
			$bounds = Privacy_Rules::cell( $position, $size )->bounds();
			$middle = ( $bounds['south'] + $bounds['north'] ) / 2;

			$this->assertEqualsWithDelta( $metres, $this->metres_between( $middle, $bounds['west'], $middle, $bounds['east'] ), $metres * 0.01, "{$size} across" );
			$this->assertEqualsWithDelta( $metres, $this->metres_between( $bounds['south'], $bounds['west'], $bounds['north'], $bounds['west'] ), $metres * 0.01, "{$size} high" );
		}
	}

	public function test_cells_are_one_fixed_grid_with_lines_on_the_equator_and_the_prime_meridian(): void {
		foreach ( Privacy_Rules::CELL_SIZES as $size ) {
			$north_east = Privacy_Rules::cell( new Position( 0.0000001, 0.0000001 ), $size )->bounds();
			$south_west = Privacy_Rules::cell( new Position( -0.0000001, -0.0000001 ), $size )->bounds();

			$this->assertEqualsWithDelta( 0.0, $north_east['south'], 1e-9, $size );
			$this->assertEqualsWithDelta( 0.0, $north_east['west'], 1e-9, $size );
			$this->assertEqualsWithDelta( 0.0, $south_west['north'], 1e-9, $size );
			$this->assertEqualsWithDelta( 0.0, $south_west['east'], 1e-9, $size );
		}
	}

	public function test_neighbouring_cells_share_their_edges_exactly(): void {
		foreach ( Privacy_Rules::CELL_SIZES as $size ) {
			$cell  = Privacy_Rules::cell( new Position( 12.3456, -45.6789 ), $size );
			$here  = $cell->bounds();
			$east  = Privacy_Rules::cell( new Position( 12.3456, $here['east'] + 1e-7 ), $size );
			$south = Privacy_Rules::cell( new Position( $here['south'] - 1e-7, -45.6789 ), $size );

			$this->assertSame( array( $cell->x + 1, $cell->y ), array( $east->x, $east->y ), $size );
			$this->assertSame( $here['east'], $east->bounds()['west'], $size );
			$this->assertSame( array( $cell->x, $cell->y + 1 ), array( $south->x, $south->y ), $size );
			$this->assertSame( $here['south'], $south->bounds()['north'], $size );
		}
	}

	/**
	 * Runs for each made-up position.
	 *
	 * @dataProvider positions
	 *
	 * @param float $latitude  The position's latitude.
	 * @param float $longitude The position's longitude.
	 */
	public function test_smaller_cells_nest_whole_inside_bigger_ones( float $latitude, float $longitude ): void {
		$position = new Position( $latitude, $longitude );
		$small    = Privacy_Rules::cell( $position, '250m' );
		$middle   = Privacy_Rules::cell( $position, '1km' );
		$big      = Privacy_Rules::cell( $position, '5km' );

		$this->assertEquals( $middle, $small->at_least( '1km' ) );
		$this->assertEquals( $big, $small->at_least( '5km' ) );
		$this->assertEquals( $big, $middle->at_least( '5km' ) );
		$this->assertBoundsWithin( $middle->bounds(), $small->bounds() );
		$this->assertBoundsWithin( $big->bounds(), $middle->bounds() );
	}

	public function test_a_1_km_cell_is_4_by_4_cells_of_250_m_and_a_5_km_cell_5_by_5_of_1_km(): void {
		$middle = Privacy_Rules::cell( new Position( 12.3456, -45.6789 ), '1km' )->bounds();
		$big    = Privacy_Rules::cell( new Position( 12.3456, -45.6789 ), '5km' )->bounds();

		// The smaller cells inside the bigger one's north-west and south-east corners.
		$north_west = Privacy_Rules::cell( new Position( $middle['north'] - 1e-7, $middle['west'] + 1e-7 ), '250m' );
		$south_east = Privacy_Rules::cell( new Position( $middle['south'] + 1e-7, $middle['east'] - 1e-7 ), '250m' );
		$this->assertSame( array( 3, 3 ), array( $south_east->x - $north_west->x, $south_east->y - $north_west->y ) );
		$this->assertSame( $middle['west'], $north_west->bounds()['west'] );
		$this->assertSame( $middle['north'], $north_west->bounds()['north'] );
		$this->assertSame( $middle['east'], $south_east->bounds()['east'] );
		$this->assertSame( $middle['south'], $south_east->bounds()['south'] );

		$north_west = Privacy_Rules::cell( new Position( $big['north'] - 1e-7, $big['west'] + 1e-7 ), '1km' );
		$south_east = Privacy_Rules::cell( new Position( $big['south'] + 1e-7, $big['east'] - 1e-7 ), '1km' );
		$this->assertSame( array( 4, 4 ), array( $south_east->x - $north_west->x, $south_east->y - $north_west->y ) );
		$this->assertSame( $big['west'], $north_west->bounds()['west'] );
		$this->assertSame( $big['east'], $south_east->bounds()['east'] );
	}

	public function test_a_cell_is_saved_and_read_back_by_its_id(): void {
		$cell = Privacy_Rules::cell( new Position( 12.3456, -45.6789 ), '1km' );

		$this->assertMatchesRegularExpression( '/^1km-\d+-\d+$/', $cell->id() );
		$this->assertEquals( $cell, Cell::from_id( $cell->id() ) );
		$this->assertNull( Cell::from_id( '3km-1-2' ) );
		$this->assertNull( Cell::from_id( '1km-1' ) );
		$this->assertNull( Cell::from_id( '1km-99999999-2' ), 'A cell off the grid' );
	}

	public function test_a_cell_spans_a_fixed_share_of_the_maps_world(): void {
		// 5,668 cells of about 5 km go across the world, 28,340 of 1 km and 113,360 of 250 m.
		$this->assertEqualsWithDelta( 1 / 5668, Cell::world_share( '5km' ), 1e-15 );
		$this->assertEqualsWithDelta( 1 / 28340, Cell::world_share( '1km' ), 1e-15 );
		$this->assertEqualsWithDelta( 1 / 113360, Cell::world_share( '250m' ), 1e-15 );

		// So a cell's column times its share is how far east of 180° west its west edge is.
		$cell = Privacy_Rules::cell( new Position( 12.3456, -45.6789 ), '1km' );
		$this->assertEqualsWithDelta( $cell->bounds()['west'], $cell->x * Cell::world_share( $cell->size ) * 360 - 180, 1e-9 );
	}

	/**
	 * Asserts that some bounds lie within others, edges included.
	 *
	 * @param array<string, float> $outer The outer bounds.
	 * @param array<string, float> $inner The inner bounds.
	 */
	private function assertBoundsWithin( array $outer, array $inner ): void {
		$this->assertGreaterThanOrEqual( $outer['south'], $inner['south'] );
		$this->assertLessThanOrEqual( $outer['north'], $inner['north'] );
		$this->assertGreaterThanOrEqual( $outer['west'], $inner['west'] );
		$this->assertLessThanOrEqual( $outer['east'], $inner['east'] );
	}

	/**
	 * The distance between two points on the earth, in metres (the haversine formula).
	 *
	 * @param float $lat1 The first point's latitude.
	 * @param float $lon1 The first point's longitude.
	 * @param float $lat2 The second point's latitude.
	 * @param float $lon2 The second point's longitude.
	 */
	private function metres_between( float $lat1, float $lon1, float $lat2, float $lon2 ): float {
		$a = sin( deg2rad( $lat2 - $lat1 ) / 2 ) ** 2 + cos( deg2rad( $lat1 ) ) * cos( deg2rad( $lat2 ) ) * sin( deg2rad( $lon2 - $lon1 ) / 2 ) ** 2;

		return 2 * 6371008.8 * asin( sqrt( $a ) );
	}

	/**
	 * The site's privacy settings, as a test needs them.
	 *
	 * @param string $default_level     The site's default level.
	 * @param int    $exact_period_days The exact period in days, or 0 for off.
	 * @param string $fade_to           The level a catch fades to.
	 */
	private function site( string $default_level = 'approximate', int $exact_period_days = 0, string $fade_to = 'approximate' ): Privacy_Settings {
		return new Privacy_Settings(
			default_level: $default_level,
			cell_size: '1km',
			exact_period_days: $exact_period_days,
			fade_to: $fade_to,
		);
	}
}
