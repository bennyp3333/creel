<?php
/**
 * Tests for shop links as chips, wherever creel's gear blocks print them, and Where to buy where
 * they don't.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Gear;

/**
 * Shop links are chips (decided in #178) in Gear used, the Gear card and the Gear page. Each chip
 * is the link: the price tag icon, then the shop's name, an affiliate link's label inside it after
 * the name, small and muted. The chips sit in the gear block's cards, so they take the card style
 * picked on the block (blocks/look.css draws each style). Where a gear block can't print them, one
 * Where to buy chip (decided in #182) stands in their place, in the block's card style too.
 */
final class Gear_Shop_Chips_Test extends Journal_Test_Case {

	use Chip_Reading;

	/**
	 * Each gear block, by its name without creel/.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function gear_blocks(): array {
		return array(
			'Gear used'     => array( 'gear-used' ),
			'the Gear card' => array( 'gear-card' ),
			'the Gear page' => array( 'gear-list' ),
		);
	}

	/**
	 * In every gear block, so a chip's label never parts from its link.
	 *
	 * @dataProvider gear_blocks
	 *
	 * @param string $block The gear block, by its name without creel/.
	 */
	public function test_each_shop_link_is_a_chip_with_the_price_tag_and_an_affiliate_links_label_inside( string $block ): void {
		$this->assertSame(
			array(
				array(
					'icon'   => 'price-tag',
					'shows'  => 'Amazon (paid link)',
					'label'  => '(paid link)',
					'reads'  => 'Amazon (paid link) (opens in a new tab)',
					'href'   => 'https://www.amazon.com/dp/B0FAKE0001?tag=creel-20',
					'within' => 'tint',
				),
				array(
					'icon'   => 'price-tag',
					'shows'  => 'Tackle Shack',
					'label'  => '',
					'reads'  => 'Tackle Shack (opens in a new tab)',
					'href'   => 'https://www.tackleshack.example/glow-grub',
					'within' => 'tint',
				),
			),
			$this->chips( $this->block_with_the_bait( $block, $this->bait() ) )
		);
	}

	/**
	 * Each chip sits in one of the block's cards, which has the card style picked on the block.
	 *
	 * @dataProvider gear_blocks
	 *
	 * @param string $block The gear block, by its name without creel/.
	 */
	public function test_the_chips_take_the_card_style_picked_on_their_gear_block( string $block ): void {
		$bait = $this->bait();

		foreach ( array( 'outline', 'accent', 'tint' ) as $style ) {
			$this->assertSame(
				array( $style, $style ),
				array_column( $this->chips( $this->block_with_the_bait( $block, $bait, "is-style-{$style}" ) ), 'within' ),
				"In the {$style} style."
			);
		}
	}

	/**
	 * Where a gear block may not print shop links, as in a feed or a REST answer, one chip stands
	 * in their place (decided in #182): the price tag, then where to find them, with no arrow.
	 *
	 * @dataProvider gear_blocks
	 *
	 * @param string $block The gear block, by its name without creel/.
	 */
	public function test_where_it_cant_print_shop_links_a_gear_block_has_one_where_to_buy_chip_with_the_price_tag( string $block ): void {
		list( $html, $holder_id ) = $this->rest_block_with_the_bait( $block, $this->bait() );
		$chip                     = $this->where_to_buy( $html );
		unset( $chip['within'] );

		$this->assertSame(
			array(
				'icon'  => 'price-tag',
				'reads' => array(
					'gear-used' => 'Where to buy: see the catch',
					'gear-card' => 'Where to buy: see the post',
					'gear-list' => 'Where to buy: see the page',
				)[ $block ],
				'href'  => get_permalink( $holder_id ),
			),
			$chip
		);
	}

	/**
	 * The Where to buy chip is in the block's card, or on the Gear card and the Gear page under
	 * their cards, so it takes the card style picked on the block.
	 *
	 * @dataProvider gear_blocks
	 *
	 * @param string $block The gear block, by its name without creel/.
	 */
	public function test_the_where_to_buy_chip_takes_the_card_style_picked_on_its_gear_block( string $block ): void {
		$bait = $this->bait();

		foreach ( array( 'outline', 'accent', 'tint' ) as $style ) {
			$this->assertSame( $style, $this->where_to_buy( $this->rest_block_with_the_bait( $block, $bait, "is-style-{$style}" )[0] )['within'], "In the {$style} style." );
		}
	}

	public function test_the_label_inside_an_affiliate_links_chip_is_the_one_set_in_settings(): void {
		update_option( 'creel_settings', array( 'paid_link_label' => '(affiliate link)' ) + (array) get_option( 'creel_settings', array() ) );

		$this->assertSame(
			array( 'Amazon (affiliate link)', 'Tackle Shack' ),
			array_column( $this->chips( $this->block_with_the_bait( 'gear-card', $this->bait() ) ), 'shows' )
		);
	}

