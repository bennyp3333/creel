<?php
/**
 * Catch_List_Html class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The Catch list block's HTML: catches as Photo cards or List rows, each linking to its catch's
 * page. Each shows only what Public_View gives, so a Hidden catch shows no location.
 */
final class Catch_List_Html {

	/**
	 * The card shapes, by the block's setting: CSS aspect ratios, width to height.
	 */
	public const CARD_SHAPES = array(
		'3:4'  => '3-4',
		'1:1'  => '1-1',
		'9:16' => '9-16',
		'4:3'  => '4-3',
	);

	/**
	 * Catches as Photo cards: each one's cover filling the card, cropped from the centre to the
	 * card's shape, with its text over it: the date in a top corner, and the species, size and
	 * location at its foot.
	 *
	 * @param Public_Catch[] $catches     The catches, in order.
	 * @param string         $shape       The cards' shape, a key of CARD_SHAPES.
	 * @param int            $columns     How many columns of cards, from 2 to 6. Where there's no
	 *                                    room for them, they step down to fewer (see the block's
	 *                                    style.css).
	 * @param bool           $single      Whether it's one catch, shown as one large card.
	 * @param bool           $anchored    Whether each card is a place an address can go to (see
	 *                                    anchor()).
	 * @param bool           $time_caught Whether each card shows the time caught in place of the
	 *                                    date, as on a session's page.
	 */
	public static function cards( array $catches, string $shape, int $columns, bool $single = false, bool $anchored = false, bool $time_caught = false ): string {
		$classes = array( 'creel-catch-cards', self::shape_class( $shape ), $single ? 'is-single' : self::columns_class( $columns ) );
		$today   = current_time( 'Y-m-d' );

		$html = '<ul class="' . esc_attr( implode( ' ', $classes ) ) . '">';
		foreach ( $catches as $item ) {
			$when  = $time_caught ? self::time_caught( $item ) : self::date_caught( $item, $today );
			$html .= self::card( $item, $single, $anchored, $when );
		}

		return $html . '</ul>';
	}

	/**
	 * The class that gives a list of cards, a Catch list's or a Session list's, its card shape.
	 *
	 * @param string $shape The shape, a key of CARD_SHAPES; 3:4 if it isn't one.
	 */
	public static function shape_class( string $shape ): string {
		return 'is-shape-' . ( self::CARD_SHAPES[ $shape ] ?? self::CARD_SHAPES['3:4'] );
	}

	/**
	 * The class that gives a list of cards, a Catch list's or a Session list's, up to how many
	 * columns it has (see the blocks' style.css).
	 *
	 * @param int $columns How many, from 2 to 6; the nearer of those if it's outside them.
	 */
	public static function columns_class( int $columns ): string {
		return 'is-columns-' . max( 2, min( 6, $columns ) );
	}

	/**
	 * Catches as List rows: each one's small photo, title, date and time, location, weight, bait,
	 * and whether it was released or kept.
	 *
	 * @param Public_Catch[] $catches  The catches, in order.
	 * @param bool           $anchored Whether each row is a place an address can go to (see anchor()).
	 */
	public static function rows( array $catches, bool $anchored = false ): string {
		$html = '<ul class="creel-catch-rows">';
		foreach ( $catches as $item ) {
			$html .= self::row( $item, $anchored );
		}

		return $html . '</ul>';
	}

	/**
	 * The ID of a catch's card or row in a list whose catches are anchored, which an address's
	 * fragment goes to, as Load more's does.
	 *
	 * @param int $catch_id The catch's ID.
	 */
	public static function anchor( int $catch_id ): string {
		return 'creel-catch-' . $catch_id;
	}

	/**
	 * A list item's opening tag.
	 *
	 * @param string       $class_name Its class.
	 * @param Public_Catch $item       The catch it shows.
	 * @param bool         $anchored   Whether it's a place an address can go to.
	 */
	private static function item( string $class_name, Public_Catch $item, bool $anchored ): string {
		return '<li class="' . $class_name . '"' . ( $anchored ? ' id="' . esc_attr( self::anchor( $item->id ) ) . '"' : '' ) . '>';
	}

	/**
	 * One catch as a Photo card.
	 *
	 * @param Public_Catch $item     The catch.
	 * @param bool         $single   Whether it's the list's one large card.
	 * @param bool         $anchored Whether it's a place an address can go to.
	 * @param string       $when     When it was caught, for the card's top corner, as HTML.
	 */
	private static function card( Public_Catch $item, bool $single, bool $anchored, string $when ): string {
		$units = Settings::units();
		$sizes = array();
		if ( null !== $item->length_cm ) {
			$sizes[] = Units::length( $item->length_cm, $units );
		}
		if ( null !== $item->weight_kg ) {
			$sizes[] = Units::weight( $item->weight_kg, $units );
		}

		$foot = '';
		if ( $item->species ) {
			$foot .= '<span class="creel-catch-card-species">' . esc_html( $item->species->name ) . '</span>';
		}
		if ( $sizes ) {
			$foot .= '<span class="creel-catch-card-size">' . esc_html( implode( ' · ', $sizes ) ) . '</span>';
		}
		if ( $item->location ) {
			$foot .= '<span class="creel-catch-card-location">' . esc_html( $item->location->name ) . '</span>';
		}

		$html  = self::item( 'creel-catch-card', $item, $anchored );
		$html .= '<a class="creel-catch-card-link" href="' . esc_url( (string) get_permalink( $item->id ) ) . '">';
		// The link's name starts with the catch's title, which the card shows only to screen readers.
		$html .= '<span class="creel-catch-card-title">' . esc_html( $item->title ) . '</span>';
		$html .= '<span class="creel-catch-card-cover">' . self::cover( $item, $single ? 'large' : 'medium_large' ) . '</span>';
		$html .= '<span class="creel-catch-card-text">';
		$html .= '<span class="creel-catch-card-top">' . $when . self::unpublished_chip( $item ) . '</span>';
		$html .= '<span class="creel-catch-card-foot">' . $foot . '</span>';
		$html .= '</span>';
		$html .= '</a>';

		return $html . '</li>';
	}

