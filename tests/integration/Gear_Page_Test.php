<?php
/**
 * Tests for the Gear page: the Gear list block, its shop links, labels and disclosure.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Gear;

/**
 * One public Gear page shows the gear the angler fishes with, and where to buy it: combos first,
 * then baits and tackle by type, then rods, reels and lines not in a combo. Affiliate links are
 * labelled, and the list discloses that they earn the angler money.
 */
final class Gear_Page_Test extends Journal_Test_Case {

	public function test_activation_makes_the_gear_page_once_and_never_again(): void {
		$this->activate_fresh_journal();

		$pages = $this->gear_pages();
		$this->assertCount( 1, $pages );
		$this->assertSame( 'publish', $pages[0]->post_status );
		$this->assertSame( 'Gear', $pages[0]->post_title );
		$this->assertSame( home_url( '/gear/' ), get_permalink( $pages[0] ) );

		do_action( 'activate_' . plugin_basename( CREEL_FILE ), false );
		$this->assertCount( 1, $this->gear_pages(), 'Activating again makes no second page.' );

		wp_delete_post( $pages[0]->ID, true );
		do_action( 'activate_' . plugin_basename( CREEL_FILE ), false );
		$this->assertCount( 0, $this->gear_pages(), 'A Gear page the angler deleted stays deleted.' );
	}

	public function test_the_gear_list_shows_combos_then_baits_and_tackle_by_type_then_rods_reels_and_lines_not_in_a_combo(): void {
		$this->activate_fresh_journal();
		$rod      = $this->gear( 'Tidecaster Rod', array( 'kind' => 'rod' ) );
		$reel     = $this->gear( 'Seawind 2500 Reel', array( 'kind' => 'reel' ) );
		$braid    = $this->gear( '10 lb Braid', array( 'kind' => 'line' ) );
		$leader   = $this->gear( '8 lb Fluorocarbon', array( 'kind' => 'line' ) );
		$old_reel = $this->gear( 'Old Spinning Reel', array( 'kind' => 'reel' ) );
		$this->gear(
			'Combo 4',
			array(
				'kind'      => 'combo',
				'rod'       => $rod,
				'reel'      => $reel,
				'main_line' => $braid,
				'leader'    => $leader,
			)
		);
		// A retired combo isn't current, so its parts are listed on their own.
		$this->gear(
			'Old Combo',
			array(
				'kind'    => 'combo',
				'reel'    => $old_reel,
				'retired' => true,
			)
		);
		$this->gear( 'Ice Rod', array( 'kind' => 'rod' ) );
		$this->gear( 'Spare Mono', array( 'kind' => 'line' ) );
		$this->gear(
			'Glow Grub',
			array(
				'kind' => 'bait',
				'type' => 'Soft plastic',
			)
		);
		$this->gear(
			'Deep Crank',
			array(
				'kind' => 'bait',
				'type' => 'Hard bait',
			)
		);
		$this->gear(
			'Nightcrawlers',
			array(
				'kind' => 'bait',
				'type' => 'Natural bait',
			)
		);
		$this->gear( 'Homemade Dough Bait', array( 'kind' => 'bait' ) );
		$this->gear(
			'Octopus Hook',
			array(
				'kind' => 'tackle',
				'type' => 'Hook',
			)
		);
		$this->gear(
			'Ned Head',
			array(
				'kind' => 'tackle',
				'type' => 'Jig head',
			)
		);
		$this->gear( 'Landing Net', array( 'kind' => 'other' ) );

		$this->assertSame(
			array(
				'## Combos',
				'Combo 4',
				'Rod: Tidecaster Rod',
				'Reel: Seawind 2500 Reel',
				'Main line: 10 lb Braid',
				'Leader: 8 lb Fluorocarbon',
				'## Baits',
				'### Hard bait',
				'Deep Crank',
				'### Natural bait',
				'Nightcrawlers',
				'### Soft plastic',
				'Glow Grub',
				'### Other baits',
				'Homemade Dough Bait',
				'## Terminal tackle',
				'### Hook',
				'Octopus Hook',
				'### Jig head',
				'Ned Head',
				'## Rods',
				'Ice Rod',
				'## Reels',
				'Old Spinning Reel',
				'## Lines',
				'Spare Mono',
				'## Other gear',
				'Landing Net',
			),
			$this->outline( $this->gear_list() )
		);
	}

