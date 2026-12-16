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
 * and a card counts only the catches the public sees in it.
 */
final class Session_List_Html {

	/**
	 * How many words of a session's story a card shows at most.
	 */
	private const STORY_WORDS = 30;

	/**
	 * Sessions as cards: each one's cover, title, date, location, how many catches it has and of
	 * which species, and the start of its story.
	 *
	 * @param Public_Session[] $sessions The sessions, in order.
	 * @param bool             $anchored Whether each card is a place an address can go to (see anchor()).
	 */
	public static function cards( array $sessions, bool $anchored = false ): string {
		$html = '<ul class="creel-session-cards">';
		foreach ( $sessions as $session ) {
			$html .= self::card( $session, $anchored );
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
		return '<p class="creel-session-more"><a class="creel-session-more-link" href="' . esc_url( $address . '#' . self::anchor( $next ) ) . '">' . esc_html__( 'Load more', 'creel' ) . '</a></p>';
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
	 * One session as a card.
	 *
	 * @param Public_Session $session  The session.
	 * @param bool           $anchored Whether it's a place an address can go to.
	 */
	private static function card( Public_Session $session, bool $anchored ): string {
		$facts = array();
		if ( '' !== $session->local_date ) {
			$facts[] = '<time datetime="' . esc_attr( $session->local_date ) . '">' . esc_html( Local_Time::date_label( $session->local_date ) ) . '</time>';
		}
		if ( $session->location ) {
			$facts[] = '<span class="creel-session-card-location">' . esc_html( $session->location->name ) . '</span>';
		}
		$story = self::story_start( $session->story );

		$html = '<li class="creel-session-card"' . ( $anchored ? ' id="' . esc_attr( self::anchor( $session->id ) ) . '"' : '' ) . '>';
		if ( $session->cover ) {
			// The cover says nothing of its own beside the session's linked title.
			$html .= '<div class="creel-session-card-cover">' . wp_get_attachment_image(
				$session->cover,
				'medium_large',
				false,
				array(
					'alt'     => '',
					'loading' => 'lazy',
				)
			) . '</div>';
		}
		$html .= '<div class="creel-session-card-text">';
		$html .= '<p class="creel-session-card-title"><a href="' . esc_url( (string) get_permalink( $session->id ) ) . '">' . esc_html( $session->title ) . '</a></p>';
		if ( $facts ) {
			$html .= '<p class="creel-session-card-facts">' . implode( '<span class="creel-session-card-dot" aria-hidden="true"> · </span>', $facts ) . '</p>';
		}
		$html .= '<p class="creel-session-card-catches">' . esc_html( self::catches_label( $session ) ) . '</p>';
		if ( '' !== $story ) {
			$html .= '<p class="creel-session-card-story">' . esc_html( $story ) . '</p>';
		}
		// What an editor's preview says of a session that isn't published, which visitors never get.
		if ( ! $session->published ) {
			$html .= '<p class="creel-session-unpublished">' . esc_html__( 'Not published: visitors won\'t see this', 'creel' ) . '</p>';
		}
		$html .= '</div>';

		return $html . '</li>';
	}

	/**
	 * How many catches a session has and of which species, such as "3 catches · Walleye, Yellow
	 * Perch": those the public sees, the species in the order first caught.
	 *
	 * @param Public_Session $session The session.
	 */
	private static function catches_label( Public_Session $session ): string {
		$count = count( $session->catches );
		if ( ! $count ) {
			return __( 'No catches', 'creel' );
		}

		$species = array();
		foreach ( $session->catches as $catch_id ) {
			$name = Public_View::listed_catch( $catch_id )?->species?->name;
			if ( null !== $name ) {
				$species[ $name ] = true;
			}
		}
		/* translators: %s: how many catches. */
		$catches = sprintf( _n( '%s catch', '%s catches', $count, 'creel' ), number_format_i18n( $count ) );

		return $species
			/* translators: 1: how many catches, such as 3 catches. 2: their species, such as Walleye, Yellow Perch. */
			? sprintf( __( '%1$s · %2$s', 'creel' ), $catches, implode( wp_get_list_item_separator(), array_keys( $species ) ) )
			: $catches;
	}

	/**
	 * The start of a session's story, as plain text: its first words, without its photos, videos
	 * and their captions.
	 *
	 * @param string $story The story, as the angler wrote it.
	 * @return string The text, ending in … if there's more, or '' with no story.
	 */
	private static function story_start( string $story ): string {
		// Paragraphs, lines and the like end with a space, so their words stay apart.
		$story = (string) preg_replace( '#<(?:/p|/h[1-6]|/li|/blockquote|/div|br\s*/?)>#i', '$0 ', strip_shortcodes( $story ) );
		$text  = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $story ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );

		return '' === $text ? '' : wp_trim_words( $text, self::STORY_WORDS, '…' );
	}
}
