<?php
/**
 * Gear_Html class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Gear as creel's gear blocks print it: each item's photo, name, note and shop links, the "(paid
 * link)" label after every affiliate link, and the disclosure. Only gear blocks print shop links,
 * so a shop link never appears without its label and disclosure.
 *
 * Every shop link opens in a new tab, telling screen readers so, with noopener but never
 * noreferrer, so shops see where a reader came from. An affiliate link is marked sponsored. The
 * address is printed exactly as the angler pasted it, never through a redirect.
 */
final class Gear_Html {

	/**
	 * One gear item, as an item of a list (blocks/look.css draws it). Its row: a small square
	 * photo, cropped from the centre, or its kind's icon when it has none; its part label above its
	 * name; its note; and, where shop links may be printed, its shop links. A combo's parts follow
	 * as rows of a list under its own, which the look indents on a line.
	 *
	 * @param Public_Gear $item       The item.
	 * @param bool        $with_links Whether to print its shop links (see Blocks::may_show_shop_links()).
	 * @param string      $part       What it is, above its name: the part it is of a combo, such as
	 *                                Rod, or its place in a catch's gear, such as Bait; or ''.
	 * @return string The item's HTML, a list item.
	 */
	public static function item( Public_Gear $item, bool $with_links, string $part = '' ): string {
		$html = '<li class="creel-gear-item"><div class="creel-gear-row"><span class="creel-gear-picture">'
			// WordPress's thumbnail size is cropped square from the centre; the look crops a site's own the same way.
			. ( $item->photo ? wp_get_attachment_image( $item->photo, 'thumbnail', false, array( 'class' => 'creel-gear-photo' ) ) : Icons::svg( $item->kind ) )
			. '</span><div class="creel-gear-about"><p class="creel-gear-name">';
		if ( '' !== $part ) {
			// Shown above the name, and heard before it as "Rod:".
			$html .= '<span class="creel-gear-part">' . esc_html( $part ) . '<span class="screen-reader-text">' . esc_html_x( ':', 'between a gear item\'s part, such as Rod, and its name', 'creel' ) . '</span></span> ';
		}
		$html .= esc_html( $item->name ) . '</p>';
		// What an editor's preview says of an item that isn't published, which visitors never get.
		if ( ! $item->published ) {
			$html .= '<p class="creel-gear-unpublished">' . esc_html__( 'Not published: visitors won\'t see this', 'creel' ) . '</p>';
		}

		// Plain text, with no links made: an address in a note would be a shop link without its label.
		if ( '' !== trim( $item->note ) ) {
			$html .= '<div class="creel-gear-note">' . wpautop( esc_html( $item->note ) ) . '</div>';
		}
		if ( $with_links && $item->shop_links ) {
			$html .= self::shop_links( $item->shop_links );
		}
		$html .= '</div></div>';

		if ( $item->parts ) {
			$labels = Gear::part_labels();
			$html  .= '<ul class="creel-gear-parts">';
			foreach ( $item->parts as $part_name => $part_item ) {
				$html .= self::item( $part_item, $with_links, $labels[ $part_name ] );
			}
			$html .= '</ul>';
		}

		return $html . '</li>';
	}

	/**
	 * A list of shop links, each followed by the label when it's an affiliate link.
	 *
	 * @param Shop_Link[] $links The links, in order.
	 * @return string The links' HTML.
	 */
	public static function shop_links( array $links ): string {
		$html = '<ul class="creel-shop-links">';
		foreach ( $links as $link ) {
			// Escaped for HTML only, so a browser reads the address exactly as it was pasted.
			$html .= '<li><a href="' . htmlspecialchars( $link->address, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) . '" target="_blank" rel="' . ( $link->affiliate ? 'sponsored noopener' : 'noopener' ) . '">'
				. esc_html( $link->shop )
				. '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'creel' ) . '</span></a>';
			if ( $link->affiliate ) {
				$html .= ' <span class="creel-paid-link">' . esc_html( Settings::paid_link_label() ) . '</span>';
			}
			$html .= '</li>';
		}

		return $html . '</ul>';
	}

	/**
	 * The disclosure, for a list of gear that has an affiliate link.
	 *
	 * @return string Its HTML.
	 */
	public static function disclosure(): string {
		return '<p class="creel-gear-disclosure">' . esc_html( Settings::disclosure() ) . '</p>';
	}

	/**
	 * What a list of gear with shop links says in their place where it may not print them (see
	 * Blocks::may_show_shop_links()): a link to the page that does, beside their labels and disclosure.
	 *
	 * @param string $address The page's address.
	 * @param string $label   The link's text, such as "Where to buy: see the post →".
	 * @return string Its HTML.
	 */
	public static function where_to_buy( string $address, string $label ): string {
		return '<p class="creel-gear-where-to-buy"><a href="' . esc_url( $address ) . '">' . esc_html( $label ) . '</a></p>';
	}
}
