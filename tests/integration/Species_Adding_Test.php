<?php
/**
 * Tests for adding species.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Species;

/**
 * The species field adds a species through creel's route: from a fish on the species list, with
 * its names filled in, or under any name typed. Two species never share a name. The fish are on a
 * made-up list (use_sample_list()), except where the list as it ships is read.
 */
final class Species_Adding_Test extends Journal_Test_Case {

	public function test_a_typed_name_becomes_a_species(): void {
		$this->sign_in_as( 'editor' );

		$answer = $this->rest( 'POST', '/creel/v1/species', array( 'name' => ' Tiger Muskie ' ) );

		$this->assertSame( 201, $answer->get_status() );
		$species = Species::get( $answer->get_data()['id'] );
		$this->assertSame( 'Tiger Muskie', $species->name );
		$this->assertSame( '', $species->scientific_name );
		$this->assertSame( array(), $species->other_names );
		$this->assertNull( $species->list_fish );
	}

	public function test_a_typed_name_keeps_its_quotes_and_backslashes(): void {
		$this->sign_in_as( 'editor' );

		$answer = $this->rest( 'POST', '/creel/v1/species', array( 'name' => 'Sample "Tiger" \\ Muskie' ) );

		$this->assertSame( 'Sample "Tiger" \\ Muskie', Species::get( $answer->get_data()['id'] )->name );
	}

	public function test_a_list_fish_becomes_a_species_with_its_names_filled_in_and_the_fish_remembered(): void {
		$this->sign_in_as( 'editor' );
		$this->use_sample_list();

		// Its extra names (Sample Rockfish) are searched by the picker, but not copied.
		$answer = $this->rest( 'POST', '/creel/v1/species', array( 'list_fish' => 'itis:900010' ) );

		$this->assertSame( 201, $answer->get_status() );
		$species = Species::get( $answer->get_data()['id'] );
		$this->assertSame( 'Sample Striped Bass', $species->name );
		$this->assertSame( 'Fictus striatus', $species->scientific_name );
		$this->assertSame( array(), $species->other_names );
		$this->assertSame( 'itis:900010', $species->list_fish );
	}

	public function test_a_fish_on_the_species_list_as_it_ships_becomes_a_species(): void {
		$this->sign_in_as( 'editor' );

		$species = Species::get( $this->rest( 'POST', '/creel/v1/species', array( 'list_fish' => 'itis:167680' ) )->get_data()['id'] );

		$this->assertSame( 'Striped Bass', $species->name );
		$this->assertSame( 'Morone saxatilis', $species->scientific_name );
	}

	public function test_the_new_species_comes_back_as_the_angler_species_route_gives_it(): void {
		$this->sign_in_as( 'editor' );
		$this->use_sample_list();

		$answer = $this->rest( 'POST', '/creel/v1/species', array( 'list_fish' => 'itis:900010' ) )->get_data();

		$this->assertSame( $this->rest( 'GET', '/creel/v1/species/mine' )->get_data()[0], $answer );
		$this->assertSame( 'Sample Striped Bass', $answer['name'] );
	}

	public function test_a_list_fish_with_no_english_name_takes_its_scientific_name(): void {
		$this->sign_in_as( 'editor' );
		$this->use_sample_list();

		$species = Species::get( $this->rest( 'POST', '/creel/v1/species', array( 'list_fish' => 'wikidata:Q900020' ) )->get_data()['id'] );

		$this->assertSame( 'Fictus nudus', $species->name );
		$this->assertSame( 'Fictus nudus', $species->scientific_name );
	}

	/**
	 * Names another species uses, in any case.
	 *
	 * @return array<string, array{string}>
	 */
	public static function names_in_use(): array {
		return array(
			'its name'               => array( 'smallmouth bass' ),
			'its scientific name'    => array( 'Micropterus Dolomieu' ),
			'one of its other names' => array( ' BRONZEBACK' ),
		);
	}

	/**
	 * Typed as a new species' name.
	 *
	 * @dataProvider names_in_use
	 *
	 * @param string $typed A name another species uses.
	 */
	public function test_a_name_another_species_uses_is_refused_naming_that_species( string $typed ): void {
		$this->sign_in_as( 'editor' );
		$smallmouth = $this->smallmouth_bass();

		$answer = $this->rest( 'POST', '/creel/v1/species', array( 'name' => $typed ) );

		$this->assertSame( 409, $answer->get_status() );
		$this->assertSame( 'Smallmouth Bass already uses this name.', $answer->get_data()['message'] );
		$this->assertSame(
			array(
				'id'   => $smallmouth,
				'name' => 'Smallmouth Bass',
				'link' => get_edit_term_link( $smallmouth, Species::TAXONOMY ),
			),
			$answer->get_data()['data']['species']
		);
		$this->assertCount(
			1,
			get_terms(
				array(
					'taxonomy'             => Species::TAXONOMY,
					'hide_empty'           => false,
					// Every species stored, not only those the public sees.
					Species::EVERY_SPECIES => true,
				)
			)
		);
	}

	/**
	 * A name a species has, and the same name typed another way.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function names_told_apart_only_by_their_letters(): array {
		return array(
			'an accent'           => array( 'Sample Tucunaré', 'sample tucunare' ),
			'a letter with a bar' => array( 'Sample Ørret', 'Sample Orret' ),
			'a joined letter'     => array( 'Sample Æble', 'sample aeble' ),
			'a sharp s'           => array( 'Sample Straße', 'Sample Strasse' ),
		);
	}

	/**
	 * Names are told apart as the picker's search tells them apart.
	 *
	 * @dataProvider names_told_apart_only_by_their_letters
	 *
	 * @param string $name  A species' name.
	 * @param string $typed The same name, typed another way.
	 */
	public function test_a_name_differing_only_in_accents_or_special_letters_is_refused( string $name, string $typed ): void {
		$this->sign_in_as( 'editor' );
		Species::create( array( 'name' => $name ) );

		$this->assertSame( 409, $this->rest( 'POST', '/creel/v1/species', array( 'name' => $typed ) )->get_status() );
	}

