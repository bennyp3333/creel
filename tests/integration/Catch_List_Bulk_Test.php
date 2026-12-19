<?php
/**
 * Catch_List_Bulk_Test: All Catches' bulk actions.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Locations;
use Creel\Sessions;
use Creel\Species;

/**
 * All Catches publishes catches in bulk, with their draft sessions if asked, saying why any that
 * can't be published stayed drafts, and sets their species or location. It keeps grouping into
 * sessions, setting gear and Move to Trash, and has no Bulk edit or Move to draft.
 */
final class Catch_List_Bulk_Test extends Journal_Test_Case {

	public function test_the_list_offers_publishing_sessions_species_location_gear_then_the_trash(): void {
		$this->sign_in_as( 'editor' );
		Sessions::create( array( 'local_date' => '2026-06-14' ) );
		$this->catch_at( '2026-06-14', array( 'location' => 'Mill Pond' ) );
		wp_trash_post( $this->catch_at( '2026-06-15' ) );

		$this->assertSame(
			array( 'Bulk actions', 'Publish', 'Publish with their sessions', 'Group into new session', 'Add to session', 'Set species', 'Set location', 'Move to Trash' ),
			$this->top_level_actions( $this->catch_list() ),
			'No Bulk edit, and no Move to draft: unpublishing is in the editor.'
		);
		$this->assertSame( array( 'Bulk actions', 'Restore', 'Delete permanently' ), $this->top_level_actions( $this->catch_list( array( 'post_status' => 'trash' ) ) ), 'The Trash has only WordPress\'s own.' );
	}

	public function test_publishing_in_bulk_publishes_the_catches_that_can_be_and_says_why_the_rest_stayed_drafts(): void {
		$this->sign_in_as( 'editor' );
		$ready      = $this->catch_at( '2026-06-14' );
		$no_date    = Catches::create( array( 'species' => 'Smallmouth Bass' ) );
		$nothing    = Catches::create( array() );
		$session    = Sessions::create( array( 'local_date' => '2026-06-15' ) );
		$in_session = $this->catch_at( '2026-06-15', array( 'session' => $session ) );

		$back_to = $this->bulk_action( 'creel_publish', array( $ready, $no_date, $nothing, $in_session ) );

		$this->assertSame( array( 'publish', 'draft', 'draft', 'publish' ), array_map( 'get_post_status', array( $ready, $no_date, $nothing, $in_session ) ) );
		$this->assertSame( 'draft', get_post_status( $session ), 'Publish leaves sessions as they are.' );
		$notices = $this->list_notices( $back_to );
		$this->assertStringContainsString( '2 catches published.', $notices );
		$this->assertStringContainsString( 'Smallmouth Bass</a> stayed a draft: it needs a date.', $notices );
		$this->assertStringContainsString( '(no title)</a> stayed a draft: it needs a species and a date.', $notices );
		$this->assertSame(
			array(
				'Smallmouth Bass' => get_edit_post_link( $no_date, 'url' ),
				'(no title)'      => get_edit_post_link( $nothing, 'url' ),
			),
			$this->links( $notices ),
			'Each links to its editor.'
		);
	}

	public function test_publishing_with_their_sessions_publishes_the_draft_sessions_of_the_catches_published(): void {
		$this->sign_in_as( 'editor' );
		$draft_session   = Sessions::create(
			array(
				'title'      => 'Opening evening',
				'local_date' => '2026-06-14',
			)
		);
		$undated_session = Sessions::create( array( 'title' => 'Some evening' ) );
		$left_session    = Sessions::create( array( 'local_date' => '2026-06-20' ) );
		$ticked          = array(
			$this->catch_at( '2026-06-14', array( 'session' => $draft_session ) ),
			$this->catch_at( '2026-06-14', array( 'session' => $draft_session ) ),
			$this->catch_at( '2026-06-16', array( 'session' => $undated_session ) ),
			// Can't be published, so its session stays a draft too.
			Catches::create(
				array(
					'local_date' => '2026-06-20',
					'session'    => $left_session,
				)
			),
		);

		$back_to = $this->bulk_action( 'creel_publish_with_sessions', $ticked );

		$this->assertSame( array( 'publish', 'draft', 'draft' ), array_map( 'get_post_status', array( $draft_session, $undated_session, $left_session ) ) );
		$notices = $this->list_notices( $back_to );
		$this->assertStringContainsString( '3 catches published, and 1 fishing session with them.', $notices );
		$this->assertStringContainsString( 'The fishing session <a href="', $notices );
		$this->assertStringContainsString( '">Some evening</a> stayed a draft: it needs a date.', $notices );
		$this->assertSame( get_edit_post_link( $undated_session, 'url' ), $this->links( $notices )['Some evening'] ?? null, 'It links to the session\'s editor.' );
		$this->assertStringContainsString( 'stayed a draft: it needs a species.', $notices );
	}

