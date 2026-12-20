<?php
/**
 * Tests for the Species screen.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Size_Estimates;
use Creel\Species;

/**
 * Catches › Species, WordPress's own screen for a taxonomy's terms: it lists the angler's species,
 * adds one with the catch editor's species field, edits a species' fields and the formula its size
 * estimates use, merges one into another, and won't delete one that catches use.
 */
final class Species_Screen_Test extends Journal_Test_Case {

	public function test_add_species_is_where_the_species_field_goes(): void {
		$this->sign_in_as( 'editor' );

		$form = $this->add_form();

		$this->assertStringNotContainsString( 'id="addtag"', $form, 'WordPress\'s own Add form should be gone.' );
		$this->assertStringContainsString( '<h2>Add species</h2>', $form );
		$adding = new WP_HTML_Tag_Processor( $form );
		$this->assertTrue( $adding->next_tag( array( 'class_name' => 'creel-species' ) ) );
		$this->assertStringContainsString( 'species-list', (string) $adding->get_attribute( 'data-list' ) );
		$this->assertTrue( $adding->next_tag( array( 'class_name' => 'creel-species-field' ) ), 'Its script draws the species field here.' );
		$this->assertTrue( $adding->next_tag( array( 'tag_name' => 'input' ) ) );
		$this->assertSame( 'creel-species', $adding->get_attribute( 'id' ) );
		$this->assertSame( 'tag-name', $adding->get_attribute( 'name' ) );
	}

	public function test_without_its_script_the_add_form_adds_a_species_by_name(): void {
		$this->sign_in_as( 'editor' );
		$form = array_merge( $this->form_fields( $this->add_form() ), array( 'tag-name' => 'Tiger Muskie' ) );

		// What wp-admin/edit-tags.php does with the form.
		$this->assertSame( 'add-tag', $form['action'] );
		$_REQUEST = $form;
		try {
			check_admin_referer( 'add-tag', '_wpnonce_add-tag' );
			wp_insert_term( $form['tag-name'], $form['taxonomy'], $form );
		} finally {
			$_REQUEST = array();
		}

		$this->assertNotNull( Species::named( 'Tiger Muskie' ) );
	}

	public function test_the_list_says_which_species_was_added(): void {
		$species_id = Species::create( array( 'name' => 'Tiger Muskie' ) );
		$this->sign_in_as( 'editor' );

		// Where species-screen.js goes once the species field adds a species.
		$picker = new WP_HTML_Tag_Processor( $this->add_form() );
		$this->assertTrue( $picker->next_tag( array( 'class_name' => 'creel-species' ) ) );
		$list = add_query_arg( (string) $picker->get_attribute( 'data-added-arg' ), $species_id, html_entity_decode( (string) $picker->get_attribute( 'data-added' ) ) );
		$this->assertStringStartsWith( admin_url( 'edit-tags.php?taxonomy=creel_species' ), $list );

		$notices = $this->notices_on( $list );

		$this->assertStringContainsString( 'Tiger Muskie was added.', $notices );
	}

	public function test_a_species_fields_are_edited_on_its_edit_screen(): void {
		$species_id = Species::create( array( 'name' => 'Smallie' ) );
		$this->sign_in_as( 'editor' );
		$photo = $this->upload_to_media_library( Sample_Image::jpeg( 300, 200 )->bytes(), 'bronzeback.jpg' )->get_data()['id'];

		$this->submit_species_form(
			$species_id,
			array(
				'name'                  => 'Smallmouth Bass',
				'creel_scientific_name' => 'Micropterus dolomieu',
				'creel_other_names'     => "Bronzeback\r\n\r\n  Brown Bass \r\n",
				'creel_description'     => 'Loves rocky points.',
				'creel_photo'           => (string) $photo,
			)
		);

		$species = Species::get( $species_id );
		$this->assertSame( 'Smallmouth Bass', $species->name );
		$this->assertSame( 'Micropterus dolomieu', $species->scientific_name );
		$this->assertSame( array( 'Bronzeback', 'Brown Bass' ), $species->other_names );
		$this->assertSame( 'Loves rocky points.', $species->description );
		$this->assertSame( $photo, $species->photo );

		$form = $this->species_edit_form( $species_id );
		$this->assertStringContainsString( "Bronzeback\nBrown Bass</textarea>", $form );
		$this->assertStringContainsString( 'bronzeback', $form, 'The photo should show.' );

		$this->submit_species_form( $species_id, array( 'creel_photo' => '0' ) );
		$this->assertSame( 0, Species::get( $species_id )->photo );
	}