	public function test_every_item_shows_its_photo_name_note_and_shop_links(): void {
		$this->sign_in_as( 'administrator' );
		$grub = $this->gear(
			'Glow Grub',
			array(
				'kind'       => 'bait',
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
		wp_set_current_user( 0 );

		$list = $this->gear_list();

		$this->assertMatchesRegularExpression( '#<img [^>]*src="[^"]*glow-grub[^"]*"#', $list );
		$this->assertStringContainsString( '<p class="creel-gear-name">Glow Grub</p>', $list );
		$this->assertStringContainsString( '<p>Glows in murky &amp; stained water.</p>', $list );
		$this->assertStringContainsString( '<p>Rig it &lt;weedless&gt;.</p>', $list );
		$this->assertStringContainsString( '>Tackle Shack<', $list );
	}

	public function test_retired_and_unpublished_gear_is_hidden(): void {
		$rod  = $this->gear( 'Tidecaster Rod', array( 'kind' => 'rod' ) );
		$reel = $this->gear(
			'Worn-out Reel',
			array(
				'kind'    => 'reel',
				'retired' => true,
			)
		);
		$this->gear(
			'Combo 4',
			array(
				'kind' => 'combo',
				'rod'  => $rod,
				'reel' => $reel,
			)
		);
		$this->gear(
			'Retired Rod',
			array(
				'kind'    => 'rod',
				'retired' => true,
			)
		);
		wp_update_post(
			array(
				'ID'          => $this->gear( 'Draft Rod', array( 'kind' => 'rod' ) ),
				'post_status' => 'draft',
			)
		);
		wp_trash_post( $this->gear( 'Trashed Rod', array( 'kind' => 'rod' ) ) );

		$this->assertSame( array( '## Combos', 'Combo 4', 'Rod: Tidecaster Rod' ), $this->outline( $this->gear_list() ) );
	}

	public function test_an_affiliate_link_is_labelled_and_sponsored_and_every_shop_link_opens_in_a_new_tab_as_pasted(): void {
		$this->gear(
			'Tidecaster Rod',
			array(
				'kind'       => 'rod',
				'shop_links' => array(
					array(
						'shop'      => 'Amazon',
						'address'   => 'https://www.amazon.com/dp/B0FAKE0001?tag=creel-20&th=1',
						'affiliate' => true,
					),
					array(
						'shop'    => 'Bass Pro Shops',
						'address' => 'https://www.basspro.com/p/tidecaster-rod?Ref=Spring%20Sale',
					),
				),
			)
		);

		$list  = $this->gear_list();
		$links = $this->links( $list );

		$this->assertSame( array( 'https://www.amazon.com/dp/B0FAKE0001?tag=creel-20&th=1', 'https://www.basspro.com/p/tidecaster-rod?Ref=Spring%20Sale' ), array_column( $links, 'href' ), 'Printed exactly as pasted.' );
		$this->assertSame( array( '_blank', '_blank' ), array_column( $links, 'target' ) );
		$this->assertSame( array( array( 'noopener', 'sponsored' ), array( 'noopener' ) ), array_column( $links, 'rel' ), 'Never noreferrer.' );
		$this->assertSame( 2, preg_match_all( '#<span class="screen-reader-text">\s*\(opens in a new tab\)</span></a>#', $list ) );
		$this->assertMatchesRegularExpression( '#<a [^>]*amazon[^>]*>.*?</a>\s*<span class="creel-paid-link">\(paid link\)</span>#s', $list );
		$this->assertSame( 1, substr_count( $list, 'creel-paid-link' ), 'Only an affiliate link is labelled.' );
	}

	public function test_one_disclosure_tops_a_gear_list_that_holds_an_affiliate_link(): void {
		$rod = $this->gear(
			'Tidecaster Rod',
			array(
				'kind'       => 'rod',
				'shop_links' => array(
					array(
						'shop'      => 'Amazon',
						'address'   => 'https://amzn.to/3FakeRod',
						'affiliate' => true,
					),
					array(
						'shop'      => 'Bass Pro Shops',
						'address'   => 'https://www.basspro.com/p/tidecaster-rod',
						'affiliate' => true,
					),
				),
			)
		);
		// The affiliate links are on a combo's part.
		$this->gear(
			'Combo 4',
			array(
				'kind' => 'combo',
				'rod'  => $rod,
			)
		);

		$list = $this->gear_list();
		$this->assertMatchesRegularExpression( '#^<div[^>]*>\s*<p class="creel-gear-disclosure">I earn a commission on purchases made through paid links here\.</p>\s*<section#', $list );
		$this->assertSame( 1, substr_count( $list, 'creel-gear-disclosure' ) );

		$this->assertTrue(
			Gear::update(
				$rod,
				array(
					'shop_links' => array(
						array(
							'shop'    => 'Bass Pro Shops',
							'address' => 'https://www.basspro.com/p/tidecaster-rod',
						),
					),
				)
			)
		);
		$this->assertStringNotContainsString( 'creel-gear-disclosure', $this->gear_list(), 'A list with no affiliate link needs no disclosure.' );
	}

	public function test_the_label_and_the_disclosure_are_the_anglers_own_from_settings(): void {
		update_option(
			'creel_settings',
			array(
				'paid_link_label' => '(affiliate link)',
				'disclosure'      => 'As an Amazon Associate I earn from qualifying purchases.',
			) + (array) get_option( 'creel_settings', array() )
		);
		$this->gear(
			'Glow Grub',
			array(
				'kind'       => 'bait',
				'shop_links' => array(
					array(
						'shop'      => 'Amazon',
						'address'   => 'https://amzn.to/3FakeGrub',
						'affiliate' => true,
					),
				),
			)
		);

		$list = $this->gear_list();

		$this->assertStringContainsString( '<span class="creel-paid-link">(affiliate link)</span>', $list );
		$this->assertStringContainsString( '<p class="creel-gear-disclosure">As an Amazon Associate I earn from qualifying purchases.</p>', $list );
	}

	public function test_feeds_and_the_pages_route_get_the_gear_without_shop_links_and_a_link_to_the_page(): void {
		$this->gear(
			'Tidecaster Rod',
			array(
				'kind'       => 'rod',
				'shop_links' => array(
					array(
						'shop'      => 'Amazon',
						'address'   => 'https://amzn.to/3FakeRod',
						'affiliate' => true,
					),
				),
			)
		);
		$page_id = $this->page_with_gear_list();

		$route = $this->rest( 'GET', "/wp/v2/pages/{$page_id}" );
		$this->assertSame( 200, $route->get_status() );
		// Searched for by its block, the page is in the search feed with its content.
		$feed = $this->request_feed( home_url( '/?s=gear-list&feed=rss2' ) );

		foreach ( array(
			'the pages route' => $route->get_data()['content']['rendered'],
			'a feed'          => $feed,
		) as $output => $content ) {
			$content = html_entity_decode( $content );
			$this->assertStringContainsString( 'Tidecaster Rod', $content, "{$output} lists the gear." );
			$this->assertStringNotContainsString( 'amzn.to', $content, "{$output} holds no shop link." );
			$this->assertStringNotContainsString( '(paid link)', $content, $output );
			$this->assertStringNotContainsString( 'creel-gear-disclosure', $content, $output );
			$this->assertStringContainsString( 'href="' . get_permalink( $page_id ) . '">Where to buy: see the page →', $content, $output );
		}
	}

	public function test_a_gear_list_with_no_gear_prints_nothing_and_shows_editors_what_goes_there(): void {
		$page = $this->request_page( get_permalink( $this->page_with_gear_list() ) );
		$this->assertSame( 200, $page['status'] );
		$this->assertStringNotContainsString( 'wp-block-creel-gear-list', $page['html'] );

		$this->sign_in_as( 'administrator' );
		$preview = $this->rest( 'GET', '/wp/v2/block-renderer/creel/gear-list', array( 'context' => 'edit' ) );
		$this->assertSame( 200, $preview->get_status() );
		$this->assertStringContainsString( 'wp-block-creel-gear-list', $preview->get_data()['rendered'] );
		$this->assertStringContainsString( 'Combos', $preview->get_data()['rendered'] );
	}

	/**
	 * Adds a published gear item to the catalog through the data layer.
	 *
	 * @param string               $name   Its name.
	 * @param array<string, mixed> $fields More of its fields.
	 * @return int The item's ID.
	 */
	private function gear( string $name, array $fields = array() ): int {
		$gear_id = Gear::create( array( 'name' => $name ) + $fields );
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
	 * A page holding the Gear list, as the Gear page does.
	 *
	 * @return int The page's ID.
	 */
	private function page_with_gear_list(): int {
		return self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'My gear',
				'post_content' => '<!-- wp:creel/gear-list /-->',
			)
		);
	}

	/**
	 * The Gear list on a page holding it, as a visitor gets it.
	 *
	 * @return string The list's HTML.
	 */
	private function gear_list(): string {
		$page = $this->request_page( get_permalink( $this->page_with_gear_list() ) );
		$this->assertSame( 200, $page['status'] );

		return $this->section( 'gear-list', $page['html'] );
	}

	/**
	 * What a Gear list shows, in order: its headings (## and ###) and its items' names.
	 *
	 * @param string $html The list's HTML.
	 * @return string[]
	 */
	private function outline( string $html ): array {
		preg_match_all( '#<(h2|h3)[^>]*>(.*?)</\1>|<p class="creel-gear-name">(.*?)</p>#s', $html, $found, PREG_SET_ORDER );

		return array_map(
			static function ( array $heading_or_name ): string {
				$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( html_entity_decode( $heading_or_name[3] ?? $heading_or_name[2] ) ) ) );

				return match ( $heading_or_name[1] ) {
					'h2'    => "## {$text}",
					'h3'    => "### {$text}",
					default => $text,
				};
			},
			$found
		);
	}

	/**
	 * The links in some HTML: their address, target and rel, as a browser reads them.
	 *
	 * @param string $html The HTML.
	 * @return array<int, array{href: string, target: ?string, rel: string[]}>
	 */
	private function links( string $html ): array {
		$links = array();
		$tags  = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag( 'a' ) ) {
			$rel = preg_split( '/\s+/', trim( (string) $tags->get_attribute( 'rel' ) ), -1, PREG_SPLIT_NO_EMPTY );
			sort( $rel );
			$links[] = array(
				'href'   => (string) $tags->get_attribute( 'href' ),
				'target' => $tags->get_attribute( 'target' ),
				'rel'    => $rel,
			);
		}

		return $links;
	}

	/**
	 * The pages holding the Gear list, in any status but the Trash.
	 *
	 * @return WP_Post[]
	 */
	private function gear_pages(): array {
		return array_values(
			array_filter(
				get_posts(
					array(
						'post_type'      => 'page',
						'post_status'    => 'any',
						'posts_per_page' => -1,
					)
				),
				static fn( WP_Post $page ): bool => has_block( 'creel/gear-list', $page )
			)
		);
	}
}
