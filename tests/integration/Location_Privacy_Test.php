<?php
/**
 * Tests for locations' privacy levels.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Locations;
use Creel\Position;

/**
 * Each location keeps the site's default privacy level or sets its own, looser or tighter, so a
 * pond can be Hidden while a river is Exact. A catch's own level can still only make it more
 * private, and a Hidden location's name appears nowhere public.
 *
 * The positions here are made up, out at sea.
 */
final class Location_Privacy_Test extends Journal_Test_Case {

	public function test_a_location_can_be_looser_or_tighter_than_the_site_default(): void {
		$this->set_privacy( array( 'default_level' => 'approximate' ) );
		$river = $this->location( 'Milwaukee River', 'exact' );
		$pond  = $this->location( 'Secret Pond', 'hidden' );

		$at_river   = Catches::create( array( 'location' => $river ) );
		$tightened  = Catches::create(
			array(
				'location'      => $river,
				'privacy_level' => 'location_name',
			)
		);
		$at_pond    = Catches::create( array( 'location' => $pond ) );
		$no_place   = Catches::create( array( 'species' => 'Walleye' ) );
		$by_default = Catches::create( array( 'location' => 'Lake Michigan' ) );

		$this->assertSame( 'exact', Catches::effective_level( $at_river ) );
		$this->assertSame( 'location_name', Catches::effective_level( $tightened ), 'A catch\'s own level should still make it more private.' );
		$this->assertSame( 'hidden', Catches::effective_level( $at_pond ) );
		$this->assertSame( 'approximate', Catches::effective_level( $no_place ) );
		$this->assertSame( 'approximate', Catches::effective_level( $by_default ), 'A location without its own level should go by the site\'s default.' );
	}

