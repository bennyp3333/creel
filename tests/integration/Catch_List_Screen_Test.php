<?php
/**
 * Catch_List_Screen_Test: wp-admin's All Catches list, and creel's menus.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catch_List_Screen;
use Creel\Catches;
use Creel\Gear;
use Creel\Locations;
use Creel\Sessions;

/**
 * All Catches shows what matters about each catch and when it was caught, newest caught first,
 * with filters by month, species, location and session and a Featured view. Edit always opens the
 * editor: there's no Quick Edit or Bulk Edit. Catches, Sessions and Gear each have a menu icon.
 */
final class Catch_List_Screen_Test extends Journal_Test_Case {

	use List_Screen_Reading;

	public function test_the_catch_list_is_named_all_catches_in_the_menu(): void {
		$this->assertSame( 'All Catches', get_post_type_object( Catches::POST_TYPE )->labels->all_items );
	}

	public function test_catches_sessions_and_gear_each_have_a_menu_icon_drawn_as_filled_shapes_wp_admin_repaints(): void {
		$drawn = array();
		foreach ( array( Catches::POST_TYPE, Sessions::POST_TYPE, Gear::POST_TYPE ) as $post_type ) {
			$icon = (string) get_post_type_object( $post_type )->menu_icon;
			$this->assertStringStartsWith( 'data:image/svg+xml;base64,', $icon, "{$post_type}'s icon is an SVG wp-admin can repaint." );

			$svg      = (string) base64_decode( substr( $icon, strlen( 'data:image/svg+xml;base64,' ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reads the icon as wp-admin's svg-painter.js does.
			$document = new DOMDocument();
			$this->assertTrue( $document->loadXML( $svg ), "{$post_type}'s icon is well-formed SVG." );
			$this->assertSame( 'svg', $document->documentElement->tagName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
			$this->assertSame( '0 0 20 20', $document->documentElement->getAttribute( 'viewBox' ), 'Drawn on a 20px grid.' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
			// svg-painter.js paints an icon in the colour scheme by rewriting its fill="…" colours,
			// so lines (strokes) would keep their own colour.
			$this->assertMatchesRegularExpression( '/\bfill="#[0-9a-f]{3,6}"/i', $svg );
			$this->assertStringNotContainsString( 'stroke', $svg );
			$drawn[] = $svg;
		}

		$this->assertCount( 3, array_unique( $drawn ), 'Each menu has its own icon.' );
	}

	public function test_edit_always_opens_the_editor_as_there_is_no_quick_edit_or_bulk_edit(): void {
		$this->sign_in_as( 'editor' );
		$published = $this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
			)
		);
		$draft     = Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-15',
			)
		);

		$list = $this->rows( $this->catch_list() );

		$this->assertSame( array( 'Edit', 'Trash', 'View', 'Feature' ), $this->row_actions( $list[ $published ] ) );
		$this->assertSame( array( 'Edit', 'Trash', 'Preview', 'Feature' ), $this->row_actions( $list[ $draft ] ) );
		$this->assertSame( array(), $this->find( $list[ $published ], './/*[@id="inline_' . $published . '"]' ), 'No row holds Quick Edit\'s data.' );
		$this->assertNotContains( 'edit', array_keys( $this->bulk_actions( $this->catch_list() ) ), 'No Bulk edit.' );

		// Sent anyway, neither changes a catch.
		$this->assertNotSame( '', $this->quick_edit( $published, array( 'post_title' => 'First smallie of the year' ) ) );
		$this->assertSame( 'Smallmouth Bass', get_the_title( $published ) );
		$this->assertNotSame( '', $this->bulk_edit( Catches::POST_TYPE, array( $draft ), array( '_status' => 'publish' ) ) );
		$this->assertSame( 'draft', get_post_status( $draft ) );
	}

	public function test_the_list_shows_cover_title_species_location_session_caught_and_comments_with_more_under_screen_options(): void {
		$this->sign_in_as( 'editor' );
		Catches::create( array( 'species' => 'Walleye' ) );

		$columns = $this->columns( $this->catch_list() );

		$this->assertSame( array( 'Cover', 'Title', 'Species', 'Location', 'Session', 'Caught', 'Comments' ), array_keys( array_filter( $columns ) ), 'No Date column: a catch is dated by when it was caught.' );
		$this->assertSame( array( 'Size', 'Kept or released', 'Bait', 'Privacy level' ), array_keys( $columns, false, true ), 'Off until ticked under Screen Options.' );
	}

	public function test_each_row_shows_the_catchs_cover_and_facts_and_when_it_was_caught_in_its_own_time(): void {
		$this->sign_in_as( 'editor' );
		$session = $this->publish_session(
			array(
				'title'      => 'Opening evening',
				'local_date' => '2026-06-14',
			)
		);
		$caught  = $this->publish_catch(
			array(
				'species'          => 'Smallmouth Bass',
				'local_date'       => '2026-06-14',
				'local_time'       => '22:15',
				// Seven hours behind the site's UTC, so WordPress's post date is the next day's.
				'utc_offset'       => '-07:00',
				'location'         => 'Mill Pond',
				'session'          => $session,
				'length_cm'        => 45.72,
				'kept_or_released' => 'released',
				'bait'             => Gear::create(
					array(
						'name' => 'Glow Grub',
						'kind' => 'bait',
						'note' => 'Color: Chartreuse',
					)
				),
			)
		);
		$this->add_file_to( $this->catch_photo(), 'cover-photo.jpg', $caught );
		$dated   = Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-15',
			)
		);
		$undated = Catches::create( array() );

