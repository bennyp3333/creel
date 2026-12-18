<?php
/**
 * Tests for the terms visitors may not see.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Locations;
use Creel\Species;

/**
 * Locations and species are public taxonomies: a term has a page, feeds and a place in lists of
 * terms. Each taxonomy decides which of its terms the public sees (Location_Page_Test,
 * Species_Page_Test); what happens to the others is the same for both. A term the public can't see
 * is "not found" at every address that names it, alone or among others, with no word of it, and
 * lists of terms, sitemaps and the search route leave it out.
 */
final class Public_Terms_Test extends Journal_Test_Case {

	/**
	 * The public taxonomies.
	 *
	 * @return array<string, array{string}>
	 */
	public static function public_taxonomies(): array {
		return array(
			'locations' => array( Locations::TAXONOMY ),
			'species'   => array( Species::TAXONOMY ),
		);
	}

	/**
	 * Its page, its feeds, and lists filtered by it, by any query variable that can name it.
	 *
	 * @dataProvider public_taxonomies
	 *
	 * @param string $taxonomy The taxonomy.
	 */
	public function test_every_address_naming_a_term_the_public_cant_see_is_not_found( string $taxonomy ): void {
		$journal = $this->journal_with_unseen_terms( $taxonomy );
		$seen    = array_key_first( $journal['seen'] );

		foreach ( array_keys( $journal['unseen'] ) as $unseen ) {
			$addresses = array(
				"/{$journal['base']}/{$unseen}/",
				"/{$journal['base']}/{$unseen}/feed/",
				"/?{$taxonomy}={$unseen}",
				"/?{$taxonomy}={$unseen}&feed=rss2",
				"/?taxonomy={$taxonomy}&term={$unseen}",
				"/?{$taxonomy}={$seen},{$unseen}",
				"/?{$taxonomy}={$seen}+{$unseen}",
				"/?taxonomy={$taxonomy}&term={$seen},{$unseen}",
			);
			foreach ( $addresses as $address ) {
				$page = $this->request_page( home_url( $address ) );
				$this->assertSame( 404, $page['status'], "{$address} should be not found." );
				$this->assertNothingOfUnseenTermsIn( $journal, $page['html'], "{$address} should say nothing of the term." );
			}
		}
	}

	/**
	 * Nothing else is refused. WordPress redirects some of these addresses to the term's page.
	 *
	 * @dataProvider public_taxonomies
	 *
	 * @param string $taxonomy The taxonomy.
	 */
	public function test_the_addresses_of_terms_the_public_sees_are_not_refused( string $taxonomy ): void {
		$journal       = $this->journal_with_unseen_terms( $taxonomy );
		list( $a, $b ) = array_keys( $journal['seen'] );
		$addresses     = array(
			"/?{$taxonomy}={$a}",
			"/?taxonomy={$taxonomy}&term={$a}",
			"/?{$taxonomy}={$a},{$b}",
			"/?{$taxonomy}={$a}+{$b}",
		);

		$this->assertSame( 200, $this->request_page( home_url( "/{$journal['base']}/{$a}/" ) )['status'] );
		foreach ( $addresses as $address ) {
			$this->assertNotSame( 404, $this->request_page( home_url( $address ) )['status'], "{$address} should not be refused." );
		}
	}

