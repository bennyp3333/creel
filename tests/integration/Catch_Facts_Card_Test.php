<?php
/**
 * Tests for Catch facts as the public look draws it: one card headed by the species, then rows of
 * icon, label and value, in the card style picked on the block.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

/**
 * A catch page's Catch facts is a card: a valid description list, each icon inside its term.
 */
final class Catch_Facts_Card_Test extends Journal_Test_Case {

	public function test_catch_facts_is_a_card_headed_by_the_species_then_rows_of_icon_label_and_value(): void {
		update_option( 'date_format', 'F j, Y' );
		update_option( 'time_format', 'g:i a' );
		$catch_id = $this->publish_catch(
			array(
				'species'          => 'Rainbow Trout',
				'length_cm'        => 55.88,
				'weight_kg'        => 2.0865,
				'kept_or_released' => 'released',
				'local_date'       => '2026-10-12',
				'local_time'       => '07:42',
				'location'         => 'Upper River',
			)
		);

		$card = $this->card( $this->page_as_visitor( $catch_id ) );

		$this->assertContains( 'creel-card', $this->classes( $card ) );
		$groups = $this->groups( $card );
		$this->assertSame(
			array(
				// The only rainbow trout is its species' personal best.
				array( 'fish', 'Species', 'Rainbow Trout Personal best' ),
				array( 'ruler', 'Length', '22 in' ),
				array( 'weight', 'Weight', '4 lb 10 oz' ),
				array( 'released', 'Kept or released', 'Released' ),
				array( 'calendar', 'Date', 'October 12, 2026' ),
				array( 'clock', 'Time', '7:42 am' ),
				array( 'pin', 'Location', 'Upper River' ),
			),
			array_map( fn( DOMElement $group ): array => $this->fact( $group ), $groups )
		);
		$this->assertContains( 'creel-card-head', $this->classes( $groups[0] ), 'The species should head the card.' );
		$this->assertSame( 'Rainbow Trout', trim( $groups[0]->getElementsByTagName( 'a' )->item( 0 )->textContent ), 'The species should link to its page.' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
	}

	public function test_a_kept_catch_shows_the_kept_icon(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'          => 'Yellow Perch',
				'kept_or_released' => 'kept',
				'local_date'       => '2026-10-12',
			)
		);

		$facts = array_map( fn( DOMElement $group ): array => $this->fact( $group ), $this->groups( $this->card( $this->page_as_visitor( $catch_id ) ) ) );

