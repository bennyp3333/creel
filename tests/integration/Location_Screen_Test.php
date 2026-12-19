<?php
/**
 * Tests for the Locations screen.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Assets;
use Creel\Catches;
use Creel\Locations;

/**
 * Catches › Locations, WordPress's own screen for a taxonomy's terms: it adds a location with a
 * privacy level, renames one, picks its gauge, merges one into another, and won't delete one that
 * has catches.
 */
final class Location_Screen_Test extends Journal_Test_Case {

	public function test_a_location_is_added_with_its_own_privacy_level(): void {
		$this->sign_in_as( 'editor' );

		$location_id = $this->add_location_with_form(
			array(
				'tag-name'             => 'Secret Pond',
				'creel_location_level' => 'hidden',
			)
		);

		$this->assertSame( 'hidden', Locations::level( $location_id ) );
		$this->assertStringContainsString( 'Hidden', $this->privacy_column( $location_id ) );
	}

	public function test_a_location_added_with_no_level_goes_by_the_site_default(): void {
		$this->sign_in_as( 'editor' );

		$location_id = $this->add_location_with_form( array( 'tag-name' => 'McKinley Marina' ) );

		$this->assertSame( '', Locations::level( $location_id ) );
		$this->assertStringContainsString( 'Site default (Approximate)', $this->privacy_column( $location_id ) );
	}

	public function test_a_location_s_level_is_changed_on_its_edit_screen_and_loosened_again(): void {
		$location_id = Locations::create( 'McKinley Marina' );
		$this->sign_in_as( 'editor' );

		$this->submit_location_form( $location_id, array( 'creel_location_level' => 'exact' ) );
		$this->assertSame( 'exact', Locations::level( $location_id ) );
		$this->assertStringContainsString( 'Exact', $this->privacy_column( $location_id ) );

		$this->submit_location_form( $location_id, array() );
		$this->assertSame( 'exact', Locations::level( $location_id ), 'Saving untouched should keep the level.' );

		$this->submit_location_form( $location_id, array( 'creel_location_level' => '' ) );
		$this->assertSame( '', Locations::level( $location_id ) );
	}

	public function test_a_locations_gauge_is_picked_on_its_edit_screen_none_by_default(): void {
		$this->look_up_gauges();
		$location_id = Locations::create( 'Upper river' );
		$this->sign_in_as( 'editor' );

		$form = $this->location_edit_form( $location_id );

		$this->assertSame( array( '' => 'None' ), $this->gauge_options( $form ) );
		$this->assertSame( '', $this->form_fields( $form )['creel_gauge'], 'None, by default.' );
		$this->assertStringContainsString( 'data-location="' . $location_id . '"', $form, 'Its script lists the gauges near its catches from the gauges route.' );
		$this->assertTrue( $this->screen_loads_its_script(), 'The edit screen loads the script.' );

		$this->submit_location_form(
			$location_id,
			array(
				'creel_gauge'      => 'USGS-99990001',
				'creel_gauge_name' => 'EXAMPLE RIVER NEAR MILLBROOK',
			)
		);

		$this->assertSame(
			array(
				'id'   => 'USGS-99990001',
				'name' => 'EXAMPLE RIVER NEAR MILLBROOK',
			),
			Locations::gauge( $location_id )
		);
		$form = $this->location_edit_form( $location_id );
		$this->assertSame(
			array(
				''              => 'None',
				'USGS-99990001' => 'EXAMPLE RIVER NEAR MILLBROOK (USGS-99990001)',
			),
			$this->gauge_options( $form )
		);
		$this->assertSame( 'USGS-99990001', $this->form_fields( $form )['creel_gauge'] );

		$this->submit_location_form( $location_id, array() );
		$this->assertSame( 'USGS-99990001', Locations::gauge( $location_id )['id'] ?? null, 'Saving untouched keeps the gauge.' );

		$this->submit_location_form( $location_id, array( 'creel_gauge' => '' ) );
		$this->assertNull( Locations::gauge( $location_id ) );
	}

	public function test_while_river_gauges_are_off_a_locations_gauge_cant_be_picked_and_it_says_where_to_turn_them_on(): void {
		$location_id = Locations::create( 'Upper river' );
		$this->sign_in_as( 'editor' );

		$form = $this->location_edit_form( $location_id );

		$this->assertMatchesRegularExpression( '@<select[^>]*name="creel_gauge"[^>]*disabled@', $form );
		$this->assertStringContainsString( 'Tick "Look up river gauges" in <a href="' . esc_url( admin_url( 'options-general.php?page=creel' ) ) . '">Settings › creel</a> to pick a gauge.', $form );
		$this->assertStringNotContainsString( 'data-location=', $form, 'Its script asks for no gauges.' );
	}

