<?php
/**
 * Tests for a species' page.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Species;

/**
 * A species' page at /species/<slug>/ uses creel's species layout, which the angler can edit in
 * the Site Editor: its title and its Species details. A species exists publicly only once one of
 * its catches is published: until then its address is "not found", and lists, sitemaps and feeds
 * leave it out.
 */
final class Species_Page_Test extends Journal_Test_Case {

	public function test_a_species_page_shows_its_name(): void {
		$this->catch_of( Species::create( array( 'name' => 'Smallmouth Bass' ) ) );

		$page = $this->request_page( home_url( '/species/smallmouth-bass/' ) );

		$this->assertSame( 200, $page['status'] );
		$this->assertMatchesRegularExpression( '#<h1[^>]*wp-block-query-title[^>]*>Smallmouth Bass</h1>#', $page['html'] );
	}

	public function test_species_details_show_its_photo_scientific_name_other_names_and_description(): void {
		$this->sign_in_as( 'editor' );
		$photo      = $this->upload_to_media_library( Sample_Image::jpeg( 300, 200 )->bytes(), 'bronzeback.jpg' )->get_data()['id'];
		$species_id = Species::create(
			array(
				'name'            => 'Smallmouth Bass',
				'scientific_name' => 'Micropterus dolomieu',
				'other_names'     => array( 'Bronzeback', 'Brown Bass' ),
			)
		);
		$this->assertTrue(
			Species::update(
				$species_id,
				array(
					'description' => "Loves rocky points.\n\nFights hard & jumps <often>.",
					'photo'       => $photo,
				)
			)
		);
		$this->catch_of( $species_id );
		wp_set_current_user( 0 );

		$details = $this->section( 'species-details', $this->request_page( home_url( '/species/smallmouth-bass/' ) )['html'] );

		$this->assertStringContainsString( 'bronzeback', $details, 'The photo should show.' );
		$this->assertStringContainsString( '<i>Micropterus dolomieu</i>', $details );
		$this->assertStringContainsString( 'Also called: Bronzeback, Brown Bass', $details );
		$this->assertStringContainsString( '<p>Loves rocky points.</p>', $details );
		$this->assertStringContainsString( 'Fights hard &amp; jumps &lt;often&gt;.', $details, 'The description is plain text.' );
	}

	public function test_an_empty_field_shows_nothing(): void {
		$this->catch_of( Species::create( array( 'name' => 'Unknown bass' ) ) );

		$page = $this->request_page( home_url( '/species/unknown-bass/' ) );

		$this->assertSame( 200, $page['status'] );
		$this->assertStringNotContainsString( 'wp-block-creel-species-details', $page['html'] );

		Species::update( Species::named( 'Unknown bass' ), array( 'other_names' => array( 'Mystery bass' ) ) );
		$details = $this->section( 'species-details', $this->request_page( home_url( '/species/unknown-bass/' ) )['html'] );

		$this->assertStringContainsString( 'Also called: Mystery bass', $details );
		$this->assertStringNotContainsString( '<img', $details );
		$this->assertStringNotContainsString( '<i>', $details );
		$this->assertStringNotContainsString( 'creel-species-description', $details );
	}

	public function test_a_species_has_no_page_until_one_of_its_catches_is_published(): void {
		$species_id = Species::create(
			array(
				'name'            => 'Rock Bass',
				'scientific_name' => 'Ambloplites rupestris',
			)
		);
		$this->catch_of( $species_id, 'draft' );
		wp_trash_post( $this->catch_of( $species_id ) );

		foreach ( array( '/species/rock-bass/', '/species/rock-bass/feed/', '/?creel_species=rock-bass', '/?creel_species=rock-bass&feed=rss2', '/?taxonomy=creel_species&term=rock-bass' ) as $address ) {
			$page = $this->request_page( home_url( $address ) );
			$this->assertSame( 404, $page['status'], "{$address} should be not found." );
			$this->assertStringNotContainsStringIgnoringCase( 'ambloplites', $page['html'], "{$address} should say nothing of the species." );
			$this->assertStringNotContainsStringIgnoringCase( 'rock bass', $page['html'], "{$address} should say nothing of the species." );
		}

		$this->catch_of( $species_id );

		$this->assertSame( 200, $this->request_page( home_url( '/species/rock-bass/' ) )['status'] );
	}

