<?php
/**
 * Session_List_Html class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The Session list block's HTML: fishing sessions as cards, each linking to its session's page.
 * Each shows only what Public_View gives, so a session at a Hidden location shows no location,
 * and a card counts only the catches the public sees in it. The story is left off: it's on the
 * session's page.
 */
final class Session_List_Html {

	/**
	 * Sessions as cards: each one's cover filling the card, cropped from the centre to the card's
	 * shape, with its text over it: the date in a top corner, and at its foot the location, or the
	 * title the angler gave with the location under it, then how many catches it has and of which
	 * species.
	 *
	 * @param Public_Session[] $sessions The sessions, in order.
	 * @param string           $shape    The cards' shape, a key of Catch_List_Html::CARD_SHAPES.
	 * @param int              $columns  How many columns of cards, from 2 to 6. Where there's no room
	 *                                   for them, they step down to fewer (see the block's style.css).
	 * @param bool             $anchored Whether each card is a place an address can go to (see anchor()).
	 */
	public static function cards( array $sessions, string $shape, int $columns, bool $anchored = false ): string {
		$classes = array( 'creel-session-cards', Catch_List_Html::shape_class( $shape ), Catch_List_Html::columns_class( $columns ) );
		$today   = current_time( 'Y-m-d' );

		$html = '<ul class="' . esc_attr( implode( ' ', $classes ) ) . '">';
		foreach ( $sessions as $session ) {
			$html .= self::card( $session, $anchored, $today );
		}

		return $html . '</ul>';
	}

	/**
	 * Load more: a link to the page's address with one more page of sessions, going to the first
	 * session it adds.
	 *
	 * @param string $address The address with one more page (see Sessions_Page::more_address()).
	 * @param int    $next    The first session it adds.
	 */
	public static function load_more( string $address, int $next ): string {
		return '<p class="creel-session-more">' . Look::chip( $address . '#' . self::anchor( $next ), __( 'Load more', 'creel' ), class_name: 'creel-session-more-link' ) . '</p>';
	}

	/**
	 * The ID of a session's card in a list whose cards are anchored, which an address's fragment
	 * goes to, as Load more's does.
	 *
	 * @param int $session_id The session's ID.
	 */
	public static function anchor( int $session_id ): string {
		return 'creel-session-' . $session_id;
	}

	/**
	 * One session as a card. A title made from the location and date isn't shown, as the card
	 * shows both; at a Hidden location, it's only the date, so the catches come first.
	 *
	 * @param Public_Session $session  The session.
	 * @param bool           $anchored Whether it's a place an address can go to.
	 * @param string         $today    Today's date where the site is, as YYYY-MM-DD.
	 */
	private static function card( Public_Session $session, bool $anchored, string $today ): string {
		$foot = '';
		if ( $session->title_given ) {
			$foot .= '<span class="creel-session-card-title">' . esc_html( $session->title ) . '</span>';
		}
		if ( $session->location ) {
			$foot .= '<span class="creel-session-card-location">' . esc_html( $session->location->name ) . '</span>';
		}
		$foot .= '<span class="creel-session-card-catches">' . esc_html( self::catches_label( $session ) ) . '</span>';

		$html  = '<li class="creel-session-card"' . ( $anchored ? ' id="' . esc_attr( self::anchor( $session->id ) ) . '"' : '' ) . '>';
		$html .= '<a class="creel-session-card-link" href="' . esc_url( (string) get_permalink( $session->id ) ) . '">';
		$html .= '<span class="creel-session-card-cover">' . self::cover( $session ) . '</span>';
		$html .= '<span class="creel-session-card-text">';
		$html .= '<span class="creel-session-card-top">' . self::date( $session, $today ) . self::unpublished_chip( $session ) . '</span>';
		$html .= '<span class="creel-session-card-foot">' . $foot . '</span>';
		$html .= '</span>';
		$html .= '</a>';

		return $html . '</li>';
	}

	/**
	 * A session's date, short, as its card's corner shows it.
	 *
	 * @param Public_Session $session The session.
	 * @param string         $today   Today's date where the site is, as YYYY-MM-DD.
	 * @return string The date, or '' if it has none.
	 */
	private static function date( Public_Session $session, string $today ): string {
		if ( '' === $session->local_date ) {
			return '';
		}

		return '<time class="creel-session-card-date" datetime="' . esc_attr( $session->local_date ) . '">' . esc_html( Local_Time::short_date_label( $session->local_date, $today ) ) . '</time>';
	}

	/**
	 * A session's cover as an image, which says nothing of its own beside the card's text.
	 *
	 * @param Public_Session $session The session.
	 * @return string The image, or '' with no cover.
	 */
	private static function cover( Public_Session $session ): string {
		if ( ! $session->cover ) {
			return '';
		}

		return wp_get_attachment_image(
			$session->cover,
			'medium_large',
			false,
			array(
				'alt'     => '',
				'loading' => 'lazy',
			)
		);
	}

	/**
	 * The chip an editor's preview puts on the card of a session that isn't published, which
	 * visitors never get.
	 *
	 * @param Public_Session $session The session.
	 * @return string The chip, or '' for a published session.
	 */
	private static function unpublished_chip( Public_Session $session ): string {
		return ! $session->published ? '<span class="creel-session-card-chip">' . esc_html__( 'Not published', 'creel' ) . '</span>' : '';
	}

	/**
	 * How many catches a session has, such as "3 catches" or "No catches": those the public sees,
	 * as a card counts them. The Fishing session block's link card counts them so too.
	 *
	 * @param Public_Session $session The session.
	 */
	public static function catch_count( Public_Session $session ): string {
		$count = count( $session->catches );

		return $count
			/* translators: %s: how many catches. */
			? sprintf( _n( '%s catch', '%s catches', $count, 'creel' ), number_format_i18n( $count ) )
			: __( 'No catches', 'creel' );
	}

	/**
	 * How many catches a session has and of which species, such as "3 catches · Walleye, Yellow
	 * Perch": those the public sees, the species in the order first caught.
	 *
	 * @param Public_Session $session The session.
	 */
	private static function catches_label( Public_Session $session ): string {
		$catches = self::catch_count( $session );
		$species = array();
		foreach ( $session->catches as $catch_id ) {
			$name = Public_View::listed_catch( $catch_id )?->species?->name;
			if ( null !== $name ) {
				$species[ $name ] = true;
			}
		}

		return $species
			/* translators: 1: how many catches, such as 3 catches. 2: their species, such as Walleye, Yellow Perch. */
			? sprintf( __( '%1$s · %2$s', 'creel' ), $catches, implode( wp_get_list_item_separator(), array_keys( $species ) ) )
			: $catches;
	}
}
