<?php
/**
 * Tests for Session details as the public look draws it: a card of tiles like Catch facts', with
 * no header, in the card style picked on the block.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Assets;
use Creel\Catches;
use Creel\Locations;
use Creel\Privacy_Rules;

/**
 * A session page's Session details is a card: a valid description list of tiles, Date and Time,
 * then Location and Catches (decided in #177).
 */
final class Session_Details_Card_Test extends Journal_Test_Case {

	use Fact_Card_Reading;

	public function set_up(): void {
		parent::set_up();
		update_option( 'date_format', 'F j, Y' );
		update_option( 'time_format', 'g:i a' );
	}

	public function test_session_details_is_a_card_of_date_and_time_then_location_and_catches(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-11-28',
				'start_time' => '06:10',
				'end_time'   => '09:45',
				'location'   => 'Cedar Lake',
			)
		);
		foreach ( array( 'Walleye', 'Yellow Perch', 'Walleye' ) as $species ) {
			$this->catch_in( $session_id, array( 'species' => $species ) );
		}

		$card = $this->card( $this->page_as_visitor( $session_id ) );

		$this->assertContains( 'creel-card', $this->classes( $card ) );
		$this->assertSame(
			array(
				array( array( 'calendar', 'Date', 'November 28, 2026' ), array( 'clock', 'Time', '6:10 am to 9:45 am' ) ),
				array( array( 'pin', 'Location', 'Cedar Lake' ), array( 'fish', 'Catches', '3' ) ),
			),
			$this->facts( $card )
		);
		$this->assertSame( array(), $this->find( $card, './/*[' . $this->has_class( 'creel-card-head' ) . ']' ), 'Session details has no header.' );
		$location = $this->find( $card, './/dd/a' );
		$this->assertCount( 1, $location );
		$this->assertSame( get_term_link( 'Cedar Lake', Locations::TAXONOMY ), $location[0]->getAttribute( 'href' ), 'The location links to its page.' );
	}

	/**
	 * The cases of a session's facts, from the fullest to the sparsest (decided in #177).
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: int, 2: array<int, array<int, array{0: string, 1: string}>>}>
	 *     Each case's fields, as Sessions::create() takes them (a hidden_location is made Hidden
	 *     first), how many catches it has, and its tiles' labels and values, band by band.
	 */
	public static function band_cases(): array {
		$session = array(
			'local_date' => '2026-11-28',
			'start_time' => '06:10',
			'end_time'   => '09:45',
			'location'   => 'Cedar Lake',
		);
		$date    = array( 'Date', 'November 28, 2026' );
		$time    = array( 'Time', '6:10 am to 9:45 am' );

		return array(
			'no catches'                    => array(
				$session,
				0,
				array( array( $date, $time ), array( array( 'Location', 'Cedar Lake' ), array( 'Catches', 'None' ) ) ),
			),
			'no location'                   => array(
				array_diff_key( $session, array( 'location' => true ) ),
				2,
				array( array( $date, $time, array( 'Catches', '2' ) ) ),
			),
			'a Hidden location'             => array(
				array_diff_key( $session, array( 'location' => true ) ) + array( 'hidden_location' => 'Hushwater Pond' ),
				1,
				array( array( $date, $time, array( 'Catches', '1' ) ) ),
			),
			'one time'                      => array(
				array(
					'start_time' => '10:34',
					'end_time'   => '10:34',
				) + $session,
				1,
				array( array( $date, array( 'Time', '10:34 am' ) ), array( array( 'Location', 'Cedar Lake' ), array( 'Catches', '1' ) ) ),
			),
			'only a start time'             => array(
				array( 'end_time' => '' ) + $session,
				1,
				array( array( $date, array( 'Time', 'from 6:10 am' ) ), array( array( 'Location', 'Cedar Lake' ), array( 'Catches', '1' ) ) ),
			),
			'no times'                      => array(
				array(
					'start_time' => '',
					'end_time'   => '',
				) + $session,
				1,
				array( array( $date, array( 'Location', 'Cedar Lake' ), array( 'Catches', '1' ) ) ),
			),
			'no times, location or catches' => array(
				array( 'local_date' => '2026-11-28' ),
				0,
				array( array( $date, array( 'Catches', 'None' ) ) ),
			),
		);
	}

	/**
	 * Each fact is a tile, in bands: Date and Time, then Location and Catches; three facts or fewer
	 * share one band, in the same order. A missing fact leaves no tile, and a session that starts
	 * and ends at the same minute shows one time.
	 *
	 * @dataProvider band_cases
	 *
	 * @param array<string, mixed>                                $fields  The session's fields.
	 * @param int                                                 $catches How many catches it has.
	 * @param array<int, array<int, array{0: string, 1: string}>> $bands   Its tiles' labels and values, band by band.
	 */
	public function test_session_details_lays_its_tiles_out_in_bands( array $fields, int $catches, array $bands ): void {
		if ( isset( $fields['hidden_location'] ) ) {
			$fields['location'] = Locations::create( $fields['hidden_location'], array( 'privacy_level' => Privacy_Rules::HIDDEN ) );
			unset( $fields['hidden_location'] );
		}
		$session_id = $this->publish_session( $fields );
		for ( $catch = 0; $catch < $catches; $catch++ ) {
			$this->catch_in( $session_id, array() );
		}

		$page = $this->page_as_visitor( $session_id );

		$this->assertSame(
			$bands,
			array_map( fn( array $band ): array => array_map( fn( array $fact ): array => array_slice( $fact, 1 ), $band ), $this->facts( $this->card( $page ) ) )
		);
		$this->assertStringNotContainsString( 'Hushwater', $page, 'A Hidden location shows nowhere.' );
	}

	public function test_catches_counts_only_the_catches_the_public_sees(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-11-28',
				'location'   => 'Cedar Lake',
			)
		);
		$this->catch_in( $session_id, array() );
		$this->catch_in( $session_id, array( 'species' => 'Yellow Perch' ) );
		// A draft, a catch in the Trash and a Hidden catch: none of them is seen.
		Catches::create(
			array(
				'species'    => 'Northern Pike',
				'local_date' => '2026-11-28',
				'session'    => $session_id,
			)
		);
		wp_trash_post( $this->catch_in( $session_id, array() ) );
		$this->catch_in( $session_id, array( 'privacy_level' => Privacy_Rules::HIDDEN ) );

		$facts = array_merge( ...$this->facts( $this->card( $this->page_as_visitor( $session_id ) ) ) );

		$this->assertSame( array( 'fish', 'Catches', '2' ), end( $facts ) );
	}

	public function test_session_details_offers_tint_outline_and_accent_with_tint_the_default(): void {
		$styles = WP_Block_Styles_Registry::get_instance()->get_registered_styles_for_block( 'creel/session-details' );

		$this->assertSame(
			array(
				'tint'    => 'Tint',
				'outline' => 'Outline',
				'accent'  => 'Accent',
			),
			array_column( $styles, 'label', 'name' )
		);
		$this->assertSame( array( 'tint' ), array_keys( wp_list_filter( array_column( $styles, null, 'name' ), array( 'is_default' => true ) ) ), 'Tint should be the default.' );
	}

	public function test_a_card_style_and_wordpress_controls_set_in_the_session_layout_reach_every_session_page(): void {
		$first    = $this->publish_session( array( 'local_date' => '2026-11-28' ) );
		$second   = $this->publish_session( array( 'local_date' => '2026-11-29' ) );
		$settings = array(
			'className' => 'is-style-accent',
			'style'     => array(
				'color'      => array(
					'background' => '#0b3d2e',
					'text'       => '#f5f0e6',
				),
				'elements'   => array( 'link' => array( 'color' => array( 'text' => '#f6c344' ) ) ),
				'border'     => array(
					'color'  => '#c06030',
					'width'  => '2px',
					'radius' => '4px',
				),
				'spacing'    => array( 'padding' => array( 'top' => '12px' ) ),
				'typography' => array( 'fontSize' => '15px' ),
			),
		);

		$this->customise_layout( 'single-creel_session', '<!-- wp:creel/session-details ' . wp_json_encode( $settings ) . ' /-->' );

		foreach ( array( $first, $second ) as $session_id ) {
			$card    = $this->card( $this->page_as_visitor( $session_id ) );
			$classes = $this->classes( $card );
			$this->assertContains( 'is-style-accent', $classes );
			$this->assertContains( 'creel-card', $classes );
			$style = $card->getAttribute( 'style' );
			foreach ( array( 'background-color:#0b3d2e', 'color:#f5f0e6', 'border-color:#c06030', 'border-width:2px', 'border-radius:4px', 'padding-top:12px', 'font-size:15px' ) as $declaration ) {
				$this->assertStringContainsString( $declaration, $style );
			}
			$this->assertNotEmpty( preg_grep( '/^wp-elements-/', $classes ), 'The link colour should apply too.' );
		}
	}

	public function test_session_details_alone_loads_the_cards_look(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-11-28' ) );

		$this->customise_layout( 'single-creel_session', '<!-- wp:creel/session-details /-->' );

		$this->assertMatchesRegularExpression( '#id=[\'"]creel-look-(?:inline-)?css[\'"]#', $this->page_as_visitor( $session_id ) );
	}

	public function test_session_details_alone_loads_the_script_that_fits_its_values(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-11-28' ) );

		$this->customise_layout( 'single-creel_session', '<!-- wp:creel/session-details /-->' );

		wp_dequeue_script( Assets::FACT_TILES );
		$this->page_as_visitor( $session_id );

		$this->assertTrue( wp_script_is( Assets::FACT_TILES, 'enqueued' ) );
	}

	public function test_in_the_site_editor_session_details_shows_what_goes_in_each_tile(): void {
		$this->sign_in_as( 'administrator' );

		$card = $this->card( $this->preview_block( 'creel/session-details' ) );

		$this->assertSame(
			array( array( 'Date', 'Time' ), array( 'Location', 'Catches' ) ),
			$this->band_labels( $card )
		);
	}

	/**
	 * Adds a published catch to a session.
	 *
	 * @param int                  $session_id The session's ID.
	 * @param array<string, mixed> $fields     The catch's other fields.
	 * @return int The catch's ID.
	 */
	private function catch_in( int $session_id, array $fields ): int {
		return $this->publish_catch(
			$fields + array(
				'species'    => 'Walleye',
				'local_date' => '2026-11-28',
				'session'    => $session_id,
			)
		);
	}

	/**
	 * The Session details card on a page.
	 *
	 * @param string $html The page.
	 * @return DOMElement The block's outer element.
	 */
	private function card( string $html ): DOMElement {
		return $this->fact_card( 'session-details', $html );
	}
}