		$this->assertContains( array( 'kept', 'Kept or released', 'Kept' ), $facts );
	}

	/**
	 * The cases of a catch's facts, from the fullest to the sparsest (decided in #177).
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<int, array<int, string>>}> Each
	 *     case's fields, as Catches::create() takes them, and the labels of its tiles, band by band.
	 */
	public static function band_cases(): array {
		// Largemouth Bass has a size formula, Coho Salmon none.
		$bass = array(
			'species'    => 'Largemouth Bass',
			'local_date' => '2026-10-12',
		);
		$coho = array(
			'species'    => 'Coho Salmon',
			'local_date' => '2026-10-12',
		);
		$size = array( 'Length', 'Weight', 'Kept or released' );

		return array(
			'with a size'                            => array(
				$bass + array(
					'length_cm'        => 50.8,
					'weight_kg'        => 2.0865,
					'kept_or_released' => 'released',
					'local_time'       => '07:42',
					'location'         => 'Upper River',
				),
				array( $size, array( 'Date', 'Time', 'Location' ) ),
			),
			'a weight alone, its length an estimate' => array(
				$bass + array(
					'weight_kg'        => 2.1273,
					'kept_or_released' => 'released',
					'local_time'       => '07:42',
					'location'         => 'Upper River',
				),
				array( $size, array( 'Date', 'Time', 'Location' ) ),
			),
			'a length with no estimate'              => array(
				$coho + array(
					'length_cm'        => 60,
					'kept_or_released' => 'kept',
					'local_time'       => '07:42',
					'location'         => 'Upper River',
				),
				array( array( 'Length', 'Kept or released' ), array( 'Date', 'Time', 'Location' ) ),
			),
			'no size'                                => array(
				$coho + array(
					'kept_or_released' => 'kept',
					'local_time'       => '07:42',
					'location'         => 'Upper River',
				),
				array( array( 'Date', 'Time' ), array( 'Location', 'Kept or released' ) ),
			),
			'no time'                                => array(
				$bass + array(
					'length_cm'        => 50.8,
					'kept_or_released' => 'released',
					'location'         => 'Upper River',
				),
				array( $size, array( 'Date', 'Location' ) ),
			),
			'a Hidden location'                      => array(
				$bass + array(
					'length_cm'        => 50.8,
					'kept_or_released' => 'released',
					'local_time'       => '07:42',
					'location'         => 'Upper River',
					'privacy_level'    => 'hidden',
				),
				array( $size, array( 'Date', 'Time' ) ),
			),
			'no size, a Hidden location'             => array(
				$coho + array(
					'kept_or_released' => 'released',
					'local_time'       => '07:42',
					'location'         => 'Upper River',
					'privacy_level'    => 'hidden',
				),
				array( array( 'Date', 'Time', 'Kept or released' ) ),
			),
			'no size or time'                        => array(
				$coho + array(
					'kept_or_released' => 'kept',
					'location'         => 'Upper River',
				),
				array( array( 'Date', 'Location', 'Kept or released' ) ),
			),
			'no size or time, a Hidden location'     => array(
				$coho + array(
					'kept_or_released' => 'released',
					'location'         => 'Upper River',
					'privacy_level'    => 'hidden',
				),
				array( array( 'Date', 'Kept or released' ) ),
			),
			'a length and a date alone'              => array(
				$coho + array( 'length_cm' => 60 ),
				array( array( 'Length', 'Date' ) ),
			),
		);
	}

	/**
	 * Each fact is a tile, in bands: with a size, the fish then when and where; without one, Date
	 * and Time then Location and Kept or released; three facts or fewer share one band, in the
	 * same order. A missing fact leaves no tile.
	 *
	 * @dataProvider band_cases
	 *
	 * @param array<string, mixed>           $fields The catch's fields.
	 * @param array<int, array<int, string>> $bands  The labels of its tiles, band by band.
	 */
	public function test_catch_facts_lays_its_tiles_out_in_bands( array $fields, array $bands ): void {
		$catch_id = $this->publish_catch( $fields );

		$this->assertSame(
			$bands,
			array_map(
				fn( array $band ): array => array_map( fn( DOMElement $tile ): string => $this->fact( $tile )[1], $band ),
				$this->bands( $this->card( $this->page_as_visitor( $catch_id ) ) )
			)
		);
	}

	public function test_catch_facts_offers_tint_outline_and_accent_with_tint_the_default(): void {
		$styles = WP_Block_Styles_Registry::get_instance()->get_registered_styles_for_block( 'creel/catch-facts' );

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

	public function test_a_card_style_set_in_the_catch_layout_reaches_every_catch_page(): void {
		$first  = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-10-12',
			)
		);
		$second = $this->publish_catch(
			array(
				'species'    => 'Northern Pike',
				'local_date' => '2026-10-13',
			)
		);

		$this->customise_catch_layout( '<!-- wp:creel/catch-facts {"className":"is-style-accent"} /-->' );

		foreach ( array( $first, $second ) as $catch_id ) {
			$classes = $this->classes( $this->card( $this->page_as_visitor( $catch_id ) ) );
			$this->assertContains( 'is-style-accent', $classes );
			$this->assertContains( 'creel-card', $classes );
		}
	}

	public function test_wordpress_colour_border_padding_and_type_controls_go_on_top_of_the_card_style(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-10-12',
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
				'spacing'    => array( 'padding' => array( 'top' => '12px' ) ),
				'typography' => array( 'fontSize' => '15px' ),
			),
		);

		$this->customise_catch_layout( '<!-- wp:creel/catch-facts ' . wp_json_encode( $settings ) . ' /-->' );
		$card = $this->card( $this->page_as_visitor( $catch_id ) );

		$this->assertContains( 'is-style-outline', $this->classes( $card ) );
		$style = $card->getAttribute( 'style' );
		foreach ( array( 'background-color:#0b3d2e', 'color:#f5f0e6', 'border-color:#c06030', 'border-width:2px', 'border-radius:4px', 'padding-top:12px', 'font-size:15px' ) as $declaration ) {
			$this->assertStringContainsString( $declaration, $style );
		}
		$this->assertNotEmpty( preg_grep( '/^wp-elements-/', $this->classes( $card ) ), 'The link colour should apply too.' );
	}

	public function test_accent_fills_the_header_with_the_themes_accent_and_its_text_with_its_base_colour(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-10-12',
			)
		);

		$this->theme_json( $this->palette_of( 'base', 'contrast', 'accent-1' ) );
		$look = $this->look_properties( $this->page_as_visitor( $catch_id ) );
		$this->assertSame( 'var(--wp--preset--color--accent-1)', $look['--creel-accent'] ?? null );
		$this->assertSame( 'var(--wp--preset--color--base)', $look['--creel-on-accent'] ?? null );

		$this->theme_json( $this->palette_of( 'background', 'foreground', 'primary' ) );
		$look = $this->look_properties( $this->page_as_visitor( $catch_id ) );
		$this->assertSame( 'var(--wp--preset--color--primary)', $look['--creel-accent'] ?? null );
		$this->assertSame( 'var(--wp--preset--color--background)', $look['--creel-on-accent'] ?? null );

		// Without one, the header takes a deeper tint of the text colour, or the text colour (blocks/look.css).
		$this->theme_json( $this->palette_of( 'foreground', 'accent-1' ) );
		$look = $this->look_properties( $this->page_as_visitor( $catch_id ) );
		$this->assertSame( 'var(--wp--preset--color--accent-1)', $look['--creel-accent'] ?? null );
		$this->assertArrayNotHasKey( '--creel-on-accent', $look, 'A theme with no base colour has none for the header\'s text.' );

		$this->theme_json( $this->palette_of( 'base', 'contrast' ) );
		$this->assertArrayNotHasKey( '--creel-accent', $this->look_properties( $this->page_as_visitor( $catch_id ) ), 'A theme with no accent has none to fill the header with.' );
	}

	public function test_the_species_takes_the_themes_heading_font(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-10-12',
			)
		);

		$this->theme_json( array( 'styles' => array( 'elements' => array( 'heading' => array( 'typography' => array( 'fontFamily' => 'var:preset|font-family|besley' ) ) ) ) ) );

		$this->assertSame( 'var(--wp--preset--font-family--besley)', $this->look_properties( $this->page_as_visitor( $catch_id ) )['--creel-heading-font'] ?? null );
	}

	/**
	 * The Catch facts card on a page.
	 *
	 * @param string $html The page.
	 * @return DOMElement The block's outer element.
	 */
	private function card( string $html ): DOMElement {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->section( 'catch-facts', $html ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$card = ( new DOMXPath( $document ) )->query( '//body/div' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $card );

		return $card;
	}

	/**
	 * The groups of a card's description list, checking it's a valid one: nothing but groups in
	 * it, each a term and then its description.
	 *
	 * @param DOMElement $card The card.
	 * @return array<int, DOMElement> Its groups.
	 */
	private function groups( DOMElement $card ): array {
		$lists = $card->getElementsByTagName( 'dl' );
		$this->assertSame( 1, $lists->length, 'Catch facts should be one description list.' );
		$groups = array();
		foreach ( $lists->item( 0 )->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
			if ( $child instanceof DOMText ) {
				$this->assertSame( '', trim( $child->textContent ), 'Text shouldn\'t sit loose in the list.' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
				continue;
			}
			$this->assertSame( 'div', $child->nodeName, 'Each term and description should be grouped in a div.' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
			$this->assertSame( array( 'dt', 'dd' ), $this->element_names( $child ), 'Each group should be a term, then its description.' );
			$groups[] = $child;
		}

		return $groups;
	}

	/**
	 * A card's tiles, band by band. Each tile says how many share its band (creel-band-of-N), so
	 * the bands are runs of that many tiles.
	 *
	 * @param DOMElement $card The card.
	 * @return array<int, array<int, DOMElement>> Its tiles, band by band.
	 */
	private function bands( DOMElement $card ): array {
		$tiles = array_values( array_filter( $this->groups( $card ), fn( DOMElement $group ): bool => in_array( 'creel-fact', $this->classes( $group ), true ) ) );
		$bands = array();
		while ( $tiles ) {
			$this->assertSame( 1, preg_match( '/\bcreel-band-of-([1-3])\b/', $tiles[0]->getAttribute( 'class' ), $found ), 'Each tile should say how many share its band.' );
			$band = array_splice( $tiles, 0, (int) $found[1] );
			foreach ( $band as $tile ) {
				$this->assertContains( $found[0], $this->classes( $tile ), 'A band\'s tiles should all say so.' );
			}
			$bands[] = $band;
		}

		return $bands;
	}

	/**
	 * One fact: its icon, label and value. The icon sits in the term; a named icon is the label.
	 *
	 * @param DOMElement $group A group of the list.
	 * @return array{0: string, 1: string, 2: string} The icon's name, the label and the value.
	 */
	private function fact( DOMElement $group ): array {
		$term  = $group->getElementsByTagName( 'dt' )->item( 0 );
		$icons = $term->getElementsByTagName( 'svg' );
		$this->assertSame( 1, $icons->length, 'Each term should hold its icon.' );
		$icon = $icons->item( 0 );
		$name = preg_match( '/\bcreel-icon-([a-z-]+)/', $icon->getAttribute( 'class' ), $found ) ? $found[1] : '';
		$text = trim( preg_replace( '/\s+/', ' ', $term->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.

		if ( '' === $text ) {
			$this->assertSame( 'img', $icon->getAttribute( 'role' ), 'An icon that is the label should be named.' );
			$label = $icon->getAttribute( 'aria-label' );
		} else {
			$this->assertSame( 'true', $icon->getAttribute( 'aria-hidden' ), 'An icon beside its label should be hidden from screen readers.' );
			$label = $text;
		}

		return array( $name, $label, trim( preg_replace( '/\s+/', ' ', $group->getElementsByTagName( 'dd' )->item( 0 )->textContent ) ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
	}

	/**
	 * The names of an element's child elements, in order.
	 *
	 * @param DOMNode $element The element.
	 * @return array<int, string>
	 */
	private function element_names( DOMNode $element ): array {
		$names = array();
		foreach ( $element->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
			if ( $child instanceof DOMElement ) {
				$names[] = $child->nodeName; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
			}
		}

		return $names;
	}
}
