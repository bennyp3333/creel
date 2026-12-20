<?php
/**
 * Tests for the publish rule.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;

/**
 * A draft catch saves with anything, even nothing, so a catch made from only a photo is never lost.
 * Publishing needs a date and a species, and the angler is told which is missing.
 */
final class Catch_Publishing_Test extends Journal_Test_Case {

	public function test_a_draft_catch_saves_with_nothing_filled_in(): void {
		$catch_id = Catches::create( array() );

		$this->assertIsInt( $catch_id );
		$this->assertSame( 'draft', get_post_status( $catch_id ) );
	}

	public function test_publishing_a_catch_without_a_species_is_refused_and_says_so(): void {
		$catch_id = Catches::create( array( 'local_date' => '2026-06-14' ) );

		$result = Catches::publish( $catch_id );

		$this->assertWPError( $result );
		$this->assertSame( array( 'species' ), $result->get_error_data()['missing'] );
		$this->assertStringContainsString( 'species', $result->get_error_message() );
		$this->assertSame( 'draft', get_post_status( $catch_id ) );
	}

	public function test_publishing_a_catch_without_a_date_is_refused_and_says_so(): void {
		$catch_id = Catches::create( array( 'species' => 'Walleye' ) );

		$result = Catches::publish( $catch_id );

		$this->assertWPError( $result );
		$this->assertSame( array( 'local_date' ), $result->get_error_data()['missing'] );
		$this->assertStringContainsString( 'date', $result->get_error_message() );
		$this->assertSame( 'draft', get_post_status( $catch_id ) );
	}

	public function test_given_by_name_through_wordpresss_own_save_a_second_species_replaces_the_first(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-07-04',
			)
		);

		// As WordPress's own saves give species, by name, such as WP-CLI's wp post update --tax_input.
		wp_update_post(
			array(
				'ID'        => $catch_id,
				'tax_input' => array( Catches::SPECIES => 'Smallmouth Bass,Spotted Bass' ),
			)
		);

		$this->assertSame( 'Spotted Bass', Catches::get( $catch_id )->species->name );
		$this->assertCount( 1, get_the_terms( $catch_id, Catches::SPECIES ) );
		$this->assertTrue( Catches::publish( $catch_id ) );
		$this->assertSame( 'spotted-bass-2026-07-04', get_post_field( 'post_name', $catch_id ) );
	}

	public function test_through_rest_a_catch_with_a_species_and_a_date_is_published_at_its_address(): void {
		$this->sign_in_as( 'editor' );
		$walleye = $this->rest( 'POST', '/wp/v2/species', array( 'name' => 'Walleye' ) )->get_data()['id'];

		$response = $this->rest(
			'POST',
			'/wp/v2/catches',
			array(
				'status'     => 'publish',
				'species'    => array( $walleye ),
				'local_date' => '2026-05-02',
				'local_time' => '21:45',
			)
		);

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( 'publish', $response->get_data()['status'] );
		$this->assertSame( '21:45', $response->get_data()['local_time'] );
		$this->assertSame( home_url( '/catches/walleye-2026-05-02/' ), $response->get_data()['link'] );
	}

	public function test_through_rest_publishing_a_catch_without_a_species_is_refused_and_says_so(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = $this->rest( 'POST', '/wp/v2/catches', array( 'local_date' => '2026-06-14' ) )->get_data()['id'];

		$response = $this->rest( 'POST', "/wp/v2/catches/{$catch_id}", array( 'status' => 'publish' ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'creel_cannot_publish', $response->as_error()->get_error_code() );
		$this->assertStringContainsString( 'species', $response->as_error()->get_error_message() );
		$this->assertSame( 'draft', get_post_status( $catch_id ) );
	}

	public function test_through_rest_a_date_that_isnt_a_real_date_is_refused(): void {
		$this->sign_in_as( 'editor' );

		$response = $this->rest( 'POST', '/wp/v2/catches', array( 'local_date' => '2026-02-30' ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 0, (int) wp_count_posts( Catches::POST_TYPE )->draft );
	}

	public function test_through_rest_removing_a_published_catchs_date_is_refused(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);

		$response = $this->rest( 'POST', "/wp/v2/catches/{$catch_id}", array( 'local_date' => '' ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( '2026-06-14', Catches::get( $catch_id )->local_date );
	}

	public function test_through_rest_removing_a_published_catchs_species_is_refused(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Rock Bass',
				'local_date' => '2026-07-04',
			)
		);

		$response = $this->rest( 'POST', "/wp/v2/catches/{$catch_id}", array( 'species' => array() ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'publish', get_post_status( $catch_id ) );
		$this->assertSame( 'Rock Bass', Catches::get( $catch_id )->species->name );
	}

	public function test_a_catch_switched_to_draft_may_lose_its_species(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Rock Bass',
				'local_date' => '2026-07-04',
			)
		);

		$this->save_catch(
			$catch_id,
			array(
				'status'  => 'draft',
				'species' => array(),
			)
		);

		$this->assertSame( 'draft', get_post_status( $catch_id ) );
		$this->assertNull( Catches::get( $catch_id )->species );
	}
}
