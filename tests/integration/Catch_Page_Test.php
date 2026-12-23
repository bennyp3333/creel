<?php
/**
 * Tests for a catch's own page.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

/**
 * On a block theme, a catch's page uses creel's catch layout, which the angler can edit in the Site Editor.
 */
final class Catch_Page_Test extends Journal_Test_Case {

	public function test_a_catch_page_shows_its_title_and_catch_facts_in_local_time_where_it_was_caught(): void {
		update_option( 'date_format', 'F j, Y' );
		update_option( 'time_format', 'g:i a' );
		update_option( 'timezone_string', 'Europe/Berlin' );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
				'local_time' => '07:10',
				'utc_offset' => '-05:00',
				'title'      => 'First smallie of the year',
			)
		);

		$page = $this->request_page( get_permalink( $catch_id ) );

		$this->assertMatchesRegularExpression( '#<h1[^>]*wp-block-post-title[^>]*>First smallie of the year</h1>#', $page['html'] );
		$facts = $this->section( 'catch-facts', $page['html'] );
		$this->assertStringContainsString( 'Smallmouth Bass', $facts );
		$this->assertStringContainsString( 'June 14, 2026', $facts );
		$this->assertStringContainsString( '7:10 am', $facts );
	}

	public function test_catch_facts_leave_out_a_time_of_day_that_isnt_known(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Bluegill',
				'local_date' => '2026-06-14',
			)
		);

		$facts = $this->section( 'catch-facts', $this->request_page( get_permalink( $catch_id ) )['html'] );

		$this->assertStringContainsString( 'Bluegill', $facts );
		$this->assertStringNotContainsString( 'Time', $facts );
	}

	public function test_catch_facts_say_whether_the_fish_was_released_or_kept(): void {
		$this->sign_in_as( 'editor' );
		$released     = $this->publish_catch(
			array(
				'species'    => 'Muskellunge',
				'local_date' => '2026-06-14',
			)
		);
		$not_recorded = $this->publish_catch(
			array(
				'species'    => 'Muskellunge',
				'local_date' => '2026-06-14',
			)
		);

		$this->save_catch( $released, array( 'kept_or_released' => 'released' ) );

		$this->assertStringContainsString( 'Released', $this->section( 'catch-facts', $this->request_page( get_permalink( $released ) )['html'] ) );
		$this->assertStringNotContainsString( 'Kept or released', $this->section( 'catch-facts', $this->request_page( get_permalink( $not_recorded ) )['html'] ) );
	}

	public function test_catch_facts_print_nothing_outside_a_catch(): void {
		$post_id = self::factory()->post->create( array( 'post_content' => '<!-- wp:creel/catch-facts /-->' ) );

		$page = $this->request_page( get_permalink( $post_id ) );

		$this->assertSame( 200, $page['status'] );
		$this->assertStringNotContainsString( 'wp-block-creel-catch-facts', $page['html'] );
	}

	public function test_in_the_site_editor_catch_facts_show_what_goes_there(): void {
		$this->sign_in_as( 'administrator' );

		// The preview the Site Editor asks for while the angler edits the catch layout, with no catch.
		$preview = $this->rest( 'GET', '/wp/v2/block-renderer/creel/catch-facts', array( 'context' => 'edit' ) );

		$this->assertSame( 200, $preview->get_status() );
		$this->assertStringContainsString( 'wp-block-creel-catch-facts', $preview->get_data()['rendered'] );
		$this->assertStringContainsString( 'Species', $preview->get_data()['rendered'] );
	}

	public function test_the_catch_layout_is_offered_in_the_site_editor(): void {
		$this->sign_in_as( 'administrator' );

		$templates = $this->rest( 'GET', '/wp/v2/templates' )->get_data();

		$catch_layout = current( wp_list_filter( $templates, array( 'slug' => 'single-creel_catch' ) ) );
		$this->assertNotFalse( $catch_layout, 'The Site Editor should list the catch layout.' );
		$this->assertSame( 'Catch', $catch_layout['title']['rendered'] );
		$this->assertSame( 'creel', $catch_layout['plugin'] );
	}

	public function test_the_catch_layout_runs_the_photos_notes_and_the_map_then_catch_facts_conditions_gear_used_and_the_fishing_session_then_posts_and_like(): void {
		$this->sign_in_as( 'administrator' );

		// The first seven in two columns (see Catch_Page_Columns_Test).
		$this->assertSame(
			array( 'photos-and-videos', 'notes', 'map', 'catch-facts', 'conditions', 'gear-used', 'fishing-session', 'posts', 'like' ),
			$this->layout_blocks( 'single-creel_catch' )
		);
	}

	public function test_a_layout_the_angler_customised_is_kept_and_reset_brings_back_creels(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
		$this->sign_in_as( 'administrator' );
		$layout = get_stylesheet() . '//single-creel_catch';

		// What the Site Editor sends when the angler saves their own version.
		$saved = $this->rest( 'POST', "/wp/v2/templates/{$layout}", array( 'content' => "<!-- wp:paragraph -->\n<p>My own catch page</p>\n<!-- /wp:paragraph -->" ) );
		$this->assertSame( 200, $saved->get_status() );
		// The Site Editor offers Reset on a customised layout that came from a plugin.
		$this->assertSame( 'custom', $saved->get_data()['source'] );
		$this->assertSame( 'creel', $saved->get_data()['plugin'] );

		$customised = $this->request_page( get_permalink( $catch_id ) )['html'];
		$this->assertStringContainsString( 'My own catch page', $customised );
		$this->assertStringNotContainsString( 'wp-block-creel-catch-facts', $customised );

		// The Site Editor's Reset fetches creel's version and saves it over the angler's.
		$creels = $this->rest(
			'GET',
			"/wp/v2/templates/{$layout}",
			array(
				'context' => 'edit',
				'source'  => 'plugin',
			)
		)->get_data();
		$this->rest( 'POST', "/wp/v2/templates/{$layout}", array( 'content' => $creels['content']['raw'] ) );

		$reset = $this->request_page( get_permalink( $catch_id ) )['html'];
		$this->assertStringNotContainsString( 'My own catch page', $reset );
		$this->section( 'catch-facts', $reset );
	}
}