	public function test_a_name_another_species_uses_is_refused_with_a_link_to_it(): void {
		$other      = Species::create( array( 'name' => 'Smallmouth Bass' ) );
		$species_id = Species::create( array( 'name' => 'Smallie' ) );
		$this->sign_in_as( 'editor' );

		try {
			$this->submit_species_form( $species_id, array( 'name' => 'smallmouth bass' ) );
			$this->fail( 'A name another species uses should be refused.' );
		} catch ( WPDieException $refused ) {
			$this->assertStringContainsString( 'Smallmouth Bass already uses this name.', $refused->getMessage() );
			$this->assertStringContainsString( 'tag_ID=' . $other, $refused->getMessage() );
		}
		$this->assertSame( 'Smallie', Species::get( $species_id )->name );
	}

	public function test_merging_from_the_edit_screen_after_saving_what_was_typed(): void {
		$kept     = Species::create( array( 'name' => 'Smallmouth Bass' ) );
		$merged   = Species::create( array( 'name' => 'Smallie' ) );
		$catch_id = Catches::create( array( 'species' => $merged ) );
		$this->sign_in_as( 'editor' );

		$this->assertStringContainsString( '<option value="' . $kept . '">Smallmouth Bass</option>', $this->species_edit_form( $merged ) );
		$this->assertStringNotContainsString( '<option value="' . $merged . '">', $this->species_edit_form( $merged ) );
		$back_to = $this->submit_species_form(
			$merged,
			array(
				'name'              => 'Smallie Bass',
				'creel_other_names' => 'Bronzeback',
				'creel_merge_into'  => (string) $kept,
			)
		);

		$this->assertNull( Species::get( $merged ) );
		$this->assertSame( $kept, Catches::get( $catch_id )->species->term_id );
		$this->assertSame( array( 'Smallie Bass', 'Bronzeback' ), Species::get( $kept )->other_names );
		$this->assertStringContainsString( 'Smallie Bass was merged into Smallmouth Bass.', $this->notices_on( $back_to ) );
	}

	public function test_the_size_estimates_drop_down_picks_any_formula_and_sub_group_or_turns_estimates_off(): void {
		$species_id = Species::create( array( 'name' => 'Steelhead' ) );
		$this->sign_in_as( 'editor' );

		$options = $this->size_estimate_options( $this->species_edit_form( $species_id ) );
		$this->assertSame(
			array(
				''    => 'Automatic: Rainbow Trout (rivers)',
				'off' => 'Off',
			),
			array_slice( $options, 0, 2, true ),
			'Automatic says which formula it takes.'
		);
		$this->assertSame( 'Rainbow Trout (lakes)', $options['rainbow-trout/lentic'] );
		$this->assertSame( 'Muskellunge (female)', $options['muskellunge/female'] );
		$this->assertSame( 'Largemouth Bass', $options['largemouth-bass'] );
		$this->assertCount( 2 + count( Size_Estimates::shipped()->formulas() ), $options, 'Every formula and sub-group in creel\'s file.' );
		$this->assertSame( '', $this->form_fields( $this->species_edit_form( $species_id ) )['creel_size_estimates'] );

		$this->submit_species_form( $species_id, array( 'creel_size_estimates' => 'rainbow-trout/lentic' ) );
		$this->assertSame( 'rainbow-trout/lentic', Species::get( $species_id )->size_estimates );
		$this->assertSame( 'rainbow-trout/lentic', $this->form_fields( $this->species_edit_form( $species_id ) )['creel_size_estimates'] );
		$this->submit_species_form( $species_id, array( 'creel_size_estimates' => 'off' ) );
		$this->assertSame( Size_Estimates::OFF, Species::get( $species_id )->size_estimates );
		$this->submit_species_form( $species_id, array( 'creel_size_estimates' => '' ) );
		$this->assertSame( Size_Estimates::AUTOMATIC, Species::get( $species_id )->size_estimates );

		$coho = Species::create( array( 'name' => 'Coho Salmon' ) );
		$this->assertSame( 'Automatic: none', $this->size_estimate_options( $this->species_edit_form( $coho ) )[''] );
		$this->assertInstanceOf( WP_Error::class, Species::update( $coho, array( 'size_estimates' => 'coho-salmon' ) ), 'There are no typed formulas.' );
	}

