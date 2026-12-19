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
		$this->assertNotSame( '', $this->bulk_edit( array( $draft ), array( '_status' => 'publish' ) ) );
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
				'creel_size'              => '18 in',
				'creel_kept'              => 'Released',
				'creel_bait'              => 'Glow Grub',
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

	/**
	 * The views above the list.
	 *
	 * @param string $html The list, as catch_list() gives it.
	 * @return array<string, bool> Whether each is the view shown, by how it reads, in order.
	 */
	private function views( string $html ): array {
		$views = array();
		foreach ( $this->xpath( $html )->query( '//ul[' . $this->has_class( 'subsubsub' ) . ']/li/a' ) as $link ) {
			$views[ $this->text_of( $link ) ] = 'page' === $link->getAttribute( 'aria-current' );
		}

		return $views;
	}

	/**
	 * The filters above the list.
	 *
	 * @param string $html   The list, as catch_list() gives it.
	 * @param bool   $picked Whether to give each filter's picked value, rather than its choices.
	 * @return array<string, array<string, string>|string> Each filter's choices (labels by value) or
	 *                                                     picked value, by its field's name.
	 */
	private function filters( string $html, bool $picked = false ): array {
		$filters = array();
		foreach ( $this->xpath( $html )->query( '//div[' . $this->has_class( 'tablenav' ) . ' and ' . $this->has_class( 'top' ) . ']//div[' . $this->has_class( 'actions' ) . ' and not(' . $this->has_class( 'bulkactions' ) . ')]//select' ) as $select ) {
			$choices = array();
			$value   = '';
			foreach ( $this->find( $select, './/option' ) as $option ) {
				$choices[ $option->getAttribute( 'value' ) ] = $this->text_of( $option );
				if ( $option->hasAttribute( 'selected' ) ) {
					$value = $option->getAttribute( 'value' );
				}
			}
			$filters[ $select->getAttribute( 'name' ) ] = $picked ? $value : $choices;
		}

		return $filters;
	}

	/**
	 * A column's heading.
	 *
	 * @param string $html   The list, as catch_list() gives it.
	 * @param string $column The column's name, such as creel_caught.
	 */
	private function heading( string $html, string $column ): DOMElement {
		$heading = $this->xpath( $html )->query( '//table/thead/tr/th[@id="' . $column . '"]' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $heading, "The list should have a {$column} column." );

		return $heading;
	}

	/**
	 * The catch list's columns, as their headings read.
	 *
	 * @param string $html The list, as catch_list() gives it.
	 * @return array<string, bool> Whether each column shows, by its heading, in order.
	 */
	private function columns( string $html ): array {
		$columns = array();
		foreach ( $this->xpath( $html )->query( '//table/thead/tr/th[not(' . $this->has_class( 'check-column' ) . ')]' ) as $heading ) {
			// A sortable heading's link holds its name, then how it sorts for screen readers.
			$name                               = $this->find( $heading, './a/span[1]' )[0] ?? $heading;
			$columns[ $this->text_of( $name ) ] = ! in_array( 'hidden', $this->classes( $heading ), true );
		}

		return $columns;
	}

	/**
	 * A row's cell in a column.
	 *
	 * @param DOMElement $row    The row.
	 * @param string     $column The column's name, such as creel_caught.
	 */
	private function cell( DOMElement $row, string $column ): DOMElement {
		$cell = $this->find( $row, './td[' . $this->has_class( 'column-' . $column ) . ']' )[0] ?? null;
		$this->assertInstanceOf( DOMElement::class, $cell, "The row should have a {$column} cell." );

		return $cell;
	}

	/**
	 * The catch list's rows.
	 *
	 * @param string $html The list, as catch_list() gives it.
	 * @return array<int, DOMElement> Each catch's row, by its ID.
	 */
	private function rows( string $html ): array {
		$rows = array();
		foreach ( $this->xpath( $html )->query( '//tbody[@id="the-list"]/tr[starts-with(@id, "post-")]' ) as $row ) {
			$rows[ (int) substr( $row->getAttribute( 'id' ), strlen( 'post-' ) ) ] = $row;
		}

		return $rows;
	}

	/**
	 * A row's actions under its title, as they read.
	 *
	 * @param DOMElement $row The row.
	 * @return string[] The actions.
	 */
	private function row_actions( DOMElement $row ): array {
		return array_map(
			fn( DOMElement $action ): string => trim( $this->text_of( $action, false ), ' |' ),
			$this->find( $row, './/div[' . $this->has_class( 'row-actions' ) . ']/span' )
		);
	}

	/**
	 * The bulk actions the list offers, each group's flattened in.
	 *
	 * @param string $html The list, as catch_list() gives it.
	 * @return array<string, string> Their names, by value.
	 */
	private function bulk_actions( string $html ): array {
		$offered = array();
		foreach ( $this->xpath( $html )->query( '//select[@id="bulk-action-selector-top"]//option' ) as $option ) {
			$offered[ $option->getAttribute( 'value' ) ] = trim( $option->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
		}

		return $offered;
	}

	/**
	 * Sends the catch list's Bulk Edit form as the signed-in user, as wp-admin/edit.php takes it.
	 *
	 * @param int[]                 $catch_ids The catches ticked.
	 * @param array<string, string> $picked    What's picked in the form, such as _status.
	 * @return string Why WordPress refused, or '' once it saved the catches.
	 */
	private function bulk_edit( array $catch_ids, array $picked ): string {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		set_current_screen( 'edit-' . Catches::POST_TYPE );
		$_GET     = $picked + array(
			'post_type' => Catches::POST_TYPE,
			'action'    => 'edit',
			'bulk_edit' => 'Update',
			'post'      => array_map( 'strval', $catch_ids ),
		);
		$_REQUEST = $_GET;
		try {
			do_action( 'load-edit.php' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- WordPress's own hook.
			bulk_edit_posts( $_REQUEST );

			return '';
		} catch ( WPDieException $refused ) {
			return $refused->getMessage();
		} finally {
			$_GET     = array();
			$_REQUEST = array();
		}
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
