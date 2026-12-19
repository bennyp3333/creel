<?php
/**
 * Tests for the weather panel on a catch's page.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Position;

/**
 * At the foot of a catch's page, the Conditions block shows the catch's conditions under "Conditions
 * at 7:42 am": small tiles, each a card with an icon beside a label and value, for the sun stage and
 * the moon. A condition creel didn't find has no tile.
 *
 * The positions are made up, out at sea: the Pacific off Oregon, where on June 21, 2026 dawn by its
 * summer clock (UTC-7) runs from 04:56 to 06:33, in the moon's first quarter.
 */
final class Catch_Conditions_Panel_Test extends Journal_Test_Case {

	/**
	 * Off Oregon.
	 */
	private const AT_SEA = array( 45.0012345, -125.0012345 );

	public function test_the_panel_sits_at_the_foot_of_the_catch_layout_after_gear_used_and_the_fishing_session_before_posts_and_like(): void {
		$this->sign_in_as( 'administrator' );

		$layouts = $this->rest( 'GET', '/wp/v2/templates' )->get_data();
		$layout  = current( wp_list_filter( $layouts, array( 'slug' => 'single-creel_catch' ) ) );

		$this->assertSame(
			array( 'catch-facts', 'photos-and-videos', 'map', 'gear-used', 'notes', 'fishing-session', 'conditions', 'posts', 'like' ),
			$this->creel_blocks( parse_blocks( $layout['content']['raw'] ) )
		);
	}