	public function test_an_exact_location_shows_its_catches_pins_on_their_own_pages(): void {
		$this->set_privacy( array( 'default_level' => 'approximate' ) );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'location'   => $this->location( 'Milwaukee River', 'exact' ),
				'position'   => new Position( 12.3456789, -45.6789123 ),
			)
		);

		$map = $this->map_data( $this->request_page( get_permalink( $catch_id ) )['html'] );

		$this->assertArrayHasKey( 'pin', $map );
	}

	public function test_catch_facts_name_the_location_and_link_to_its_page(): void {
		$location_id = $this->location( 'McKinley Marina', '' );
		$catch_id    = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'location'   => $location_id,
			)
		);

		$facts = $this->section( 'catch-facts', $this->request_page( get_permalink( $catch_id ) )['html'] );

		$this->assertMatchesRegularExpression( '#<a href="' . preg_quote( get_term_link( $location_id ), '#' ) . '"[^>]*>McKinley Marina</a>#', $facts );
	}

	public function test_a_catch_that_hides_where_it_was_caught_doesnt_name_its_location(): void {
		$hidden_catch = $this->publish_catch(
			array(
				'species'       => 'Walleye',
				'local_date'    => '2026-06-14',
				'location'      => $this->location( 'McKinley Marina', 'exact' ),
				'privacy_level' => 'hidden',
			)
		);
		$at_pond      = $this->publish_catch(
			array(
				'species'    => 'Bluegill',
				'local_date' => '2026-06-14',
				'location'   => $this->location( 'Secret Pond', 'hidden' ),
			)
		);

		$this->assertStringNotContainsString( 'McKinley', $this->section( 'catch-facts', $this->request_page( get_permalink( $hidden_catch ) )['html'] ) );
		$this->assertStringNotContainsString( 'Secret', $this->request_page( get_permalink( $at_pond ) )['html'] );
	}

	public function test_lists_of_locations_leave_out_those_the_public_cant_see(): void {
		$unseen = $this->journal_with_unseen_locations();
		$list   = '{"perPage":10,"taxonomy":"creel_location","order":"asc","orderBy":"name","include":[],"hideEmpty":false,"showNested":false,"inherit":false}';
		$chosen = '{"perPage":10,"taxonomy":"creel_location","order":"asc","orderBy":"name","include":[' . implode( ',', $unseen ) . '],"hideEmpty":false,"showNested":false,"inherit":false}';
		$page   = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:tag-cloud {"taxonomy":"creel_location"} /-->'
					. '<!-- wp:categories {"taxonomy":"creel_location"} /-->'
					. '<!-- wp:categories {"taxonomy":"creel_location","displayAsDropdown":true} /-->'
					. '<!-- wp:terms-query {"termQuery":' . $list . '} --><div class="wp-block-terms-query"><!-- wp:term-template --><!-- wp:term-name /--><!-- /wp:term-template --></div><!-- /wp:terms-query -->'
					. '<!-- wp:terms-query {"termQuery":' . $chosen . '} --><div class="wp-block-terms-query"><!-- wp:term-template --><!-- wp:term-name /--><!-- /wp:term-template --></div><!-- /wp:terms-query -->',
			)
		);

		$html = $this->request_page( get_permalink( $page ) )['html'];

		$this->assertStringContainsString( 'McKinley Marina', $html, 'The lists should show the locations the public can see.' );
		$this->assertNothingOfUnseenLocationsIn( $html );
	}

	public function test_a_location_counts_only_the_catches_the_public_sees(): void {
		$marina = $this->location( 'McKinley Marina', 'exact' );
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'location'   => $marina,
			)
		);
		$hidden = $this->publish_catch(
			array(
				'species'       => 'Walleye',
				'local_date'    => '2026-06-15',
				'privacy_level' => 'hidden',
				'location'      => $marina,
			)
		);
		Catches::create( array( 'location' => $marina ) );
		$page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:categories {"taxonomy":"creel_location","showPostCounts":true} /-->',
			)
		);

		$this->assertSame( 1, get_term( $marina )->count, 'Counting the Hidden catch would say it was made there.' );
		$this->assertMatchesRegularExpression( '#McKinley Marina</a>\s*\(1\)#', $this->request_page( get_permalink( $page ) )['html'] );

		Catches::update( $hidden, array( 'privacy_level' => '' ) );
		$this->assertSame( 2, get_term( $marina )->count, 'The count should follow a catch\'s own level.' );

		Catches::update( $hidden, array( 'privacy_level' => 'hidden' ) );
		$this->assertSame( 1, get_term( $marina )->count );
	}

	public function test_a_catchs_terms_name_its_location_only_where_the_public_may_see_it(): void {
		$this->journal_with_unseen_locations();
		$page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:query {"queryId":1,"query":{"postType":"creel_catch","perPage":20,"inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title /--><!-- wp:post-terms {"term":"creel_location"} /--><!-- /wp:post-template --></div><!-- /wp:query -->',
			)
		);

		$html = $this->request_page( get_permalink( $page ) )['html'];

		$this->assertStringContainsString( 'McKinley Marina', $html );
		$this->assertStringContainsString( 'creel_location-mckinley-marina', $html, 'A post\'s classes should name the location the public can see.' );
		$this->assertNothingOfUnseenLocationsIn( $html );
	}

	public function test_the_sitemaps_list_only_locations_the_public_can_see(): void {
		$this->journal_with_unseen_locations();

		$index = $this->request_sitemap( home_url( '/wp-sitemap.xml' ) );
		$this->assertSame( 1, preg_match( '#<loc>([^<]*creel_location[^<]*)</loc>#', $index, $sitemap ), 'The index should list the locations\' sitemap.' );
		$locations = $this->request_sitemap( $sitemap[1] );

		$this->assertSame( 1, substr_count( $locations, '<url>' ) );
		$this->assertStringContainsString( 'mckinley-marina', $locations );
	}

	public function test_the_search_route_finds_no_location_the_public_cant_see_even_for_the_owner(): void {
		$unseen = $this->journal_with_unseen_locations();
		$this->sign_in_as( 'administrator' );

		$found = $this->rest(
			'GET',
			'/wp/v2/search',
			array(
				'type'    => 'term',
				'subtype' => 'creel_location',
			)
		)->get_data();
		$every = $this->rest(
			'GET',
			'/wp/v2/locations',
			array(
				'per_page' => 100,
				'context'  => 'edit',
			)
		)->get_data();

		$this->assertSame( array( 'McKinley Marina' ), wp_list_pluck( $found, 'title' ) );
		$this->assertCount( count( $unseen ) + 1, $every, 'The editors\' own route should list every location.' );
	}

	/**
	 * Fills the journal with a location the public can see, McKinley Marina, and three it can't:
	 * a Hidden one, one with only a draft, and one whose only catch hides where it was made.
	 *
	 * @return int[] The unseen locations' term IDs.
	 */
	private function journal_with_unseen_locations(): array {
		$unseen = array(
			$this->location( 'Secret Pond', 'hidden' ),
			$this->location( 'Drafty Cove', '' ),
			$this->location( 'Quiet Bay', 'exact' ),
		);
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'location'   => $this->location( 'McKinley Marina', '' ),
			)
		);
		$this->publish_catch(
			array(
				'species'    => 'Bluegill',
				'local_date' => '2026-06-14',
				'location'   => $unseen[0],
			)
		);
		Catches::create(
			array(
				'species'  => 'Yellow Perch',
				'location' => $unseen[1],
			)
		);
		$this->publish_catch(
			array(
				'species'       => 'Rock Bass',
				'local_date'    => '2026-06-14',
				'location'      => $unseen[2],
				'privacy_level' => 'hidden',
			)
		);

		return $unseen;
	}

	/**
	 * Asserts that a page names none of the locations journal_with_unseen_locations() keeps unseen,
	 * not even in an address or a class.
	 *
	 * @param string $html The page.
	 */
	private function assertNothingOfUnseenLocationsIn( string $html ): void {
		foreach ( array( 'secret', 'drafty', 'quiet' ) as $unseen ) {
			$this->assertStringNotContainsStringIgnoringCase( $unseen, $html );
		}
	}

	/**
	 * Adds a location with a privacy level of its own.
	 *
	 * @param string $name  Its name.
	 * @param string $level Its level, or '' to go by the site's default.
	 * @return int Its term ID.
	 */
	private function location( string $name, string $level ): int {
		$location_id = Locations::create( $name );
		$this->assertIsInt( $location_id );
		$this->assertTrue( Locations::update( $location_id, array( 'privacy_level' => $level ) ) );

		return $location_id;
	}
}
