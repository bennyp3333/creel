<?php
/**
 * Tests for the Stats page's species table: its order, its links, New, each species' Best in
 * all time and in one year's view, and the personal best's trophy.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Public_View;
use Creel\Species;

/**
 * Under the totals card, the Stats page lists each species caught, most caught first, then A to
 * Z: its photo and name, how many were caught, and its best fish. All time's best is the personal
 * best, the angler's pick or creel's; a year's is that year's biggest, always creel's pick by size.
 */
final class Stats_Species_Table_Test extends Journal_Test_Case {

	/**
	 * The made-up journal's catches, by what they are.
	 *
	 * @var array<string, int>
	 */
	private array $catches = array();

	public function set_up(): void {
		parent::set_up();
		update_option( 'creel_settings', array( 'units' => 'imperial' ) );
	}

	public function test_a_table_under_the_totals_lists_each_species_most_caught_first_then_a_to_z(): void {
		$this->activate_fresh_journal();
		$this->journal();

		$table = $this->table( $this->page_holding( '<!-- wp:creel/stats /-->' ) );

		$this->assertSame( array( 'Species', 'Caught', 'Best' ), $this->headings( $table, false ) );
		$this->assertSame(
			array(
				'Largemouth Bass' => '3',
				'Walleye'         => '2',
				'Yellow Perch'    => '2',
				'Bluegill'        => '1',
			),
			array_column( $this->rows( $table ), 'caught', 'species' )
		);
	}

	public function test_each_name_opens_its_species_page_each_count_the_catches_page_for_it_and_the_year_and_each_best_its_catch(): void {
		$this->activate_fresh_journal();
		$this->journal();

		foreach ( array(
			'all time' => array( '<!-- wp:creel/stats /-->', '' ),
			'2026'     => array( '<!-- wp:creel/stats {"year":"2026"} /-->', '&year=2026' ),
		) as $view => list( $block, $year ) ) {
			$rows = array_column( $this->rows( $this->table( $this->page_holding( $block ) ) ), null, 'species' );

			$this->assertSame( home_url( '/species/walleye/' ), $rows['Walleye']['species_link'], $view );
			$this->assertSame( home_url( '/catches/?species=walleye' . $year ), $rows['Walleye']['caught_link'], $view );
			$this->assertSame( home_url( '/catches/?species=largemouth-bass' . $year ), $rows['Largemouth Bass']['caught_link'], $view );
			$this->assertSame( get_permalink( $this->catches['walleye'] ), $rows['Walleye']['best_link'], $view );
		}
	}

	public function test_all_time_shows_each_species_personal_best_with_the_trophy_heading_the_column(): void {
		$this->activate_fresh_journal();
		$this->journal();

		$table = $this->table( $this->page_holding( '<!-- wp:creel/stats /-->' ) );

		$this->assertSame( array( 'Species', 'Caught', 'Best' ), $this->headings( $table ) );
		$this->assertSame( array( 'Personal best' ), $this->trophies( $this->find( $table, './thead//th' )[2] ), 'The trophy heads Best, and screen readers hear it.' );
		$this->assertSame(
			array(
				'Largemouth Bass' => array( '20 in · ~4 lb 12 oz', $this->catches['bass in 2025'], false, false ),
				'Walleye'         => array( '24 in · 5 lb', $this->catches['walleye'], false, false ),
				'Yellow Perch'    => array( 'Not measured', $this->catches['hand-picked perch'], false, false ),
				'Bluegill'        => array( '—', 0, false, false ),
			),
			$this->bests( $table ),
			'creel\'s pick by its estimated weight, the angler\'s pick never measured, and none. No cell carries the trophy, and nothing is new.'
		);
		$best = $this->find( $table, './tbody/tr[1]/td[3]' )[0];
		$this->assertSame( '20 in · ~4 lb 12 oz (estimated)', $this->text_of( $best ) );
		$this->assertCount( 1, $this->find( $best, './/*[' . $this->has_class( 'creel-estimate' ) . ']' ), 'The estimate is greyed, as on its card.' );
		$none = $this->find( $table, './tbody/tr[4]/td[3]//*[' . $this->has_class( 'screen-reader-text' ) . ']' );
		$this->assertSame( array( 'None weighed or measured' ), array_map( fn( DOMElement $words ): string => $this->text_of( $words ), $none ), 'Screen readers hear words for the dash.' );
	}

