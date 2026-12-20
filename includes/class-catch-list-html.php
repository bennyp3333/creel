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
	 * A Catch list block's catches in the display picked on it: Photo cards in its card shape and
	 * columns, or List rows in a card, in its card style and with the colour, border and padding
	 * set on it (see Look).
	 *
	 * @param Public_Catch[]       $catches     The catches, in order.
	 * @param array<string, mixed> $attributes  The block's attributes.
	 * @param bool                 $anchored    Whether each card or row is a place an address can
	 *                                          go to (see anchor()).
	 * @param bool                 $single      Whether it's one catch, which Photo cards show as one
	 *                                          large card.
	 * @param bool                 $time_caught Whether each Photo card shows the time caught in
	 *                                          place of the date, as on a session's page.
	 */
	public static function html( array $catches, array $attributes, bool $anchored = false, bool $single = false, bool $time_caught = false ): string {
		return self::is_list( $attributes )
			? self::rows( $catches, Look::card_attributes( $attributes, 'creel-catch-rows' ), $anchored )
			: self::cards( $catches, (string) ( $attributes['cardShape'] ?? '3:4' ), (int) ( $attributes['columns'] ?? 4 ), $single, $anchored, $time_caught );
	}

	/**
	 * What a Catch list block's wrapper takes besides WordPress's own, as
	 * get_block_wrapper_attributes() takes them: the background, text colour, border and padding
	 * set on the block, which the List display's rows take instead (see html()).
	 *
	 * @param array<string, mixed> $attributes The block's attributes.
	 * @param string               $classes    More classes for the wrapper, or ''.
	 * @return array{class?: string, style?: string} Its classes and CSS, each left out if none.
	 */
	public static function wrapper_attributes( array $attributes, string $classes = '' ): array {
		$settings = self::is_list( $attributes ) ? array(
			'class' => '',
			'style' => '',
		) : Look::card_settings( $attributes );

		return array_filter(
			array(
				'class' => trim( $classes . ' ' . $settings['class'] ),
				'style' => $settings['style'],
			)
		);
	}

	/**
	 * Whether a Catch list block shows its catches as List rows, not Photo cards.
	 *
	 * @param array<string, mixed> $attributes The block's attributes.
	 */
	private static function is_list( array $attributes ): bool {
		return 'list' === ( $attributes['display'] ?? 'cards' );
	}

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
	private static function cards( array $catches, string $shape, int $columns, bool $single, bool $anchored, bool $time_caught ): string {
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
	 * Catches as List rows in a card: each one's small square photo, its title, then any size
	 * estimate, its date and location on one line.
	 *
	 * @param Public_Catch[] $catches  The catches, in order.
	 * @param string         $card     The card's attributes, escaped (see Look::card_attributes()).
	 * @param bool           $anchored Whether each row is a place an address can go to (see anchor()).
	 */
	private static function rows( array $catches, string $card, bool $anchored ): string {
		$today = current_time( 'Y-m-d' );

		$html = '<ul ' . $card . '>';
		foreach ( $catches as $item ) {
			$html .= self::row( $item, $anchored, $today );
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
		$sizes = array_filter(
			array(
				Units::length_html( $item->length_cm, $item->estimated_length_cm, $units ),
				Units::weight_html( $item->weight_kg, $item->estimated_weight_kg, $units ),
			)
		);

		$foot = '';
		if ( $item->species ) {
			$foot .= '<span class="creel-catch-card-species">' . esc_html( $item->species->name ) . '</span>';
		}
		if ( $sizes ) {
			$foot .= '<span class="creel-catch-card-size">' . implode( ' · ', $sizes ) . '</span>';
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
		$html .= '<span class="creel-catch-card-top">' . $when . self::unpublished_chip( $item ) . self::personal_best_ribbon( $item ) . '</span>';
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
	 * @param string       $today    Today's date where the site is, as YYYY-MM-DD.
	 */
	private static function row( Public_Catch $item, bool $anchored, string $today ): string {
		$units = Settings::units();
		// The made title has the length, or else the weight; the row adds the estimate of the other.
		$facts = array_filter(
			array(
				Units::estimate_html( Units::estimated_weight( $item->estimated_weight_kg, $units ) ),
				Units::estimate_html( Units::estimated_length( $item->estimated_length_cm, $units ) ),
			)
		);
		if ( '' !== $item->local_date ) {
			$facts[] = '<time class="creel-catch-row-date" datetime="' . esc_attr( $item->local_date ) . '">' . esc_html( Local_Time::short_date_label( $item->local_date, $today ) ) . '</time>';
		}
		if ( $item->location ) {
			$facts[] = '<span class="creel-catch-row-location">' . esc_html( $item->location->name ) . '</span>';
		}

		$html  = self::item( 'creel-catch-row', $item, $anchored );
		$html .= '<span class="creel-catch-row-photo">' . self::cover( $item, 'thumbnail' ) . '</span>';
		$html .= '<span class="creel-catch-row-text">';
		$html .= '<a class="creel-catch-row-title" href="' . esc_url( (string) get_permalink( $item->id ) ) . '">' . self::row_title( $item ) . '</a>';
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
	 * Whether a catch is flagged as its species' personal best: never where creel's look doesn't
	 * reach, such as a feed, whose items carry no flag.
	 *
	 * @param Public_Catch $item The catch.
	 */
	private static function is_personal_best( Public_Catch $item ): bool {
		return ! Output_Context::is_feed_or_rest() && Public_View::stats()->is_personal_best( $item->id );
	}

	/**
	 * A row's made title, and after it a personal best's trophy, plain at text size, held to the
	 * title's last word so it never wraps onto a line of its own.
	 *
	 * @param Public_Catch $item The catch.
	 * @return string The title's HTML.
	 */
	private static function row_title( Public_Catch $item ): string {
		if ( ! self::is_personal_best( $item ) ) {
			return esc_html( $item->title );
		}
		$last = preg_match( '/\S+$/u', $item->title, $word, PREG_OFFSET_CAPTURE ) ? $word[0][1] : strlen( $item->title );
		return esc_html( substr( $item->title, 0, $last ) )
			. '<span class="creel-catch-row-title-end">' . esc_html( substr( $item->title, $last ) ) . Icons::svg( 'trophy', __( 'Personal best', 'creel' ) ) . '</span>';
	}

	/**
	 * The flag on a personal best's card: the trophy on a ribbon, hanging from the card's top edge
	 * in the corner across from the date.
	 *
	 * @param Public_Catch $item The catch.
	 * @return string The ribbon, or '' for a catch that isn't its species' personal best.
	 */
	private static function personal_best_ribbon( Public_Catch $item ): string {
		return self::is_personal_best( $item ) ? Icons::ribbon( 'trophy', __( 'Personal best', 'creel' ) ) : '';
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