	public function test_under_conditions_at_the_catchs_time_a_tile_each_shows_the_sun_stage_and_the_moon(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-21',
				'local_time' => '05:10',
				'utc_offset' => '-07:00',
				'position'   => new Position( ...self::AT_SEA ),
			)
		);

		$panel = $this->panel( $this->page_as_visitor( $catch_id ) );

		$this->assertSame( 'Conditions at 5:10 am', $this->text_of( $this->find( $panel, './h2' )[0] ) );
		$this->assertSame(
			array(
				array(
					array( 'dawn', 'Sun stage', 'Dawn' ),
					array( 'first-quarter', 'Moon', 'First quarter' ),
				),
			),
			$this->lines( $panel )
		);
	}

	public function test_a_catch_with_no_time_shows_only_its_moon_under_conditions(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-01-03',
				'utc_offset' => '-07:00',
				'position'   => new Position( ...self::AT_SEA ),
			)
		);

		$panel = $this->panel( $this->page_as_visitor( $catch_id ) );

		$this->assertSame( 'Conditions', $this->text_of( $this->find( $panel, './h2' )[0] ) );
		$this->assertSame( array( array( array( 'full-moon', 'Moon', 'Full moon' ) ) ), $this->lines( $panel ) );
	}

	public function test_a_hidden_catch_shows_its_sun_stage_and_moon_like_any_other(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'       => 'Walleye',
				'local_date'    => '2026-06-21',
				'local_time'    => '05:10',
				'utc_offset'    => '-07:00',
				'position'      => new Position( ...self::AT_SEA ),
				'privacy_level' => 'hidden',
			)
		);

		$this->assertSame(
			array(
				array(
					array( 'dawn', 'Sun stage', 'Dawn' ),
					array( 'first-quarter', 'Moon', 'First quarter' ),
				),
			),
			$this->lines( $this->panel( $this->page_as_visitor( $catch_id ) ) )
		);
	}

	public function test_the_panel_offers_tint_outline_and_accent_and_each_tile_is_a_card_in_the_style_picked(): void {
		$styles = WP_Block_Styles_Registry::get_instance()->get_registered_styles_for_block( 'creel/conditions' );
		$this->assertSame(
			array(
				'tint'    => 'Tint',
				'outline' => 'Outline',
				'accent'  => 'Accent',
			),
			array_column( $styles, 'label', 'name' )
		);
		$this->assertSame( array( 'tint' ), array_keys( wp_list_filter( array_column( $styles, null, 'name' ), array( 'is_default' => true ) ) ), 'Tint should be the default.' );

		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-21',
				'local_time' => '05:10',
				'utc_offset' => '-07:00',
				'position'   => new Position( ...self::AT_SEA ),
			)
		);
		foreach ( array(
			'tint'    => array(),
			'outline' => array( 'className' => 'is-style-outline' ),
			'accent'  => array( 'className' => 'is-style-accent' ),
		) as $style => $settings ) {
			$this->customise_catch_layout( '<!-- wp:creel/conditions ' . ( $settings ? wp_json_encode( $settings ) . ' ' : '' ) . '/-->' );

			$tiles = $this->find( $this->panel( $this->page_as_visitor( $catch_id ) ), './/dl/div' );

			$this->assertCount( 2, $tiles );
			foreach ( $tiles as $tile ) {
				$this->assertContains( 'creel-card', $this->classes( $tile ), 'Each tile should be a card.' );
				$this->assertContains( "is-style-{$style}", $this->classes( $tile ), "Each tile should be in the {$style} style." );
			}
		}
	}

	public function test_in_the_site_editor_the_panel_shows_what_goes_there(): void {
		$this->sign_in_as( 'administrator' );

		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->preview_block( 'creel/conditions' ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$panel = ( new DOMXPath( $document ) )->query( '//body/div' )->item( 0 );

		$this->assertSame( 'Conditions at the time of the catch, if known', $this->text_of( $this->find( $panel, './h2' )[0] ) );
		$this->assertSame(
			array(
				array(
					array( 'dawn', 'Sun stage', 'Dawn, day, dusk or night' ),
					array( 'first-quarter', 'Moon', 'Its phase' ),
				),
			),
			$this->lines( $panel )
		);
	}

	public function test_the_panel_prints_nothing_outside_a_catch(): void {
		$post_id = self::factory()->post->create( array( 'post_content' => '<!-- wp:creel/conditions /-->' ) );

		$page = $this->request_page( get_permalink( $post_id ) );

		$this->assertSame( 200, $page['status'] );
		$this->assertStringNotContainsString( 'wp-block-creel-conditions', $page['html'] );
	}

	public function test_feeds_and_the_pages_route_get_no_panel(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-21',
				'local_time' => '05:10',
				'utc_offset' => '-07:00',
				'position'   => new Position( ...self::AT_SEA ),
			)
		);
		$page_id  = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'All my catches',
				'post_content' => '<!-- wp:query {"queryId":1,"query":{"postType":"creel_catch","perPage":20,"inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title /--><!-- wp:creel/conditions /--><!-- /wp:post-template --></div><!-- /wp:query -->',
			)
		);

		// On the page, the loop's catch shows its panel.
		$this->assertSame( 'Conditions at 5:10 am', $this->text_of( $this->find( $this->panel( $this->request_page( get_permalink( $page_id ) )['html'] ), './h2' )[0] ) );

		$route = $this->rest( 'GET', "/wp/v2/pages/{$page_id}" );
		$this->assertSame( 200, $route->get_status() );
		// Searched for by its block, the page is in the search feed with its content.
		$feed = $this->request_feed( home_url( '/?s=conditions&feed=rss2' ) );

		foreach ( array(
			'the pages route' => $route->get_data()['content']['rendered'],
			'a feed'          => $feed,
		) as $output => $content ) {
			$content = html_entity_decode( $content );
			$this->assertStringContainsString( get_the_title( $catch_id ), $content, "{$output} lists the catch." );
			$this->assertStringNotContainsString( 'creel-conditions', $content, "{$output} has no panel." );
		}
	}

	/**
	 * The creel blocks in a layout, in order, by name without creel/.
	 *
	 * @param array<int, array<string, mixed>> $blocks The layout's blocks, as parse_blocks() gives them.
	 * @return string[]
	 */
	private function creel_blocks( array $blocks ): array {
		$names = array();
		foreach ( $blocks as $block ) {
			if ( str_starts_with( (string) $block['blockName'], 'creel/' ) ) {
				$names[] = substr( $block['blockName'], strlen( 'creel/' ) );
			}
			array_push( $names, ...$this->creel_blocks( $block['innerBlocks'] ) );
		}

		return $names;
	}

	/**
	 * The Conditions block on a page.
	 *
	 * @param string $html The page.
	 * @return DOMElement The block.
	 */
	private function panel( string $html ): DOMElement {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->section( 'conditions', $html ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$panel = ( new DOMXPath( $document ) )->query( '//body/div' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $panel );

		return $panel;
	}

	/**
	 * The panel's lines of tiles, each tile its icon's name, its label and its value.
	 *
	 * @param DOMElement $panel The Conditions block.
	 * @return array<int, array<int, array{string, string, string}>>
	 */
	private function lines( DOMElement $panel ): array {
		return array_map(
			fn( DOMElement $line ): array => array_map(
				function ( DOMElement $tile ): array {
					$icon = $this->find( $tile, './dt/*[local-name()="svg"]' );
					$this->assertCount( 1, $icon, 'A tile should have its icon in its term.' );
					$this->assertSame( 'true', $icon[0]->getAttribute( 'aria-hidden' ), 'The label says what the icon shows.' );

					return array(
						(string) preg_replace( '/^.*\bcreel-icon-(\S+).*$/', '$1', $icon[0]->getAttribute( 'class' ) ),
						$this->text_of( $this->find( $tile, './dt' )[0] ),
						$this->text_of( $this->find( $tile, './dd' )[0] ),
					);
				},
				$this->find( $line, './div' )
			),
			$this->find( $panel, './/dl' )
		);
	}
}
