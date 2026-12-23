<?php
/**
 * Menu_Reading: making the site's menus and reading their items' icons.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

/**
 * What a menu icon test makes and reads: a menu, as the Site Editor saves one, a menu block
 * (WordPress's Navigation block) showing it, and the icon in front of each item's words, with
 * the size, gap and position its menu block gives it (see Site_Menu_Icons). For tests on
 * Journal_Test_Case.
 */
trait Menu_Reading {

	/**
	 * A published menu, as the Site Editor saves one: a wp_navigation post of its items.
	 *
	 * @param string $items The items' block markup.
	 * @return int The menu's ID.
	 */
	protected function menu( string $items ): int {
		return self::factory()->post->create(
			array(
				'post_type'    => 'wp_navigation',
				'post_title'   => 'Header menu',
				'post_content' => $items,
			)
		);
	}

	/**
	 * A menu block (WordPress's Navigation block) showing a menu.
	 *
	 * @param int                  $menu_id    The menu.
	 * @param array<string, mixed> $attributes The block's other settings, such as a background colour.
	 * @return string Its block markup.
	 */
	protected function navigation( int $menu_id, array $attributes = array() ): string {
		return '<!-- wp:navigation ' . wp_json_encode( array( 'ref' => $menu_id ) + $attributes ) . ' /-->';
	}

	/**
	 * The items menu blocks on a page show, by their words, each with its icon's name, or '' for
	 * none, checking each icon is the first thing in its link, hidden from screen readers.
	 *
	 * @param string $html       The page.
	 * @param string $menu_block Only the items of the menu block of this label (see menu_icons()).
	 * @return array<string, string>
	 */
	protected function menu_items( string $html, string $menu_block = '' ): array {
		return array_map(
			static fn( ?array $icon ): string => $icon['icon'] ?? '',
			$this->menu_icons( $html, $menu_block )
		);
	}

	/**
	 * The items menu blocks on a page show, by their words, each with its icon as drawn, or null
	 * for none, checking each icon is the first thing in its link, hidden from screen readers.
	 *
	 * @param string $html       The page.
	 * @param string $menu_block Only the items of the menu block of this label (its ariaLabel),
	 *                           not those of a menu block inside it, such as its phone menu's.
	 * @return array<string, array{icon: string, size: string, gap: string, position: string}|null>
	 *         Each icon's name, its size and the gap after it (the custom properties it's given,
	 *         such as 1.5em, or '' for none), and its position: before the words or above them.
	 */
	protected function menu_icons( string $html, string $menu_block = '' ): array {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );

		$query = '//*[' . $this->has_class( 'wp-block-navigation-item__content' ) . ']';
		if ( '' !== $menu_block ) {
			// The nearest menu block round it: a <nav>, or a <div> in a phone menu of its own.
			$query .= '[ancestor::*[' . $this->has_class( 'wp-block-navigation' ) . '][1][@aria-label="' . $menu_block . '"]]';
		}
		$items = array();
		foreach ( $this->find( $document->documentElement, $query ) as $link ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
			$words = $this->text_of( $link );
			$icons = $this->find( $link, './/*[local-name()="svg"][' . $this->has_class( 'creel-icon' ) . ']' );
			if ( ! $icons ) {
				$items[ $words ] = null;
				continue;
			}

			$this->assertCount( 1, $icons, "{$words} should have one icon." );
			$this->assertSame( $icons[0], $link->firstElementChild, "{$words}'s icon should come before its words." ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
			$this->assertSame( 'true', $icons[0]->getAttribute( 'aria-hidden' ), "{$words}'s icon should be hidden from screen readers, as the words name the link." );
			$classes = $this->classes( $icons[0] );
			$this->assertContains( 'creel-menu-icon', $classes, "{$words}'s icon should be a menu icon." );
			$this->assertSame( 1, preg_match( '/(?:^|\s)creel-icon-([a-z-]+)(?:\s|$)/', $icons[0]->getAttribute( 'class' ), $name ) );

			preg_match_all( '/(--creel-menu-icon-[a-z]+)\s*:\s*([^;]+)/', $icons[0]->getAttribute( 'style' ), $properties );
			$properties      = array_combine( $properties[1], array_map( 'trim', $properties[2] ) );
			$items[ $words ] = array(
				'icon'     => $name[1],
				'size'     => $properties['--creel-menu-icon-size'] ?? '',
				'gap'      => $properties['--creel-menu-icon-gap'] ?? '',
				'position' => in_array( 'creel-menu-icon-above', $classes, true ) ? 'above' : 'before',
			);
		}

		return $items;
	}
}