	public function test_a_species_photo_stays_private_unless_a_species_with_a_page_has_it(): void {
		$this->sign_in_as( 'editor' );
		$shown  = Species::create( array( 'name' => 'Smallmouth Bass' ) );
		$unseen = Species::create( array( 'name' => 'Rock Bass' ) );
		$this->catch_of( $shown );
		$upload        = fn( string $file_name ): int => $this->upload_to_media_library( Sample_Image::jpeg( 300, 200 )->bytes(), $file_name )->get_data()['id'];
		$kept_photo    = $upload( 'smallmouth.jpg' );
		$earlier_photo = $upload( 'smallmouth-earlier.jpg' );
		$merged_photo  = $upload( 'rock-bass.jpg' );
		$other_file    = $upload( 'sunset.jpg' );

		Species::update( $shown, array( 'photo' => $earlier_photo ) );
		Species::update( $shown, array( 'photo' => $kept_photo ) );
		Species::update( $unseen, array( 'photo' => $merged_photo ) );
		$this->assertSame( 'private', get_post_status( $merged_photo ) );
		Species::merge( $unseen, $shown );

		$this->assertSame( 'publish', get_post_status( $kept_photo ) );
		$this->assertSame( 'private', get_post_status( $earlier_photo ) );
		$this->assertSame( 'private', get_post_status( $merged_photo ) );
		$this->assertSame( 'publish', get_post_status( $other_file ) );

		wp_set_current_user( 0 );
		$listed = wp_list_pluck( rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/media' ) )->get_data(), 'id' );
		$this->assertSame( array( $other_file ), $listed );
		$this->assertSame( 401, rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/media/' . $earlier_photo ) )->get_status() );
	}

	public function test_a_catch_links_its_species_to_the_species_page(): void {
		$catch_id = $this->catch_of( Species::create( array( 'name' => 'Smallmouth Bass' ) ) );

		$facts = $this->section( 'catch-facts', $this->request_page( get_permalink( $catch_id ) )['html'] );

		$this->assertStringContainsString( '<a href="' . home_url( '/species/smallmouth-bass/' ) . '">Smallmouth Bass</a>', $facts );
	}

	public function test_lists_and_sitemaps_leave_out_species_with_no_published_catch(): void {
		$seen = Species::create( array( 'name' => 'Smallmouth Bass' ) );
		$this->catch_of( $seen );
		$this->catch_of( Species::create( array( 'name' => 'Rock Bass' ) ), 'draft' );
		Species::create( array( 'name' => 'Glimmerfin Darter' ) );
		$page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:tag-cloud {"taxonomy":"creel_species"} /--><!-- wp:categories {"taxonomy":"creel_species"} /-->'
					. '<!-- wp:terms-query {"termQuery":{"perPage":10,"taxonomy":"creel_species","order":"asc","orderBy":"name","include":[],"hideEmpty":false,"showNested":false,"inherit":false}} --><div class="wp-block-terms-query"><!-- wp:term-template --><!-- wp:term-name /--><!-- /wp:term-template --></div><!-- /wp:terms-query -->',
			)
		);

		$lists    = $this->request_page( get_permalink( $page_id ) )['html'];
		$sitemaps = $this->request_sitemap( home_url( '/?sitemap=taxonomies&sitemap-subtype=creel_species' ) );

		$this->assertStringContainsString( 'Smallmouth Bass', $lists );
		$this->assertStringContainsString( get_term_link( $seen ), $sitemaps );
		foreach ( array( 'Rock Bass', 'Glimmerfin' ) as $unseen ) {
			$this->assertStringNotContainsString( $unseen, $lists );
		}
		foreach ( array( 'rock-bass', 'glimmerfin' ) as $unseen ) {
			$this->assertStringNotContainsString( $unseen, $sitemaps );
		}
	}

	public function test_a_merged_species_page_redirects_to_the_species_it_was_merged_into(): void {
		$kept   = Species::create( array( 'name' => 'Smallmouth Bass' ) );
		$merged = Species::create( array( 'name' => 'Smallie' ) );
		$this->catch_of( $merged );

		Species::merge( $merged, $kept );

		$page = $this->request_page( home_url( '/species/smallie/' ) );
		$this->assertSame( 301, $page['status'] );
		$this->assertSame( home_url( '/species/smallmouth-bass/' ), $page['location'] );
		$feed = $this->request_page( home_url( '/species/smallie/feed/' ) );
		$this->assertSame( 301, $feed['status'] );
		$this->assertSame( get_term_feed_link( $kept, Species::TAXONOMY ), $feed['location'] );
	}

	public function test_an_address_merged_twice_redirects_to_the_last_species(): void {
		$first  = Species::create( array( 'name' => 'Smallie' ) );
		$second = Species::create( array( 'name' => 'Bronzeback' ) );
		$last   = Species::create( array( 'name' => 'Smallmouth Bass' ) );
		$this->catch_of( $first );

		Species::merge( $first, $second );
		Species::merge( $second, $last );

		foreach ( array( '/species/smallie/', '/species/bronzeback/' ) as $address ) {
			$this->assertSame( home_url( '/species/smallmouth-bass/' ), $this->request_page( home_url( $address ) )['location'], "{$address} should redirect." );
		}
	}

	public function test_a_species_that_never_had_a_page_redirects_nowhere(): void {
		$kept   = Species::create( array( 'name' => 'Smallmouth Bass' ) );
		$merged = Species::create( array( 'name' => 'Mystery bass' ) );
		$this->catch_of( $kept );
		$this->catch_of( $merged, 'draft' );

		Species::merge( $merged, $kept );

		$this->assertSame( 404, $this->request_page( home_url( '/species/mystery-bass/' ) )['status'] );
	}

	public function test_a_merged_address_is_not_found_while_the_species_kept_has_no_page(): void {
		$kept   = Species::create( array( 'name' => 'Smallmouth Bass' ) );
		$merged = Species::create( array( 'name' => 'Smallie' ) );
		$catch  = $this->catch_of( $merged );

		Species::merge( $merged, $kept );
		wp_trash_post( $catch );

		$this->assertSame( 404, $this->request_page( home_url( '/species/smallie/' ) )['status'] );
	}

	/**
	 * Adds a catch of a species.
	 *
	 * @param int    $species_id The species' term ID.
	 * @param string $status     publish or draft.
	 * @return int The catch's ID.
	 */
	private function catch_of( int $species_id, string $status = 'publish' ): int {
		$fields = array(
			'species'    => $species_id,
			'local_date' => '2026-06-14',
		);

		return 'publish' === $status ? $this->publish_catch( $fields ) : Catches::create( $fields );
	}
}
