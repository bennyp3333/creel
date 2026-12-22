<?php
/**
 * Session_List_Screen_Test: wp-admin's All Sessions list.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Sessions;
use Creel\Species;

/**
 * All Sessions shows each fishing session's cover, place, catches, species and when it was fished,
 * newest first, with filters by month and location. Edit always opens the editor: there's no Quick
 * Edit or Bulk Edit.
 */
final class Session_List_Screen_Test extends Journal_Test_Case {

	use List_Screen_Reading;

	public function test_edit_always_opens_the_editor_as_there_is_no_quick_edit_or_bulk_edit(): void {
		$this->sign_in_as( 'editor' );
		$published = $this->publish_session(
			array(
				'title'      => 'Opening evening',
				'local_date' => '2026-06-14',
			)
		);
		$draft     = Sessions::create( array( 'local_date' => '2026-06-15' ) );

		$list = $this->rows( $this->session_list() );

		$this->assertSame( array( 'Edit', 'Trash', 'View' ), $this->row_actions( $list[ $published ] ) );
		$this->assertSame( array( 'Edit', 'Trash', 'Preview' ), $this->row_actions( $list[ $draft ] ) );
		$this->assertSame( array(), $this->find( $list[ $published ], './/*[@id="inline_' . $published . '"]' ), 'No row holds Quick Edit\'s data.' );
		$this->assertNotContains( 'edit', array_keys( $this->bulk_actions( $this->session_list() ) ), 'No Bulk edit.' );

		// Sent anyway, neither changes a session.
		$this->assertNotSame( '', $this->quick_edit( $published, array( 'post_title' => 'First evening out' ) ) );
		$this->assertSame( 'Opening evening', get_the_title( $published ) );
		$this->assertNotSame( '', $this->bulk_edit( Sessions::POST_TYPE, array( $draft ), array( '_status' => 'publish' ) ) );
		$this->assertSame( 'draft', get_post_status( $draft ) );
	}

	public function test_the_list_shows_cover_title_location_catches_species_date_and_comments(): void {
		$this->sign_in_as( 'editor' );
		Sessions::create( array( 'local_date' => '2026-06-14' ) );

		$columns = $this->columns( $this->session_list() );

		$this->assertSame( array( 'Cover', 'Title', 'Location', 'Catches', 'Species', 'Date', 'Comments' ), array_keys( $columns ), 'No published date: a session is dated by when it was fished.' );
		$this->assertNotContains( false, $columns, 'Each shows.' );
	}

