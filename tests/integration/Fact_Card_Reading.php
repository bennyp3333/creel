<?php
/**
 * Fact_Card_Reading: reading a fact card, such as Catch facts or Session details.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

/**
 * What a fact card test reads in a card Fact_Tiles fills: the card, its description list's groups,
 * its tiles band by band, and each fact's icon, label and value. For tests on Journal_Test_Case.
 */
trait Fact_Card_Reading {

	/**
	 * A fact card on a page.
	 *
	 * @param string $block The card's block without creel/, such as catch-facts.
	 * @param string $html  The page.
	 * @return DOMElement The block's outer element.
	 */
	protected function fact_card( string $block, string $html ): DOMElement {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->section( $block, $html ), LIBXML_NOERROR | LIBXML_NOWARNING );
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
	protected function groups( DOMElement $card ): array {
		$lists = $card->getElementsByTagName( 'dl' );
		$this->assertSame( 1, $lists->length, 'A fact card should be one description list.' );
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
	protected function bands( DOMElement $card ): array {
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
	 * A card's facts, band by band: each its icon, label and value (see fact()).
	 *
	 * @param DOMElement $card The card.
	 * @return array<int, array<int, array{0: string, 1: string, 2: string}>>
	 */
	protected function facts( DOMElement $card ): array {
		return array_map( fn( array $band ): array => array_map( fn( DOMElement $tile ): array => $this->fact( $tile ), $band ), $this->bands( $card ) );
	}

	/**
	 * The labels of a card's tiles, band by band.
	 *
	 * @param DOMElement $card The card.
	 * @return array<int, array<int, string>>
	 */
	protected function band_labels( DOMElement $card ): array {
		return array_map( fn( array $band ): array => array_column( $band, 1 ), $this->facts( $card ) );
	}

	/**
	 * One fact: its icon, label and value. The icon sits in the term; a named icon is the label.
	 *
	 * @param DOMElement $group A group of the list.
	 * @return array{0: string, 1: string, 2: string} The icon's name, the label and the value.
	 */
	protected function fact( DOMElement $group ): array {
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
