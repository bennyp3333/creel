<?php
/**
 * Tests for the Gear card block: gear the angler picks for a post, with shop links, labels and the
 * disclosure.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Gear;

/**
 * A Gear card shows the gear items the angler picked, in the order picked, each as the Gear page
 * shows it. A combo lists the parts it had when it was picked. One disclosure sits at the bottom
 * when the card holds an affiliate link. Gear retired since still shows.
 */
final class Gear_Card_Block_Test extends Journal_Test_Case {

	public function test_a_card_shows_its_items_in_the_order_picked_each_with_its_photo_name_note_and_shop_links(): void {
		$this->sign_in_as( 'administrator' );
		$grub = $this->gear(
			'Glow Grub',
			'bait',
			array(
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
		$rod = $this->gear(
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

		$card = $this->card( array( array( 'id' => $rod ), array( 'id' => $grub ) ) );

		$this->assertSame( array( 'Tidecaster Rod', 'Glow Grub' ), $this->names( $card ) );
		$this->assertMatchesRegularExpression( '#<img [^>]*src="[^"]*glow-grub[^"]*"#', $card );
		$this->assertStringContainsString( '<p>Glows in murky &amp; stained water.</p>', $card );
		$this->assertStringContainsString( '<p>Rig it &lt;weedless&gt;.</p>', $card );
		$this->assertMatchesRegularExpression( '#href="https://www\.tackleshack\.example/glow-grub" target="_blank" rel="noopener">Tackle Shack<#', $card );
		$this->assertMatchesRegularExpression( '#href="https://www\.amazon\.com/dp/B0FAKE0001\?tag=creel-20&amp;th=1" target="_blank" rel="sponsored noopener">.*?</a>\s*<span class="creel-paid-link">\(paid link\)</span>#s', $card );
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

		$this->assertSame( array( 'Combo 4', 'Rod: Tidecaster Rod', 'Reel: Driftline 2500 Reel', 'Main line: 20 lb Braid', 'Leader: 12 lb Fluoro Leader' ), $this->names( $card ) );
		$this->assertStringContainsString( 'href="https://www.tackleshack.example/driftline-2500"', $card );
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

		$this->assertSame( array( 'Combo 4', 'Reel: Driftline 2500 Reel', 'Glow Grub' ), $this->names( $card ) );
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
		$this->assertSame( array( 'Draft Jig Head' ), $this->names( $preview ) );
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
				$this->assertStringContainsString( 'href="' . get_permalink( $holder_id ) . '">Where to buy: see the post →</a>', $content, "{$output} sends readers to the post for the links." );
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
	 * @param array<int, array<string, mixed>> $items The card's items, as its sidebar saves them.
	 */
	private function card_block( array $items ): string {
		return '<!-- wp:creel/gear-card ' . wp_json_encode( array( 'items' => $items ) ) . ' /-->';
	}

	/**
	 * A Gear card in a published page, as a visitor gets it.
	 *
	 * @param array<int, array<string, mixed>> $items The card's items, as its sidebar saves them.
	 * @return string The card's HTML.
	 */
	private function card( array $items ): string {
		return $this->section( 'gear-card', $this->page_holding( $this->card_block( $items ) ) );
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