	public function test_a_gauge_sent_malformed_keeps_the_one_picked(): void {
		$this->look_up_gauges();
		$location_id = Locations::create( 'Upper river' );
		$this->sign_in_as( 'editor' );
		$this->submit_location_form(
			$location_id,
			array(
				'creel_gauge'      => 'USGS-99990001',
				'creel_gauge_name' => 'EXAMPLE RIVER NEAR MILLBROOK',
			)
		);

		$this->submit_location_form(
			$location_id,
			array(
				'creel_gauge'      => '<script>alert(1)</script>',
				'creel_gauge_name' => 'Anything',
			)
		);

		$this->assertSame( 'USGS-99990001', Locations::gauge( $location_id )['id'] ?? null );
	}

	public function test_renaming_a_location_renames_it_on_its_catches_pages(): void {
		$location_id = Locations::create( 'McKinley Marina', array( 'privacy_level' => 'exact' ) );
		$catch_id    = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'location'   => $location_id,
			)
		);
		$this->sign_in_as( 'editor' );

		$this->submit_location_form( $location_id, array( 'name' => 'McKinley Harbor' ) );

		wp_set_current_user( 0 );
		$facts = $this->section( 'catch-facts', $this->request_page( get_permalink( $catch_id ) )['html'] );
		$this->assertStringContainsString( 'McKinley Harbor', $facts );
		$this->assertStringNotContainsString( 'McKinley Marina', $facts );
	}

	public function test_merging_a_location_moves_all_its_catches_and_removes_it(): void {
		$marina    = Locations::create( 'McKinley Marina' );
		$cove      = Locations::create( 'Marina Cove' );
		$published = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'location'   => $cove,
			)
		);
		$draft     = Catches::create( array( 'location' => $cove ) );
		$trashed   = Catches::create( array( 'location' => $cove ) );
		wp_trash_post( $trashed );
		$this->sign_in_as( 'editor' );

		$this->assertStringContainsString( '<option value="' . $marina . '">McKinley Marina</option>', $this->location_edit_form( $cove ) );
		$back_to = $this->submit_location_form( $cove, array( 'creel_merge_into' => (string) $marina ) );

		$this->assertNull( get_term( $cove, Locations::TAXONOMY ) );
		foreach ( array( $published, $draft, $trashed ) as $catch_id ) {
			$this->assertSame( $marina, Catches::get( $catch_id )->location->term_id );
			$this->assertSame( '', Catches::get( $catch_id )->privacy_level, 'Locations of the same level leave catches as they were.' );
		}
		$this->assertStringContainsString( 'Marina Cove was merged into McKinley Marina.', $this->notices_on( $back_to ) );
	}

	public function test_merging_never_makes_a_catch_less_private(): void {
		$secret    = Locations::create( 'Secret Pond', array( 'privacy_level' => 'hidden' ) );
		$by_site   = Locations::create( 'Mill Pond' );
		$marina    = Locations::create( 'McKinley Marina', array( 'privacy_level' => 'exact' ) );
		$hidden    = Catches::create( array( 'location' => $secret ) );
		$own_level = Catches::create(
			array(
				'location'      => $by_site,
				'privacy_level' => 'location_name',
			)
		);
		$site_wide = Catches::create( array( 'location' => $by_site ) );
		$this->sign_in_as( 'editor' );

		$this->submit_location_form( $secret, array( 'creel_merge_into' => (string) $marina ) );
		$this->submit_location_form( $by_site, array( 'creel_merge_into' => (string) $marina ) );

		$this->assertSame( 'hidden', Catches::get( $hidden )->privacy_level, 'A catch at a Hidden location stays Hidden.' );
		$this->assertSame( 'approximate', Catches::get( $site_wide )->privacy_level, 'A catch that went by the site default (Approximate) keeps it.' );
		$this->assertSame( 'location_name', Catches::get( $own_level )->privacy_level, 'A catch\'s own tighter level stays.' );
		foreach ( array( $hidden, $own_level, $site_wide ) as $catch_id ) {
			$this->assertSame( $marina, Catches::get( $catch_id )->location->term_id );
		}
	}

	public function test_merging_into_a_more_private_location_leaves_catches_levels_alone(): void {
		$marina   = Locations::create( 'McKinley Marina', array( 'privacy_level' => 'exact' ) );
		$secret   = Locations::create( 'Secret Pond', array( 'privacy_level' => 'hidden' ) );
		$catch_id = Catches::create( array( 'location' => $marina ) );
		$this->sign_in_as( 'editor' );

		$this->submit_location_form( $marina, array( 'creel_merge_into' => (string) $secret ) );

		$this->assertSame( '', Catches::get( $catch_id )->privacy_level );
		$this->assertSame( 'hidden', Catches::effective_level( $catch_id ) );
	}

	public function test_a_location_is_never_merged_into_itself(): void {
		$marina = Locations::create( 'McKinley Marina' );

		$this->assertWPError( Locations::merge( $marina, $marina ) );
		$this->assertNotNull( get_term( $marina, Locations::TAXONOMY ) );
		$this->assertStringNotContainsString( '<option value="' . $marina . '">', $this->location_edit_form( $marina ) );
	}

	public function test_only_the_journal_s_editors_merge_locations(): void {
		$marina = Locations::create( 'McKinley Marina' );
		$cove   = Locations::create( 'Marina Cove' );
		$this->sign_in_as( 'subscriber' );

		try {
			$this->submit_location_form( $cove, array( 'creel_merge_into' => (string) $marina ) );
			$this->fail( 'A subscriber should be refused.' );
		} catch ( WPDieException $refused ) {
			$this->assertNotNull( get_term( $cove, Locations::TAXONOMY ) );
		}
	}

	public function test_a_location_with_catches_is_never_deleted(): void {
		$in_use     = Locations::create( 'McKinley Marina' );
		$only_trash = Locations::create( 'Marina Cove' );
		$unused     = Locations::create( 'Mill Pond' );
		Catches::create( array( 'location' => $in_use ) );
		wp_trash_post( Catches::create( array( 'location' => $only_trash ) ) );
		$this->sign_in_as( 'editor' );

		$this->assertFalse( current_user_can( 'delete_term', $in_use ), 'Its row should have no Delete link.' );
		$this->assertFalse( current_user_can( 'delete_term', $only_trash ), 'A trashed catch can still be restored.' );
		$this->assertTrue( current_user_can( 'delete_term', $unused ) );

		$this->assertSame( 403, $this->rest( 'DELETE', "/wp/v2/locations/{$in_use}", array( 'force' => true ) )->get_status() );
		$this->assertSame( 200, $this->rest( 'DELETE', "/wp/v2/locations/{$unused}", array( 'force' => true ) )->get_status() );

		// The list's bulk Delete checks only that the user may delete locations.
		try {
			wp_delete_term( $in_use, Locations::TAXONOMY );
			$this->fail( 'Deleting a location with catches should be refused.' );
		} catch ( WPDieException $refused ) {
			$this->assertStringContainsString( 'Merge it into another location', $refused->getMessage() );
		}
		$this->assertNotNull( get_term( $in_use, Locations::TAXONOMY ) );
		$this->assertNull( get_term( $unused, Locations::TAXONOMY ) );
	}

	/**
	 * Fills in the Locations screen's Add form as the signed-in user and presses Add, as wp-admin's
	 * script sends it to admin-ajax.php.
	 *
	 * @param array<string, string> $typed What the user types or picks, by field name.
	 * @return int The new location's term ID.
	 */
	private function add_location_with_form( array $typed ): int {
		$this->in_wp_admin();
		ob_start();
		do_action( Locations::TAXONOMY . '_add_form_fields', Locations::TAXONOMY );
		$form = $this->form_fields( (string) ob_get_clean() );

		$_POST    = wp_slash(
			array_merge(
				$form,
				array(
					'action'           => 'add-tag',
					'taxonomy'         => Locations::TAXONOMY,
					'post_type'        => Catches::POST_TYPE,
					'_wpnonce_add-tag' => wp_create_nonce( 'add-tag' ),
					'description'      => '',
				),
				$typed
			)
		);
		$_REQUEST = $_POST;
		try {
			// What wp_ajax_add_tag() does with the form.
			check_ajax_referer( 'add-tag', '_wpnonce_add-tag' );
			$this->assertTrue( current_user_can( get_taxonomy( Locations::TAXONOMY )->cap->edit_terms ) );
			$added = wp_insert_term( $_POST['tag-name'], Locations::TAXONOMY, $_POST );
		} finally {
			$_POST    = array();
			$_REQUEST = array();
		}
		$this->assertIsArray( $added );

		return $added['term_id'];
	}

	/**
	 * A location's edit screen's fields below WordPress's own, as the signed-in user sees them.
	 *
	 * @param int $location_id The location's term ID.
	 */
	private function location_edit_form( int $location_id ): string {
		$this->in_wp_admin();
		ob_start();
		do_action( Locations::TAXONOMY . '_edit_form_fields', get_term( $location_id, Locations::TAXONOMY ), Locations::TAXONOMY );

		return (string) ob_get_clean();
	}

	/**
	 * Fills in a location's edit screen as the signed-in user and presses Update, as a browser
	 * submits the form to wp-admin/edit-tags.php, and follows WordPress back.
	 *
	 * @param int                   $location_id The location's term ID.
	 * @param array<string, string> $typed       What the user types or picks, by field name.
	 * @return string Where WordPress goes next.
	 */
	private function submit_location_form( int $location_id, array $typed ): string {
		$term = get_term( $location_id, Locations::TAXONOMY );
		$form = $this->form_fields( $this->location_edit_form( $location_id ) );

		$_POST    = wp_slash(
			array_merge(
				$form,
				array(
					'action'      => 'editedtag',
					'tag_ID'      => (string) $location_id,
					'taxonomy'    => Locations::TAXONOMY,
					'name'        => wp_specialchars_decode( $term->name, ENT_QUOTES ),
					'slug'        => $term->slug,
					'description' => $term->description,
					'_wpnonce'    => wp_create_nonce( 'update-tag_' . $location_id ),
				),
				$typed
			)
		);
		$_REQUEST = $_POST;
		add_filter( 'wp_redirect', array( Redirect_Exception::class, 'raise' ), PHP_INT_MAX, 2 );
		try {
			do_action( 'load-edit-tags.php' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- WordPress's own hook.

			// What wp-admin/edit-tags.php does with the form.
			if ( ! current_user_can( get_taxonomy( Locations::TAXONOMY )->cap->manage_terms ) ) {
				wp_die( 'Sorry, you are not allowed to manage terms in this taxonomy.' );
			}
			check_admin_referer( 'update-tag_' . $location_id );
			wp_update_term( $location_id, Locations::TAXONOMY, $_POST );
			wp_redirect( admin_url( 'edit-tags.php?taxonomy=' . Locations::TAXONOMY . '&post_type=' . Catches::POST_TYPE . '&message=3' ) );
			$this->fail( 'Saving the form should redirect.' );
		} catch ( Redirect_Exception $redirect ) {
			return $redirect->location;
		} finally {
			remove_filter( 'wp_redirect', array( Redirect_Exception::class, 'raise' ), PHP_INT_MAX );
			$_POST    = array();
			$_REQUEST = array();
		}
	}

	/**
	 * The notices on a wp-admin screen WordPress went back to.
	 *
	 * @param string $location The screen's address.
	 */
	private function notices_on( string $location ): string {
		wp_parse_str( (string) wp_parse_url( $location, PHP_URL_QUERY ), $_GET );
		set_current_screen( 'edit-' . Locations::TAXONOMY );
		ob_start();
		do_action( 'admin_notices' );
		$_GET = array();

		return (string) ob_get_clean();
	}

	/**
	 * The Gauge field's options.
	 *
	 * @param string $form The location's edit screen's fields.
	 * @return array<string, string> Each option's label, by its value.
	 */
	private function gauge_options( string $form ): array {
		$this->assertSame( 1, preg_match( '@<select[^>]*name="creel_gauge"[^>]*>(.*?)</select>@s', $form, $select ), 'The edit screen should have a Gauge field.' );
		preg_match_all( '@<option value="([^"]*)"[^>]*>([^<]*)</option>@', $select[1], $options, PREG_SET_ORDER );

		return array_combine( array_column( $options, 1 ), array_map( 'html_entity_decode', array_column( $options, 2 ) ) );
	}

	/**
	 * Whether a location's edit screen loads the location screen's script.
	 */
	private function screen_loads_its_script(): bool {
		set_current_screen( 'edit-' . Locations::TAXONOMY );
		do_action( 'admin_enqueue_scripts', 'term.php' );

		return wp_script_is( Assets::LOCATION_SCREEN, 'enqueued' );
	}

	/**
	 * A location's Privacy level column, in the Locations screen's list.
	 *
	 * @param int $location_id The location's term ID.
	 */
	private function privacy_column( int $location_id ): string {
		$this->in_wp_admin();
		set_current_screen( 'edit-' . Locations::TAXONOMY );
		$GLOBALS['taxnow']    = Locations::TAXONOMY; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The screen sets it too.
		$GLOBALS['post_type'] = Catches::POST_TYPE; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The screen sets it too.
		$list                 = _get_list_table( 'WP_Terms_List_Table', array( 'screen' => 'edit-' . Locations::TAXONOMY ) );
		$list->prepare_items();
		ob_start();
		$list->display();
		$found = preg_match( '#<tr id="tag-' . $location_id . '".*?<td class=[\'"][^\'"]*\bcolumn-creel_privacy_level\b[^>]*>(.*?)</td>#s', (string) ob_get_clean(), $cell );
		$this->assertSame( 1, $found, 'The list should show the location\'s Privacy level.' );

		return wp_strip_all_tags( $cell[1] );
	}
}
