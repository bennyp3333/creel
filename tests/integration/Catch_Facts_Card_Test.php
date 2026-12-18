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
				array( 'fish', 'Species', 'Rainbow Trout' ),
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
	 * Saves the angler's own catch layout, as the Site Editor does: a page of these blocks.
	 *
	 * @param string $blocks The layout's block markup.
	 */
	private function customise_catch_layout( string $blocks ): void {
		$user = get_current_user_id();
		$this->sign_in_as( 'administrator' );
		$saved = $this->rest( 'POST', '/wp/v2/templates/' . get_stylesheet() . '//single-creel_catch', array( 'content' => $blocks ) );
		$this->assertSame( 200, $saved->get_status(), $this->refusal( $saved ) );
		wp_set_current_user( $user );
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

	/**
	 * An element's classes.
	 *
	 * @param DOMElement $element The element.
	 * @return array<int, string>
	 */
	private function classes( DOMElement $element ): array {
		return preg_split( '/\s+/', trim( $element->getAttribute( 'class' ) ) );
	}
}
