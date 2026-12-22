<?php
/**
 * Tests for the Gear card block: gear the angler picks for a post, with shop links, labels and the
 * disclosure.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Gear;

/**
 * A Gear card shows the gear items the angler picked, in the order picked, each as a tile: its
 * photo on top, then its type or kind, its name, its catch count, its note and its shop links. A
 * combo's tile lists the parts it had when it was picked, as small rows. One disclosure sits under
 * the tiles when the card holds an affiliate link. Gear retired since still shows.
 */
final class Gear_Card_Block_Test extends Journal_Test_Case {

	public function test_each_piece_is_a_tile_of_its_photo_then_its_type_or_kind_name_note_and_shop_links(): void {
		$this->sign_in_as( 'administrator' );
		$grub = $this->gear(
			'Glow Grub',
			'bait',
			array(
				'type'       => 'Soft plastic',
				'note'       => "Glows in murky & stained water.\n\nRig it <weedless>.",
				'shop_links' => array(
					array(
						'shop'    => 'Tackle Shack',
						'address' => 'https://www.tackleshack.example/glow-grub',
					),
				),
			)
		);
		$this->assertTrue( Gear::update( $grub, array( 'photo' => $this->photo_of( $grub, 'glow-grub' ) ) ) );
		$rod  = $this->gear(
			'Tidecaster Rod',
			'rod',
			array(
				'shop_links' => array(
					array(
						'shop'      => 'Amazon',
						'address'   => 'https://www.amazon.com/dp/B0FAKE0001?tag=creel-20&th=1',
						'affiliate' => true,
					),
				),
			)
		);
		$hook = $this->gear( 'Octopus Hook', 'tackle' );

		$card = $this->card( array( array( 'id' => $rod ), array( 'id' => $grub ), array( 'id' => $hook ) ) );

		$this->assertSame(
			array(
				array( 'icon rod', 'Rod', 'Tidecaster Rod', '', '', array( 'Amazon (paid link)' ) ),
				array( 'photo glow-grub', 'Soft plastic', 'Glow Grub', '', 'Glows in murky & stained water. Rig it <weedless>.', array( 'Tackle Shack' ) ),
				array( 'icon tackle', 'Terminal tackle', 'Octopus Hook', '', '', array() ),
			),
			array_map( fn( DOMElement $tile ): array => $this->tile( $tile ), $this->tiles( $card ) ),
			'A tile with no type shows its kind.'
		);
		$this->assertStringContainsString( '<p>Glows in murky &amp; stained water.</p>', $card );
		$this->assertStringContainsString( '<p>Rig it &lt;weedless&gt;.</p>', $card );
		$this->assertMatchesRegularExpression( '#href="https://www\.tackleshack\.example/glow-grub" target="_blank" rel="noopener">(?:(?!</a>).)*<span>Tackle Shack</span>#s', $card );
		$this->assertMatchesRegularExpression( '#href="https://www\.amazon\.com/dp/B0FAKE0001\?tag=creel-20&amp;th=1" target="_blank" rel="sponsored noopener">(?:(?!</a>).)*<span class="creel-paid-link">\(paid link\)</span>#s', $card, 'The label should be inside the link.' );
		$this->assertSame( 1, substr_count( $card, 'creel-paid-link' ), 'Only an affiliate link is labelled.' );
		$this->assertMatchesRegularExpression( '#</ul>\s*<p class="creel-gear-disclosure">I earn a commission on purchases made through paid links here\.</p>\s*</div>$#', $card, 'One disclosure sits at the bottom.' );
	}

	public function test_a_combo_lists_the_parts_it_had_when_it_was_picked_each_with_its_own_links(): void {
		$reel  = $this->gear(
			'Driftline 2500 Reel',
			'reel',
			array(
				'shop_links' => array(
					array(
						'shop'    => 'Tackle Shack',
						'address' => 'https://www.tackleshack.example/driftline-2500',
					),
				),
			)
		);
		$parts = array(
			'rod'       => $this->gear( 'Tidecaster Rod', 'rod' ),
			'reel'      => $reel,
			'main_line' => $this->gear( '20 lb Braid', 'line' ),
			'leader'    => $this->gear( '12 lb Fluoro Leader', 'line' ),
		);
		$combo = $this->gear( 'Combo 4', 'combo', $parts );
		// Re-spooled since the card was made.
		$this->assertTrue( Gear::update( $combo, array( 'main_line' => $this->gear( '30 lb Braid', 'line' ) ) ) );

		$card = $this->card(
			array(
				array(
					'id'    => $combo,
					'parts' => $parts,
				),
			)
		);

		$this->assertSame( array( 'Combo: Combo 4', 'Rod: Tidecaster Rod', 'Reel: Driftline 2500 Reel', 'Main line: 20 lb Braid', 'Leader: 12 lb Fluoro Leader' ), $this->names( $card ) );
		$this->assertStringContainsString( 'href="https://www.tackleshack.example/driftline-2500"', $card );
	}

