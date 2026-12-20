<?php
/**
 * Tests for a species' page.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Species;
use Creel\Starting_Content;

/**
 * A species' page at /species/<slug>/ uses creel's species layout, which the angler can edit in
 * the Site Editor: its title and its Species details, whose card of figures counts its published
 * catches of all time and links its personal best. A species exists publicly only once one of
 * its catches is published: until then its page is "not found", and every other public output
 * leaves it out too (Public_Terms_Test).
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
		$this->assertSame( array( 'div' ), $this->child_names( $this->details( $page['html'] ) ), 'With nothing else to show, the figures should show alone.' );

		Species::update( Species::named( 'Unknown bass' ), array( 'other_names' => array( 'Mystery bass' ) ) );
		$details = $this->section( 'species-details', $this->request_page( home_url( '/species/unknown-bass/' ) )['html'] );

		$this->assertStringContainsString( 'Also called: Mystery bass', $details );
		$this->assertStringNotContainsString( '<img', $details );
		$this->assertStringNotContainsString( '<i>', $details );
		$this->assertStringNotContainsString( 'creel-species-description', $details );
	}

	public function test_species_details_show_how_many_were_caught_and_the_personal_best_in_a_card_under_the_photo(): void {
		$this->activate_fresh_journal();
		update_option( 'creel_settings', array( 'units' => 'imperial' ) );
		$this->sign_in_as( 'editor' );
		$species_id = Species::create( array( 'name' => 'Walleye' ) );
		$this->assertTrue( Species::update( $species_id, array( 'photo' => $this->upload_to_media_library( Sample_Image::jpeg( 300, 200 )->bytes(), 'walleye.jpg' )->get_data()['id'] ) ) );
		$best = $this->catch_of( $species_id, 'publish', length_cm: 60.96, weight_kg: 2.26796185 );
		$this->catch_of( $species_id, 'publish', length_cm: 45.72 );
		$this->catch_of( $species_id );
		$this->catch_of( Species::create( array( 'name' => 'Yellow Perch' ) ) );
		wp_set_current_user( 0 );

		$details = $this->details( $this->request_page( home_url( '/species/walleye/' ) )['html'] );

		$this->assertSame( array( 'figure', 'div' ), $this->child_names( $details ), 'The figures should sit under the photo.' );
		$card = $this->card( $details );
		$this->assertContains( 'creel-card', $this->classes( $card ) );
		$this->assertContains( 'is-style-tint', $this->classes( $card ), 'The card should be in the default card style.' );
		$this->assertSame(
			array(
				'Caught'        => array( '3', home_url( '/catches/?species=walleye' ), array( 'fish' ) ),
				'Personal best' => array( '24 in · 5 lb', get_permalink( $best ), array( 'trophy' ) ),
			),
			$this->figures( $card ),
			'Every walleye of all time, linking to the Catches page for it, and the biggest, linking to its catch.'
		);
		$this->assertSame( array(), $this->find( $card, './/*[@aria-label]' ), 'The icons should be skipped by screen readers, beside their labels.' );
	}

	public function test_a_hand_picked_personal_best_never_measured_reads_not_measured_and_none_shows_a_dash(): void {
		update_option( 'creel_settings', array( 'units' => 'imperial' ) );
		$picked = $this->catch_of( Species::create( array( 'name' => 'Yellow Perch' ) ), 'publish', hand_picked: true );
		$this->catch_of( Species::named( 'Yellow Perch' ), 'publish', length_cm: 25.4 );
		$this->catch_of( Species::create( array( 'name' => 'Bluegill' ) ) );

		$perch = $this->figures( $this->card( $this->details( $this->request_page( home_url( '/species/yellow-perch/' ) )['html'] ) ) );
		wp_trash_post( Starting_Content::catches_page() );
		$bluegill = $this->card( $this->details( $this->request_page( home_url( '/species/bluegill/' ) )['html'] ) );

		$this->assertSame( array( 'Not measured', get_permalink( $picked ), array( 'trophy' ) ), $perch['Personal best'], 'The angler\'s pick stands over a measured fish.' );
		$this->assertSame(
			array(
				'Caught'        => array( '1', '', array( 'fish' ) ),
				'Personal best' => array( '—', '', array( 'trophy' ) ),
			),
			$this->figures( $bluegill ),
			'A fish never measured is no personal best; with no Catches page, the count links nowhere.'
		);
		$this->assertSame( 'None weighed or measured', $this->text_of( $this->find( $bluegill, './/*[' . $this->has_class( 'screen-reader-text' ) . ']' )[0] ), 'Screen readers should hear words for the dash.' );
	}

	public function test_only_published_catches_count_so_a_species_with_none_shows_no_figures(): void {
		$this->activate_fresh_journal();
		$species_id = Species::create( array( 'name' => 'Rock Bass' ) );
		$this->catch_of( $species_id, 'draft', length_cm: 30.0, hand_picked: true );
		wp_trash_post( $this->catch_of( $species_id, 'publish', length_cm: 35.0 ) );

		$page = $this->request_page( home_url( '/species/rock-bass/' ) );

		$this->assertSame( 404, $page['status'] );
		$this->assertStringNotContainsString( 'wp-block-creel-species-details', $page['html'], 'A species with no published catch should have no figures to show.' );

		$this->catch_of( $species_id );

		$this->assertSame(
			array(
				'Caught'        => array( '1', home_url( '/catches/?species=rock-bass' ), array( 'fish' ) ),
				'Personal best' => array( '—', '', array( 'trophy' ) ),
			),
			$this->figures( $this->card( $this->details( $this->request_page( home_url( '/species/rock-bass/' ) )['html'] ) ) ),
			'The draft and the trashed catch aren\'t counted, and the hand pick on the draft isn\'t the personal best until it\'s published.'
		);
	}

	public function test_the_site_editors_preview_shows_what_goes_where_with_the_two_labels_in_the_card(): void {
		$this->sign_in_as( 'editor' );

		$details = $this->details( $this->preview_block( 'creel/species-details', array( 'className' => 'is-style-outline' ) ) );
		$card    = $this->card( $details );

		$this->assertSame( array( 'p', 'div', 'p', 'p', 'p' ), $this->child_names( $details ), 'The figures should sit under the photo, as on the page.' );
		$this->assertContains( 'is-style-outline', $this->classes( $card ), 'The card should take the style picked on the block.' );
		$this->assertSame( array( 'Caught', 'Personal best' ), array_keys( $this->figures( $card ) ) );
	}

	public function test_species_details_offers_tint_outline_and_accent_with_tint_the_default(): void {
		$styles = WP_Block_Styles_Registry::get_instance()->get_registered_styles_for_block( 'creel/species-details' );

		$this->assertSame(
			array(
				'tint'    => 'Tint',
				'outline' => 'Outline',
				'accent'  => 'Accent',
			),
			array_column( $styles, 'label', 'name' )
		);
		$this->assertSame( array( 'tint' ), array_keys( wp_list_filter( array_column( $styles, null, 'name' ), array( 'is_default' => true ) ) ), 'Tint should be the default.' );
	}

	public function test_a_species_has_no_page_until_one_of_its_catches_is_published(): void {
		$species_id = Species::create(
			array(
				'name'            => 'Rock Bass',
				'scientific_name' => 'Ambloplites rupestris',
			)
		);
		$this->assertSame( 404, $this->request_page( home_url( '/species/rock-bass/' ) )['status'], 'A species with no catch should have no page.' );

		$this->catch_of( $species_id, 'draft' );
		wp_trash_post( $this->catch_of( $species_id ) );

		$this->assertSame( 404, $this->request_page( home_url( '/species/rock-bass/' ) )['status'], 'Nor one with only a draft and a trashed catch.' );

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
	 * The Species details block on a page.
	 *
	 * @param string $html The page.
	 */
	private function details( string $html ): DOMElement {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->section( 'species-details', $html ), LIBXML_NOERROR | LIBXML_NOWARNING );

		return ( new DOMXPath( $document ) )->query( '//body/div' )->item( 0 );
	}

	/**
	 * Species details' card of figures, checking it's a card in its box.
	 *
	 * @param DOMElement $details The block.
	 * @return DOMElement The card, a dl.
	 */
	private function card( DOMElement $details ): DOMElement {
		$cards = $this->find( $details, './div[' . $this->has_class( 'creel-species-figures' ) . ']/dl[' . $this->has_class( 'creel-card' ) . ']' );
		$this->assertCount( 1, $cards, 'The block should hold one card of figures.' );

		return $cards[0];
	}

	/**
	 * An element's children's tag names, in order.
	 *
	 * @param DOMElement $element The element.
	 * @return string[]
	 */
	private function child_names( DOMElement $element ): array {
		return array_map( static fn( DOMElement $child ): string => $child->nodeName, $this->find( $element, './*' ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
	}

	/**
	 * The figures in Species details' card.
	 *
	 * @param DOMElement $card The card, a dl.
	 * @return array<string, array{string, string, string[]}> Each figure's value as it shows, its
	 *         link ('' for none) and the icons by its label, by the label.
	 */
	private function figures( DOMElement $card ): array {
		$figures = array();
		foreach ( $this->find( $card, './div' ) as $figure ) {
			$label = $this->find( $figure, './dt' )[0];
			$value = $this->find( $figure, './dd' )[0];
			$link  = $this->find( $value, './/a' );

			$figures[ $this->text_of( $label ) ] = array(
				$this->text_of( $value, false ),
				$link ? $link[0]->getAttribute( 'href' ) : '',
				array_map( static fn( DOMElement $icon ): string => (string) preg_replace( '/^.*\bcreel-icon-(\S+).*$/', '$1', $icon->getAttribute( 'class' ) ), $this->find( $label, './/*[local-name()="svg"]' ) ),
			);
		}

		return $figures;
	}

	/**
	 * Adds a catch of a species.
	 *
	 * @param int        $species_id  The species' term ID.
	 * @param string     $status      publish or draft.
	 * @param float|null $length_cm   Its length, or null if it wasn't measured.
	 * @param float|null $weight_kg   Its weight, or null if it wasn't weighed.
	 * @param bool       $hand_picked Whether the angler picked it as the species' personal best.
	 * @return int The catch's ID.
	 */
	private function catch_of( int $species_id, string $status = 'publish', ?float $length_cm = null, ?float $weight_kg = null, bool $hand_picked = false ): int {
		$fields = array_filter(
			array(
				'species'     => $species_id,
				'local_date'  => '2026-06-14',
				'length_cm'   => $length_cm,
				'weight_kg'   => $weight_kg,
				'hand_picked' => $hand_picked,
			)
		);

		return 'publish' === $status ? $this->publish_catch( $fields ) : Catches::create( $fields );
	}
}
