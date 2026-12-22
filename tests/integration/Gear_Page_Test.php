<?php
/**
 * Tests for the Gear page: the Gear list block, its shop links, labels and disclosure.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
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
		$this->assertSame( array( 'align' => 'wide' ), parse_blocks( $pages[0]->post_content )[0]['attrs'], 'Its Gear list starts Wide.' );

		do_action( 'activate_' . plugin_basename( CREEL_FILE ), false );
		$this->assertCount( 1, $this->gear_pages(), 'Activating again makes no second page.' );

		wp_delete_post( $pages[0]->ID, true );
		do_action( 'activate_' . plugin_basename( CREEL_FILE ), false );
		$this->assertCount( 0, $this->gear_pages(), 'A Gear page the angler deleted stays deleted.' );
	}

	public function test_the_gear_list_shows_combos_then_baits_and_tackle_in_compartments_then_whats_also_in_the_bag(): void {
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
		$this->gear( 'Bass Combo', array( 'kind' => 'combo' ) );
		// A retired combo isn't active, so its parts are listed on their own.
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
		$this->gear( 'Chest Waders', array( 'kind' => 'other' ) );
		$this->gear( 'Bait Rod', array( 'kind' => 'rod' ) );

		// Baits and terminal tackle have under six pieces each, so each is one compartment, named
		// for the kind, with each piece's type above its name; and the two sit side by side, with no
		// heading.
		$this->assertSame(
			array(
				'## Combos',
				'Bass Combo',
				'Combo 4',
				'Rod: Tidecaster Rod',
				'Reel: Seawind 2500 Reel',
				'Main line: 10 lb Braid',
				'Leader: 8 lb Fluorocarbon',
				'[Baits]',
				'Hard bait: Deep Crank',
				'Soft plastic: Glow Grub',
				'Homemade Dough Bait',
				'Natural bait: Nightcrawlers',
				'[Terminal tackle]',
				'Jig head: Ned Head',
				'Hook: Octopus Hook',
				'## Also in the bag',
				'Rod: Bait Rod',
				'Rod: Ice Rod',
				'Reel: Old Spinning Reel',
				'Line: Spare Mono',
				'Chest Waders',
				'Landing Net',
			),
			$this->outline( $this->gear_list() )
		);
	}

	public function test_a_kind_of_six_pieces_or_more_has_a_compartment_per_type_with_untyped_pieces_last(): void {
		foreach ( array(
			'Glow Grub'           => 'Soft plastic',
			'Paddle Tail'         => 'Soft plastic',
			'Deep Crank'          => 'Hard bait',
			'Nightcrawlers'       => 'Natural bait',
			'Homemade Dough Bait' => '',
			'Bread Ball'          => '',
		) as $name => $type ) {
			$this->gear( $name, array( 'kind' => 'bait' ) + ( '' === $type ? array() : array( 'type' => $type ) ) );
		}
		$this->gear(
			'Ned Head',
			array(
				'kind' => 'tackle',
				'type' => 'Jig head',
			)
		);

		// Not every kind is one compartment, so each kind has its heading.
		$this->assertSame(
			array(
				'## Baits',
				'[Hard bait]',
				'Deep Crank',
				'[Natural bait]',
				'Nightcrawlers',
				'[Soft plastic]',
				'Glow Grub',
				'Paddle Tail',
				'[Other baits]',
				'Bread Ball',
				'Homemade Dough Bait',
				'## Terminal tackle',
				'[Terminal tackle]',
				'Jig head: Ned Head',
			),
			$this->outline( $this->gear_list() )
		);
	}

	public function test_a_kind_with_no_types_or_one_is_one_compartment_however_many_pieces_it_has(): void {
		foreach ( array( 'Ball Sinker', 'Barrel Swivel', 'Circle Hook', 'Egg Sinker', 'Octopus Hook', 'Snap' ) as $name ) {
			$this->gear( $name, array( 'kind' => 'tackle' ) );
		}
		// Splitting six soft plastics by type would make one compartment all the same, but named
		// for the type, under no heading: so it's named for the kind.
		foreach ( array( 'Glow Grub', 'Paddle Tail', 'Ned Worm', 'Stick Bait', 'Tube', 'Curly Tail' ) as $name ) {
			$this->gear(
				$name,
				array(
					'kind' => 'bait',
					'type' => 'Soft plastic',
				)
			);
		}

		$this->assertSame(
			array(
				'[Baits]',
				'Soft plastic: Curly Tail',
				'Soft plastic: Glow Grub',
				'Soft plastic: Ned Worm',
				'Soft plastic: Paddle Tail',
				'Soft plastic: Stick Bait',
				'Soft plastic: Tube',
				'[Terminal tackle]',
				'Ball Sinker',
				'Barrel Swivel',
				'Circle Hook',
				'Egg Sinker',
				'Octopus Hook',
				'Snap',
			),
			$this->outline( $this->gear_list() )
		);
	}

	public function test_folded_a_compartment_shows_up_to_three_photos_and_a_combo_its_photo_and_name(): void {
		$this->sign_in_as( 'administrator' );
		$combo = $this->gear( 'Combo 4', array( 'kind' => 'combo' ) );
		$this->assertTrue( Gear::update( $combo, array( 'photo' => $this->photo_of( $combo, 'combo-four' ) ) ) );
		foreach ( array( 'Curly Tail', 'Glow Grub', 'Ned Worm', 'Paddle Tail' ) as $name ) {
			$bait = $this->gear( $name, array( 'kind' => 'bait' ) );
			$this->assertTrue( Gear::update( $bait, array( 'photo' => $this->photo_of( $bait, sanitize_title( $name ) ) ) ) );
		}
		$this->gear( 'Bread Ball', array( 'kind' => 'bait' ) );
		wp_set_current_user( 0 );

		$summaries = array();
		$tags      = new WP_HTML_Tag_Processor( $this->gear_list() );
		$in        = null;
		while ( $tags->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			if ( 'SUMMARY' === $tags->get_tag() ) {
				$in = $tags->is_tag_closer() ? null : count( $summaries );
				if ( null !== $in ) {
					$summaries[ $in ] = array();
				}
			} elseif ( null !== $in && 'IMG' === $tags->get_tag() ) {
				$summaries[ $in ][] = array( basename( (string) $tags->get_attribute( 'src' ) ), $tags->get_attribute( 'alt' ) );
			}
		}

		// The combo's photo, then the first three photos of the baits, A to Z: decorative, as the
		// rows name each piece.
		$this->assertCount( 2, $summaries );
		$this->assertMatchesRegularExpression( '/^combo-four/', $summaries[0][0][0] );
		$this->assertSame( array( '', '', '' ), array_column( $summaries[1], 1 ) );
		$this->assertSame( array( 'curly-tail', 'glow-grub', 'ned-worm' ), array_map( static fn( array $image ): string => preg_replace( '/-\d+x\d+\.jpg$|\.jpg$/', '', $image[0] ), $summaries[1] ) );
	}

	public function test_combos_baits_and_terminal_tackle_show_their_published_catches_and_baits_and_tackle_go_by_them(): void {
		$rod    = $this->gear( 'Tidecaster Rod', array( 'kind' => 'rod' ) );
		$combo  = $this->gear(
			'Combo 4',
			array(
				'kind' => 'combo',
				'rod'  => $rod,
			)
		);
		$grub   = $this->gear( 'Glow Grub', array( 'kind' => 'bait' ) );
		$crank  = $this->gear( 'Deep Crank', array( 'kind' => 'bait' ) );
		$bread  = $this->gear( 'Bread Ball', array( 'kind' => 'bait' ) );
		$worms  = $this->gear( 'Nightcrawlers', array( 'kind' => 'bait' ) );
		$jig    = $this->gear( 'Ned Head', array( 'kind' => 'tackle' ) );
		$hook   = $this->gear( 'Octopus Hook', array( 'kind' => 'tackle' ) );
		$spare  = $this->gear( 'Ice Rod', array( 'kind' => 'rod' ) );
		$caught = static fn( array $gear ): array => array(
			'species'    => 'Walleye',
			'local_date' => '2026-06-14',
		) + $gear;
		foreach ( array(
			array(
				'combo'  => $combo,
				'bait'   => $grub,
				'tackle' => array( $jig, $hook ),
			),
			array(
				'combo'  => $combo,
				'bait'   => $grub,
				'tackle' => array( $jig ),
			),
			array(
				'combo' => $combo,
				'bait'  => $grub,
			),
			array( 'bait' => $crank ),
			array(
				'bait' => $bread,
				'rod'  => $spare,
			),
		) as $gear ) {
			$this->publish_catch( $caught( $gear ) );
		}
		// Catches that aren't published don't count: a draft, and a catch in the Trash.
		$this->assertIsInt(
			Catches::create(
				$caught(
					array(
						'combo'  => $combo,
						'bait'   => $worms,
						'tackle' => array( $hook ),
					)
				)
			)
		);
		wp_trash_post( $this->publish_catch( $caught( array( 'bait' => $worms ) ) ) );

		$list = $this->gear_list();

		$this->assertSame(
			array(
				'Combo 4'             => '3 catches',
				'Rod: Tidecaster Rod' => '',
				'Glow Grub'           => '3 catches',
				'Bread Ball'          => '1 catch',
				'Deep Crank'          => '1 catch',
				'Nightcrawlers'       => '',
				'Ned Head'            => '2 catches',
				'Octopus Hook'        => '1 catch',
				'Rod: Ice Rod'        => '',
			),
			$this->catch_counts( $list ),
			'Rods, reels and lines never show one, nor does a piece with no published catches.'
		);
		$this->assertSame( 6, substr_count( $list, '<p class="creel-gear-catches"><svg class="creel-icon creel-icon-fish' ), 'Each count has the fish icon.' );
		$this->assertDoesNotMatchRegularExpression( '#<a [^>]*>[^<]*catch#', $list, 'A count is plain text, not a link.' );
	}

	public function test_every_catch_count_comes_from_one_query_however_much_gear_there_is(): void {
		foreach ( array( 'Glow Grub', 'Deep Crank', 'Bread Ball' ) as $bait ) {
			$this->publish_catch(
				array(
					'species'    => 'Walleye',
					'local_date' => '2026-06-14',
					'combo'      => $this->gear( "{$bait} Combo", array( 'kind' => 'combo' ) ),
					'bait'       => $this->gear( $bait, array( 'kind' => 'bait' ) ),
					'tackle'     => array( $this->gear( "{$bait} Hook", array( 'kind' => 'tackle' ) ) ),
				)
			);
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
		$list = $this->gear_list();
		remove_filter( 'query', $watch );

		$this->assertSame( 9, substr_count( $list, '1 catch<' ), 'Every combo, bait and piece of tackle has its count.' );
		$this->assertCount( 1, $asked );
	}

	public function test_the_show_catch_counts_toggle_is_on_by_default_and_turns_them_off(): void {
		$this->sign_in_as( 'administrator' );
		$block_type = $this->rest( 'GET', '/wp/v2/block-types/creel/gear-list' );
		$this->assertSame( 200, $block_type->get_status() );
		$toggle = $block_type->get_data()['attributes']['showCatchCounts'] ?? array();
		$this->assertSame( 'boolean', $toggle['type'] ?? null );
		$this->assertTrue( $toggle['default'] ?? null );
		$this->assertSame( 'Show catch counts', $toggle['label'] ?? null );
		$this->assertTrue( $toggle['autoGenerateControl'] ?? null, 'The editor\'s sidebar shows it.' );
		wp_set_current_user( 0 );

		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'bait'       => $this->gear( 'Glow Grub', array( 'kind' => 'bait' ) ),
			)
		);
		$this->assertSame( array( 'Glow Grub' => '1 catch' ), $this->catch_counts( $this->gear_list() ) );
		$this->assertSame( array( 'Glow Grub' => '' ), $this->catch_counts( $this->gear_list( array( 'showCatchCounts' => false ) ) ) );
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
		$this->assertMatchesRegularExpression( '#<a [^>]*amazon[^>]*>(?:(?!</a>).)*<span class="creel-paid-link">\(paid link\)</span>#s', $list, 'The label should be inside the link.' );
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
			$this->assertMatchesRegularExpression( '#href="' . preg_quote( get_permalink( $page_id ), '#' ) . '"><svg\b[^>]*>.*?</svg><span>Where to buy: see the page</span></a>#s', $content, $output );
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
		$this->assertStringContainsString( 'Also in the bag', $preview->get_data()['rendered'] );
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
	 * @param array<string, mixed> $settings The list's settings, or none for its defaults.
	 * @return int The page's ID.
	 */
	private function page_with_gear_list( array $settings = array() ): int {
		return self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'My gear',
				'post_content' => '<!-- wp:creel/gear-list ' . ( $settings ? wp_json_encode( $settings ) . ' ' : '' ) . '/-->',
			)
		);
	}

	/**
	 * The Gear list on a page holding it, as a visitor gets it.
	 *
	 * @param array<string, mixed> $settings The list's settings, or none for its defaults.
	 * @return string The list's HTML.
	 */
	private function gear_list( array $settings = array() ): string {
		$page = $this->request_page( get_permalink( $this->page_with_gear_list( $settings ) ) );
		$this->assertSame( 200, $page['status'] );

		return $this->section( 'gear-list', $page['html'] );
	}

	/**
	 * What a Gear list shows, in order: its headings (##), its compartments' names ([…]) and its
	 * items' names, each after what it is when that's shown above it (Rod: …).
	 *
	 * @param string $html The list's HTML.
	 * @return string[]
	 */
	private function outline( string $html ): array {
		preg_match_all( '#<h2[^>]*>(?<heading>.*?)</h2>|<span class="creel-gear-compartment-name">(?<compartment>.*?)</span>|<p class="creel-gear-name">(?<name>.*?)</p>#s', $html, $found, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL );

		return array_map(
			static function ( array $shown ): string {
				$text = static fn( string $html ): string => trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( html_entity_decode( $html ) ) ) );

				return match ( true ) {
					null !== $shown['heading']     => '## ' . $text( $shown['heading'] ),
					null !== $shown['compartment'] => '[' . $text( $shown['compartment'] ) . ']',
					default                        => $text( $shown['name'] ),
				};
			},
			$found
		);
	}

	/**
	 * Each item's catch count, as a Gear list shows it under the item's name.
	 *
	 * @param string $html The list's HTML.
	 * @return array<string, string> Each count's text, such as "3 catches", or '' for none, by the
	 *                               item's name, after what it is when that's shown (Rod: …).
	 */
	private function catch_counts( string $html ): array {
		preg_match_all( '#<p class="creel-gear-name">(?<name>.*?)</p>(?:<p class="creel-gear-catches">(?<count>.*?)</p>)?#s', $html, $found, PREG_SET_ORDER );
		$text = static fn( string $html ): string => trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( html_entity_decode( $html ) ) ) );

		return array_combine(
			array_map( static fn( array $item ): string => $text( $item['name'] ), $found ),
			array_map( static fn( array $item ): string => $text( $item['count'] ?? '' ), $found )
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