	public function test_a_combo_is_a_wider_tile_with_its_parts_as_small_rows_inside(): void {
		$parts = array(
			'rod'  => $this->gear( 'Tidecaster Rod', 'rod' ),
			'reel' => $this->gear( 'Driftline 2500 Reel', 'reel' ),
		);
		$combo = $this->gear( 'Combo 4', 'combo', $parts + array( 'note' => 'The surf rig.' ) );
		$grub  = $this->gear( 'Glow Grub', 'bait' );

		$tiles = $this->tiles(
			$this->card(
				array(
					array( 'id' => $grub ),
					array(
						'id'    => $combo,
						'parts' => $parts,
					),
				)
			)
		);

		$this->assertSame( array( false, true ), array_map( fn( DOMElement $tile ): bool => in_array( 'creel-gear-combo-tile', $this->classes( $tile ), true ), $tiles ), 'Only the combo should span more than a tile.' );
		$this->assertSame( array( 'icon combo', 'Combo', 'Combo 4', '', 'The surf rig.', array() ), $this->tile( $tiles[1] ) );
		$rows = $this->find( $tiles[1], './*[' . $this->has_class( 'creel-gear-about' ) . ']/ul[' . $this->has_class( 'creel-gear-parts' ) . ']/li' );
		$this->assertSame(
			array( 'Rod: Tidecaster Rod', 'Reel: Driftline 2500 Reel' ),
			array_map( fn( DOMElement $row ): string => $this->text_of( $this->find( $row, './/*[' . $this->has_class( 'creel-gear-name' ) . ']' )[0] ), $rows ),
			'Its parts should be rows inside its tile.'
		);
		foreach ( $rows as $row ) {
			$this->assertCount( 1, $this->find( $row, './*[' . $this->has_class( 'creel-gear-row' ) . ']/*[' . $this->has_class( 'creel-gear-picture' ) . ']' ), 'Each part should be a row with its picture.' );
		}
	}

