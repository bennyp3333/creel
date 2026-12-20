<?php
/**
 * Tests for a personal best the angler sets by hand.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Public_View;
use Creel\Species;

/**
 * The angler ticks "Personal best" on a catch to make it their pick of its species, such as a big
 * fish they forgot to measure. It stands until they untick it or tick another, counts once the
 * catch is published, and goes when the catch's species changes.
 */
final class Catch_Hand_Pick_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->sign_in_as( 'administrator' );
	}

	public function test_ticking_personal_best_makes_this_fish_the_anglers_pick_and_unticks_the_species_other_pick(): void {
		$this->publish_catch( $this->walleye( '2026-05-01', array( 'weight_kg' => 5.0 ) ) );
		$forgot = $this->publish_catch( $this->walleye( '2026-05-02' ) );
		$other  = $this->publish_catch( $this->walleye( '2026-05-03', array( 'weight_kg' => 2.0 ) ) );
		$perch  = $this->publish_catch(
			array(
				'species'    => 'Yellow Perch',
				'local_date' => '2026-05-04',
			)
		);

		$answer = $this->save_catch( $forgot, $this->ticked( true ) );
		$this->assertTrue( $answer['personal_best']['hand_picked'], 'The catch is stored as the pick.' );
		$this->assertSame( $forgot, $this->best_of( 'Walleye' ), 'A fish never measured can be the personal best by hand.' );

		$this->save_catch( $perch, $this->ticked( true ) );
		$this->save_catch( $other, $this->ticked( true ) );
		$this->assertFalse( $this->read_catch( $forgot )['personal_best']['hand_picked'], 'Ticking another of the species unticks it.' );
		$this->assertTrue( $this->read_catch( $perch )['personal_best']['hand_picked'], 'Another species keeps its own pick.' );
		$this->assertSame( $other, $this->best_of( 'Walleye' ) );
		$this->assertSame( $perch, $this->best_of( 'Yellow Perch' ) );
	}

	public function test_a_hand_pick_stands_when_a_bigger_fish_comes_in_until_the_angler_unticks_it(): void {
		$picked = $this->publish_catch( $this->walleye( '2026-05-01', array( 'weight_kg' => 2.0 ) ) );
		$this->save_catch( $picked, $this->ticked( true ) );

		$bigger = $this->publish_catch( $this->walleye( '2026-05-02', array( 'weight_kg' => 4.0 ) ) );
		$this->assertSame( $picked, $this->best_of( 'Walleye' ), 'creel doesn\'t guess whether a bigger fish beats the angler\'s pick.' );

		$answer = $this->save_catch( $picked, $this->ticked( false ) );
		$this->assertFalse( $answer['personal_best']['hand_picked'] );
		$this->assertSame( $bigger, $this->best_of( 'Walleye' ), 'Unticking it hands the choice back to creel.' );
	}

	public function test_the_biggest_sort_ignores_hand_picks_and_the_flag_follows_the_hand_pick(): void {
		$bigger = $this->publish_catch( $this->walleye( '2026-05-01', array( 'weight_kg' => 4.0 ) ) );
		$picked = $this->publish_catch( $this->walleye( '2026-05-02', array( 'weight_kg' => 2.0 ) ) );
		$this->save_catch( $picked, $this->ticked( true ) );

		$cards = $this->cards( '<!-- wp:creel/catch-list {"source":"all","order":"biggest"} /-->' );
		$this->assertSame( array( $bigger, $picked ), array_keys( $cards ), 'Biggest ranks by size only.' );
		$this->assertCount( 0, $this->flags_in( $cards[ $bigger ] ) );
		$this->assertCount( 1, $this->flags_in( $cards[ $picked ] ), 'The trophy marks the angler\'s pick.' );
	}

	public function test_a_hand_pick_on_a_draft_or_in_the_trash_counts_only_once_its_catch_is_published(): void {
		$creels = $this->publish_catch( $this->walleye( '2026-05-01', array( 'weight_kg' => 4.0 ) ) );
		$draft  = Catches::create( $this->walleye( '2026-05-02' ) );
		$this->save_catch( $draft, $this->ticked( true ) );
		$this->assertTrue( $this->read_catch( $draft )['personal_best']['hand_picked'], 'The tick is kept on the draft.' );
		$this->assertSame( $creels, $this->best_of( 'Walleye' ), 'Visitors see creel\'s pick meanwhile.' );

		$this->save_catch( $draft, array( 'status' => 'publish' ) );
		$this->assertSame( $draft, $this->best_of( 'Walleye' ), 'It counts once published.' );

		wp_trash_post( $draft );
		$this->assertSame( $creels, $this->best_of( 'Walleye' ), 'In the Trash, it doesn\'t count.' );

		wp_untrash_post( $draft );
		$this->save_catch( $draft, array( 'status' => 'publish' ) );
		$this->assertSame( $draft, $this->best_of( 'Walleye' ), 'Restored and published, it counts again: the tick followed it.' );
	}

	public function test_ticking_a_catch_unticks_the_species_pick_in_the_trash_so_restoring_it_leaves_one(): void {
		$trashed = $this->publish_catch( $this->walleye( '2026-05-01' ) );
		$this->save_catch( $trashed, $this->ticked( true ) );
		wp_trash_post( $trashed );

		$picked = $this->publish_catch( $this->walleye( '2026-05-02' ) );
		$this->save_catch( $picked, $this->ticked( true ) );
		wp_untrash_post( $trashed );

		$this->assertFalse( Catches::get( $trashed )->hand_picked );
		$this->assertTrue( Catches::get( $picked )->hand_picked );
	}

	public function test_changing_a_hand_picked_catchs_species_clears_the_pick_and_the_new_species_keeps_its_own(): void {
		$walleye = $this->publish_catch( $this->walleye( '2026-05-01', array( 'weight_kg' => 4.0 ) ) );
		$moved   = $this->publish_catch( $this->walleye( '2026-05-02', array( 'weight_kg' => 1.0 ) ) );
		$sauger  = $this->publish_catch( $this->walleye( '2026-05-03', array( 'species' => 'Sauger' ) ) );
		$this->save_catch( $moved, $this->ticked( true ) );
		$this->save_catch( $sauger, $this->ticked( true ) );

		$answer = $this->save_catch( $moved, array( 'species' => array( $this->species_id( 'Sauger' ) ) ) );

		$this->assertFalse( $answer['personal_best']['hand_picked'], 'The pick is cleared.' );
		$this->assertSame( $walleye, $this->best_of( 'Walleye' ), 'The old species goes back to creel\'s pick.' );
		$this->assertSame( $sauger, $this->best_of( 'Sauger' ), 'The new species keeps its own pick.' );
		$this->assertTrue( $this->read_catch( $sauger )['personal_best']['hand_picked'] );
	}

	public function test_a_catch_given_a_new_species_and_ticked_in_one_save_is_the_new_species_pick(): void {
		$sauger = $this->publish_catch( $this->walleye( '2026-05-01', array( 'species' => 'Sauger' ) ) );
		$this->save_catch( $sauger, $this->ticked( true ) );
		$moved = $this->publish_catch( $this->walleye( '2026-05-02' ) );

		$answer = $this->save_catch( $moved, array( 'species' => array( $this->species_id( 'Sauger' ) ) ) + $this->ticked( true ) );

		$this->assertTrue( $answer['personal_best']['hand_picked'] );
		$this->assertSame( $moved, $this->best_of( 'Sauger' ) );
		$this->assertFalse( $this->read_catch( $sauger )['personal_best']['hand_picked'], 'One per species.' );
	}

	public function test_a_species_given_by_wordpress_itself_clears_the_pick_too(): void {
		$moved = $this->publish_catch( $this->walleye( '2026-05-01', array( 'weight_kg' => 1.0 ) ) );
		$this->save_catch( $moved, $this->ticked( true ) );

		wp_update_post(
			array(
				'ID'        => $moved,
				'tax_input' => array( Catches::SPECIES => array( 'Sauger' ) ),
			)
		);

		$this->assertFalse( Catches::get( $moved )->hand_picked );
		$this->assertSame( $moved, $this->best_of( 'Sauger' ), 'It\'s creel\'s pick of its new species, the only one.' );
		$this->assertNull( $this->best_of( 'Walleye' ) );
	}

	public function test_merging_a_species_clears_its_pick_and_the_kept_species_pick_stays(): void {
		$kept   = $this->publish_catch( $this->walleye( '2026-05-01' ) );
		$merged = $this->publish_catch( $this->walleye( '2026-05-02', array( 'species' => 'Walleye (unsure)' ) ) );
		$this->save_catch( $kept, $this->ticked( true ) );
		$this->save_catch( $merged, $this->ticked( true ) );

		$this->assertTrue( Species::merge( $this->species_id( 'Walleye (unsure)' ), $this->species_id( 'Walleye' ) ) );

		$this->assertFalse( Catches::get( $merged )->hand_picked );
		$this->assertTrue( Catches::get( $kept )->hand_picked );
		$this->assertSame( $kept, $this->best_of( 'Walleye' ) );
	}

	public function test_a_catch_with_no_species_cant_be_picked(): void {
		$catch_id = Catches::create( array( 'local_date' => '2026-05-01' ) );

		$answer = $this->save_catch( $catch_id, $this->ticked( true ) );

		$this->assertFalse( $answer['personal_best']['hand_picked'] );
	}

	public function test_the_route_says_whether_this_fish_is_creels_pick_weighing_a_draft_against_the_published_catches(): void {
		$small = $this->publish_catch( $this->walleye( '2026-05-01', array( 'weight_kg' => 1.0 ) ) );
		$this->assertSame(
			array(
				'hand_picked'   => false,
				'creels_pick'   => true,
				'standing_pick' => null,
				'beats_pick'    => false,
			),
			$this->read_catch( $small )['personal_best']
		);

		$draft = Catches::create( $this->walleye( '2026-05-02', array( 'weight_kg' => 3.0 ) ) );
		$this->assertTrue( $this->read_catch( $draft )['personal_best']['creels_pick'], 'A draft being filled in is weighed against the published catches.' );
		$this->assertTrue( $this->read_catch( $small )['personal_best']['creels_pick'], 'Other drafts don\'t count.' );

		$smaller = Catches::create( $this->walleye( '2026-05-03', array( 'weight_kg' => 0.5 ) ) );
		$this->assertFalse( $this->read_catch( $smaller )['personal_best']['creels_pick'] );
		$this->assertFalse( $this->read_catch( Catches::create( array( 'local_date' => '2026-05-04' ) ) )['personal_best']['creels_pick'], 'A catch with no species is no one\'s pick.' );
	}

	public function test_the_route_names_the_anglers_standing_pick_beside_another_catch_of_its_species(): void {
		$picked = $this->publish_catch(
			$this->walleye(
				'2026-04-04',
				array(
					'title'     => 'The one that got weighed late',
					'length_cm' => 40.0,
				)
			)
		);
		$this->save_catch( $picked, $this->ticked( true ) );
		$bigger = Catches::create( $this->walleye( '2026-05-02', array( 'weight_kg' => 3.0 ) ) );
		$this->publish_catch( $this->walleye( '2026-05-03', array( 'weight_kg' => 4.0 ) ) );
		$beats = Catches::create( $this->walleye( '2026-05-04', array( 'weight_kg' => 5.0 ) ) );

		$this->assertNull( $this->read_catch( $picked )['personal_best']['standing_pick'], 'Beside itself, it\'s hand_picked.' );
		$this->assertSame(
			array(
				'hand_picked'   => false,
				'creels_pick'   => true,
				'standing_pick' => array(
					'id'    => $picked,
					'title' => 'The one that got weighed late',
					'date'  => 'April 4, 2026',
					'link'  => admin_url( "post.php?post={$picked}&action=edit" ),
				),
				'beats_pick'    => true,
			),
			$this->read_catch( $beats )['personal_best'],
			'The editor\'s hint: the pick stands, and this fish beats every other of its species.'
		);
		$this->assertFalse( $this->read_catch( $bigger )['personal_best']['beats_pick'], 'Bigger than the pick, but not than every other fish: no hint.' );

		wp_trash_post( $picked );
		$this->assertNull( $this->read_catch( $beats )['personal_best']['standing_pick'], 'A pick in the Trash doesn\'t stand.' );
	}

	public function test_no_fish_beats_a_pick_never_measured_as_creel_cant_tell_which_is_bigger(): void {
		$forgot = $this->publish_catch( $this->walleye( '2026-04-04' ) );
		$this->save_catch( $forgot, $this->ticked( true ) );

		$best = $this->read_catch( Catches::create( $this->walleye( '2026-05-02', array( 'weight_kg' => 3.0 ) ) ) )['personal_best'];

		$this->assertSame( $forgot, $best['standing_pick']['id'] );
		$this->assertTrue( $best['creels_pick'] );
		$this->assertFalse( $best['beats_pick'], 'No hint: creel doesn\'t guess.' );
	}

	public function test_the_route_takes_only_whether_the_catch_is_picked(): void {
		$catch_id = $this->publish_catch( $this->walleye( '2026-05-01' ) );

		foreach ( array(
			array( 'creels_pick' => true ),
			array(
				'hand_picked' => true,
				'creels_pick' => true,
			),
			array( 'hand_picked' => 'yes' ),
		) as $sent ) {
			$response = $this->rest( 'POST', "/wp/v2/catches/{$catch_id}", array( 'personal_best' => $sent ) );
			$this->assertSame( 400, $response->get_status(), wp_json_encode( $sent ) );
		}
		$this->assertFalse( Catches::get( $catch_id )->hand_picked );
	}

	/**
	 * The route's personal_best field, ticked or not.
	 *
	 * @param bool $hand_picked Whether it's ticked.
	 * @return array<string, mixed> The changes, as the route takes them.
	 */
	private function ticked( bool $hand_picked ): array {
		return array( 'personal_best' => array( 'hand_picked' => $hand_picked ) );
	}

	/**
	 * A walleye's fields, as Catches::create() takes them.
	 *
	 * @param string               $local_date The day it was caught.
	 * @param array<string, mixed> $fields     More fields.
	 * @return array<string, mixed>
	 */
	private function walleye( string $local_date, array $fields = array() ): array {
		return $fields + array(
			'species'    => 'Walleye',
			'local_date' => $local_date,
			'local_time' => '07:00',
		);
	}

	/**
	 * A species' term ID.
	 *
	 * @param string $name Its name.
	 */
	private function species_id( string $name ): int {
		return (int) Species::named( $name );
	}

	/**
	 * A species' personal best, as the public sees it.
	 *
	 * @param string $species The species' name.
	 * @return int|null The catch's ID, or null for none.
	 */
	private function best_of( string $species ): ?int {
		return Public_View::stats()->personal_bests[ (int) Species::named( $species ) ] ?? null;
	}

	/**
	 * The catch cards a visitor sees on a page holding blocks, in order.
	 *
	 * @param string $blocks The page's blocks.
	 * @return array<int, DOMElement> Each card, by its catch's ID.
	 */
	private function cards( string $blocks ): array {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->page_holding( $blocks ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$cards = array();
		foreach ( ( new DOMXPath( $document ) )->query( '//li[' . $this->has_class( 'creel-catch-card' ) . ']' ) as $card ) {
			$cards[ url_to_postid( $this->find( $card, './/a' )[0]->getAttribute( 'href' ) ) ] = $card;
		}

		return $cards;
	}

	/**
	 * The personal best's flags in an element: each image screen readers hear as "Personal best".
	 *
	 * @param DOMElement $element The element, such as a card.
	 * @return array<int, DOMElement>
	 */
	private function flags_in( DOMElement $element ): array {
		return $this->find( $element, './/*[@role="img"][@aria-label="Personal best"]' );
	}
}