	public function test_each_row_shows_the_cover_location_catches_species_and_when_the_session_ran(): void {
		$this->sign_in_as( 'editor' );
		$evening = $this->publish_session(
			array(
				'title'      => 'Opening evening',
				'local_date' => '2026-06-14',
				'start_time' => '17:45',
				'end_time'   => '21:30',
				// Seven hours behind the site's UTC, so WordPress's post date is the next day's.
				'utc_offset' => '-07:00',
				'location'   => 'Mill Pond',
			)
		);
		Sessions::update( $evening, array( 'cover' => $this->add_file_to( $this->catch_photo(), 'cover-photo.jpg', $evening ) ) );
		foreach ( array( 'Smallmouth Bass', 'Yellow Perch', 'Smallmouth Bass', 'Smallmouth Bass' ) as $species ) {
			$this->catch_in( $evening, $species, true );
		}
		$this->catch_in( $evening, 'Yellow Perch', false );
		$this->catch_in( $evening, 'Smallmouth Bass', false );
		wp_trash_post( $this->catch_in( $evening, 'Walleye', false ) );
		$dated = Sessions::create( array( 'local_date' => '2026-06-20' ) );
		$this->catch_in( $dated, 'Walleye', false );
		Catches::create(
			array(
				'local_date' => '2026-06-20',
				'session'    => $dated,
			)
		);
		$undated = Sessions::create( array( 'title' => 'Some evening' ) );

		$rows = $this->rows( $this->session_list() );

		$this->assertSame( 'cover-photo', $this->file_shown( $this->cell( $rows[ $evening ], 'creel_cover' ) ) );
		$cover_link = $this->find( $this->cell( $rows[ $evening ], 'creel_cover' ), './a' )[0] ?? null;
		$this->assertSame( get_edit_post_link( $evening, 'url' ), $cover_link?->getAttribute( 'href' ), 'The cover opens the editor, as the title does.' );
		$shown = array();
		foreach ( array( 'taxonomy-creel_location', 'creel_catches', 'creel_species', 'creel_date' ) as $column ) {
			$shown[ $column ] = $this->text_of( $this->cell( $rows[ $evening ], $column ), false );
		}
		$this->assertSame(
			array(
				'taxonomy-creel_location' => 'Mill Pond',
				'creel_catches'           => '6, 2 drafts',
				'creel_species'           => '4 Smallmouth Bass, 2 Yellow Perch',
				'creel_date'              => 'June 14, 2026, 5:45 pm to 9:30 pm',
			),
			$shown,
			'Drafts count, and the Trash doesn\'t.'
		);
		$this->assertSame(
			array(
				'post_type'        => 'creel_catch',
				'creel_in_session' => (string) $evening,
			),
			$this->query_of( $this->find( $this->cell( $rows[ $evening ], 'creel_catches' ), './a' )[0]->getAttribute( 'href' ) ),
			'The count opens All Catches filtered to the session.'
		);

		$this->assertSame( '2, 2 drafts', $this->text_of( $this->cell( $rows[ $dated ], 'creel_catches' ), false ) );
		$this->assertSame( '1 Walleye', $this->text_of( $this->cell( $rows[ $dated ], 'creel_species' ), false ), 'A catch with no species yet isn\'t summed up.' );
		$this->assertSame( 'June 20, 2026', $this->text_of( $this->cell( $rows[ $dated ], 'creel_date' ), false ), 'A draft shows its date too, with no times when it has none.' );
		$this->assertSame( '0', $this->text_of( $this->cell( $rows[ $undated ], 'creel_catches' ) ) );
		$this->assertSame( array(), $this->find( $this->cell( $rows[ $undated ], 'creel_catches' ), './a' ), 'No catches to open.' );
		$this->assertSame( '—', $this->text_of( $this->cell( $rows[ $undated ], 'creel_species' ), false ), 'An empty cell is a dash, as in WordPress\'s own columns,' );
		$this->assertStringEndsWith( 'No species', $this->text_of( $this->cell( $rows[ $undated ], 'creel_species' ) ), 'which screen readers hear as what it means.' );
		$this->assertStringEndsWith( 'No date', $this->text_of( $this->cell( $rows[ $undated ], 'creel_date' ) ) );
		$this->assertSame( '', $this->file_shown( $this->cell( $rows[ $undated ], 'creel_cover' ) ) );
	}

	public function test_a_session_that_starts_and_ends_together_shows_one_time(): void {
		$this->sign_in_as( 'editor' );
		$quick = $this->publish_session(
			array(
				'local_date' => '2026-11-28',
				'start_time' => '10:34',
				'end_time'   => '10:34',
			)
		);

		$rows = $this->rows( $this->session_list() );

		$this->assertSame( 'November 28, 2026, 10:34 am', $this->text_of( $this->cell( $rows[ $quick ], 'creel_date' ), false ) );
	}

	public function test_the_list_counts_catches_and_species_for_every_row_in_one_query(): void {
		$this->sign_in_as( 'editor' );
		foreach ( array( '2026-06-14', '2026-06-15', '2026-06-16' ) as $local_date ) {
			$session_id = Sessions::create( array( 'local_date' => $local_date ) );
			// A cover the angler didn't pick falls back to the session's catches' photos, one at a time.
			Sessions::update( $session_id, array( 'cover' => $this->add_file_to( $this->catch_photo(), "cover-{$local_date}.jpg", $session_id ) ) );
			foreach ( array( 'Smallmouth Bass', 'Yellow Perch', 'Walleye' ) as $species ) {
				$this->catch_in( $session_id, $species, true );
			}
		}
		$asked = array();
		$note  = static function ( string $query ) use ( &$asked ): string {
			$asked[] = $query;

			return $query;
		};

		add_filter( 'query', $note );
		try {
			$list = $this->session_list();
		} finally {
			remove_filter( 'query', $note );
		}

		foreach ( $this->rows( $list ) as $row ) {
			$this->assertSame( '3', $this->text_of( $this->cell( $row, 'creel_catches' ), false ) );
			$this->assertSame( '1 Smallmouth Bass, 1 Walleye, 1 Yellow Perch', $this->text_of( $this->cell( $row, 'creel_species' ), false ), 'As many of each, by name.' );
		}
		$this->assertCount( 1, preg_grep( '/' . Species::TAXONOMY . '/', $asked ), 'One query reads every row\'s catches and their species.' );
	}