	public function test_a_years_best_is_its_biggest_with_the_trophy_after_one_thats_also_the_all_time_personal_best(): void {
		$this->activate_fresh_journal();
		$this->journal();

		$table = $this->table( $this->page_holding( '<!-- wp:creel/stats {"year":"2026"} /-->' ) );

		$this->assertSame( array( 'Species', 'Caught', 'Best' ), $this->headings( $table ) );
		$this->assertSame(
			array(
				'Largemouth Bass' => array( '18 in · 3 lb', $this->catches['bass in 2026'], false, false ),
				'Walleye'         => array( '24 in · 5 lb', $this->catches['walleye'], true, true ),
				'Bluegill'        => array( '—', 0, false, true ),
				'Yellow Perch'    => array( '10 in · 8 oz', $this->catches['perch in 2026'], false, false ),
			),
			$this->bests( $table ),
			'Two each, then one each, A to Z. Only the walleye is its all-time best: the perch\'s is the angler\'s pick from 2024. The walleye and bluegill were first caught in 2026.'
		);
		$this->assertSame( array(), $this->trophies( $this->find( $table, './thead' )[0] ) );
		$this->assertSame( array( 'Personal best' ), $this->trophies( $this->find( $table, './tbody' )[0] ), 'Screen readers hear the trophy.' );
		$this->assertSame( 'Walleye New', $this->text_of( $this->find( $table, './tbody/tr[2]/td[1]' )[0] ), '"New" is a word under the name.' );
	}

	public function test_a_weighed_fish_s_best_shows_its_estimated_length_as_its_card_does(): void {
		update_option( 'creel_settings', array( 'units' => 'metric' ) );
		$this->publish_catch(
			array(
				'species'    => 'Largemouth Bass',
				'local_date' => '2026-06-14',
				'weight_kg'  => 2.1273,
			)
		);

		$this->assertSame( array( '~51 cm · 2.13 kg' ), array_column( $this->rows( $this->table( $this->page_holding( '<!-- wp:creel/stats /-->' ) ) ), 'best' ) );
	}

	public function test_each_species_shows_its_photo_or_the_fish_icon_and_its_count_a_bar_scaled_to_the_most_caught(): void {
		$this->journal();
		$this->sign_in_as( 'editor' );
		$photo = $this->upload_to_media_library( Sample_Image::jpeg( 300, 200 )->bytes(), 'walleye-photo.jpg' );
		$this->assertSame( 201, $photo->get_status() );
		$this->assertTrue( Species::update( Species::named( 'Walleye' ), array( 'photo' => $photo->get_data()['id'] ) ) );

		$rows = $this->rows( $this->table( $this->page_holding( '<!-- wp:creel/stats /-->' ) ) );

		$this->assertSame(
			array(
				'Largemouth Bass' => array( 'the fish icon', 'width:100%' ),
				'Walleye'         => array( 'walleye-photo', 'width:66.7%' ),
				'Yellow Perch'    => array( 'the fish icon', 'width:66.7%' ),
				'Bluegill'        => array( 'the fish icon', 'width:33.3%' ),
			),
			array_map( static fn( array $row ): array => array( $row['picture'], $row['bar'] ), array_column( $rows, null, 'species' ) )
		);
	}

