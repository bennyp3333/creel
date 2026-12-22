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
 * Gear as creel's gear blocks print it: each item's photo, name, note and shop links as chips, the
 * "(paid link)" label inside every affiliate link's chip, and the disclosure. Only gear blocks
 * print shop links, so a shop link never appears without its label and disclosure.
 *
 * Every shop link opens in a new tab, telling screen readers so, with noopener but never
 * noreferrer, so shops see where a reader came from. An affiliate link is marked sponsored. The
 * address is printed exactly as the angler pasted it, never through a redirect.
 */
final class Gear_Html {

	/**
	 * One gear item, as an item of a list (blocks/look.css draws it). Its row: a small square
	 * photo, cropped from the centre, or its kind's icon when it has none; its part label above its
	 * name; its catch count under it, where asked for; its note; and, where shop links may be
	 * printed, its shop links. A combo's parts follow as rows of a list under its own, which the look
	 * indents on a line, with no catch counts; where asked, they fold, closed at first.
	 *
	 * @param Public_Gear $item       The item.
	 * @param bool        $with_links Whether to print its shop links (see Blocks::may_show_shop_links()).
	 * @param string      $part       What it is, above its name: the part it is of a combo, such as
	 *                                Rod, or its place in a catch's gear, such as Bait; or ''.
	 * @param bool        $with_count Whether to print its catch count, if it has one: "14 catches",
	 *                                with the fish icon, as plain text.
	 * @param bool        $fold_parts Whether a combo's parts fold, as a <details> closed at first,
	 *                                its summary naming them: "Rod, Reel, Main line".
	 * @return string The item's HTML, a list item.
	 */
	public static function item( Public_Gear $item, bool $with_links, string $part = '', bool $with_count = false, bool $fold_parts = false ): string {
		$html = '<li class="creel-gear-item"><div class="creel-gear-row">' . self::picture( $item ) . '<div class="creel-gear-about">'
			. self::about( $item, $part, $with_count );
		if ( $with_links && $item->shop_links ) {
			$html .= self::shop_links( $item->shop_links );
		}
		$html .= '</div></div>' . self::parts( $item, $with_links, $fold_parts );

		return $html . '</li>';
	}

	/**
	 * One gear item as a tile, as the Gear card shows it, an item of a list (blocks/gear-card/style.css
	 * lays them out): its photo on top, cropped square from the centre, or its kind's icon when it has
	 * none; its type, or its kind when it has none, above its name; its catch count, where asked for;
	 * its note; a combo's parts, as small rows with no catch counts; and its shop links, where they
	 * may be printed.
	 *
	 * @param Public_Gear $item       The item.
	 * @param string      $card       The tile's class and style attributes, escaped, as
	 *                                Look::card_attributes() gives them.
	 * @param bool        $with_links Whether to print shop links (see Blocks::may_show_shop_links()).
	 * @param bool        $with_count Whether to print its catch count.
	 * @return string The tile's HTML, a list item.
	 */
	public static function tile( Public_Gear $item, string $card, bool $with_links, bool $with_count ): string {
		$html = '<li ' . $card . '>' . self::picture( $item, 'medium' ) . '<div class="creel-gear-about">'
			. self::about( $item, '' !== $item->type ? $item->type : ( Gear::kind_labels()[ $item->kind ] ?? '' ), $with_count )
			. self::parts( $item, $with_links );
		if ( $with_links && $item->shop_links ) {
			$html .= self::shop_links( $item->shop_links );
		}

		return $html . '</div></li>';
	}

