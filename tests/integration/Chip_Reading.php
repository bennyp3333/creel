<?php
/**
 * Chip_Reading: reading a chip, such as a shop link or "See these on the map".
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

/**
 * What a chip test reads in a chip (see Look::chip()): that it's a link, or a button such as Like,
 * drawn as a chip, its one icon leading it, hidden from screen readers, and its words in a box of
 * their own, with no arrow; then what it says, where it goes, and the card style it's in. For
 * tests on Journal_Test_Case.
 */
trait Chip_Reading {

	/**
	 * A chip, as it's drawn.
	 *
	 * @param DOMElement $chip The chip: a link, or a button.
	 * @return array{icon: string, shows: string, reads: string, href: string, within: string}
	 *         Its icon's name, what it shows, what screen readers hear, its address ('' for a
	 *         button), and the card style of the nearest box with one, or '' for none.
	 */
	protected function read_chip( DOMElement $chip ): array {
		$this->assertContains( $chip->nodeName, array( 'a', 'button' ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
		$this->assertContains( 'creel-chip', $this->classes( $chip ), 'It should be a chip.' );

		$icons = $this->find( $chip, './*[local-name()="svg"]' );
		$this->assertCount( 1, $icons, 'The chip should hold one icon.' );
		$this->assertSame( $icons[0], $this->find( $chip, './*' )[0], 'The icon should lead the chip.' );
		$this->assertSame( 'true', $icons[0]->getAttribute( 'aria-hidden' ), 'Its words say where it goes, so screen readers skip the icon.' );
		$this->assertNotEmpty( $this->find( $chip, './span[normalize-space()]' ), 'Its words should be in a box of their own, where they wrap.' );
		$this->assertStringNotContainsString( '→', $this->text_of( $chip ), 'The chip has no arrow.' );

		$styled = $this->find( $chip, 'ancestor::*[contains(concat(" ", normalize-space(@class)), " is-style-")][1]' );

		return array(
			'icon'   => preg_match( '/\bcreel-icon-([a-z-]+)/', $icons[0]->getAttribute( 'class' ), $name ) ? $name[1] : '',
			'shows'  => $this->text_of( $chip, false ),
			'reads'  => $this->text_of( $chip ),
			'href'   => $chip->getAttribute( 'href' ),
			'within' => $styled && preg_match( '/(?:^|\s)is-style-([a-z]+)/', $styled[0]->getAttribute( 'class' ), $style ) ? $style[1] : '',
		);
	}
}