	public function test_accent_fills_the_heading_row_as_it_does_the_totals_header(): void {
		$this->journal();

		$table = $this->table( $this->page_holding( '<!-- wp:creel/stats {"className":"is-style-accent"} /-->' ) );

		$this->assertContains( 'is-style-accent', $this->classes( $table->parentNode ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
		$this->assertCount( 1, $this->find( $table, './thead/tr[' . $this->has_class( 'creel-card-head' ) . ']' ), 'Its heading row is the card\'s header, which Accent fills.' );
	}

	public function test_a_feed_gets_the_table_with_no_trophy_as_its_items_carry_no_flags(): void {
		$this->journal();
		foreach ( array(
			'The season so far' => '<!-- wp:creel/stats /-->',
			'2026 in numbers'   => '<!-- wp:creel/stats {"year":"2026"} /-->',
		) as $title => $block ) {
			self::factory()->post->create(
				array(
					'post_title'   => $title,
					'post_content' => $block,
				)
			);
		}

		$feed = $this->request_feed( get_feed_link() );

		$this->assertSame( 2, substr_count( $feed, '<table class="creel-stats-table">' ), 'The feed should hold both posts\' tables.' );
		$this->assertStringNotContainsString( 'creel-icon-trophy', $feed );
	}

	public function test_a_journal_with_no_catches_has_no_table(): void {
		$this->publish_session( array( 'local_date' => '2026-06-14' ) );

		$html = $this->section( 'stats', $this->page_holding( '<!-- wp:creel/stats /-->' ) );

		$this->assertStringContainsString( 'creel-stats-totals', $html );
		$this->assertStringNotContainsString( '<table', $html );
	}

	public function test_the_table_takes_as_many_queries_for_a_big_journal_as_for_a_small_one(): void {
		global $wpdb;
		$this->sign_in_as( 'editor' );
		$this->journal();
		$with_photo  = function ( string $species ): void {
			$photo = $this->upload_to_media_library( Sample_Image::jpeg( 300, 200 )->bytes(), sanitize_title( $species ) . '.jpg' );
			$this->assertSame( 201, $photo->get_status() );
			$this->assertTrue( Species::update( Species::named( $species ), array( 'photo' => $photo->get_data()['id'] ) ) );
		};
		$queries_for = function () use ( $wpdb ): int {
			wp_cache_flush();
			$before = $wpdb->num_queries;
			$this->assertStringContainsString( 'creel-stats-table', render_block( parse_blocks( '<!-- wp:creel/stats /-->' )[0] ) );

			return $wpdb->num_queries - $before;
		};
		$with_photo( 'Walleye' );
		$for_a_few = $queries_for();

		foreach ( array( 'Smallmouth Bass', 'Sauger', 'Rock Bass' ) as $number => $species ) {
			$this->publish_catch(
				array(
					'species'    => $species,
					'local_date' => '2024-05-0' . ( 1 + $number ),
					'length_cm'  => 30.0,
				)
			);
			$with_photo( $species );
		}

		$this->assertCount( 7, Public_View::stats()->species_table( 0 ) );
		$this->assertSame( $for_a_few, $queries_for() );
	}

	/**
	 * Publishes a made-up journal, sizes in whole inches, pounds and ounces:
	 * - largemouth bass: a 20 in fish in 2025, creel's pick as its personal best, by its estimated
	 *   weight; then an 18 in, 3 lb fish in 2026, and one never measured;
	 * - walleye, first caught in 2026: a 24 in, 5 lb fish, its personal best, and one never
	 *   measured;
	 * - yellow perch: a fish never measured in 2024, the angler's pick as its personal best, and a
	 *   10 in, 8 oz fish in 2026;
	 * - bluegill, first caught in 2026, never measured.
	 */
	private function journal(): void {
		foreach ( array(
			'bass in 2025'       => array( 'Largemouth Bass', '2025-06-01', 50.8, null ),
			'bass in 2026'       => array( 'Largemouth Bass', '2026-06-14', 45.72, 1.36077711 ),
			'unmeasured bass'    => array( 'Largemouth Bass', '2026-07-02', null, null ),
			'walleye'            => array( 'Walleye', '2026-05-10', 60.96, 2.26796185 ),
			'unmeasured walleye' => array( 'Walleye', '2026-05-11', null, null ),
			'hand-picked perch'  => array( 'Yellow Perch', '2024-04-01', null, null ),
			'perch in 2026'      => array( 'Yellow Perch', '2026-08-01', 25.4, 0.226796185 ),
			'bluegill'           => array( 'Bluegill', '2026-06-20', null, null ),
		) as $catch => list( $species, $date, $length, $weight ) ) {
			$this->catches[ $catch ] = $this->publish_catch(
				array_filter(
					array(
						'species'     => $species,
						'local_date'  => $date,
						'length_cm'   => $length,
						'weight_kg'   => $weight,
						'hand_picked' => 'hand-picked perch' === $catch,
					)
				)
			);
		}
	}

	/**
	 * The species table on a page, checking it's in a card of its own after the totals card and
	 * the graph of catches by month.
	 *
	 * @param string $html The page.
	 */
	private function table( string $html ): DOMElement {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->section( 'stats', $html ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$cards = ( new DOMXPath( $document ) )->query( '//body/div/div[' . $this->has_class( 'creel-card' ) . ']' );
		$this->assertSame( 3, $cards->length, 'The block should hold the totals card, the graph\'s, then the table\'s.' );
		$this->assertContains( 'creel-stats-totals', $this->classes( $cards->item( 0 ) ) );
		$this->assertContains( 'creel-stats-months', $this->classes( $cards->item( 1 ) ) );
		$this->assertContains( 'creel-stats-species-table', $this->classes( $cards->item( 2 ) ) );
		$tables = $this->find( $cards->item( 2 ), './table' );
		$this->assertCount( 1, $tables, 'The card should hold the table.' );

		return $tables[0];
	}

	/**
	 * The table's column headings, checking each heads its column.
	 *
	 * @param DOMElement $table              The table.
	 * @param bool       $for_screen_readers Whether to keep what only screen readers hear.
	 * @return string[]
	 */
	private function headings( DOMElement $table, bool $for_screen_readers = true ): array {
		$headings = $this->find( $table, './thead/tr/th' );
		foreach ( $headings as $heading ) {
			$this->assertSame( 'col', $heading->getAttribute( 'scope' ) );
		}

		return array_map( fn( DOMElement $heading ): string => $this->text_of( $heading, $for_screen_readers ), $headings );
	}

	/**
	 * The table's rows, in order.
	 *
	 * @param DOMElement $table The table.
	 * @return array<int, array<string, mixed>> Each row's species name, its link, its picture (the
	 *         photo's file name or "the fish icon"), whether it's new, its count, its link and its
	 *         bar's width, and its Best as it shows, its link ('' for none) and whether the trophy
	 *         follows it.
	 */
	private function rows( DOMElement $table ): array {
		$rows = array();
		foreach ( $this->find( $table, './tbody/tr' ) as $row ) {
			$cells = $this->find( $row, './td' );
			$this->assertCount( 3, $cells, 'Each row has a cell for each heading.' );
			$name = $this->find( $cells[0], './/*[' . $this->has_class( 'creel-stats-name' ) . ']' );
			$this->assertCount( 1, $name );
			$photo = $this->find( $cells[0], './/img' );
			$count = $this->find( $cells[1], './/*[' . $this->has_class( 'creel-stats-count' ) . ']' );
			$this->assertCount( 1, $count );
			$bar = $this->find( $cells[1], './/*[' . $this->has_class( 'creel-stats-bar' ) . ']' );
			$this->assertCount( 1, $bar );
			$this->assertSame( 'true', $bar[0]->getAttribute( 'aria-hidden' ), 'The bar says nothing the count doesn\'t.' );
			$best = $this->find( $cells[2], './a' );

			$rows[] = array(
				'species'      => $this->text_of( $name[0] ),
				'species_link' => $name[0]->getAttribute( 'href' ),
				'picture'      => $photo ? (string) preg_replace( '/^.*\/([^\/]+?)(?:-\d+x\d+)?\.jpg$/', '$1', $photo[0]->getAttribute( 'src' ) ) : ( $this->icons( $cells[0] ) === array( 'fish' ) ? 'the fish icon' : '' ),
				'new'          => (bool) $this->find( $cells[0], './/*[' . $this->has_class( 'creel-stats-new-mark' ) . ']' ),
				'caught'       => $this->text_of( $cells[1] ),
				'caught_link'  => $count[0]->getAttribute( 'href' ),
				'bar'          => $this->find( $bar[0], './span' )[0]->getAttribute( 'style' ),
				'best'         => $this->text_of( $cells[2], false ),
				'best_link'    => $best ? $best[0]->getAttribute( 'href' ) : '',
				'trophy'       => array( 'trophy' ) === $this->icons( $cells[2] ),
			);
		}

		return $rows;
	}

	/**
	 * Each species' Best in a table.
	 *
	 * @param DOMElement $table The table.
	 * @return array<string, array{0: string, 1: int, 2: bool, 3: bool}> Its Best as it shows, the
	 *         catch it links to (0 for none), whether the trophy follows it, and whether the species
	 *         is new, by its name.
	 */
	private function bests( DOMElement $table ): array {
		$bests = array();
		foreach ( $this->rows( $table ) as $row ) {
			$bests[ $row['species'] ] = array( $row['best'], url_to_postid( $row['best_link'] ), $row['trophy'], $row['new'] );
		}

		return $bests;
	}

	/**
	 * The trophies in an element, each by the name screen readers hear.
	 *
	 * @param DOMElement $element The element.
	 * @return string[]
	 */
	private function trophies( DOMElement $element ): array {
		return array_map( static fn( DOMElement $trophy ): string => $trophy->getAttribute( 'aria-label' ), $this->find( $element, './/*[' . $this->has_class( 'creel-icon-trophy' ) . ']' ) );
	}

	/**
	 * The icons in an element, by name.
	 *
	 * @param DOMElement $element The element.
	 * @return string[]
	 */
	private function icons( DOMElement $element ): array {
		return array_map( static fn( DOMElement $icon ): string => (string) preg_replace( '/^.*\bcreel-icon-(\S+).*$/', '$1', $icon->getAttribute( 'class' ) ), $this->find( $element, './/*[local-name()="svg"]' ) );
	}
}