	public function test_the_gear_card_offers_tint_outline_and_accent_with_tint_the_default(): void {
		$styles = WP_Block_Styles_Registry::get_instance()->get_registered_styles_for_block( 'creel/gear-card' );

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

	public function test_each_tile_is_a_card_in_the_style_colours_border_and_padding_set_on_the_block(): void {
		$items = array( array( 'id' => $this->gear( 'Glow Grub', 'bait' ) ), array( 'id' => $this->gear( 'Ned Head', 'tackle' ) ) );

		foreach ( array( 'tint', 'outline', 'accent' ) as $style ) {
			$settings = 'tint' === $style ? array() : array( 'className' => "is-style-{$style}" );
			foreach ( $this->tiles( $this->card( $items, $settings ) ) as $tile ) {
				$this->assertContains( "is-style-{$style}", $this->classes( $tile ), "Each tile should be in the {$style} style." );
			}
		}

		$html  = $this->card(
			$items,
			array(
				'align' => 'wide',
				'style' => array(
					'color'      => array(
						'background' => '#0b3d2e',
						'text'       => '#f5f0e6',
					),
					'border'     => array(
						'color'  => '#c06030',
						'width'  => '2px',
						'radius' => '4px',
					),
					'spacing'    => array(
						'padding' => array( 'top' => '12px' ),
						'margin'  => array( 'top' => '20px' ),
					),
					'typography' => array( 'fontSize' => '15px' ),
				),
			)
		);
		$block = $this->tiles( $html )[0]->parentNode->parentNode; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
		foreach ( $this->tiles( $html ) as $tile ) {
			foreach ( array( 'background-color:#0b3d2e', 'color:#f5f0e6', 'border-color:#c06030', 'border-width:2px', 'border-radius:4px', 'padding-top:12px' ) as $declaration ) {
				$this->assertStringContainsString( $declaration, $tile->getAttribute( 'style' ), 'Each tile should take it.' );
				$this->assertStringNotContainsString( $declaration, $block->getAttribute( 'style' ), 'It shouldn\'t go round the tiles too.' );
			}
			$this->assertContains( 'has-background', $this->classes( $tile ) );
		}
		foreach ( array( 'margin-top:20px', 'font-size:15px' ) as $declaration ) {
			$this->assertStringContainsString( $declaration, $block->getAttribute( 'style' ), 'The block should take it, tiles and disclosure alike.' );
		}
		$this->assertContains( 'alignwide', $this->classes( $block ), 'A Gear card can be wide.' );
	}

	public function test_combos_baits_and_terminal_tackle_show_their_published_catches_and_nothing_else_does(): void {
		$rod    = $this->gear( 'Tidecaster Rod', 'rod' );
		$combo  = $this->gear( 'Combo 4', 'combo', array( 'rod' => $rod ) );
		$grub   = $this->gear( 'Glow Grub', 'bait' );
		$jig    = $this->gear( 'Ned Head', 'tackle' );
		$worms  = $this->gear( 'Nightcrawlers', 'bait' );
		$net    = $this->gear( 'Landing Net', 'other' );
		$caught = static fn( array $gear ): array => array(
			'species'    => 'Walleye',
			'local_date' => '2026-06-14',
		) + $gear;
		foreach ( array(
			array(
				'combo'  => $combo,
				'bait'   => $grub,
				'tackle' => array( $jig ),
			),
			array(
				'combo'  => $combo,
				'bait'   => $grub,
				'tackle' => array( $jig ),
			),
			array( 'bait' => $grub ),
		) as $gear ) {
			$this->publish_catch( $caught( $gear ) );
		}
		// A catch that isn't published doesn't count.
		$this->assertIsInt( Catches::create( $caught( array( 'bait' => $worms ) ) ) );

		$card = $this->card(
			array(
				array(
					'id'    => $combo,
					'parts' => array( 'rod' => $rod ),
				),
				array( 'id' => $grub ),
				array( 'id' => $jig ),
				array( 'id' => $worms ),
				array( 'id' => $rod ),
				array( 'id' => $net ),
			)
		);

		$this->assertSame(
			array(
				'Combo 4'        => '2 catches',
				'Glow Grub'      => '3 catches',
				'Ned Head'       => '2 catches',
				'Nightcrawlers'  => '',
				'Tidecaster Rod' => '',
				'Landing Net'    => '',
			),
			$this->catch_counts( $card ),
			'Rods, reels, lines and other gear never show one, nor does a piece with no published catches.'
		);
		$this->assertSame( 3, substr_count( $card, '<p class="creel-gear-catches"><svg class="creel-icon creel-icon-fish' ), 'Each count has the fish icon, and a combo\'s parts show none.' );
		$this->assertDoesNotMatchRegularExpression( '#<a [^>]*>[^<]*catch#', $card, 'A count is plain text, not a link.' );
	}

	public function test_every_catch_count_comes_from_one_query_however_many_pieces_a_card_holds(): void {
		$items = array();
		foreach ( array( 'Glow Grub', 'Deep Crank', 'Bread Ball' ) as $bait ) {
			$gear = array(
				'combo'  => $this->gear( "{$bait} Combo", 'combo' ),
				'bait'   => $this->gear( $bait, 'bait' ),
				'tackle' => array( $this->gear( "{$bait} Hook", 'tackle' ) ),
			);
			$this->publish_catch(
				array(
					'species'    => 'Walleye',
					'local_date' => '2026-06-14',
				) + $gear
			);
			array_push( $items, array( 'id' => $gear['combo'] ), array( 'id' => $gear['bait'] ), array( 'id' => $gear['tackle'][0] ) );
		}

		// The queries that read which gear catches were made with, by the meta key of their bait.
		$asked = array();
		$watch = static function ( string $query ) use ( &$asked ): string {
			if ( str_contains( $query, '_creel_bait' ) ) {
				$asked[] = $query;
			}
			return $query;
		};
		add_filter( 'query', $watch );
		$card = $this->card( $items );
		remove_filter( 'query', $watch );

		$this->assertSame( 9, substr_count( $card, '1 catch<' ), 'Every combo, bait and piece of tackle has its count.' );
		$this->assertCount( 1, $asked );
	}

	public function test_the_show_catch_counts_toggle_is_on_by_default_and_turns_them_off(): void {
		$toggle = WP_Block_Type_Registry::get_instance()->get_registered( 'creel/gear-card' )->attributes['showCatchCounts'] ?? array();
		$this->assertSame( 'boolean', $toggle['type'] ?? null );
		$this->assertTrue( $toggle['default'] ?? null );

		$grub = $this->gear( 'Glow Grub', 'bait' );
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'bait'       => $grub,
			)
		);

