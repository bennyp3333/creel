<?php
/**
 * Tests for the Gear used block: a catch's gear on its page, with shop links, labels and the
 * disclosure.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Gear;

/**
 * A catch page shows the gear the fish was caught on: the combo with the parts the catch had under
 * it, then the bait and terminal tackle, each with its shop links. Affiliate links are labelled, and
 * the disclosure sits at the bottom. Gear the angler has since retired still shows.
 */
final class Catch_Gear_Used_Test extends Journal_Test_Case {

	public function test_a_catch_page_shows_its_combo_with_the_catchs_parts_under_it_then_its_bait_and_tackle(): void {
		$combo    = $this->combo_4();
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'combo'      => $combo['combo'],
				'leader'     => $this->gear( '20 lb Fluoro Leader', 'line' ),
				'bait'       => $this->gear( 'Glow Grub', 'bait' ),
				'tackle'     => array( $this->gear( '1/4 oz Jig Head', 'tackle' ), $this->gear( 'Barrel Swivel', 'tackle' ) ),
			)
		);
		// Combo 4 is rigged differently since.
		$this->assertTrue( Gear::update( $combo['combo'], array( 'rod' => $this->gear( 'Finesse Rod', 'rod' ) ) ) );

		$this->assertSame(
			array(
				'## Gear used',
				'Combo: Combo 4',
				'Rod: Tidecaster Rod',
				'Reel: Driftline 2500 Reel',
				'Main line: 20 lb Braid',
				'Leader: 20 lb Fluoro Leader',
				'Bait: Glow Grub',
				'Terminal tackle: 1/4 oz Jig Head',
				'Terminal tackle: Barrel Swivel',
			),
			$this->outline( $this->gear_used( $catch_id ) )
		);
	}

	public function test_parts_with_no_combo_the_public_sees_show_on_their_own(): void {
		$rod      = $this->gear( 'Tidecaster Rod', 'rod' );
		$reel     = $this->gear( 'Driftline 2500 Reel', 'reel' );
		$no_combo = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'rod'        => $rod,
				'reel'       => $reel,
			)
		);
		$draft    = $this->gear(
			'Combo 5',
			'combo',
			array(
				'rod'  => $rod,
				'reel' => $reel,
			)
		);
		wp_update_post(
			array(
				'ID'          => $draft,
				'post_status' => 'draft',
			)
		);
		$draft_combo = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-15',
				'combo'      => $draft,
			)
		);

		$this->assertSame( array( '## Gear used', 'Rod: Tidecaster Rod', 'Reel: Driftline 2500 Reel' ), $this->outline( $this->gear_used( $no_combo ) ) );
		$this->assertSame( array( '## Gear used', 'Rod: Tidecaster Rod', 'Reel: Driftline 2500 Reel' ), $this->outline( $this->gear_used( $draft_combo ) ), 'A combo that isn\'t published is left out, and its parts show on their own.' );
	}

	public function test_retired_gear_still_shows_with_its_links_but_gear_that_isnt_published_doesnt(): void {
		$retired  = $this->gear(
			'Glow Grub',
			'bait',
			array(
				'retired'    => true,
				'shop_links' => array(
					array(
						'shop'    => 'Tackle Shack',
						'address' => 'https://www.tackleshack.example/glow-grub',
					),
				),
			)
		);
		$draft    = $this->gear( 'Draft Jig Head', 'tackle' );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'bait'       => $retired,
				'tackle'     => array( $draft, $this->gear( 'Barrel Swivel', 'tackle' ) ),
			)
		);
		wp_update_post(
			array(
				'ID'          => $draft,
				'post_status' => 'draft',
			)
		);

		$gear_used = $this->gear_used( $catch_id );

		$this->assertSame( array( '## Gear used', 'Bait: Glow Grub', 'Terminal tackle: Barrel Swivel' ), $this->outline( $gear_used ) );
		$this->assertStringContainsString( 'href="https://www.tackleshack.example/glow-grub"', $gear_used );
	}

	public function test_affiliate_links_are_labelled_and_the_disclosure_is_at_the_bottom(): void {
		$rod      = $this->gear(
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
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'combo'      => $this->gear( 'Combo 4', 'combo', array( 'rod' => $rod ) ),
				'bait'       => $this->gear(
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
				),
			)
		);

		$gear_used = $this->gear_used( $catch_id );

		$this->assertMatchesRegularExpression( '#href="https://www\.amazon\.com/dp/B0FAKE0001\?tag=creel-20&amp;th=1" target="_blank" rel="sponsored noopener">(?:(?!</a>).)*<span class="creel-paid-link">\(paid link\)</span>#s', $gear_used, 'The label should be inside the link.' );
		$this->assertSame( 1, substr_count( $gear_used, 'creel-paid-link' ), 'Only an affiliate link is labelled.' );
		$this->assertMatchesRegularExpression( '#</ul>\s*<p class="creel-gear-disclosure">I earn a commission on purchases made through paid links here\.</p>\s*</div>\s*</div>$#', $gear_used, 'The disclosure should close the card.' );

		$this->assertTrue( Gear::update( $rod, array( 'shop_links' => array() ) ) );
		$this->assertStringNotContainsString( 'creel-gear-disclosure', $this->gear_used( $catch_id ), 'Gear with no affiliate link needs no disclosure.' );
	}

	public function test_feeds_and_the_pages_route_get_the_gear_without_shop_links_and_a_link_to_the_catch(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'bait'       => $this->gear(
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
				),
			)
		);
		$page_id  = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Recent catches',
				'post_content' => '<!-- wp:query {"queryId":1,"query":{"postType":"creel_catch","perPage":10,"inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title /--><!-- wp:creel/gear-used /--><!-- /wp:post-template --></div><!-- /wp:query -->',
			)
		);

		$route = $this->rest( 'GET', "/wp/v2/pages/{$page_id}" );
		$this->assertSame( 200, $route->get_status() );
		// Searched for by its block, the page is in the search feed with its content.
		$feed = $this->request_feed( home_url( '/?s=gear-used&feed=rss2' ) );

		foreach ( array(
			'the pages route' => $route->get_data()['content']['rendered'],
			'a feed'          => $feed,
		) as $output => $content ) {
			$content = html_entity_decode( $content );
			$this->assertStringContainsString( 'Glow Grub', $content, "{$output} lists the gear." );
			$this->assertStringNotContainsString( 'amzn.to', $content, "{$output} holds no shop link." );
			$this->assertStringNotContainsString( '(paid link)', $content, $output );
			$this->assertStringNotContainsString( 'creel-gear-disclosure', $content, $output );
			$this->assertMatchesRegularExpression( '#href="' . preg_quote( get_permalink( $catch_id ), '#' ) . '"><svg\b[^>]*>.*?</svg><span>Where to buy: see the catch</span></a>#s', $content, $output );
		}
	}

	public function test_a_catch_with_no_gear_shows_no_gear_used_and_editors_see_what_goes_there(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);

		$page = $this->request_page( get_permalink( $catch_id ) );
		$this->assertSame( 200, $page['status'] );
		$this->assertStringNotContainsString( 'wp-block-creel-gear-used', $page['html'] );

		$this->sign_in_as( 'administrator' );
		$preview = $this->rest( 'GET', '/wp/v2/block-renderer/creel/gear-used', array( 'context' => 'edit' ) );
		$this->assertSame( 200, $preview->get_status() );
		$this->assertStringContainsString( 'wp-block-creel-gear-used', $preview->get_data()['rendered'] );
		$this->assertStringContainsString( 'Gear used', $preview->get_data()['rendered'] );
	}

	/**
	 * A combo of a rod, a reel, a main line and a leader, each in the catalog.
	 *
	 * @return array{combo: int, parts: array<string, int>} The combo and its parts, by part.
	 */
	private function combo_4(): array {
		$parts = array(
			'rod'       => $this->gear( 'Tidecaster Rod', 'rod' ),
			'reel'      => $this->gear( 'Driftline 2500 Reel', 'reel' ),
			'main_line' => $this->gear( '20 lb Braid', 'line' ),
			'leader'    => $this->gear( '12 lb Fluoro Leader', 'line' ),
		);

		return array(
			'combo' => $this->gear( 'Combo 4', 'combo', $parts ),
			'parts' => $parts,
		);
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
	 * The Gear used block on a catch's page, as a visitor gets it.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return string The block's HTML.
	 */
	private function gear_used( int $catch_id ): string {
		$page = $this->request_page( get_permalink( $catch_id ) );
		$this->assertSame( 200, $page['status'] );

		return $this->section( 'gear-used', $page['html'] );
	}

	/**
	 * What a gear block shows, in order: its headings (##) and its items' names, each after its
	 * label.
	 *
	 * @param string $html The block's HTML.
	 * @return string[]
	 */
	private function outline( string $html ): array {
		preg_match_all( '#<h2[^>]*>(.*?)</h2>|<p class="creel-gear-name">(.*?)</p>#s', $html, $found, PREG_SET_ORDER );

		return array_map(
			static function ( array $heading_or_name ): string {
				$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( html_entity_decode( $heading_or_name[2] ?? $heading_or_name[1] ) ) ) );

				return isset( $heading_or_name[2] ) ? $text : "## {$text}";
			},
			$found
		);
	}
}