		$rows = $this->rows( $this->catch_list() );

		$this->assertSame( 'cover-photo', $this->file_shown( $this->cell( $rows[ $caught ], 'creel_cover' ) ) );
		$cover_link = $this->find( $this->cell( $rows[ $caught ], 'creel_cover' ), './a' )[0] ?? null;
		$this->assertSame( get_edit_post_link( $caught, 'url' ), $cover_link?->getAttribute( 'href' ), 'The cover opens the editor, as the title does.' );
		$shown = array();
		foreach ( array( 'taxonomy-creel_species', 'taxonomy-creel_location', 'creel_session', 'creel_caught', 'creel_size', 'creel_kept', 'creel_bait' ) as $column ) {
			$shown[ $column ] = $this->text_of( $this->cell( $rows[ $caught ], $column ), false );
		}
		$this->assertSame(
			array(
				'taxonomy-creel_species'  => 'Smallmouth Bass',
				'taxonomy-creel_location' => 'Mill Pond',
				'creel_session'           => 'Opening evening',
				'creel_caught'            => 'June 14, 2026 at 10:15 pm',
				'creel_size'              => '18 in · ~3 lb 4 oz',
				'creel_kept'              => 'Released',
				'creel_bait'              => 'Glow Grub - Color: Chartreuse',
			),
			$shown
		);
		$this->assertSame( 'June 15, 2026', $this->text_of( $this->cell( $rows[ $dated ], 'creel_caught' ), false ), 'A draft shows its date too, with no time when it has none.' );
		$this->assertSame( '—', $this->text_of( $this->cell( $rows[ $undated ], 'creel_caught' ), false ), 'An empty cell is a dash, as in WordPress\'s own columns,' );
		$this->assertStringEndsWith( 'No date', $this->text_of( $this->cell( $rows[ $undated ], 'creel_caught' ) ), 'which screen readers hear as what it means.' );
		$this->assertSame( '', $this->file_shown( $this->cell( $rows[ $undated ], 'creel_cover' ) ) );
	}

	public function test_the_privacy_level_column_shows_the_level_that_applies_and_where_it_comes_from(): void {
		$this->sign_in_as( 'editor' );
		$this->set_privacy( array( 'default_level' => 'approximate' ) );
		$private_spot = Locations::create( 'Hidden Cove', array( 'privacy_level' => 'location_name' ) );
		$open_spot    = Locations::create( 'Town Dock' );
		$own          = Catches::create(
			array(
				'species'       => 'Walleye',
				'location'      => $private_spot,
				'privacy_level' => 'hidden',
			)
		);
		$by_location  = Catches::create(
			array(
				'species'  => 'Walleye',
				'location' => $private_spot,
			)
		);
		$by_site      = Catches::create(
			array(
				'species'  => 'Walleye',
				'location' => $open_spot,
			)
		);
		$less_private = Catches::create(
			array(
				'species'       => 'Walleye',
				'location'      => $private_spot,
				'privacy_level' => 'approximate',
			)
		);

		$rows = $this->rows( $this->catch_list() );

		$this->assertSame(
			array( 'Hidden', 'Location name only (location)', 'Approximate (site)', 'Location name only (location)' ),
			array_map( fn( int $catch_id ): string => $this->text_of( $this->cell( $rows[ $catch_id ], 'creel_privacy' ) ), array( $own, $by_location, $by_site, $less_private ) )
		);
	}

	public function test_the_newest_catch_comes_first_drafts_too_and_caught_sorts_the_list(): void {
		global $wpdb;
		$this->sign_in_as( 'editor' );
		$june   = $this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
			)
		);
		$august = Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-08-02',
			)
		);
		$july   = Catches::create(
			array(
				'species'    => 'Rock Bass',
				'local_date' => '2026-07-04',
				'local_time' => '19:45',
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

		$list = $this->catch_list();

		$this->assertSame( array( $august, $july, $june ), array_keys( $this->rows( $list ) ) );
		$this->assertSame( array( $august, $july ), array_keys( $this->rows( $this->catch_list( array( 'post_status' => 'draft' ) ) ) ) );
		$this->assertSame(
			array( $june, $july, $august ),
			array_keys(
				$this->rows(
					$this->catch_list(
						array(
							'orderby' => 'date',
							'order'   => 'asc',
						)
					)
				)
			)
		);

		$caught = $this->heading( $list, 'creel_caught' );
		$this->assertSame( 'descending', $caught->getAttribute( 'aria-sort' ), 'The list starts sorted by Caught.' );
		$link = $this->find( $caught, './a' )[0] ?? null;
		$this->assertInstanceOf( DOMElement::class, $link, 'Caught sorts the list.' );
		$this->assertStringContainsString( 'orderby=date', $link->getAttribute( 'href' ) );
	}

	public function test_the_list_filters_by_month_species_location_and_session(): void {
		$this->sign_in_as( 'editor' );
		$evening = $this->publish_session(
			array(
				'title'      => 'Opening evening',
				'local_date' => '2026-06-14',
			)
		);
		$morning = Sessions::create(
			array(
				'title'      => 'Holiday morning',
				'local_date' => '2026-07-04',
			)
		);
		$june    = Catches::create(
			array(
				'species'    => 'Smallmouth Bass',
				'location'   => 'Mill Pond',
				'local_date' => '2026-06-14',
				'session'    => $evening,
			)
		);
		$july    = Catches::create(
			array(
				'species'    => 'Walleye',
				'location'   => 'Mill Pond',
				'local_date' => '2026-07-04',
				'session'    => $morning,
			)
		);
		$later   = Catches::create(
			array(
				'species'    => 'Smallmouth Bass',
				'location'   => 'Town Dock',
				'local_date' => '2026-07-05',
			)
		);

		$filters = $this->filters( $this->catch_list() );

		$this->assertSame( array( 'm', 'creel_species', 'creel_location', Catch_List_Screen::SESSION_FILTER ), array_keys( $filters ), 'Month, as WordPress has it, then species, location and session.' );
		$this->assertSame(
			array(
				''                => 'All species',
				'smallmouth-bass' => 'Smallmouth Bass',
				'walleye'         => 'Walleye',
			),
			$filters['creel_species']
		);
		$this->assertSame(
			array(
				''          => 'All locations',
				'mill-pond' => 'Mill Pond',
				'town-dock' => 'Town Dock',
			),
			$filters['creel_location']
		);
		$this->assertSame(
			array(
				''                => 'All sessions',
				(string) $morning => 'Holiday morning (Draft)',
				(string) $evening => 'Opening evening',
			),
			$filters[ Catch_List_Screen::SESSION_FILTER ],
			'Newest first.'
		);

		$listed = fn( array $query ): array => array_keys( $this->rows( $this->catch_list( $query ) ) );
		$this->assertSame( array( $later, $july ), $listed( array( 'm' => '202607' ) ) );
		$this->assertSame( array( $later, $june ), $listed( array( 'creel_species' => 'smallmouth-bass' ) ) );
		$this->assertSame( array( $july, $june ), $listed( array( 'creel_location' => 'mill-pond' ) ) );
		$this->assertSame( array( $july ), $listed( array( Catch_List_Screen::SESSION_FILTER => (string) $morning ) ) );
		$this->assertSame(
			array( $june ),
			$listed(
				array(
					'creel_species'                   => 'smallmouth-bass',
					Catch_List_Screen::SESSION_FILTER => (string) $evening,
				)
			)
		);

		$picked = $this->filters( $this->catch_list( array( Catch_List_Screen::SESSION_FILTER => (string) $morning ) ), true );
		$this->assertSame( (string) $morning, $picked[ Catch_List_Screen::SESSION_FILTER ], 'The filter picked stays picked.' );
	}

	public function test_the_featured_view_is_left_out_while_no_catch_is_featured(): void {
		$this->sign_in_as( 'editor' );
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);

		$this->assertSame( array( 'All (1)', 'Published (1)' ), array_keys( $this->views( $this->catch_list() ) ), 'As with WordPress\'s own views.' );
	}

	public function test_a_featured_view_beside_all_published_and_drafts_lists_the_featured_catches(): void {
		$this->sign_in_as( 'editor' );
		$featured = $this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
				'featured'   => true,
			)
		);
		$draft    = Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-20',
				'featured'   => true,
			)
		);
		$this->publish_catch(
			array(
				'species'    => 'Rock Bass',
				'local_date' => '2026-06-21',
			)
		);
		$trashed = Catches::create(
			array(
				'species'  => 'Walleye',
				'featured' => true,
			)
		);
		wp_trash_post( $trashed );

		$views = $this->views( $this->catch_list() );

		$this->assertSame( array( 'All (3)', 'Published (2)', 'Draft (1)', 'Featured (2)', 'Trash (1)' ), array_keys( $views ) );
		$this->assertSame( array( 'All (3)' ), array_keys( $views, true, true ) );

		$list = $this->catch_list( array( 'creel_featured' => '1' ) );
		$this->assertSame( array( $draft, $featured ), array_keys( $this->rows( $list ) ) );
		$this->assertSame( array( 'Featured (2)' ), array_keys( $this->views( $list ), true, true ) );
		$this->assertStringContainsString( '<input type="hidden" name="creel_featured" value="1"', $list, 'Filtering keeps to the Featured view.' );

		$this->assertSame(
			array( $featured ),
			array_keys(
				$this->rows(
					$this->catch_list(
						array(
							'creel_featured' => '1',
							'creel_species'  => 'smallmouth-bass',
						)
					)
				)
			)
		);
	}
}
