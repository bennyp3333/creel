<?php
/**
 * Tests for the Catch list block.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Locations;
use Creel\Privacy_Rules;
use Creel\Sessions;
use Creel\Species;

/**
 * The Catch list block lists catches as Photo cards or List rows: featured catches, a fishing
 * session's, a species', a location's or chosen ones. Visitors see only published catches, and a
 * list with none prints nothing.
 */
final class Catch_List_Block_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		update_option( 'date_format', 'F j, Y' );
		update_option( 'time_format', 'g:i a' );
		// Photos are added as the angler adds them.
		$this->sign_in_as( 'administrator' );
	}

	public function test_a_catch_list_shows_the_featured_catches_as_photo_cards(): void {
		$featured = $this->publish_catch(
			array(
				'species'          => 'Walleye',
				'local_date'       => '2026-06-03',
				'length_cm'        => 55.88,
				'weight_kg'        => 1.81436948,
				'kept_or_released' => 'released',
				'location'         => 'Breakwater Light',
				'featured'         => true,
			)
		);
		$photo    = $this->add_file_to( $this->catch_photo(), 'dawn-walleye.jpg', $featured );
		$plain    = $this->publish_catch(
			array(
				'species'    => 'Yellow Perch',
				'local_date' => '2026-06-04',
			)
		);

		$list = $this->section( 'catch-list', $this->page_holding( '<!-- wp:creel/catch-list {"source":"featured"} /-->' ) );

		$this->assertStringContainsString( 'href="' . esc_url( get_permalink( $featured ) ) . '"', $list );
		$this->assertStringContainsString( wp_get_attachment_image_url( $photo, 'medium_large' ), $list, 'The card shows the cover.' );
		$this->assertStringContainsString( '>Walleye<', $list );
		$this->assertStringContainsString( '22 in · 4 lb', wp_strip_all_tags( $list ) );
		$this->assertStringContainsString( 'Breakwater Light', $list );
		$this->assertStringNotContainsString( 'href="' . esc_url( get_permalink( $plain ) ) . '"', $list, 'A catch that isn\'t featured isn\'t listed.' );
	}

	public function test_a_session_page_lists_its_catches_after_its_story_in_the_order_caught(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-06-03',
				'story'      => 'Fog on the water.',
			)
		);
		$second     = $this->catch_in( $session_id, '07:15' );
		$first      = $this->catch_in( $session_id, '06:40' );
		$hidden     = $this->catch_in( $session_id, '08:00', array( 'privacy_level' => Privacy_Rules::HIDDEN ) );

		$page = $this->request_page( get_permalink( $session_id ) )['html'];

		$this->assertGreaterThan( strpos( $page, 'Fog on the water.' ), strpos( $page, $this->section( 'catch-list', $page ) ), 'The catches come after the story.' );
		$this->assertSame( array( $first, $second ), $this->listed( $this->section( 'catch-list', $page ) ), 'A Hidden catch is kept apart from its session.' );
		$this->assertNotContains( $hidden, $this->listed( $page ) );
	}

	public function test_a_catch_list_set_to_a_session_lists_its_catches_newest_first(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-03' ) );
		$first      = $this->catch_in( $session_id, '06:40' );
		$second     = $this->catch_in( $session_id, '07:15' );
		$third      = $this->catch_in( $session_id, '08:00' );

		$list = $this->section( 'catch-list', $this->page_holding( '<!-- wp:creel/catch-list {"source":"session","sessionId":' . $session_id . ',"count":2} /-->' ) );

		$this->assertSame( array( $third, $second ), $this->listed( $list ) );
		$this->assertNotContains( $first, $this->listed( $list ) );
	}

	public function test_a_catch_list_set_to_biggest_shows_the_biggest_fish_of_its_source(): void {
		// A 20 in (50.8 cm) largemouth bass weighs 2.127 kg by its formula.
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-03' ) );
		$there      = array( 'location' => 'Breakwater Light' );
		$walleye    = $this->catch_in(
			$session_id,
			'06:40',
			$there + array(
				'weight_kg' => 1.5,
				'featured'  => true,
			)
		);
		$bass       = $this->catch_in(
			$session_id,
			'07:15',
			$there + array(
				'species'   => 'Largemouth Bass',
				'length_cm' => 50.8,
			)
		);
		$unmeasured = $this->catch_in( $session_id, '07:40', $there + array( 'featured' => true ) );
		$perch      = $this->catch_in(
			$session_id,
			'08:00',
			$there + array(
				'species'   => 'Yellow Perch',
				'weight_kg' => 0.3,
				'featured'  => true,
			)
		);
		$hidden     = $this->publish_catch(
			array(
				'species'       => 'Walleye',
				'local_date'    => '2026-05-20',
				'location'      => 'Breakwater Light',
				'privacy_level' => Privacy_Rules::HIDDEN,
				'weight_kg'     => 4.0,
			)
		);
		Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-09',
				'weight_kg'  => 9.0,
			)
		);
		$biggest = fn( array $attributes ): array => $this->listed( $this->section( 'catch-list', $this->page_holding( '<!-- wp:creel/catch-list ' . wp_json_encode( $attributes + array( 'order' => 'biggest' ) ) . ' /-->' ) ) );

		$this->assertSame(
			array( $hidden, $bass, $walleye ),
			$biggest(
				array(
					'source' => 'all',
					'count'  => 3,
				)
			),
			'My three biggest fish: published ones, the bass by its estimated weight.'
		);
		$this->assertSame(
			array( $hidden, $walleye, $unmeasured ),
			$biggest(
				array(
					'source'    => 'species',
					'speciesId' => Species::named( 'Walleye' ),
				)
			)
		);
		$this->assertSame(
			array( $bass, $walleye, $perch, $unmeasured ),
			$biggest(
				array(
					'source'     => 'location',
					'locationId' => get_term_by( 'name', 'Breakwater Light', Locations::TAXONOMY )->term_id,
				)
			),
			'A Hidden catch never says where it was made.'
		);
		$this->assertSame(
			array( $bass, $walleye, $perch, $unmeasured ),
			$biggest(
				array(
					'source'    => 'session',
					'sessionId' => $session_id,
				)
			)
		);
		$this->assertSame( array( $walleye, $perch, $unmeasured ), $biggest( array( 'source' => 'featured' ) ) );
	}

	public function test_a_species_page_lists_every_catch_of_it_newest_first(): void {
		$older  = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-03',
			)
		);
		$newer  = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-10',
			)
		);
		$hidden = $this->publish_catch(
			array(
				'species'       => 'Walleye',
				'local_date'    => '2026-06-07',
				'location'      => 'Hushwater Pond',
				'privacy_level' => Privacy_Rules::HIDDEN,
			)
		);
		$perch  = $this->publish_catch(
			array(
				'species'    => 'Yellow Perch',
				'local_date' => '2026-06-08',
			)
		);
		Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-09',
				'title'      => 'Draft walleye',
			)
		);

		$page = $this->request_page( get_term_link( Species::named( 'Walleye' ) ) )['html'];

		$this->assertSame( array( $newer, $hidden, $older ), $this->listed( $this->section( 'catch-list', $page ) ), 'A Hidden catch shows its species, never where it was made.' );
		$this->assertStringNotContainsString( 'Hushwater', $page );
		$this->assertNotContains( $perch, $this->listed( $page ) );
		$this->assertStringNotContainsString( 'Draft walleye', $page );
	}

	public function test_a_location_page_lists_the_catches_that_show_they_were_made_there(): void {
		$older  = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-03',
				'location'   => 'Breakwater Light',
			)
		);
		$named  = $this->publish_catch(
			array(
				'species'       => 'Walleye',
				'local_date'    => '2026-06-10',
				'location'      => 'Breakwater Light',
				'privacy_level' => Privacy_Rules::LOCATION_NAME,
			)
		);
		$hidden = $this->publish_catch(
			array(
				'species'       => 'Walleye',
				'local_date'    => '2026-06-07',
				'location'      => 'Breakwater Light',
				'privacy_level' => Privacy_Rules::HIDDEN,
			)
		);

		$page = $this->request_page( get_term_link( get_term_by( 'name', 'Breakwater Light', Locations::TAXONOMY ) ) )['html'];

		$this->assertSame( array( $named, $older ), $this->listed( $this->section( 'catch-list', $page ) ) );
		$this->assertNotContains( $hidden, $this->listed( $page ), 'A Hidden catch never says where it was made.' );
	}

	public function test_a_catch_list_set_to_a_species_or_location_the_public_doesnt_see_prints_nothing(): void {
		$hushwater = Locations::create( 'Hushwater Pond', array( 'privacy_level' => Privacy_Rules::HIDDEN ) );
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-03',
				'location'   => $hushwater,
			)
		);
		$draft = Catches::create(
			array(
				'species'  => 'Muskellunge',
				'location' => 'Driftwood Cove',
			)
		);
		$this->assertIsInt( $draft );

		$page = $this->page_holding(
			'<!-- wp:creel/catch-list {"source":"location","locationId":' . $hushwater . '} /-->'
			. '<!-- wp:creel/catch-list {"source":"location","locationId":' . get_term_by( 'name', 'Driftwood Cove', Locations::TAXONOMY )->term_id . '} /-->'
			. '<!-- wp:creel/catch-list {"source":"species","speciesId":' . Species::named( 'Muskellunge' ) . '} /-->'
			. '<!-- wp:creel/catch-list {"source":"species"} /-->'
			. '<!-- wp:creel/catch-list {"source":"location"} /-->'
		);

		$this->assertStringNotContainsString( 'wp-block-creel-catch-list', $page );
	}

	public function test_visitors_see_only_the_published_chosen_catches_in_the_order_picked(): void {
		$chosen = $this->chosen_catches();

		$list = $this->section( 'catch-list', $this->page_holding( '<!-- wp:creel/catch-list {"source":"chosen","catchIds":' . wp_json_encode( array_values( $chosen ) ) . '} /-->' ) );

		$this->assertSame( array( $chosen['later'], $chosen['earlier'] ), $this->listed( $list ) );
		$this->assertStringNotContainsString( 'Not published', $list );
	}

	public function test_in_the_editor_an_unpublished_chosen_catch_says_visitors_wont_see_it(): void {
		$chosen = $this->chosen_catches();

		$preview = $this->preview( array( 'catchIds' => array_values( $chosen ) ) );

		$this->assertSame( array( $chosen['later'], $chosen['draft'], $chosen['earlier'], $chosen['trashed'] ), $this->listed( $preview ) );
		$this->assertSame( 2, substr_count( $preview, '>Not published<' ), 'The draft and the trashed catch say so, and the published ones don\'t.' );
	}

	public function test_only_creels_editors_preview_unpublished_catches(): void {
		$chosen = $this->chosen_catches();
		$this->sign_in_as( 'contributor' );

		$preview = $this->preview( array( 'catchIds' => array_values( $chosen ) ) );

		$this->assertSame( array( $chosen['later'], $chosen['earlier'] ), $this->listed( $preview ) );
		$this->assertStringNotContainsString( 'Draft pike', $preview );
	}

	public function test_photo_cards_take_the_card_shape_and_one_catch_is_one_large_card(): void {
		$chosen = $this->chosen_catches();

		$page = $this->page_holding(
			'<!-- wp:creel/catch-list {"source":"chosen","catchIds":[' . $chosen['later'] . ',' . $chosen['earlier'] . ']} /-->'
			. '<!-- wp:creel/catch-list {"source":"chosen","catchIds":[' . $chosen['later'] . ',' . $chosen['earlier'] . '],"cardShape":"9:16"} /-->'
			. '<!-- wp:creel/catch-list {"source":"chosen","catchIds":[' . $chosen['later'] . ',' . $chosen['earlier'] . '],"count":1} /-->'
		);

		$this->assertSame( 3, preg_match_all( '#<ul class="creel-catch-cards ([^"]*)">(.*?)</ul>#s', $page, $lists ) );
		$this->assertSame( array( 'is-shape-3-4 is-columns-4', 'is-shape-9-16 is-columns-4', 'is-shape-3-4 is-single' ), $lists[1], '3:4 is the default shape.' );
		$this->assertSame( array( $chosen['later'] ), $this->listed( $lists[2][2] ) );
	}

	public function test_in_the_editor_a_catch_list_with_nothing_to_show_says_what_goes_there(): void {
		foreach ( array(
			'featured' => 'featured catches',
			'session'  => 'fishing session',
			'species'  => 'species',
			'location' => 'location',
			'chosen'   => 'catches you choose',
		) as $source => $said ) {
			$preview = $this->preview( array( 'source' => $source ) );

			$this->assertStringContainsString( 'wp-block-creel-catch-list', $preview, $source );
			$this->assertStringContainsString( $said, $preview, $source );
		}
		$this->assertStringContainsString( 'catch you choose', $this->preview( array( 'count' => 1 ) ), 'The Catch block shows one.' );
	}

	public function test_in_the_editor_a_list_set_to_what_visitors_dont_see_says_so(): void {
		$hushwater = Locations::create( 'Hushwater Pond', array( 'privacy_level' => Privacy_Rules::HIDDEN ) );
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-03',
				'location'   => $hushwater,
			)
		);

		foreach ( array(
			'session'  => array( 'sessionId' => Sessions::create( array( 'local_date' => '2026-06-03' ) ) ),
			'species'  => array( 'speciesId' => Species::create( array( 'name' => 'Glimmerfin Darter' ) ) ),
			'location' => array( 'locationId' => $hushwater ),
		) as $source => $attributes ) {
			$preview = html_entity_decode( $this->preview( array( 'source' => $source ) + $attributes ), ENT_QUOTES );

			$this->assertStringContainsString( 'Visitors see no catches here', $preview, $source );
		}
	}

	public function test_photo_cards_take_the_site_editors_colour_border_typography_and_spacing_on_the_block(): void {
		$chosen = $this->chosen_catches();

		$list = $this->section(
			'catch-list',
			$this->page_holding(
				'<!-- wp:creel/catch-list ' . wp_json_encode(
					array(
						'source'   => 'chosen',
						'catchIds' => array( $chosen['later'] ),
						'style'    => array(
							'color'      => array(
								'background' => '#0b3d2e',
								'text'       => '#f5f0e6',
							),
							'border'     => array( 'width' => '2px' ),
							'typography' => array( 'fontSize' => '15px' ),
							'spacing'    => array(
								'padding' => array( 'top' => '12px' ),
								'margin'  => array( 'top' => '20px' ),
							),
						),
					)
				) . ' /-->'
			)
		);

		$this->assertSame( 1, preg_match( '#^<div[^>]*style="([^"]*)"#', $list, $style ) );
		foreach ( array( 'background-color:#0b3d2e', 'color:#f5f0e6', 'border-width:2px', 'font-size:15px', 'padding-top:12px', 'margin-top:20px' ) as $declaration ) {
			$this->assertStringContainsString( $declaration, $style[1] );
		}
		$this->assertStringNotContainsString( 'creel-card', $list, 'Photo cards aren\'t in a card.' );
	}

	public function test_a_theme_styles_catch_lists_by_name_in_theme_json(): void {
		$theme_json = static fn( WP_Theme_JSON_Data $theme ): WP_Theme_JSON_Data => $theme->update_with(
			array(
				'version' => 3,
				'styles'  => array(
					'blocks' => array(
						'creel/catch-list' => array( 'color' => array( 'text' => '#2e1f0b' ) ),
					),
				),
			)
		);
		add_filter( 'wp_theme_json_data_theme', $theme_json );
		wp_clean_theme_json_cache();

		try {
			$this->assertMatchesRegularExpression( '#\.wp-block-creel-catch-list\)?\s*\{[^}]*color:\s*\#2e1f0b#', wp_get_global_stylesheet( array( 'styles' ) ) );
		} finally {
			remove_filter( 'wp_theme_json_data_theme', $theme_json );
			wp_clean_theme_json_cache();
		}
	}

	public function test_the_block_menu_offers_the_catch_list_as_catch_one_chosen_catch(): void {
		$block_type = WP_Block_Type_Registry::get_instance()->get_registered( 'creel/catch-list' );

		$this->assertSame( 'Catch list', $block_type->title );
		$catch = current( wp_list_filter( $block_type->get_variations(), array( 'name' => 'catch' ) ) );
		$this->assertSame( 'Catch', $catch['title'] );
		$this->assertSame(
			array(
				'source' => 'chosen',
				'count'  => 1,
			),
			$catch['attributes']
		);
	}

	/**
	 * Catches to choose, by what they are: published ones, a draft, one in the Trash, and one
	 * deleted for good. The later published one comes first, as the angler picked them.
	 *
	 * @return array<string, int> Their IDs.
	 */
	private function chosen_catches(): array {
		$catches = array(
			'later'   => $this->publish_catch(
				array(
					'species'    => 'Walleye',
					'local_date' => '2026-06-10',
				)
			),
			'draft'   => Catches::create(
				array(
					'species'    => 'Northern Pike',
					'local_date' => '2026-06-08',
					'title'      => 'Draft pike',
				)
			),
			'earlier' => $this->publish_catch(
				array(
					'species'    => 'Walleye',
					'local_date' => '2026-06-03',
				)
			),
			'trashed' => $this->publish_catch(
				array(
					'species'    => 'Walleye',
					'local_date' => '2026-06-05',
				)
			),
			'deleted' => $this->publish_catch(
				array(
					'species'    => 'Walleye',
					'local_date' => '2026-06-06',
				)
			),
		);
		wp_trash_post( $catches['trashed'] );
		wp_delete_post( $catches['deleted'], true );

		return $catches;
	}

	/**
	 * The editor's preview of a Catch list, as the signed-in user gets it in the Site Editor.
	 *
	 * @param array<string, mixed> $attributes The block's settings: chosen catches unless they say.
	 * @return string The preview's HTML.
	 */
	private function preview( array $attributes ): string {
		return $this->preview_block( 'creel/catch-list', $attributes + array( 'source' => 'chosen' ) );
	}

	/**
	 * Adds a published catch to a fishing session.
	 *
	 * @param int                  $session_id The session's ID.
	 * @param string               $local_time When it was caught, as HH:MM.
	 * @param array<string, mixed> $fields     Its other fields.
	 * @return int The catch's ID.
	 */
	private function catch_in( int $session_id, string $local_time, array $fields = array() ): int {
		return $this->publish_catch(
			$fields + array(
				'species'    => 'Walleye',
				'session'    => $session_id,
				'local_time' => $local_time,
			)
		);
	}

	/**
	 * The catches a page or list links to, in order, each once.
	 *
	 * @param string $html The page or list.
	 * @return int[] The catches' IDs.
	 */
	private function listed( string $html ): array {
		$catches = array();
		foreach ( get_posts(
			array(
				'post_type'      => Catches::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		) as $catch_id ) {
			$catches[ (string) get_permalink( $catch_id ) ] = $catch_id;
		}
		foreach ( get_posts(
			array(
				'post_type'      => Catches::POST_TYPE,
				'post_status'    => 'trash',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		) as $catch_id ) {
			$catches[ (string) get_permalink( $catch_id ) ] = $catch_id;
		}

		preg_match_all( '#href="([^"]+)"#', $html, $links );
		$listed = array();
		foreach ( $links[1] as $link ) {
			$catch_id = $catches[ html_entity_decode( $link ) ] ?? 0;
			if ( $catch_id && ! in_array( $catch_id, $listed, true ) ) {
				$listed[] = $catch_id;
			}
		}

		return $listed;
	}
}
