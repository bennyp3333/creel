<?php
/**
 * Tests for the Catch list's List display.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

/**
 * The List display draws catches as rows in a card, as Gear used draws gear: each row a small
 * square photo, then the catch's title, then its date and location on one line.
 */
final class Catch_List_Rows_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		update_option( 'date_format', 'F j, Y' );
		update_option( 'time_format', 'g:i a' );
		// Photos are added as the angler adds them.
		$this->sign_in_as( 'administrator' );
	}

	public function test_a_row_shows_a_small_photo_then_the_made_title_then_the_date_and_location_on_one_line(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'          => 'Walleye',
				'local_date'       => '2025-06-03',
				'local_time'       => '06:40',
				'location'         => 'Breakwater Light',
				'length_cm'        => 55.88,
				'weight_kg'        => 1.81436948,
				'kept_or_released' => 'kept',
				'bait'             => 'Glow Grub',
			)
		);
		$photo    = $this->add_file_to( $this->catch_photo(), 'dawn-walleye.jpg', $catch_id );

		$row = $this->rows( $this->page_holding( '<!-- wp:creel/catch-list {"source":"chosen","catchIds":[' . $catch_id . '],"display":"list"} /-->' ) )[0];

		$parts = $this->find( $row, './*' );
		$this->assertSame( array( 'creel-catch-row-photo', 'creel-catch-row-text' ), array_map( fn( DOMElement $part ): string => $this->classes( $part )[0], $parts ), 'The photo comes first, then the text.' );
		$this->assertSame( wp_get_attachment_image_url( $photo, 'thumbnail' ), $this->find( $parts[0], './/img' )[0]->getAttribute( 'src' ) );

		$lines = $this->find( $parts[1], './*' );
		$this->assertSame( array( 'creel-catch-row-title', 'creel-catch-row-facts' ), array_map( fn( DOMElement $line ): string => $this->classes( $line )[0], $lines ) );
		$this->assertSame( 'Walleye · 22 in', $this->text_of( $lines[0] ), 'The made title: the species and size.' );
		$links = $this->find( $row, './/a' );
		$this->assertSame( array( $lines[0] ), $links, 'The title is the row\'s one link.' );
		$this->assertSame( get_permalink( $catch_id ), $links[0]->getAttribute( 'href' ) );
		$this->assertSame( 'Jun 3, 2025 · Breakwater Light', $this->text_of( $lines[1] ), 'The date is short, as on the cards.' );
		$this->assertSame( '2025-06-03', $this->find( $lines[1], './time' )[0]->getAttribute( 'datetime' ) );
		foreach ( array( 'Kept', '6:40', '4 lb', 'Glow Grub' ) as $left_off ) {
			$this->assertStringNotContainsString( $left_off, $this->text_of( $row ), 'Kept or Released, the time, the weight and the bait are on the catch\'s page.' );
		}
	}

	public function test_a_given_title_shows_in_place_of_the_made_title(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'title'      => 'Dawn walleye',
				'local_date' => '2026-06-03',
				'length_cm'  => 55.88,
			)
		);

		$row = $this->rows( $this->page_holding( $this->list_of( array( $catch_id ) ) ) )[0];

		$this->assertSame( 'Dawn walleye', $this->text_of( $this->find( $row, './/a' )[0] ) );
	}

	public function test_in_the_editor_a_list_with_nothing_to_show_keeps_the_blocks_colour_on_the_block(): void {
		$document = new DOMDocument();
		$document->loadHTML(
			'<?xml encoding="utf-8"?>' . $this->preview_block(
				'creel/catch-list',
				array(
					'source'  => 'featured',
					'display' => 'list',
					'style'   => array( 'color' => array( 'background' => '#0b3d2e' ) ),
				)
			),
			LIBXML_NOERROR | LIBXML_NOWARNING
		);
		$block = ( new DOMXPath( $document ) )->query( '//body/div' )->item( 0 );

		$this->assertStringContainsString( 'Your featured catches show here.', $block->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
		$this->assertStringContainsString( 'background-color:#0b3d2e', $block->getAttribute( 'style' ), 'With no rows to take it, the block should.' );
	}

	public function test_the_catch_list_offers_tint_outline_and_accent_with_tint_the_default(): void {
		$styles = WP_Block_Styles_Registry::get_instance()->get_registered_styles_for_block( 'creel/catch-list' );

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

	public function test_the_rows_are_one_card_in_the_style_picked_on_the_block(): void {
		$catch_ids = array(
			$this->publish_catch(
				array(
					'species'    => 'Walleye',
					'local_date' => '2026-06-14',
				)
			),
			$this->publish_catch(
				array(
					'species'    => 'Yellow Perch',
					'local_date' => '2026-06-13',
				)
			),
		);

		foreach ( array(
			'tint'    => array(),
			'outline' => array( 'className' => 'is-style-outline' ),
			'accent'  => array( 'className' => 'is-style-accent' ),
		) as $style => $settings ) {
			$block = $this->block( $this->page_holding( $this->list_of( $catch_ids, $settings ) ) );

			$cards = $this->find( $block, 'descendant-or-self::*[' . $this->has_class( 'creel-card' ) . ']' );
			$this->assertCount( 1, $cards, 'The rows should be one card.' );
			$this->assertSame( 'ul', $cards[0]->nodeName, 'The card is the list of rows.' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
			$this->assertContains( "is-style-{$style}", $this->classes( $cards[0] ), "The card should be in the {$style} style." );
			$this->assertCount( 2, $this->find( $cards[0], './li[' . $this->has_class( 'creel-catch-row' ) . ']' ) );
		}
	}

	public function test_wordpress_colour_border_and_padding_go_on_the_card_and_margin_and_type_on_the_block(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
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

		$block = $this->block( $this->page_holding( $this->list_of( array( $catch_id ), $settings ) ) );
		$card  = $this->find( $block, './/*[' . $this->has_class( 'creel-card' ) . ']' )[0];

		foreach ( array( 'background-color:#0b3d2e', 'color:#f5f0e6', 'border-color:#c06030', 'border-width:2px', 'border-radius:4px', 'padding-top:12px' ) as $declaration ) {
			$this->assertStringContainsString( $declaration, $card->getAttribute( 'style' ), 'The card should take it.' );
			$this->assertStringNotContainsString( $declaration, $block->getAttribute( 'style' ), 'It shouldn\'t go round the card too.' );
		}
		$this->assertContains( 'has-background', $this->classes( $card ) );
		foreach ( array( 'margin-top:20px', 'font-size:15px' ) as $declaration ) {
			$this->assertStringContainsString( $declaration, $block->getAttribute( 'style' ), 'The block should take it.' );
		}
		$this->assertNotEmpty( preg_grep( '/^wp-elements-/', $this->classes( $block ) ), 'The link colour should apply too.' );
	}

	public function test_the_catches_page_puts_its_rows_in_a_card_under_the_filters(): void {
		$catch_ids = array(
			$this->publish_catch(
				array(
					'species'    => 'Walleye',
					'local_date' => '2026-06-14',
				)
			),
			$this->publish_catch(
				array(
					'species'    => 'Yellow Perch',
					'local_date' => '2026-06-13',
				)
			),
		);

		$block = $this->block(
			$this->page_holding(
				'<!-- wp:creel/catch-list ' . wp_json_encode(
					array(
						'source'      => 'all',
						'showFilters' => true,
						'display'     => 'list',
						'className'   => 'is-style-accent',
						'style'       => array( 'color' => array( 'background' => '#0b3d2e' ) ),
					)
				) . ' /-->'
			)
		);

		$cards = $this->find( $block, './/*[' . $this->has_class( 'creel-card' ) . ']' );
		$this->assertCount( 1, $cards, 'The rows should be one card.' );
		$this->assertContains( 'is-style-accent', $this->classes( $cards[0] ) );
		$this->assertStringContainsString( 'background-color:#0b3d2e', $cards[0]->getAttribute( 'style' ), 'The card should take the colour, not the filters.' );
		$this->assertStringNotContainsString( 'background-color', $block->getAttribute( 'style' ) );
		$this->assertCount( 0, $this->find( $cards[0], './/form' ), 'The filters sit outside the card.' );
		$rows = $this->find( $cards[0], './li' );
		$this->assertSame( array( 'creel-catch-' . $catch_ids[0], 'creel-catch-' . $catch_ids[1] ), array_map( static fn( DOMElement $row ): string => $row->getAttribute( 'id' ), $rows ), 'Load more goes to a row by its ID.' );
	}

	/**
	 * A Catch list in the List display.
	 *
	 * @param int[]                $catch_ids The catches it lists, chosen.
	 * @param array<string, mixed> $settings  Its other settings.
	 * @return string The block.
	 */
	private function list_of( array $catch_ids, array $settings = array() ): string {
		return '<!-- wp:creel/catch-list ' . wp_json_encode(
			array(
				'source'   => 'chosen',
				'catchIds' => $catch_ids,
				'display'  => 'list',
			) + $settings
		) . ' /-->';
	}

	/**
	 * The List rows on a page, as DOM elements.
	 *
	 * @param string $html The page.
	 * @return array<int, DOMElement> Its rows, in order.
	 */
	private function rows( string $html ): array {
		return $this->find( $this->block( $html ), './/li[' . $this->has_class( 'creel-catch-row' ) . ']' );
	}

	/**
	 * The Catch list block on a page.
	 *
	 * @param string $html The page.
	 * @return DOMElement The block's outer element.
	 */
	private function block( string $html ): DOMElement {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->section( 'catch-list', $html ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$block = ( new DOMXPath( $document ) )->query( '//body/div' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $block );

		return $block;
	}
}
