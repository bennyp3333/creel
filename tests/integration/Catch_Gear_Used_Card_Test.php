<?php
/**
 * Tests for Gear used in the public look: each piece of gear a row in a card.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Gear;

/**
 * Gear used is a card of rows. Each row is a small square photo, or the item's icon when it has
 * none; the part label above the name; the note; then the shop links, each with its paid-link
 * label. A combo's parts are indented under it, folded and closed at first, and the disclosure
 * sits at the card's foot.
 */
final class Catch_Gear_Used_Card_Test extends Journal_Test_Case {

	public function test_each_piece_is_a_row_of_its_photo_or_icon_then_its_part_name_note_and_shop_links(): void {
		$this->sign_in_as( 'administrator' );
		$rod   = $this->gear(
			'Tidecaster Rod',
			'rod',
			array(
				'shop_links' => array(
					array(
						'shop'      => 'Amazon',
						'address'   => 'https://www.amazon.com/dp/B0FAKE0001?tag=creel-20',
						'affiliate' => true,
					),
					array(
						'shop'    => 'Tackle Shack',
						'address' => 'https://www.tackleshack.example/tidecaster',
					),
				),
			)
		);
		$combo = $this->gear(
			'Combo 4',
			'combo',
			array(
				'note'      => 'Rigged for walleye & pike.',
				'rod'       => $rod,
				'reel'      => $this->gear( 'Driftline 2500 Reel', 'reel' ),
				'main_line' => $this->gear( '20 lb Braid', 'line' ),
				'leader'    => $this->gear( '12 lb Fluoro Leader', 'line' ),
			)
		);
		$grub  = $this->gear( 'Glow Grub', 'bait', array( 'note' => "Glows in murky water.\n\nRig it <weedless>." ) );
		$this->assertTrue( Gear::update( $combo, array( 'photo' => $this->photo_of( $combo, 'combo-4' ) ) ) );
		$this->assertTrue( Gear::update( $grub, array( 'photo' => $this->photo_of( $grub, 'glow-grub' ) ) ) );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'combo'      => $combo,
				'bait'       => $grub,
				'tackle'     => array( $this->gear( '1/4 oz Jig Head', 'tackle' ) ),
			)
		);

		$card = $this->card( $this->block( $this->page_as_visitor( $catch_id ) ) );

		$this->assertSame(
			array(
				array( 'photo combo-4', 'Combo', 'Combo 4', 'Rigged for walleye & pike.', array() ),
				array( 'photo glow-grub', 'Bait', 'Glow Grub', 'Glows in murky water. Rig it <weedless>.', array() ),
				array( 'icon tackle', 'Terminal tackle', '1/4 oz Jig Head', '', array() ),
			),
			array_map( fn( DOMElement $item ): array => $this->row( $item ), $this->items( $card ) )
		);
		$this->assertSame(
			array(
				array( 'icon rod', 'Rod', 'Tidecaster Rod', '', array( 'Amazon (paid link)', 'Tackle Shack' ) ),
				array( 'icon reel', 'Reel', 'Driftline 2500 Reel', '', array() ),
				array( 'icon line', 'Main line', '20 lb Braid', '', array() ),
				array( 'icon line', 'Leader', '12 lb Fluoro Leader', '', array() ),
			),
			array_map( fn( DOMElement $item ): array => $this->row( $item ), $this->parts( $this->items( $card )[0] ) ),
			'The combo\'s parts should be rows inside its item, under its own row.'
		);
	}

	public function test_a_combos_parts_fold_under_its_row_closed_at_first_naming_the_parts(): void {
		$combo    = $this->gear(
			'Combo 4',
			'combo',
			array(
				'rod'       => $this->gear( 'Tidecaster Rod', 'rod' ),
				'reel'      => $this->gear( 'Driftline 2500 Reel', 'reel' ),
				'main_line' => $this->gear( '20 lb Braid', 'line' ),
			)
		);
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'combo'      => $combo,
				'bait'       => $this->gear( 'Glow Grub', 'bait' ),
				'tackle'     => array( $this->gear( '1/4 oz Jig Head', 'tackle' ) ),
			)
		);

		$items = $this->items( $this->card( $this->block( $this->page_as_visitor( $catch_id ) ) ) );

		$this->assertSame(
			array( 1, 0, 0 ),
			array_map( fn( DOMElement $item ): int => count( $this->find( $item, './/details' ) ), $items ),
			'Only the combo folds: the bait and terminal tackle are plain rows.'
		);
		$fold = $this->find( $items[0], './details' )[0];
		$this->assertSame( array( 'div', 'details' ), array_map( static fn( DOMElement $child ): string => $child->nodeName, $this->find( $items[0], './*' ) ), 'The combo\'s own row stays, its parts folded under it.' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
		$this->assertFalse( $fold->hasAttribute( 'open' ), 'Its parts should start closed.' );
		$this->assertSame( 'Rod, Reel, Main line', $this->text_of( $this->find( $fold, './summary' )[0] ), 'Closed, it names the parts it holds.' );
		$this->assertCount( 3, $this->parts( $items[0] ) );
	}

	public function test_the_disclosure_sits_at_the_foot_of_the_card(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'bait'       => $this->gear( 'Glow Grub', 'bait', array( 'shop_links' => array( $this->paid_link() ) ) ),
			)
		);

		$card     = $this->card( $this->block( $this->page_as_visitor( $catch_id ) ) );
		$children = $this->find( $card, './*' );

		$this->assertSame( array( 'ul', 'p' ), array_map( static fn( DOMElement $child ): string => $child->nodeName, $children ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
		$this->assertContains( 'creel-gear-disclosure', $this->classes( $children[1] ), 'The disclosure should close the card, under the rows.' );
	}

	public function test_gear_used_offers_tint_outline_and_accent_with_tint_the_default(): void {
		$styles = WP_Block_Styles_Registry::get_instance()->get_registered_styles_for_block( 'creel/gear-used' );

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

	public function test_the_heading_sits_above_the_card_or_heads_it_in_the_accent_style(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'bait'       => $this->gear( 'Glow Grub', 'bait' ),
			)
		);

		foreach ( array(
			'tint'    => array(),
			'outline' => array( 'className' => 'is-style-outline' ),
			'accent'  => array( 'className' => 'is-style-accent' ),
		) as $style => $settings ) {
			$this->customise_catch_layout( '<!-- wp:creel/gear-used ' . ( $settings ? wp_json_encode( $settings ) . ' ' : '' ) . '/-->' );
			$block = $this->block( $this->page_as_visitor( $catch_id ) );
			$card  = $this->card( $block );

			$this->assertContains( "is-style-{$style}", $this->classes( $card ), "The card should be in the {$style} style." );
			$headings = $this->find( $block, './/h2' );
			$this->assertCount( 1, $headings );
			$this->assertSame( 'Gear used', $this->text_of( $headings[0] ) );
			if ( 'accent' === $style ) {
				$this->assertSame( $headings[0], $this->find( $card, './*' )[0], 'In the Accent style, the heading should head the card.' );
				$this->assertContains( 'creel-card-head', $this->classes( $headings[0] ) );
			} else {
				$this->assertSame( array( $headings[0], $card ), $this->find( $block, './*' ), "In the {$style} style, the heading should sit above the card." );
			}
		}
	}

	public function test_wordpress_colour_border_and_padding_go_on_the_card_and_margin_and_type_on_the_block(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'bait'       => $this->gear( 'Glow Grub', 'bait' ),
			)
		);
		$settings = array(
			'className' => 'is-style-outline',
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
				'spacing'    => array(
					'padding' => array( 'top' => '12px' ),
					'margin'  => array( 'top' => '20px' ),
				),
				'typography' => array( 'fontSize' => '15px' ),
			),
		);

		$this->customise_catch_layout( '<!-- wp:creel/gear-used ' . wp_json_encode( $settings ) . ' /-->' );
		$block = $this->block( $this->page_as_visitor( $catch_id ) );
		$card  = $this->card( $block );

		foreach ( array( 'background-color:#0b3d2e', 'color:#f5f0e6', 'border-color:#c06030', 'border-width:2px', 'border-radius:4px', 'padding-top:12px' ) as $declaration ) {
			$this->assertStringContainsString( $declaration, $card->getAttribute( 'style' ), 'The card should take it.' );
			$this->assertStringNotContainsString( $declaration, $block->getAttribute( 'style' ), 'It shouldn\'t go round the heading too.' );
		}
		$this->assertContains( 'has-background', $this->classes( $card ) );
		foreach ( array( 'margin-top:20px', 'font-size:15px' ) as $declaration ) {
			$this->assertStringContainsString( $declaration, $block->getAttribute( 'style' ), 'The block should take it, heading and card alike.' );
		}
		$this->assertNotEmpty( preg_grep( '/^wp-elements-/', $this->classes( $block ) ), 'The link colour should apply too.' );

		$this->customise_catch_layout(
			'<!-- wp:creel/gear-used ' . wp_json_encode(
				array(
					'backgroundColor' => 'contrast',
					'textColor'       => 'base',
					'borderColor'     => 'accent-1',
				)
			) . ' /-->'
		);
		$card = $this->card( $this->block( $this->page_as_visitor( $catch_id ) ) );

		foreach ( array( 'has-contrast-background-color', 'has-background', 'has-base-color', 'has-text-color', 'has-border-color', 'has-accent-1-border-color' ) as $class_name ) {
			$this->assertContains( $class_name, $this->classes( $card ), 'Palette colours should go on the card too.' );
		}
	}

	public function test_editors_see_what_goes_where_in_a_preview_with_no_catch(): void {
		$this->sign_in_as( 'administrator' );

		$card  = $this->card( $this->block( $this->preview_block( 'creel/gear-used' ) ) );
		$items = $this->items( $card );

		$this->assertSame(
			array(
				array( 'icon combo', 'Combo' ),
				array( 'icon bait', 'Bait' ),
				array( 'icon tackle', 'Terminal tackle' ),
			),
			array_map( fn( DOMElement $item ): array => array_slice( $this->row( $item ), 0, 2 ), $items )
		);
		$this->assertSame(
			array(
				array( 'icon rod', 'Rod' ),
				array( 'icon reel', 'Reel' ),
				array( 'icon line', 'Main line' ),
				array( 'icon line', 'Leader' ),
			),
			array_map( fn( DOMElement $item ): array => array_slice( $this->row( $item ), 0, 2 ), $this->parts( $items[0] ) )
		);
	}

	public function test_an_item_with_no_photo_shows_its_kinds_icon_wherever_gear_is_drawn(): void {
		$items = array_map( fn( string $kind ): array => array( 'id' => $this->gear( "A {$kind}", $kind ) ), Gear::KINDS );

		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->section( 'gear-card', $this->page_holding( '<!-- wp:creel/gear-card ' . wp_json_encode( array( 'items' => $items ) ) . ' /-->' ) ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$icons = ( new DOMXPath( $document ) )->query( '//*[' . $this->has_class( 'creel-gear-picture' ) . ']/*' );

		$this->assertSame(
			array_map( static fn( string $kind ): string => "creel-icon-{$kind}", Gear::KINDS ),
			array_map( static fn( DOMElement $icon ): string => preg_match( '/\bcreel-icon-[a-z-]+/', $icon->getAttribute( 'class' ), $name ) ? $name[0] : $icon->nodeName, iterator_to_array( $icons ) ) // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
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
	 * Uploads a made-up photo for a gear item to the Media Library as the signed-in user, as the
	 * gear editor does.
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
	 * The Gear used block on a page.
	 *
	 * @param string $html The page.
	 * @return DOMElement The block's outer element.
	 */
	private function block( string $html ): DOMElement {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->section( 'gear-used', $html ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$block = ( new DOMXPath( $document ) )->query( '//body/div' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $block );

		return $block;
	}

	/**
	 * The card in a Gear used block.
	 *
	 * @param DOMElement $block The block.
	 * @return DOMElement The card.
	 */
	private function card( DOMElement $block ): DOMElement {
		$cards = $this->find( $block, 'descendant-or-self::*[' . $this->has_class( 'creel-card' ) . ']' );
		$this->assertCount( 1, $cards, 'Gear used should be one card.' );

		return $cards[0];
	}

	/**
	 * A combo's parts: the items of the list it folds, as a <details>, under its own row.
	 *
	 * @param DOMElement $combo The combo's item.
	 * @return array<int, DOMElement> The parts, in order.
	 */
	private function parts( DOMElement $combo ): array {
		$folds = $this->find( $combo, './details[summary]' );
		$this->assertCount( 1, $folds, 'A combo\'s parts should fold under its row.' );

		return $this->items( $folds[0] );
	}

	/**
	 * The gear items of a list directly inside an element: a card's items, or a combo's parts' fold.
	 *
	 * @param DOMElement $element The card, or a combo's fold.
	 * @return array<int, DOMElement> The items, in order.
	 */
	private function items( DOMElement $element ): array {
		$lists = $this->find( $element, './ul' );
		$this->assertCount( 1, $lists, 'The items should be one list.' );

		return $this->find( $lists[0], './li[' . $this->has_class( 'creel-gear-item' ) . ']' );
	}

	/**
	 * What an item's own row shows: its picture (its photo's file, or its icon's name), its part
	 * label, its name, its note and its shop links, each with its paid-link label.
	 *
	 * @param DOMElement $item The item.
	 * @return array{0: string, 1: string, 2: string, 3: string, 4: array<int, string>}
	 */
	private function row( DOMElement $item ): array {
		$rows = $this->find( $item, './*[' . $this->has_class( 'creel-gear-row' ) . ']' );
		$this->assertCount( 1, $rows, 'Each item should have its own row.' );
		$row = $rows[0];

		$thumbs = $this->find( $row, './*[' . $this->has_class( 'creel-gear-picture' ) . ']' );
		$this->assertCount( 1, $thumbs, 'The photo or icon should lead the row.' );
		$this->assertSame( $thumbs[0], $this->find( $row, './*' )[0], 'The photo or icon should lead the row.' );
		$photo = $thumbs[0]->getElementsByTagName( 'img' )->item( 0 );
		$icon  = $thumbs[0]->getElementsByTagName( 'svg' )->item( 0 );
		if ( $photo ) {
			$this->assertNull( $icon, 'A photo should show without an icon.' );
			$this->assertMatchesRegularExpression( '#/([a-z0-9-]+)-150x150\.jpg$#', $photo->getAttribute( 'src' ), 'The photo should be cropped square from the centre.' );
			preg_match( '#/([a-z0-9-]+)-150x150\.jpg$#', $photo->getAttribute( 'src' ), $file );
			$picture = 'photo ' . $file[1];
		} else {
			$this->assertNotNull( $icon, 'An item with no photo should show its icon.' );
			$this->assertSame( 'true', $icon->getAttribute( 'aria-hidden' ), 'The icon stands in for a photo, so screen readers skip it.' );
			$picture = preg_match( '/\bcreel-icon-([a-z-]+)/', $icon->getAttribute( 'class' ), $name ) ? 'icon ' . $name[1] : '';
		}

		$names = $this->find( $row, './/*[' . $this->has_class( 'creel-gear-name' ) . ']' );
		$this->assertCount( 1, $names );
		$parts = $this->find( $names[0], './*[' . $this->has_class( 'creel-gear-part' ) . ']' );
		$this->assertLessThanOrEqual( 1, count( $parts ) );
		$part = $parts ? $this->text_of( $parts[0] ) : '';
		if ( $parts ) {
			$this->assertSame( $parts[0], $names[0]->firstChild, 'The part label should come before the name.' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
			$this->assertSame( $part, $this->text_of( $parts[0], false ) . ':', 'Screen readers should hear the label as "Rod:".' );
			$names[0]->removeChild( $parts[0] );
		}

		$notes = $this->find( $row, './/*[' . $this->has_class( 'creel-gear-note' ) . ']' );
		$links = array_map(
			fn( DOMElement $link ): string => $this->text_of( $link, false ),
			$this->find( $row, './/ul[' . $this->has_class( 'creel-shop-links' ) . ']/li' )
		);

		return array( $picture, rtrim( $part, ':' ), $this->text_of( $names[0] ), $notes ? $this->text_of( $notes[0] ) : '', $links );
	}

	/**
	 * An affiliate shop link, as the gear editor saves it.
	 *
	 * @return array{shop: string, address: string, affiliate: bool}
	 */
	private function paid_link(): array {
		return array(
			'shop'      => 'Amazon',
			'address'   => 'https://www.amazon.com/dp/B0FAKE0002?tag=creel-20',
			'affiliate' => true,
		);
	}
}