	/**
	 * The Tag Cloud, Categories (as a list or a dropdown) and Terms Query blocks, even when a Terms
	 * Query picks unseen terms by hand.
	 *
	 * @dataProvider public_taxonomies
	 *
	 * @param string $taxonomy The taxonomy.
	 */
	public function test_lists_of_terms_leave_out_those_the_public_cant_see( string $taxonomy ): void {
		$journal = $this->journal_with_unseen_terms( $taxonomy );
		$list    = '{"perPage":10,"taxonomy":"' . $taxonomy . '","order":"asc","orderBy":"name","include":[],"hideEmpty":false,"showNested":false,"inherit":false}';
		$chosen  = '{"perPage":10,"taxonomy":"' . $taxonomy . '","order":"asc","orderBy":"name","include":[' . implode( ',', $journal['unseen'] ) . '],"hideEmpty":false,"showNested":false,"inherit":false}';
		$page    = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:tag-cloud {"taxonomy":"' . $taxonomy . '"} /-->'
					. '<!-- wp:categories {"taxonomy":"' . $taxonomy . '"} /-->'
					. '<!-- wp:categories {"taxonomy":"' . $taxonomy . '","displayAsDropdown":true} /-->'
					. '<!-- wp:terms-query {"termQuery":' . $list . '} --><div class="wp-block-terms-query"><!-- wp:term-template --><!-- wp:term-name /--><!-- /wp:term-template --></div><!-- /wp:terms-query -->'
					. '<!-- wp:terms-query {"termQuery":' . $chosen . '} --><div class="wp-block-terms-query"><!-- wp:term-template --><!-- wp:term-name /--><!-- /wp:term-template --></div><!-- /wp:terms-query -->',
			)
		);

		$html = $this->request_page( get_permalink( $page ) )['html'];

		foreach ( $journal['seen'] as $term_id ) {
			$this->assertStringContainsString( get_term( $term_id )->name, $html, 'The lists should show the terms the public can see.' );
		}
		$this->assertNothingOfUnseenTermsIn( $journal, $html );
	}

	/**
	 * The taxonomy's sitemap.
	 *
	 * @dataProvider public_taxonomies
	 *
	 * @param string $taxonomy The taxonomy.
	 */
	public function test_the_sitemaps_list_only_terms_the_public_can_see( string $taxonomy ): void {
		$journal = $this->journal_with_unseen_terms( $taxonomy );

		$sitemap = $this->request_sitemap( home_url( "/?sitemap=taxonomies&sitemap-subtype={$taxonomy}" ) );

		$this->assertSame( count( $journal['seen'] ), substr_count( $sitemap, '<url>' ) );
		foreach ( $journal['seen'] as $term_id ) {
			$this->assertStringContainsString( get_term_link( $term_id ), $sitemap );
		}
		$this->assertNothingOfUnseenTermsIn( $journal, $sitemap );
	}

	/**
	 * The search route is public, whoever asks; the editors' own route lists every term.
	 *
	 * @dataProvider public_taxonomies
	 *
	 * @param string $taxonomy The taxonomy.
	 */
	public function test_the_search_route_finds_no_term_the_public_cant_see_even_for_the_owner( string $taxonomy ): void {
		$journal = $this->journal_with_unseen_terms( $taxonomy );
		$this->sign_in_as( 'administrator' );

		$found = $this->rest(
			'GET',
			'/wp/v2/search',
			array(
				'type'    => 'term',
				'subtype' => $taxonomy,
			)
		)->get_data();
		$every = $this->rest(
			'GET',
			'/wp/v2/' . get_taxonomy( $taxonomy )->rest_base,
			array(
				'per_page' => 100,
				'context'  => 'edit',
			)
		)->get_data();

		$this->assertEqualsCanonicalizing( array_values( $journal['seen'] ), wp_list_pluck( $found, 'id' ) );
		$this->assertEqualsCanonicalizing( array( ...array_values( $journal['seen'] ), ...array_values( $journal['unseen'] ) ), wp_list_pluck( $every, 'id' ) );
	}

	/**
	 * Fills the journal with two terms of a taxonomy that the public sees and three it doesn't.
	 * Locations: a Hidden one, one with only a draft, and one whose only catch hides where it was
	 * made. Species: one with no catch, one with only a draft, and one whose catch was trashed.
	 *
	 * @param string $taxonomy The taxonomy.
	 * @return array{base: string, seen: array<string, int>, unseen: array<string, int>, words: string[]} The terms' addresses
	 *         start at base. Seen and unseen give the terms' IDs by slug; words are in the unseen
	 *         terms' names and in nothing else.
	 */
	private function journal_with_unseen_terms( string $taxonomy ): array {
		if ( Locations::TAXONOMY === $taxonomy ) {
			$at = fn( int $location_id, array $fields = array() ): array => $fields + array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'location'   => $location_id,
			);

			$seen = array(
				'mckinley-marina' => Locations::create( 'McKinley Marina' ),
				'bradford-beach'  => Locations::create( 'Bradford Beach', array( 'privacy_level' => 'exact' ) ),
			);
			foreach ( $seen as $location_id ) {
				$this->publish_catch( $at( $location_id ) );
			}
			$unseen = array(
				'secret-pond' => Locations::create( 'Secret Pond', array( 'privacy_level' => 'hidden' ) ),
				'drafty-cove' => Locations::create( 'Drafty Cove' ),
				'quiet-bay'   => Locations::create( 'Quiet Bay' ),
			);
			$this->publish_catch( $at( $unseen['secret-pond'] ) );
			Catches::create( $at( $unseen['drafty-cove'] ) );
			$this->publish_catch( $at( $unseen['quiet-bay'], array( 'privacy_level' => 'hidden' ) ) );

			return array(
				'base'   => 'locations',
				'seen'   => $seen,
				'unseen' => $unseen,
				'words'  => array( 'secret', 'drafty', 'quiet' ),
			);
		}

		$of = fn( int $species_id ): array => array(
			'species'    => $species_id,
			'local_date' => '2026-06-14',
		);

		$seen = array(
			'smallmouth-bass' => Species::create( array( 'name' => 'Smallmouth Bass' ) ),
			'walleye'         => Species::create( array( 'name' => 'Walleye' ) ),
		);
		foreach ( $seen as $species_id ) {
			$this->publish_catch( $of( $species_id ) );
		}
		$unseen = array(
			'glimmerfin-darter' => Species::create(
				array(
					'name'            => 'Glimmerfin Darter',
					'scientific_name' => 'Etheostoma fictum',
				)
			),
			'longear-sunfish'   => Species::create( array( 'name' => 'Longear Sunfish' ) ),
			'warmouth'          => Species::create( array( 'name' => 'Warmouth' ) ),
		);
		Catches::create( $of( $unseen['longear-sunfish'] ) );
		wp_trash_post( $this->publish_catch( $of( $unseen['warmouth'] ) ) );

		return array(
			'base'   => 'species',
			'seen'   => $seen,
			'unseen' => $unseen,
			'words'  => array( 'glimmerfin', 'etheostoma', 'longear', 'warmouth' ),
		);
	}

	/**
	 * Asserts that an output names none of the terms journal_with_unseen_terms() keeps unseen, not
	 * even in an address or a class.
	 *
	 * @param array{words: string[]} $journal The journal.
	 * @param string                 $output  The output.
	 * @param string                 $message What the assertion checks.
	 */
	private function assertNothingOfUnseenTermsIn( array $journal, string $output, string $message = '' ): void {
		foreach ( $journal['words'] as $word ) {
			$this->assertStringNotContainsStringIgnoringCase( $word, $output, $message );
		}
	}
}
