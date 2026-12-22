<?php
/**
 * Tests for shop links as chips, wherever creel's gear blocks print them.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Gear;

/**
 * Shop links are chips (decided in #178) in Gear used, the Gear card and the Gear page. Each chip
 * is the link: the price tag icon, then the shop's name, an affiliate link's label inside it after
 * the name, small and muted. The chips sit in the gear block's cards, so they take the card style
 * picked on the block (blocks/look.css draws each style).
 */
final class Gear_Shop_Chips_Test extends Journal_Test_Case {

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
				$chip = $links[0];
				$this->assertSame( 'a', $chip->nodeName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
				$this->assertContains( 'creel-chip', $this->classes( $chip ), 'The link should be a chip.' );

				$icons = $this->find( $chip, './*[local-name()="svg"]' );
				$this->assertCount( 1, $icons, 'The chip should hold one icon.' );
				$this->assertSame( $icons[0], $this->find( $chip, './*' )[0], 'The icon should lead the chip.' );
				$this->assertSame( 'true', $icons[0]->getAttribute( 'aria-hidden' ), 'The shop\'s name says where it goes, so screen readers skip the icon.' );

				$labels = $this->find( $chip, './/*[' . $this->has_class( 'creel-paid-link' ) . ']' );
				$this->assertLessThanOrEqual( 1, count( $labels ) );
				$shows = $this->text_of( $chip, false );
				if ( $labels ) {
					$this->assertStringEndsWith( ' ' . $this->text_of( $labels[0] ), $shows, 'The label should follow the shop\'s name.' );
				}

				$cards = $this->find( $chip, 'ancestor::*[' . $this->has_class( 'creel-card' ) . '][1]' );
				$this->assertCount( 1, $cards, 'The chip should sit in one of the block\'s cards.' );

				return array(
					'icon'   => preg_match( '/\bcreel-icon-([a-z-]+)/', $icons[0]->getAttribute( 'class' ), $name ) ? $name[1] : '',
					'shows'  => $shows,
					'label'  => $labels ? $this->text_of( $labels[0] ) : '',
					'reads'  => $this->text_of( $chip ),
					'href'   => $chip->getAttribute( 'href' ),
					'within' => preg_match( '/(?:^|\s)is-style-([a-z]+)/', $cards[0]->getAttribute( 'class' ), $style ) ? $style[1] : '',
				);
			},
			$items
		);
	}
}
