<?php
/**
 * Tests for a location's page.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Locations;

/**
 * A location's page at /locations/<slug>/ uses creel's location layout, which the angler can edit
 * in the Site Editor. It exists only while the location shows where catches were made: not while
 * it's Hidden, and not until one of its published catches shows where it was made.
 */
final class Location_Page_Test extends Journal_Test_Case {

	public function test_a_location_page_shows_its_name_and_description(): void {
		$location_id = Locations::create( 'McKinley Marina', array( 'description' => 'The breakwall and the boat launch.' ) );
		$this->catch_at( $location_id );

		$page = $this->request_page( home_url( '/locations/mckinley-marina/' ) );

		$this->assertSame( 200, $page['status'] );
		$this->assertMatchesRegularExpression( '#<h1[^>]*wp-block-query-title[^>]*>McKinley Marina</h1>#', $page['html'] );
		$this->assertStringContainsString( 'The breakwall and the boat launch.', $page['html'] );
	}

	public function test_a_hidden_location_has_no_page_and_no_feed(): void {
		$location_id = Locations::create( 'Secret Pond', array( 'privacy_level' => 'hidden' ) );
		$this->catch_at( $location_id );

		foreach ( array( '/locations/secret-pond/', '/locations/secret-pond/feed/', '/?creel_location=secret-pond', '/?taxonomy=creel_location&term=secret-pond' ) as $address ) {
			$page = $this->request_page( home_url( $address ) );
			$this->assertSame( 404, $page['status'], "{$address} should be not found." );
			$this->assertStringNotContainsStringIgnoringCase( 'secret', $page['html'], "{$address} should say nothing of the location." );
		}
	}

	public function test_a_location_goes_by_a_hidden_site_default(): void {
		$this->set_privacy( array( 'default_level' => 'hidden' ) );
		$this->catch_at( Locations::create( 'Milwaukee River' ) );

		$this->assertSame( 404, $this->request_page( home_url( '/locations/milwaukee-river/' ) )['status'] );
	}

	public function test_a_location_has_no_page_until_a_catch_there_is_published(): void {
		$location_id = Locations::create( 'McKinley Marina' );
		$this->catch_at( $location_id, array(), 'draft' );

		$this->assertSame( 404, $this->request_page( home_url( '/locations/mckinley-marina/' ) )['status'] );

		$this->catch_at( $location_id );

		$this->assertSame( 200, $this->request_page( home_url( '/locations/mckinley-marina/' ) )['status'] );
	}

	public function test_a_location_whose_catches_all_hide_where_they_were_made_has_no_page(): void {
		$this->catch_at( Locations::create( 'McKinley Marina' ), array( 'privacy_level' => 'hidden' ) );

		$this->assertSame( 404, $this->request_page( home_url( '/locations/mckinley-marina/' ) )['status'] );
	}

	public function test_a_locations_feed_leaves_out_catches_that_hide_where_they_were_made(): void {
		$location_id = Locations::create( 'McKinley Marina' );
		$this->catch_at( $location_id, array( 'title' => 'Shown at the marina' ) );
		$this->catch_at(
			$location_id,
			array(
				'title'         => 'Caught somewhere secret',
				'privacy_level' => 'hidden',
			)
		);

		$feed = $this->request_feed( home_url( '/locations/mckinley-marina/feed/' ) );

		$this->assertStringContainsString( 'Shown at the marina', $feed );
		$this->assertStringNotContainsString( 'Caught somewhere secret', $feed );
	}

	/**
	 * Adds a catch at a location.
	 *
	 * @param int                  $location_id The location's term ID.
	 * @param array<string, mixed> $fields      More of the catch's fields.
	 * @param string               $status      publish or draft.
	 * @return int The catch's ID.
	 */
	private function catch_at( int $location_id, array $fields = array(), string $status = 'publish' ): int {
		$fields += array(
			'species'    => 'Walleye',
			'local_date' => '2026-06-14',
			'location'   => $location_id,
		);

		return 'publish' === $status ? $this->publish_catch( $fields ) : \Creel\Catches::create( $fields );
	}
}