	/**
	 * The date a catch was caught, short, as its card's corner shows it.
	 *
	 * @param Public_Catch $item  The catch.
	 * @param string       $today Today's date where the site is, as YYYY-MM-DD.
	 * @return string The date, or '' if it isn't known.
	 */
	private static function date_caught( Public_Catch $item, string $today ): string {
		if ( '' === $item->local_date ) {
			return '';
		}

		return '<time class="creel-catch-card-date" datetime="' . esc_attr( $item->local_date ) . '">' . esc_html( Local_Time::short_date_label( $item->local_date, $today ) ) . '</time>';
	}

	/**
	 * The time of day a catch was caught, as its card's corner shows it on a session's page.
	 *
	 * @param Public_Catch $item The catch.
	 * @return string The time, or '' if it isn't known.
	 */
	private static function time_caught( Public_Catch $item ): string {
		if ( '' === $item->local_date || '' === $item->local_time ) {
			return '';
		}

		return '<time class="creel-catch-card-time" datetime="' . esc_attr( $item->local_date . 'T' . substr( $item->local_time, 0, 5 ) ) . '">' . esc_html( Local_Time::time_label( $item->local_time ) ) . '</time>';
	}

	/**
	 * One catch as a List row.
	 *
	 * @param Public_Catch $item     The catch.
	 * @param bool         $anchored Whether it's a place an address can go to.
	 */
	private static function row( Public_Catch $item, bool $anchored ): string {
		$facts = array();
		if ( '' !== $item->local_date ) {
			$when = '' !== $item->local_time
				/* translators: 1: a date, such as June 3, 2026. 2: a time of day, such as 6:40 am. */
				? sprintf( __( '%1$s at %2$s', 'creel' ), Local_Time::date_label( $item->local_date ), Local_Time::time_label( $item->local_time ) )
				: Local_Time::date_label( $item->local_date );
			$facts[] = '<time class="creel-catch-row-when" datetime="' . esc_attr( trim( $item->local_date . 'T' . $item->local_time, 'T' ) ) . '">' . esc_html( $when ) . '</time>';
		}
		if ( $item->location ) {
			$facts[] = '<span class="creel-catch-row-location">' . esc_html( $item->location->name ) . '</span>';
		}
		if ( null !== $item->weight_kg ) {
			$facts[] = '<span class="creel-catch-row-weight">' . esc_html( Units::weight( $item->weight_kg, Settings::units() ) ) . '</span>';
		}
		$bait = Public_View::gear_used( $item->id )?->bait;
		if ( $bait ) {
			$facts[] = '<span class="creel-catch-row-bait">' . esc_html( $bait->name ) . '</span>';
		}
		$kept_or_released = Catches::kept_or_released_choices()[ $item->kept_or_released ] ?? '';
		if ( '' !== $kept_or_released ) {
			$facts[] = '<span class="creel-catch-row-kept-or-released">' . esc_html( $kept_or_released ) . '</span>';
		}

		$html  = self::item( 'creel-catch-row', $item, $anchored );
		$html .= '<span class="creel-catch-row-photo">' . self::cover( $item, 'thumbnail' ) . '</span>';
		$html .= '<span class="creel-catch-row-text">';
		$html .= '<a class="creel-catch-row-title" href="' . esc_url( (string) get_permalink( $item->id ) ) . '">' . esc_html( $item->title ) . '</a>';
		if ( $facts ) {
			$html .= '<span class="creel-catch-row-facts">' . implode( '<span class="creel-catch-row-dot" aria-hidden="true"> · </span>', $facts ) . '</span>';
		}
		$html .= self::unpublished_note( $item );
		$html .= '</span>';

		return $html . '</li>';
	}

	/**
	 * A catch's cover as an image, which says nothing of its own beside the catch's linked title.
	 *
	 * @param Public_Catch $item The catch.
	 * @param string       $size  The image size to show.
	 * @return string The image, or '' with no cover.
	 */
	private static function cover( Public_Catch $item, string $size ): string {
		if ( ! $item->cover ) {
			return '';
		}

		return wp_get_attachment_image(
			$item->cover,
			$size,
			false,
			array(
				'alt'     => '',
				'loading' => 'lazy',
			)
		);
	}

	/**
	 * The chip an editor's preview puts on the card of a catch that isn't published, which
	 * visitors never get.
	 *
	 * @param Public_Catch $item The catch.
	 * @return string The chip, or '' for a published catch.
	 */
	private static function unpublished_chip( Public_Catch $item ): string {
		return ! $item->published ? '<span class="creel-catch-card-chip">' . esc_html__( 'Not published', 'creel' ) . '</span>' : '';
	}

	/**
	 * What an editor's preview says of a catch that isn't published, which visitors never get.
	 *
	 * @param Public_Catch $item The catch.
	 * @return string The note, or '' for a published catch.
	 */
	private static function unpublished_note( Public_Catch $item ): string {
		return ! $item->published ? '<span class="creel-catch-unpublished">' . esc_html__( 'Not published: visitors won\'t see this', 'creel' ) . '</span>' : '';
	}
}