		$this->assertSame( array( 'Glow Grub' => '1 catch' ), $this->catch_counts( $this->card( array( array( 'id' => $grub ) ) ) ) );

		// The queries that read which gear catches were made with, by the meta key of their bait.
		$asked = array();
		$watch = static function ( string $query ) use ( &$asked ): string {
			if ( str_contains( $query, '_creel_bait' ) ) {
				$asked[] = $query;
			}
			return $query;
		};
		add_filter( 'query', $watch );
		$hidden = $this->card( array( array( 'id' => $grub ) ), array( 'showCatchCounts' => false ) );
		remove_filter( 'query', $watch );

		$this->assertSame( array( 'Glow Grub' => '' ), $this->catch_counts( $hidden ) );
		$this->assertSame( array(), $asked, 'A card that shows no counts shouldn\'t count them.' );
	}

	public function test_gear_retired_since_still_shows_but_gear_that_isnt_published_doesnt(): void {
		$rod    = $this->gear( 'Tidecaster Rod', 'rod' );
		$reel   = $this->gear( 'Driftline 2500 Reel', 'reel' );
		$combo  = $this->gear(
			'Combo 4',
			'combo',
			array(
				'rod'  => $rod,
				'reel' => $reel,
			)
		);
		$grub   = $this->gear(
			'Glow Grub',
			'bait',
			array(
				'shop_links' => array(
					array(
						'shop'    => 'Tackle Shack',
						'address' => 'https://www.tackleshack.example/glow-grub',
					),
				),
			)
		);
		$draft  = $this->gear( 'Draft Jig Head', 'tackle' );
		$items  = array(
			array(
				'id'    => $combo,
				'parts' => array(
					'rod'  => $rod,
					'reel' => $reel,
				),
			),
			array( 'id' => $grub ),
			array( 'id' => $draft ),
		);
		$blocks = $this->card_block( $items );
		foreach ( array( $grub, $reel ) as $retired ) {
			$this->assertTrue( Gear::update( $retired, array( 'retired' => true ) ) );
		}
		wp_update_post(
			array(
				'ID'          => $draft,
				'post_status' => 'draft',
			)
		);
		wp_trash_post( $rod );

		$card = $this->section( 'gear-card', $this->page_holding( $blocks ) );

		$this->assertSame( array( 'Combo: Combo 4', 'Reel: Driftline 2500 Reel', 'Bait: Glow Grub' ), $this->names( $card ) );
		$this->assertStringContainsString( 'href="https://www.tackleshack.example/glow-grub"', $card );
		$this->assertStringNotContainsString( 'wp-block-creel-gear-card', $this->page_holding( $this->card_block( array( array( 'id' => $draft ) ) ) ), 'A card with nothing to show prints nothing.' );
		$this->assertStringNotContainsString( 'creel-gear-disclosure', $card, 'A card with no affiliate link needs no disclosure.' );
	}

	public function test_in_the_editors_preview_an_empty_card_says_what_goes_there_and_a_draft_says_visitors_wont_see_it(): void {
		$this->sign_in_as( 'administrator' );
		$draft = $this->gear( 'Draft Jig Head', 'tackle' );
		wp_update_post(
			array(
				'ID'          => $draft,
				'post_status' => 'draft',
			)
		);

		$empty = $this->preview_block( 'creel/gear-card' );
		$this->assertStringContainsString( 'wp-block-creel-gear-card', $empty );
		$this->assertStringContainsString( 'Search for them in this block', $empty );

		$preview = $this->preview_block( 'creel/gear-card', array( 'items' => array( array( 'id' => $draft ) ) ) );
		$this->assertSame( array( 'Terminal tackle: Draft Jig Head' ), $this->names( $preview ) );
		$this->assertStringContainsString( 'Not published: visitors won\'t see this', html_entity_decode( $preview, ENT_QUOTES ) );
	}

	public function test_feeds_and_the_posts_route_show_each_item_without_shop_links_and_send_readers_to_the_post_to_buy(): void {
		$this->sign_in_as( 'administrator' );
		$grub = $this->gear(
			'Glow Grub',
			'bait',
			array(
				'shop_links' => array(
					array(
						'shop'      => 'Amazon',
						'address'   => 'https://amzn.to/3FakeGrub',
						'affiliate' => true,
					),
				),
			)
		);
		$this->assertTrue( Gear::update( $grub, array( 'photo' => $this->photo_of( $grub, 'glow-grub' ) ) ) );
		$post_id = self::factory()->post->create(
			array(
				'post_title'   => 'My winter baits',
				'post_content' => $this->card_block( array( array( 'id' => $grub ) ) ),
			)
		);
		$page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Baits I trust',
				'post_content' => $this->card_block( array( array( 'id' => $grub ) ) ),
			)
		);
		wp_set_current_user( 0 );

		$posts_route = $this->rest( 'GET', "/wp/v2/posts/{$post_id}" );
		$pages_route = $this->rest( 'GET', "/wp/v2/pages/{$page_id}" );
		$this->assertSame( 200, $posts_route->get_status() );
		$this->assertSame( 200, $pages_route->get_status() );
		foreach ( array(
			'the posts route' => array( $posts_route->get_data()['content']['rendered'], array( $post_id ) ),
			'the pages route' => array( $pages_route->get_data()['content']['rendered'], array( $page_id ) ),
			'the main feed'   => array( $this->request_feed( home_url( '/feed/' ) ), array( $post_id ) ),
			// Searched for by its block, the post and page are in the search feed with their content.
			'a search feed'   => array( $this->request_feed( home_url( '/?s=gear-card&feed=rss2' ) ), array( $post_id, $page_id ) ),
		) as $output => list( $content, $holders ) ) {
			$content = html_entity_decode( $content );
			$this->assertStringContainsString( 'Glow Grub', $content, "{$output} shows the gear." );
			$this->assertStringContainsString( 'glow-grub', $content, "{$output} shows its photo." );
			$this->assertStringNotContainsString( 'amzn.to', $content, "{$output} holds no shop link." );
			$this->assertStringNotContainsString( '(paid link)', $content, $output );
			$this->assertStringNotContainsString( 'creel-gear-disclosure', $content, $output );
			foreach ( $holders as $holder_id ) {
				$this->assertMatchesRegularExpression( '#href="' . preg_quote( get_permalink( $holder_id ), '#' ) . '"><svg\b[^>]*>.*?</svg><span>Where to buy: see the post</span></a>#s', $content, "{$output} sends readers to the post for the links." );
			}
		}
	}

	public function test_a_card_with_no_shop_links_says_nothing_of_where_to_buy(): void {
		$grub    = $this->gear( 'Glow Grub', 'bait' );
		$post_id = self::factory()->post->create(
			array(
				'post_title'   => 'My winter baits',
				'post_content' => $this->card_block( array( array( 'id' => $grub ) ) ),
			)
		);

		$content = $this->rest( 'GET', "/wp/v2/posts/{$post_id}" )->get_data()['content']['rendered'];
		$this->assertStringContainsString( 'Glow Grub', $content );
		$this->assertStringNotContainsString( 'Where to buy', $content );
	}

	public function test_the_sidebars_search_leaves_retired_gear_out_and_a_combo_gives_its_parts_to_pick_with_it(): void {
		$this->sign_in_as( 'administrator' );
		$rod     = $this->gear( 'Tidecaster Rod', 'rod' );
		$combo   = $this->gear( 'Combo 4', 'combo', array( 'rod' => $rod ) );
		$grub    = $this->gear( 'Glow Grub', 'bait' );
		$retired = $this->gear( 'Glow Grub Classic', 'bait', array( 'retired' => true ) );

		$found = $this->rest(
			'GET',
			'/wp/v2/gear',
			array(
				'context' => 'edit',
				'status'  => 'any',
				'search'  => 'glow grub',
				'retired' => false,
			)
		);
		$this->assertSame( 200, $found->get_status(), $this->refusal( $found ) );
		$this->assertSame( array( $grub ), array_column( $found->get_data(), 'id' ), 'Retired gear can\'t be picked.' );

		$picked = $this->rest( 'GET', '/wp/v2/gear', array( 'include' => array( $retired ) ) );
		$this->assertSame( array( $retired ), array_column( $picked->get_data(), 'id' ), 'A card that holds it still finds its name.' );

		$retired_parts = $this->rest(
			'GET',
			'/wp/v2/gear',
			array(
				'include' => array( $grub, $retired ),
				'retired' => true,
			)
		);
		$this->assertSame( array( $retired ), array_column( $retired_parts->get_data(), 'id' ), 'A combo\'s retired parts are found, to be left out of a card.' );

		$read = $this->rest( 'GET', "/wp/v2/gear/{$combo}", array( 'context' => 'edit' ) )->get_data();
		$this->assertSame( 'combo', $read['kind'] );
		$this->assertSame(
			array(
				'rod'       => $rod,
				'reel'      => 0,
				'main_line' => 0,
				'leader'    => 0,
			),
			$read['parts']
		);
		$this->assertSame( 'bait', $this->rest( 'GET', "/wp/v2/gear/{$grub}", array( 'context' => 'edit' ) )->get_data()['kind'] );
	}

	/**
	 * Adds a gear item to the catalog through the data layer, published.
	 *
	 * @param string               $name   Its name.
	 * @param string               $kind   Its kind.
	 * @param array<string, mixed> $fields More of its fields.
	 * @return int The item's ID.
	 */
	private function gear( string $name, string $kind, array $fields = array() ): int {
		$gear_id = Gear::create(
			array(
				'name' => $name,
				'kind' => $kind,
			) + $fields
		);
		$this->assertIsInt( $gear_id );

		return $gear_id;
	}

	/**
	 * Uploads a made-up photo for a gear item to the Media Library as the signed-in user, as the
	 * edit screen's Photo box does.
	 *
	 * @param int    $gear_id The item's ID.
	 * @param string $name    The photo's file name, without .jpg.
	 * @return int The photo's attachment ID.
	 */
	private function photo_of( int $gear_id, string $name ): int {
		$request = new WP_REST_Request( 'POST', '/wp/v2/media' );
		$request->set_header( 'Content-Type', 'image/jpeg' );
		$request->set_header( 'Content-Disposition', 'attachment; filename="' . $name . '.jpg"' );
		$request->set_param( 'post', $gear_id );
		$request->set_body( Sample_Image::jpeg( 600, 400 )->bytes() );
		$uploaded = rest_do_request( $request );
		$this->assertSame( 201, $uploaded->get_status() );

		return $uploaded->get_data()['id'];
	}

	/**
	 * The markup of a Gear card holding some items, as the block editor saves it.
	 *
	 * @param array<int, array<string, mixed>> $items    The card's items, as its sidebar saves them.
	 * @param array<string, mixed>             $settings The block's other settings.
	 */
	private function card_block( array $items, array $settings = array() ): string {
		return '<!-- wp:creel/gear-card ' . wp_json_encode( array( 'items' => $items ) + $settings ) . ' /-->';
	}

	/**
	 * A Gear card in a published page, as a visitor gets it.
	 *
	 * @param array<int, array<string, mixed>> $items    The card's items, as its sidebar saves them.
	 * @param array<string, mixed>             $settings The block's other settings.
	 * @return string The card's HTML.
	 */
	private function card( array $items, array $settings = array() ): string {
		return $this->section( 'gear-card', $this->page_holding( $this->card_block( $items, $settings ) ) );
	}

	/**
	 * Each tile's catch count, by the name of its piece, '' where it shows none.
	 *
	 * @param string $html The card's HTML.
	 * @return array<string, string>
	 */
	private function catch_counts( string $html ): array {
		$tiles = array_map( fn( DOMElement $tile ): array => $this->tile( $tile ), $this->tiles( $html ) );

		return array_combine( array_column( $tiles, 2 ), array_column( $tiles, 3 ) );
	}

	/**
	 * A card's tiles: a card each, in a list right inside the block.
	 *
	 * @param string $html The card's HTML.
	 * @return array<int, DOMElement> The tiles, in order.
	 */
	private function tiles( string $html ): array {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		$block = ( new DOMXPath( $document ) )->query( '//body/div' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $block );
		$lists = $this->find( $block, './ul[' . $this->has_class( 'creel-gear-tiles' ) . ']' );
		$this->assertCount( 1, $lists, 'The tiles should be one list.' );
		$tiles = $this->find( $lists[0], './li' );
		foreach ( $tiles as $tile ) {
			$this->assertContains( 'creel-gear-tile', $this->classes( $tile ) );
			$this->assertContains( 'creel-card', $this->classes( $tile ), 'Each tile should be a card.' );
		}

		return $tiles;
	}

	/**
	 * What a tile shows, checking it shows it in order: its picture on top (its photo's file, or
	 * its icon's name), then its type or kind, its name, its catch count, its note and its shop
	 * links, each with its paid-link label.
	 *
	 * @param DOMElement $tile The tile.
	 * @return array{0: string, 1: string, 2: string, 3: string, 4: string, 5: array<int, string>}
	 */
	private function tile( DOMElement $tile ): array {
		$children = $this->find( $tile, './*' );
		$this->assertCount( 2, $children, 'A tile should be its picture, then what it says.' );
		list( $picture, $about ) = $children;
		$this->assertContains( 'creel-gear-picture', $this->classes( $picture ), 'The photo or icon should top the tile.' );
		$this->assertContains( 'creel-gear-about', $this->classes( $about ) );

		$photo = $picture->getElementsByTagName( 'img' )->item( 0 );
		$icon  = $picture->getElementsByTagName( 'svg' )->item( 0 );
		$shows = $photo && preg_match( '#/([a-z0-9-]+?)(?:-\d+x\d+)?\.jpg$#', $photo->getAttribute( 'src' ), $file ) ? 'photo ' . $file[1] : '';
		if ( ! $photo && $icon && preg_match( '/\bcreel-icon-([a-z-]+)/', $icon->getAttribute( 'class' ), $name ) ) {
			$shows = 'icon ' . $name[1];
		}

		// What it says, in this order, each shown once at most.
		$order = array( 'creel-gear-name', 'creel-gear-catches', 'creel-gear-unpublished', 'creel-gear-note', 'creel-gear-parts', 'creel-shop-links' );
		$said  = array();
		foreach ( $this->find( $about, './*' ) as $child ) {
			$known = array_values( array_intersect( $this->classes( $child ), $order ) );
			$this->assertCount( 1, $known, 'A tile should say only what a tile says.' );
			$said[ $known[0] ] = $child;
		}
		$this->assertSame( array_values( array_intersect( $order, array_keys( $said ) ) ), array_keys( $said ), 'A tile should say it all in order.' );

		$name   = $said['creel-gear-name'];
		$labels = $this->find( $name, './*[' . $this->has_class( 'creel-gear-part' ) . ']' );
		$this->assertCount( 1, $labels, 'Each tile should show its type or kind.' );
		$this->assertSame( $labels[0], $name->firstChild, 'Its type or kind should come before its name.' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
		$label = $this->text_of( $labels[0], false );
		$this->assertSame( "{$label}:", $this->text_of( $labels[0] ), 'Screen readers should hear it as "Bait:".' );
		$name->removeChild( $labels[0] );

		return array(
			$shows,
			$label,
			$this->text_of( $name, false ),
			isset( $said['creel-gear-catches'] ) ? $this->text_of( $said['creel-gear-catches'], false ) : '',
			isset( $said['creel-gear-note'] ) ? $this->text_of( $said['creel-gear-note'], false ) : '',
			isset( $said['creel-shop-links'] ) ? array_map( fn( DOMElement $link ): string => $this->text_of( $link, false ), $this->find( $said['creel-shop-links'], './li' ) ) : array(),
		);
	}


	/**
	 * The names of the items a card shows, in order, each after its label if it has one.
	 *
	 * @param string $html The card's HTML.
	 * @return string[]
	 */
	private function names( string $html ): array {
		preg_match_all( '#<p class="creel-gear-name">(.*?)</p>#s', $html, $found );

		return array_map( static fn( string $name ): string => trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( html_entity_decode( $name ) ) ) ), $found[1] );
	}
}