	public function test_a_file_uploaded_in_the_photo_window_is_private_until_a_species_with_a_page_has_it(): void {
		$species_id = Species::create( array( 'name' => 'Smallmouth Bass' ) );
		$this->sign_in_as( 'editor' );
		$this->assertStringContainsString( 'data-upload-arg="creel_species_photo"', $this->species_edit_form( $species_id ) );

		// The photo window's uploader sends that field along with the file.
		$_POST['creel_species_photo'] = '1';
		$uploaded                     = $this->upload_to_media_library( Sample_Image::jpeg( 300, 200 )->bytes(), 'smallmouth.jpg' )->get_data()['id'];
		unset( $_POST['creel_species_photo'] );
		$elsewhere = $this->upload_to_media_library( Sample_Image::jpeg( 300, 200 )->bytes(), 'sunset.jpg' )->get_data()['id'];

		$this->assertSame( 'private', get_post_status( $uploaded ) );
		$this->assertSame( 'publish', get_post_status( $elsewhere ) );

		Species::update( $species_id, array( 'photo' => $uploaded ) );
		$this->publish_catch(
			array(
				'species'    => $species_id,
				'local_date' => '2026-06-14',
			)
		);
		$this->assertSame( 'publish', get_post_status( $uploaded ) );
	}

	public function test_only_the_journal_s_editors_edit_species(): void {
		$kept   = Species::create( array( 'name' => 'Smallmouth Bass' ) );
		$merged = Species::create( array( 'name' => 'Smallie' ) );
		$this->sign_in_as( 'subscriber' );

		foreach ( array(
			array( 'creel_merge_into' => (string) $kept ),
			array( 'creel_scientific_name' => 'Micropterus dolomieu' ),
		) as $typed ) {
			try {
				$this->submit_species_form( $merged, $typed );
				$this->fail( 'A subscriber should be refused.' );
			} catch ( WPDieException $refused ) {
				$this->assertNotNull( Species::get( $merged ) );
				$this->assertSame( '', Species::get( $merged )->scientific_name );
			}
		}
	}

	public function test_the_list_shows_scientific_names_and_no_quick_edit(): void {
		$seen   = Species::create(
			array(
				'name'            => 'Smallmouth Bass',
				'scientific_name' => 'Micropterus dolomieu',
			)
		);
		$unseen = Species::create( array( 'name' => 'Rock Bass' ) );
		$this->publish_catch(
			array(
				'species'    => $seen,
				'local_date' => '2026-06-14',
			)
		);
		$this->sign_in_as( 'editor' );

		$list = $this->species_list();

		$this->assertMatchesRegularExpression( '#column-creel_scientific_name[^>]*><i>Micropterus dolomieu</i>#', $list );
		$this->assertStringNotContainsString( 'editinline', $list, 'Quick Edit would rename species without the duplicate rule.' );
		$this->assertStringContainsString( 'href="' . get_term_link( $seen ) . '"', $list, 'A species with a page should have View.' );
		$this->assertStringNotContainsString( 'href="' . get_term_link( $unseen ) . '"', $list, 'A species with no page yet should have no View.' );
	}

	public function test_a_species_that_catches_use_is_never_deleted(): void {
		$in_use     = Species::create( array( 'name' => 'Smallmouth Bass' ) );
		$only_trash = Species::create( array( 'name' => 'Rock Bass' ) );
		$unused     = Species::create( array( 'name' => 'Walleye' ) );
		Catches::create( array( 'species' => $in_use ) );
		wp_trash_post( Catches::create( array( 'species' => $only_trash ) ) );
		$this->sign_in_as( 'editor' );

		$this->assertFalse( current_user_can( 'delete_term', $in_use ), 'Its row should have no Delete link.' );
		$this->assertFalse( current_user_can( 'delete_term', $only_trash ), 'A trashed catch can still be restored.' );
		$this->assertTrue( current_user_can( 'delete_term', $unused ) );

		$this->assertSame( 403, $this->rest( 'DELETE', "/wp/v2/species/{$in_use}", array( 'force' => true ) )->get_status() );
		$this->assertSame( 200, $this->rest( 'DELETE', "/wp/v2/species/{$unused}", array( 'force' => true ) )->get_status() );

		// The list's bulk Delete checks only that the user may delete species.
		try {
			wp_delete_term( $in_use, Species::TAXONOMY );
			$this->fail( 'Deleting a species that catches use should be refused.' );
		} catch ( WPDieException $refused ) {
			$this->assertStringContainsString( 'Merge it into another species', $refused->getMessage() );
		}
		$this->assertNotNull( Species::get( $in_use ) );
		$this->assertNull( Species::get( $unused ) );
	}