	/**
	 * A gear block showing a bait, as a visitor gets it: Gear used on a published catch made with
	 * it, a Gear card holding it, or the Gear page.
	 *
	 * @param string $block      The gear block, by its name without creel/.
	 * @param int    $bait       The bait's ID.
	 * @param string $class_name The block's className, such as is-style-outline, or '' for none.
	 * @return string The block's HTML.
	 */
	private function block_with_the_bait( string $block, int $bait, string $class_name = '' ): string {
		$settings = '' === $class_name ? array() : array( 'className' => $class_name );
		if ( 'gear-card' === $block ) {
			$settings = array( 'items' => array( array( 'id' => $bait ) ) ) + $settings;
		}
		$markup = '<!-- wp:creel/' . $block . ' ' . ( $settings ? wp_json_encode( $settings ) . ' ' : '' ) . '/-->';

		if ( 'gear-used' !== $block ) {
			return $this->section( $block, $this->page_holding( $markup ) );
		}

		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'bait'       => $bait,
			)
		);
		$this->customise_catch_layout( $markup );

		return $this->section( $block, $this->page_as_visitor( $catch_id ) );
	}

	/**
	 * A gear block showing a bait, as WordPress's pages route answers with it, where creel prints
	 * no shop links: a Gear card or the Gear list on a page, or Gear used in a page's list of
	 * catches.
	 *
	 * @param string $block      The gear block, by its name without creel/.
	 * @param int    $bait       The bait's ID.
	 * @param string $class_name The block's className, such as is-style-outline, or '' for none.
	 * @return array{0: string, 1: int} The block's HTML, and the record holding the shop links:
	 *                                  the catch, or the page.
	 */
	private function rest_block_with_the_bait( string $block, int $bait, string $class_name = '' ): array {
		$settings = '' === $class_name ? array() : array( 'className' => $class_name );
		if ( 'gear-card' === $block ) {
			$settings = array( 'items' => array( array( 'id' => $bait ) ) ) + $settings;
		}
		$markup    = '<!-- wp:creel/' . $block . ' ' . ( $settings ? wp_json_encode( $settings ) . ' ' : '' ) . '/-->';
		$holder_id = 0;
		if ( 'gear-used' === $block ) {
			$holder_id = $this->publish_catch(
				array(
					'species'    => 'Walleye',
					'local_date' => '2026-06-14',
					'bait'       => $bait,
				)
			);
			$markup    = '<!-- wp:query {"queryId":1,"query":{"postType":"creel_catch","perPage":1,"inherit":false}} --><div class="wp-block-query"><!-- wp:post-template -->' . $markup . '<!-- /wp:post-template --></div><!-- /wp:query -->';
		}
		$page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => $markup,
			)
		);
		wp_set_current_user( 0 );

		$route = $this->rest( 'GET', "/wp/v2/pages/{$page_id}" );
		$this->assertSame( 200, $route->get_status() );

		return array( $this->section( $block, $route->get_data()['content']['rendered'] ), $holder_id ? $holder_id : $page_id );
	}

	/**
	 * A gear block's Where to buy, where it prints no shop links: one chip (see
	 * Chip_Reading::read_chip()).
	 *
	 * @param string $html The block's HTML.
	 * @return array{icon: string, reads: string, href: string, within: string}
	 */
	private function where_to_buy( string $html ): array {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		$block = ( new DOMXPath( $document ) )->query( '//body/div' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $block );
		$this->assertSame( array(), $this->find( $block, './/*[' . $this->has_class( 'creel-shop-links' ) . ']' ), 'The block prints no shop links here.' );

		$places = $this->find( $block, './/*[' . $this->has_class( 'creel-gear-where-to-buy' ) . ']' );
		$this->assertCount( 1, $places, 'The block should say where to buy its gear once.' );
		$chips = $this->find( $places[0], './*' );
		$this->assertCount( 1, $chips, 'It should be one chip.' );
		$chip = $this->read_chip( $chips[0] );
		$this->assertSame( $chip['reads'], $chip['shows'], 'It shows what screen readers hear.' );
		unset( $chip['shows'] );

		return $chip;
	}

	/**
	 * A published bait with two shop links: an affiliate one, then a plain one.
	 *
	 * @return int The bait's ID.
	 */
	private function bait(): int {
		$gear_id = Gear::create(
			array(
				'name'       => 'Glow Grub',
				'kind'       => 'bait',
				'shop_links' => array(
					array(
						'shop'      => 'Amazon',
						'address'   => 'https://www.amazon.com/dp/B0FAKE0001?tag=creel-20',
						'affiliate' => true,
					),
					array(
						'shop'    => 'Tackle Shack',
						'address' => 'https://www.tackleshack.example/glow-grub',
					),
				),
			)
		);
		$this->assertIsInt( $gear_id );

		return $gear_id;
	}

	/**
	 * The shop links in a block, as chips: each one's icon, what it shows, its label, what screen
	 * readers hear, its address, and the card style of the card it's in.
	 *
	 * @param string $html The block's HTML.
	 * @return array<int, array{icon: string, shows: string, label: string, reads: string, href: string, within: string}>
	 */
	private function chips( string $html ): array {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		$block = ( new DOMXPath( $document ) )->query( '//body/div' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $block );

		$items = $this->find( $block, './/ul[' . $this->has_class( 'creel-shop-links' ) . ']/li' );
		$this->assertNotEmpty( $items, 'The block should print shop links.' );

		return array_map(
			function ( DOMElement $item ): array {
				$links = $this->find( $item, './*' );
				$this->assertCount( 1, $links, 'The chip should be the item\'s one child, its label inside it.' );
				$chip = $this->read_chip( $links[0] );

				$labels = $this->find( $links[0], './/*[' . $this->has_class( 'creel-paid-link' ) . ']' );
				$this->assertLessThanOrEqual( 1, count( $labels ) );
				if ( $labels ) {
					$this->assertStringEndsWith( ' ' . $this->text_of( $labels[0] ), $chip['shows'], 'The label should follow the shop\'s name.' );
				}

				$cards = $this->find( $links[0], 'ancestor::*[' . $this->has_class( 'creel-card' ) . '][1]' );
				$this->assertCount( 1, $cards, 'The chip should sit in one of the block\'s cards.' );

				return array(
					'icon'   => $chip['icon'],
					'shows'  => $chip['shows'],
					'label'  => $labels ? $this->text_of( $labels[0] ) : '',
					'reads'  => $chip['reads'],
					'href'   => $chip['href'],
					'within' => $chip['within'],
				);
			},
			$items
		);
	}
}