	public function test_the_newest_session_comes_first_drafts_too_and_date_sorts_the_list(): void {
		global $wpdb;
		$this->sign_in_as( 'editor' );
		$june   = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$august = Sessions::create( array( 'local_date' => '2026-08-02' ) );
		$july   = Sessions::create(
			array(
				'local_date' => '2026-07-04',
				'start_time' => '19:45',
			)
		);
		// The July draft was edited last, which WordPress's Drafts view would put first.
		foreach ( array(
			$august => '2026-12-01 09:00:00',
			$july   => '2026-12-02 09:00:00',
		) as $draft => $edited ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Sets when the draft was last edited, which no API takes.
			$wpdb->update(
				$wpdb->posts,
				array(
					'post_modified'     => $edited,
					'post_modified_gmt' => $edited,
				),
				array( 'ID' => $draft )
			);
			clean_post_cache( $draft );
		}

		$list = $this->session_list();

		$this->assertSame( array( $august, $july, $june ), array_keys( $this->rows( $list ) ) );
		$this->assertSame( array( $august, $july ), array_keys( $this->rows( $this->session_list( array( 'post_status' => 'draft' ) ) ) ) );
		$this->assertSame(
			array( $june, $july, $august ),
			array_keys(
				$this->rows(
					$this->session_list(
						array(
							'orderby' => 'date',
							'order'   => 'asc',
						)
					)
				)
			)
		);

		$date = $this->heading( $list, 'creel_date' );
		$this->assertSame( 'descending', $date->getAttribute( 'aria-sort' ), 'The list starts sorted by Date.' );
		$link = $this->find( $date, './a' )[0] ?? null;
		$this->assertInstanceOf( DOMElement::class, $link, 'Date sorts the list.' );
		$this->assertStringContainsString( 'orderby=date', $link->getAttribute( 'href' ) );
	}

	public function test_the_list_filters_by_month_and_location(): void {
		$this->sign_in_as( 'editor' );
		$june  = $this->publish_session(
			array(
				'local_date' => '2026-06-14',
				'location'   => 'Mill Pond',
			)
		);
		$july  = Sessions::create(
			array(
				'local_date' => '2026-07-04',
				'location'   => 'Mill Pond',
			)
		);
		$later = Sessions::create(
			array(
				'local_date' => '2026-07-05',
				'location'   => 'Town Dock',
			)
		);
		// A location only a catch was made at is offered too, as on All Catches.
		Catches::create(
			array(
				'species'  => 'Walleye',
				'location' => 'Long Lake',
			)
		);

		$filters = $this->filters( $this->session_list() );

		$this->assertSame( array( 'm', 'creel_location' ), array_keys( $filters ), 'Month, as WordPress has it, then location.' );
		$this->assertSame(
			array(
				''          => 'All locations',
				'long-lake' => 'Long Lake',
				'mill-pond' => 'Mill Pond',
				'town-dock' => 'Town Dock',
			),
			$filters['creel_location']
		);

		$listed = fn( array $query ): array => array_keys( $this->rows( $this->session_list( $query ) ) );
		$this->assertSame( array( $later, $july ), $listed( array( 'm' => '202607' ) ) );
		$this->assertSame( array( $july, $june ), $listed( array( 'creel_location' => 'mill-pond' ) ) );
		$this->assertSame(
			array( $july ),
			$listed(
				array(
					'm'              => '202607',
					'creel_location' => 'mill-pond',
				)
			)
		);

		$picked = $this->filters( $this->session_list( array( 'creel_location' => 'town-dock' ) ), true );
		$this->assertSame( 'town-dock', $picked['creel_location'], 'The filter picked stays picked.' );
	}

	/**
	 * Adds a catch to a fishing session.
	 *
	 * @param int    $session_id The session.
	 * @param string $species    The catch's species.
	 * @param bool   $published  Whether it's published, or a draft.
	 * @return int The catch's ID.
	 */
	private function catch_in( int $session_id, string $species, bool $published ): int {
		$fields = array(
			'species'    => $species,
			'local_date' => (string) Sessions::get( $session_id )->local_date,
			'session'    => $session_id,
		);
		if ( $published ) {
			return $this->publish_catch( $fields );
		}
		$catch_id = Catches::create( $fields );
		$this->assertIsInt( $catch_id );

		return $catch_id;
	}

	/**
	 * The query an address asks, by name.
	 *
	 * @param string $url The address.
	 * @return array<string, string>
	 */
	private function query_of( string $url ): array {
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );

		return $query;
	}
}