	/**
	 * What a row or tile says of an item, before its shop links: what it is above its name, its
	 * catch count, that it isn't published, and its note.
	 *
	 * @param Public_Gear $item       The item.
	 * @param string      $part       What it is, above its name: its part, such as Rod, its type, such
	 *                                as Soft plastic, or its kind; or ''.
	 * @param bool        $with_count Whether to print its catch count, if it has one.
	 * @return string Its HTML.
	 */
	private static function about( Public_Gear $item, string $part, bool $with_count ): string {
		$html = '<p class="creel-gear-name">';
		if ( '' !== $part ) {
			// Shown above the name, and heard before it as "Rod:".
			$html .= '<span class="creel-gear-part">' . esc_html( $part ) . '<span class="screen-reader-text">' . esc_html_x( ':', 'between what a gear item is, such as Rod or Soft plastic, and its name', 'creel' ) . '</span></span> ';
		}
		$html .= esc_html( $item->name ) . '</p>';
		if ( $with_count && $item->catches ) {
			/* translators: %s: how many published catches were made with a gear item. */
			$html .= '<p class="creel-gear-catches">' . Icons::svg( 'fish' ) . esc_html( sprintf( _n( '%s catch', '%s catches', $item->catches, 'creel' ), number_format_i18n( $item->catches ) ) ) . '</p>';
		}
		// What an editor's preview says of an item that isn't published, which visitors never get.
		if ( ! $item->published ) {
			$html .= '<p class="creel-gear-unpublished">' . esc_html__( 'Not published: visitors won\'t see this', 'creel' ) . '</p>';
		}

		// Plain text, with no links made: an address in a note would be a shop link without its label.
		if ( '' !== trim( $item->note ) ) {
			$html .= '<div class="creel-gear-note">' . wpautop( esc_html( $item->note ) ) . '</div>';
		}

		return $html;
	}

	/**
	 * A combo's parts, as rows of a list, each labelled with its part, with no catch counts; or that
	 * list folded, as a <details> closed at first, its summary naming the parts.
	 *
	 * @param Public_Gear $item       The item: a combo, or another item, which has none.
	 * @param bool        $with_links Whether to print their shop links.
	 * @param bool        $fold       Whether to fold them.
	 * @return string Their HTML, or '' for none.
	 */
	private static function parts( Public_Gear $item, bool $with_links, bool $fold = false ): string {
		if ( ! $item->parts ) {
			return '';
		}

		$part_labels = Gear::part_labels();
		$labels      = array();
		$html        = '<ul class="creel-gear-parts">';
		foreach ( $item->parts as $part_name => $part_item ) {
			$labels[] = $part_labels[ $part_name ];
			$html    .= self::item( $part_item, $with_links, $part_labels[ $part_name ] );
		}
		$html .= '</ul>';
		if ( ! $fold ) {
			return $html;
		}

		// Its summary names the parts, in their order: "Rod, Reel, Main line".
		$names = implode( _x( ', ', 'between the parts a combo folds away, such as Rod, Reel, Main line', 'creel' ), $labels );

		return '<details class="creel-gear-parts-fold"><summary>' . esc_html( $names ) . '</summary>' . $html . '</details>';
	}

	/**
	 * A combo as the Gear page shows it: a card holding its row, with its parts indented under it
	 * (see item()). It folds, as a <details>, to a line of its photo and name; folded, it shows
	 * only that line, and open, only a button to fold it in the corner (blocks/gear-list/style.css).
	 *
	 * @param Public_Gear $combo      The combo.
	 * @param string      $card       The card's class and style attributes, escaped, as
	 *                                Look::card_attributes() gives them.
	 * @param bool        $with_links Whether to print shop links (see Blocks::may_show_shop_links()).
	 * @param bool        $with_count Whether to print its catch count.
	 * @return string The card's HTML, open.
	 */
	public static function combo_card( Public_Gear $combo, string $card, bool $with_links, bool $with_count ): string {
		return '<details ' . $card . ' open><summary class="creel-gear-fold">' . self::picture( $combo )
			. '<span class="creel-gear-fold-name">' . esc_html( $combo->name ) . '</span></summary>'
			. '<ul class="creel-gear-items">' . self::item( $combo, $with_links, '', $with_count ) . '</ul></details>';
	}