	public function test_the_names_of_the_fish_a_species_came_from_are_refused_even_once_renamed(): void {
		$this->sign_in_as( 'editor' );
		$this->use_sample_list();
		$smallie = Species::create_from_list( 'itis:900030' );
		Species::update(
			$smallie,
			array(
				'name'            => 'Smallie',
				'scientific_name' => '',
			)
		);

		// The picker finds Smallie by them, so a second species would never be offered.
		foreach ( array( 'sample smallmouth bass', 'Fictus Dolomieu' ) as $typed ) {
			$answer = $this->rest( 'POST', '/creel/v1/species', array( 'name' => $typed ) );

			$this->assertSame( 409, $answer->get_status(), $typed );
			$this->assertSame( 'Smallie already uses this name.', $answer->get_data()['message'] );
		}
		// The fish's extra names may be another fish's.
		$this->assertSame( 201, $this->rest( 'POST', '/creel/v1/species', array( 'name' => 'Sample Bronzeback' ) )->get_status() );
	}

	public function test_a_list_fish_whose_scientific_name_a_species_uses_is_refused(): void {
		$this->sign_in_as( 'editor' );
		$this->use_sample_list();
		Species::create(
			array(
				'name'            => 'Striper',
				'scientific_name' => 'Fictus striatus',
			)
		);

		$answer = $this->rest( 'POST', '/creel/v1/species', array( 'list_fish' => 'itis:900010' ) );

		$this->assertSame( 409, $answer->get_status() );
		$this->assertSame( 'Striper already uses this name.', $answer->get_data()['message'] );
	}

	public function test_a_list_fish_a_species_came_from_is_refused_even_once_renamed(): void {
		$this->sign_in_as( 'editor' );
		$this->use_sample_list();
		$striper = Species::create_from_list( 'itis:900010' );
		Species::update(
			$striper,
			array(
				'name'            => 'Striper',
				'scientific_name' => '',
			)
		);

		$answer = $this->rest( 'POST', '/creel/v1/species', array( 'list_fish' => 'itis:900010' ) );

		$this->assertSame( 409, $answer->get_status() );
		$this->assertSame( 'Striper already came from this fish on the species list.', $answer->get_data()['message'] );
		$this->assertSame( $striper, $answer->get_data()['data']['species']['id'] );
	}

	public function test_wordpresss_own_save_finds_the_species_using_a_name_and_adds_none(): void {
		$this->sign_in_as( 'editor' );
		$smallmouth = $this->smallmouth_bass();
		$catch_id   = Catches::create( array( 'species' => 'Walleye' ) );

		// As WordPress's own saves give species, by name, such as WP-CLI's wp post update --tax_input.
		wp_update_post(
			array(
				'ID'        => $catch_id,
				'tax_input' => array( Catches::SPECIES => 'Bronzeback' ),
			)
		);

		$this->assertSame( $smallmouth, Catches::get( $catch_id )->species->term_id );
		$this->assertSame( array( 'Smallmouth Bass', 'Walleye' ), wp_list_pluck( Species::all(), 'name' ) );
	}

	public function test_wordpresss_own_ways_of_adding_a_species_refuse_a_name_another_uses(): void {
		$this->sign_in_as( 'editor' );
		$this->smallmouth_bass();

		// WordPress's species route, and the Species screen's Add form, which calls wp_insert_term().
		$this->assertSame( 409, $this->rest( 'POST', '/wp/v2/species', array( 'name' => 'Micropterus dolomieu' ) )->get_status() );
		$refused = wp_insert_term( 'Smallie', Species::TAXONOMY );

		$this->assertWPError( $refused );
		$this->assertSame( 'Smallmouth Bass already uses this name.', $refused->get_error_message() );
		$this->assertCount( 1, Species::all() );
	}

	public function test_a_fish_not_on_the_list_is_refused(): void {
		$this->sign_in_as( 'editor' );
		$this->use_sample_list();

		$answer = $this->rest( 'POST', '/creel/v1/species', array( 'list_fish' => 'itis:0' ) );

		$this->assertSame( 404, $answer->get_status() );
		$this->assertSame(
			array(),
			get_terms(
				array(
					'taxonomy'             => Species::TAXONOMY,
					'hide_empty'           => false,
					// Every species stored, not only those the public sees.
					Species::EVERY_SPECIES => true,
				)
			)
		);
	}

	/**
	 * Adds Smallmouth Bass, with a scientific name and other names.
	 *
	 * @return int Its term ID.
	 */
	private function smallmouth_bass(): int {
		$smallmouth = Species::create(
			array(
				'name'            => 'Smallmouth Bass',
				'scientific_name' => 'Micropterus dolomieu',
			)
		);
		Species::update( $smallmouth, array( 'other_names' => array( 'Smallie', 'Bronzeback' ) ) );

		return $smallmouth;
	}

	/**
	 * Has creel read a made-up species list: a fish with an extra name, one with no English name,
	 * and one to rename.
	 */
	private function use_sample_list(): void {
		$this->use_species_list(
			array( 'itis:900010', 'Fictus striatus', 31, array( 'en' => array( 'Sample Striped Bass', 'Sample Rockfish' ) ) ),
			array( 'wikidata:Q900020', 'Fictus nudus', 2, (object) array() ),
			array( 'itis:900030', 'Fictus dolomieu', 30, array( 'en' => array( 'Sample Smallmouth Bass', 'Sample Bronzeback' ) ) )
		);
	}
}