	public function test_publishing_with_their_sessions_publishes_the_draft_session_of_a_catch_already_published(): void {
		$this->sign_in_as( 'editor' );
		$session  = Sessions::create( array( 'local_date' => '2026-06-21' ) );
		$catch_id = $this->catch_at( '2026-06-21', array( 'session' => $session ) );
		Catches::publish( $catch_id );

		$back_to = $this->bulk_action( 'creel_publish_with_sessions', array( $catch_id ) );

		$this->assertSame( 'publish', get_post_status( $session ) );
		$this->assertStringContainsString( '1 fishing session published.', $this->list_notices( $back_to ) );
	}

	public function test_the_list_forgets_a_bulk_actions_notice_once_shown_so_the_next_goes_back_without_it(): void {
		$this->sign_in_as( 'editor' );
		$back_to = $this->bulk_action( 'creel_publish', array( $this->catch_at( '2026-06-14' ) ) );
		$query   = (string) wp_parse_url( $back_to, PHP_URL_QUERY );

		// The list WordPress goes back to, as wp-admin/edit.php loads it, then prints its form.
		$server = $_SERVER;
		wp_parse_str( $query, $_GET );
		$_SERVER['REQUEST_URI'] = '/wp-admin/edit.php?' . $query;
		set_current_screen( 'edit-' . Catches::POST_TYPE );
		try {
			do_action( 'load-edit.php' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- WordPress's own hook.
			$this->assertStringContainsString( '1 catch published.', $this->list_notices( $back_to ), 'The notice still shows.' );
			$goes_back_to = wp_referer_field( false );
		} finally {
			$_SERVER = $server; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- Put back as it was.
			$_GET    = array();
		}

		$this->assertStringContainsString( 'post_type=creel_catch', $goes_back_to );
		$this->assertStringNotContainsString( 'creel_published', $goes_back_to, 'The next bulk action goes back to the list without this one\'s notice.' );
	}

	public function test_setting_a_species_or_a_location_in_bulk_changes_only_that_on_the_catches_ticked(): void {
		$this->sign_in_as( 'editor' );
		$ticked  = array(
			$this->catch_at( '2026-06-14', array( 'location' => 'Mill Pond' ) ),
			$this->catch_at( '2026-06-15' ),
		);
		$left    = $this->catch_at( '2026-06-16' );
		$bass    = Species::create( array( 'name' => 'Smallmouth Bass' ) );
		$dock    = Locations::create( 'Town Dock' );
		$offered = $this->bulk_action_groups( $this->catch_list() );

		$this->assertSame(
			array(
				'creel_set_species-' . $bass => 'Smallmouth Bass',
				'creel_set_species-' . Species::named( 'Walleye' ) => 'Walleye',
			),
			$offered['Set species']
		);
		$this->assertSame(
			array(
				'creel_set_location-' . Locations::all()[0]->term_id => 'Mill Pond',
				'creel_set_location-' . $dock => 'Town Dock',
			),
			$offered['Set location']
		);

		$species_set  = $this->bulk_action( 'creel_set_species-' . $bass, $ticked );
		$location_set = $this->bulk_action( 'creel_set_location-' . $dock, $ticked );

		$this->assertSame( array( 'Smallmouth Bass', 'Smallmouth Bass', 'Walleye' ), array_map( fn( int $catch_id ): string => Catches::get( $catch_id )->species->name, array( ...$ticked, $left ) ) );
		$this->assertSame( array( 'Town Dock', 'Town Dock', null ), array_map( fn( int $catch_id ): ?string => Catches::get( $catch_id )->location?->name, array( ...$ticked, $left ) ) );
		$this->assertSame( '2026-06-14', Catches::get( $ticked[0] )->local_date, 'The rest of each catch stays as it was.' );
		$this->assertStringContainsString( 'Smallmouth Bass set as the species of 2 catches.', $this->list_notices( $species_set ) );
		$this->assertStringContainsString( 'Town Dock set as the location of 2 catches.', $this->list_notices( $location_set ) );

		$gone = Species::create( array( 'name' => 'Rock Bass' ) );
		wp_delete_term( $gone, Species::TAXONOMY );
		$this->assertStringContainsString( 'No species was set: that species is no longer in your journal.', $this->list_notices( $this->bulk_action( 'creel_set_species-' . $gone, $ticked ) ) );
		$this->assertSame( 'Smallmouth Bass', Catches::get( $ticked[0] )->species->name );
	}

	public function test_only_those_who_may_edit_catches_publish_them_or_set_their_species_or_location(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = $this->catch_at( '2026-06-14' );
		wp_get_current_user()->add_cap( 'creel_edit_catches', false );

		$this->assertSame( array(), array_intersect( array( 'Publish', 'Publish with their sessions', 'Set species', 'Set location' ), $this->top_level_actions( $this->catch_list() ) ) );
		$this->expectException( WPDieException::class );
		$this->bulk_action( 'creel_publish', array( $catch_id ) );
	}

	/**
	 * The list's bulk actions as the menu shows them: each action, and each group by its name.
	 *
	 * @param string $html The list, as catch_list() gives it.
	 * @return string[] Their names, in order.
	 */
	private function top_level_actions( string $html ): array {
		return array_map(
			fn( DOMElement $entry ): string => 'optgroup' === $entry->tagName ? $entry->getAttribute( 'label' ) : $this->text_of( $entry ), // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
			iterator_to_array( $this->xpath( $html )->query( '//select[@id="bulk-action-selector-top"]/*' ) )
		);
	}

	/**
	 * The actions in each of the list's groups of bulk actions.
	 *
	 * @param string $html The list, as catch_list() gives it.
	 * @return array<string, array<string, string>> Each group's actions, names by value, by its name.
	 */
	private function bulk_action_groups( string $html ): array {
		$groups = array();
		foreach ( $this->xpath( $html )->query( '//select[@id="bulk-action-selector-top"]/optgroup' ) as $group ) {
			foreach ( $this->find( $group, './option' ) as $option ) {
				$groups[ $group->getAttribute( 'label' ) ][ $option->getAttribute( 'value' ) ] = $this->text_of( $option );
			}
		}

		return $groups;
	}

	/**
	 * Adds a draft catch of a walleye, ready to publish.
	 *
	 * @param string               $local_date Its date.
	 * @param array<string, mixed> $fields     More of its fields.
	 * @return int The catch's ID.
	 */
	private function catch_at( string $local_date, array $fields = array() ): int {
		$catch_id = Catches::create(
			$fields + array(
				'species'    => 'Walleye',
				'local_date' => $local_date,
			)
		);
		$this->assertIsInt( $catch_id );

		return $catch_id;
	}

	/**
	 * The links in some HTML, each text with where it goes.
	 *
	 * @param string $html The HTML, such as the list's notices.
	 * @return array<string, string>
	 */
	private function links( string $html ): array {
		$links = array();
		foreach ( $this->xpath( $html )->query( '//a' ) as $link ) {
			$links[ $link->textContent ] = $link->getAttribute( 'href' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
		}

		return $links;
	}

	/**
	 * An XPath over the list's HTML.
	 *
	 * @param string $html The list, as catch_list() gives it.
	 */
	private function xpath( string $html ): DOMXPath {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );

		return new DOMXPath( $document );
	}
}
