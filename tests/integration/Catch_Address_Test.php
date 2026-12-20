<?php
/**
 * Tests for catch addresses.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Species;

/**
 * A catch lives at /catches/<species>-<date>/, so links are readable and never name where it was caught.
 */
final class Catch_Address_Test extends Journal_Test_Case {

	public function test_a_published_catch_lives_at_an_address_made_of_its_species_and_date(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
			)
		);

		$this->assertSame( home_url( '/catches/smallmouth-bass-2026-06-14/' ), get_permalink( $catch_id ) );
		$this->assertSame( 200, $this->request_page( home_url( '/catches/smallmouth-bass-2026-06-14/' ) )['status'] );
	}

	public function test_more_catches_of_a_species_on_the_same_day_are_numbered(): void {
		$catch = array(
			'species'    => 'Yellow Perch',
			'local_date' => '2026-03-01',
		);

		$first  = $this->publish_catch( $catch );
		$second = $this->publish_catch( $catch );
		$third  = $this->publish_catch( $catch );

		$this->assertSame( home_url( '/catches/yellow-perch-2026-03-01/' ), get_permalink( $first ) );
		$this->assertSame( home_url( '/catches/yellow-perch-2026-03-01-2/' ), get_permalink( $second ) );
		$this->assertSame( home_url( '/catches/yellow-perch-2026-03-01-3/' ), get_permalink( $third ) );
	}

	public function test_a_draft_never_shares_a_published_catchs_address(): void {
		$published = $this->publish_catch(
			array(
				'species'    => 'Yellow Perch',
				'local_date' => '2026-12-19',
				'local_time' => '13:50',
			)
		);
		$draft     = Catches::create(
			array(
				'species'    => 'Yellow Perch',
				'local_date' => '2026-12-19',
				'local_time' => '14:20',
				'title'      => 'Unshared perch',
			)
		);
		wp_set_current_user( 0 );

		$page = $this->request_page( home_url( '/catches/yellow-perch-2026-12-19/' ) );

		$this->assertSame( 200, $page['status'] );
		$this->assertSame( $published, get_queried_object_id() );
		$this->assertStringNotContainsString( 'Unshared perch', $page['html'] );

		$this->sign_in_as( 'administrator' );
		$this->assertTrue( Catches::publish( $draft ) );
		$this->assertSame( home_url( '/catches/yellow-perch-2026-12-19-2/' ), get_permalink( $draft ) );
		$this->assertSame( home_url( '/catches/yellow-perch-2026-12-19/' ), get_permalink( $published ) );
	}

	public function test_a_catch_restored_from_the_trash_never_takes_the_address_another_catch_took_meanwhile(): void {
		$catch    = array(
			'species'    => 'Yellow Perch',
			'local_date' => '2026-12-19',
		);
		$restored = $this->publish_catch( $catch + array( 'local_time' => '14:20' ) );
		wp_trash_post( $restored );
		$published = $this->publish_catch( $catch + array( 'local_time' => '13:50' ) );

		wp_untrash_post( $restored );
		wp_set_current_user( 0 );

		$this->assertSame( 'draft', get_post_status( $restored ) );
		$this->assertSame( 200, $this->request_page( home_url( '/catches/yellow-perch-2026-12-19/' ) )['status'] );
		$this->assertSame( $published, get_queried_object_id() );

		$this->sign_in_as( 'administrator' );
		$this->assertTrue( Catches::publish( $restored ) );
		$this->assertSame( home_url( '/catches/yellow-perch-2026-12-19-2/' ), get_permalink( $restored ) );
		$this->assertSame( home_url( '/catches/yellow-perch-2026-12-19/' ), get_permalink( $published ) );
	}

	public function test_correcting_the_species_moves_the_catch_and_its_old_address_redirects(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
			)
		);

		Creel\Catches::update( $catch_id, array( 'species' => 'Spotted Bass' ) );

		$this->assertSame( home_url( '/catches/spotted-bass-2026-06-14/' ), get_permalink( $catch_id ) );
		$old_address = $this->request_page( home_url( '/catches/smallmouth-bass-2026-06-14/' ) );
		$this->assertSame( 301, $old_address['status'] );
		$this->assertSame( get_permalink( $catch_id ), $old_address['location'] );
	}

	public function test_correcting_the_date_moves_the_catch_and_its_old_address_redirects(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
			)
		);

		Creel\Catches::update( $catch_id, array( 'local_date' => '2026-06-13' ) );

		$this->assertSame( home_url( '/catches/smallmouth-bass-2026-06-13/' ), get_permalink( $catch_id ) );
		$old_address = $this->request_page( home_url( '/catches/smallmouth-bass-2026-06-14/' ) );
		$this->assertSame( 301, $old_address['status'] );
		$this->assertSame( get_permalink( $catch_id ), $old_address['location'] );
	}

	public function test_a_numbered_address_stays_put_when_the_catch_is_edited(): void {
		$catch   = array(
			'species'    => 'Yellow Perch',
			'local_date' => '2026-03-01',
		);
		$first   = $this->publish_catch( $catch );
		$second  = $this->publish_catch( $catch );
		$address = get_permalink( $second );

		wp_trash_post( $first );
		Creel\Catches::update( $second, array( 'local_time' => '08:30' ) );

		$this->assertSame( $address, get_permalink( $second ) );
	}

	public function test_a_catchs_title_never_becomes_its_address(): void {
		$this->sign_in_as( 'editor' );
		$walleye = $this->rest( 'POST', '/wp/v2/species', array( 'name' => 'Walleye' ) )->get_data()['id'];

		$catch_id = $this->rest(
			'POST',
			'/wp/v2/catches',
			array(
				'title'      => 'Walleye at Hidden Lake',
				'status'     => 'publish',
				'species'    => array( $walleye ),
				'local_date' => '2026-05-02',
			)
		)->get_data()['id'];

		$this->assertSame( home_url( '/catches/walleye-2026-05-02/' ), get_permalink( $catch_id ) );
		$this->assertSame( 404, $this->request_page( home_url( '/catches/walleye-at-hidden-lake/' ) )['status'] );
	}

	public function test_a_title_typed_before_the_species_never_becomes_an_old_address(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array( 'local_date' => '2026-05-02' ) );

		// Saved as a draft with its title, then published once it has a species.
		$this->save_catch( $catch_id, array( 'title' => 'Walleye at Hidden Lake' ) );
		$this->save_catch(
			$catch_id,
			array(
				'species' => array( Species::create( array( 'name' => 'Walleye' ) ) ),
				'status'  => 'publish',
			)
		);

		$this->assertSame( home_url( '/catches/walleye-2026-05-02/' ), get_permalink( $catch_id ) );
		$this->assertSame( 404, $this->request_page( home_url( '/catches/walleye-at-hidden-lake/' ) )['status'] );
	}
}