	/**
	 * The Species screen's Add form, as the signed-in user sees it: what's printed between the hooks
	 * around WordPress's own Add form, with WordPress's form in between, as wp-admin/edit-tags.php
	 * prints it.
	 */
	private function add_form(): string {
		$this->in_wp_admin();
		set_current_screen( 'edit-' . Species::TAXONOMY );
		ob_start();
		do_action( Species::TAXONOMY . '_pre_add_form', Species::TAXONOMY );
		echo '<div class="form-wrap"><h2>Add species</h2><form id="addtag" method="post" action="edit-tags.php" class="validate">';
		echo '<input type="hidden" name="action" value="add-tag" /><input name="tag-name" id="tag-name" type="text" value="" />';
		do_action( Species::TAXONOMY . '_add_form_fields', Species::TAXONOMY );
		do_action( Species::TAXONOMY . '_add_form', Species::TAXONOMY );
		echo '</form></div>';

		return (string) ob_get_clean();
	}

	/**
	 * A species' edit screen's fields below WordPress's own, as the signed-in user sees them.
	 *
	 * @param int $species_id The species' term ID.
	 */
	private function species_edit_form( int $species_id ): string {
		$this->in_wp_admin();
		ob_start();
		do_action( Species::TAXONOMY . '_edit_form_fields', get_term( $species_id, Species::TAXONOMY ), Species::TAXONOMY );

		return (string) ob_get_clean();
	}

	/**
	 * The Size estimates drop-down's options on a species' edit screen.
	 *
	 * @param string $form The edit screen's fields.
	 * @return array<string, string> Each option's text, by its value, in order.
	 */
	private function size_estimate_options( string $form ): array {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $form, LIBXML_NOERROR | LIBXML_NOWARNING );
		$options = array();
		foreach ( ( new DOMXPath( $document ) )->query( '//select[@name="creel_size_estimates"]/option' ) as $option ) {
			$options[ $option->getAttribute( 'value' ) ] = $this->text_of( $option );
		}
		$this->assertNotEmpty( $options, 'The edit screen should have a Size estimates drop-down.' );

		return $options;
	}

	/**
	 * Fills in a species' edit screen as the signed-in user and presses Update, as a browser submits
	 * the form to wp-admin/edit-tags.php, and follows creel to where it goes next.
	 *
	 * @param int                   $species_id The species' term ID.
	 * @param array<string, string> $typed      What the user types or picks, by field name.
	 * @return string Where creel goes next.
	 */
	private function submit_species_form( int $species_id, array $typed ): string {
		$term = get_term( $species_id, Species::TAXONOMY );
		$form = $this->form_fields( $this->species_edit_form( $species_id ) );

		$_POST    = wp_slash(
			array_merge(
				$form,
				array(
					'action'      => 'editedtag',
					'tag_ID'      => (string) $species_id,
					'taxonomy'    => Species::TAXONOMY,
					'name'        => Species::plain_name( $term ),
					'slug'        => $term->slug,
					'description' => '',
					'_wpnonce'    => wp_create_nonce( 'update-tag_' . $species_id ),
				),
				$typed
			)
		);
		$_REQUEST = $_POST;
		add_filter( 'wp_redirect', array( Redirect_Exception::class, 'raise' ), PHP_INT_MAX, 2 );
		try {
			do_action( 'load-edit-tags.php' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- WordPress's own hook.
			$this->fail( 'creel should save the form and go on.' );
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
		set_current_screen( 'edit-' . Species::TAXONOMY );
		ob_start();
		do_action( 'admin_notices' );
		$_GET = array();

		return (string) ob_get_clean();
	}

	/**
	 * The Species screen's list, as the signed-in user sees it.
	 */
	private function species_list(): string {
		$this->in_wp_admin();
		set_current_screen( 'edit-' . Species::TAXONOMY );
		$GLOBALS['taxnow']    = Species::TAXONOMY; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The screen sets it too.
		$GLOBALS['post_type'] = Catches::POST_TYPE; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The screen sets it too.
		$list                 = _get_list_table( 'WP_Terms_List_Table', array( 'screen' => 'edit-' . Species::TAXONOMY ) );
		$list->prepare_items();
		ob_start();
		$list->display();

		return (string) ob_get_clean();
	}
}