	/**
	 * A compartment of baits or terminal tackle, as the Gear page shows it (see
	 * Gear_List::compartments()): a card headed by its kind's icon, its name and how many pieces it
	 * holds, then a row for each piece, its type above its name if the compartment shows types. It
	 * folds, as a <details>, to its header, which then shows up to three of the pieces' photos too.
	 *
	 * @param array<string, mixed> $compartment The compartment, as Gear_List::compartments() gives it.
	 * @param string               $card        The card's class and style attributes, escaped, as
	 *                                          Look::card_attributes() gives them.
	 * @param bool                 $with_links  Whether to print shop links.
	 * @param bool                 $with_counts Whether to print catch counts.
	 * @return string The compartment's HTML, open.
	 */
	public static function compartment( array $compartment, string $card, bool $with_links, bool $with_counts ): string {
		$count  = count( $compartment['items'] );
		$photos = array_slice( array_filter( array_map( static fn( Public_Gear $item ): int => $item->photo, $compartment['items'] ) ), 0, 3 );

		$html = '<details ' . $card . ' open><summary class="creel-card-head creel-gear-compartment-head">' . Icons::svg( $compartment['kind'] )
			. '<span class="creel-gear-compartment-name">' . esc_html( $compartment['name'] ) . '</span>'
			. '<span class="creel-gear-compartment-count"><span aria-hidden="true">' . esc_html( number_format_i18n( $count ) ) . '</span>'
			/* translators: %s: how many gear items a compartment of the Gear page holds. */
			. '<span class="screen-reader-text">' . esc_html( sprintf( _n( '%s item', '%s items', $count, 'creel' ), number_format_i18n( $count ) ) ) . '</span></span>';
		if ( $photos ) {
			// A peek at what's inside while it's folded: the rows below name each piece.
			$html .= '<span class="creel-gear-peek">';
			foreach ( $photos as $photo ) {
				$html .= wp_get_attachment_image( $photo, 'thumbnail', false, array( 'alt' => '' ) );
			}
			$html .= '</span>';
		}
		$html .= '</summary><ul class="creel-gear-items">';
		foreach ( $compartment['items'] as $item ) {
			$html .= self::item( $item, $with_links, $compartment['with_types'] ? $item->type : '', $with_counts );
		}

		return $html . '</ul></details>';
	}

	/**
	 * An item's square photo, cropped from the centre, or its kind's icon when it has none.
	 *
	 * @param Public_Gear $item The item.
	 * @param string      $size The photo's size: thumbnail for a row's small square, or a bigger one
	 *                          for a tile, which the look crops square.
	 * @return string Its HTML.
	 */
	private static function picture( Public_Gear $item, string $size = 'thumbnail' ): string {
		return '<span class="creel-gear-picture">'
			// WordPress's thumbnail size is cropped square from the centre; the look crops a site's own, and bigger sizes, the same way.
			. ( $item->photo ? wp_get_attachment_image( $item->photo, $size, false, array( 'class' => 'creel-gear-photo' ) ) : Icons::svg( $item->kind ) )
			. '</span>';
	}

	/**
	 * A list of shop links, each a chip (blocks/look.css draws it in the card style of the card it's
	 * in): the price tag, then the shop's name, then the label when it's an affiliate link, inside
	 * the chip so it never parts from its link on a narrow tile or a phone.
	 *
	 * @param Shop_Link[] $links The links, in order.
	 * @return string The links' HTML.
	 */
	public static function shop_links( array $links ): string {
		$html = '<ul class="creel-shop-links">';
		foreach ( $links as $link ) {
			// Escaped for HTML only, so a browser reads the address exactly as it was pasted.
			$html .= '<li><a class="creel-chip" href="' . htmlspecialchars( $link->address, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) . '" target="_blank" rel="' . ( $link->affiliate ? 'sponsored noopener' : 'noopener' ) . '">'
				. Icons::svg( 'price-tag' ) . '<span>' . esc_html( $link->shop );
			if ( $link->affiliate ) {
				$html .= ' <span class="creel-paid-link">' . esc_html( Settings::paid_link_label() ) . '</span>';
			}
			$html .= '</span><span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'creel' ) . '</span></a></li>';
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
	 * Blocks::may_show_shop_links()): a link to the page that does, beside their labels and
	 * disclosure. It's one chip (decided in #182), as shop links are, in the card style of the
	 * block it's in: the price tag, then its words, which wrap inside it in a narrow place.
	 *
	 * @param string $address The page's address.
	 * @param string $label   The link's text, such as "Where to buy: see the post".
	 * @return string Its HTML.
	 */
	public static function where_to_buy( string $address, string $label ): string {
		return '<p class="creel-gear-where-to-buy">' . Look::chip( $address, $label, 'price-tag' ) . '</p>';
	}
}
