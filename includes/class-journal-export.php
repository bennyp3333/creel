<?php
/**
 * Journal_Export class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Moving a journal out: what creel adds to the file Tools › Export makes, so the journal arrives
 * whole on another site through the WordPress Importer (see Journal_Import).
 *
 * WordPress's file already holds creel's records with all their meta: exact positions and
 * private notes included. creel adds the journal item, holding what the file needs besides its
 * records: creel's settings and the data version they're in.
 */
final class Journal_Export {

	/**
	 * The journal item's post type. It's never registered: the item lives only in export files, and
	 * an import with creel active takes it out before the importer would add it.
	 */
	public const POST_TYPE = 'creel_journal';

	/**
	 * The admin-post action that sends a kept original to the site importing the file.
	 */
	public const ORIGINAL = 'creel_original';

	/**
	 * The meta key an original's item in the file holds its video's ID under.
	 */
	public const ORIGINAL_OF_KEY = '_creel_original_of';

	/**
	 * How long an original's address in the file works: long enough to set up the new site and
	 * import the file there, while the old site stays online.
	 */
	private const ORIGINAL_ADDRESS_LIFE = 7 * DAY_IN_SECONDS;

	/**
	 * What the export underway in this request holds, as Tools › Export's choice gives it (all, or
	 * a post type), or '' while none is underway.
	 *
	 * @var string
	 */
	private static string $content = '';

	/**
	 * Notes what an export is about to hold. Hooked to export_wp.
	 *
	 * @param mixed $args The export's arguments.
	 */
	public static function start( mixed $args ): void {
		self::$content = is_array( $args ) ? (string) ( $args['content'] ?? 'all' ) : 'all';
	}

	/**
	 * Adds creel's items to an export file holding its records: the journal item, before the
	 * records. Hooked to rss2_head, which WordPress's export fires in its file as feeds do.
	 */
	public static function add_to_file(): void {
		if ( ! in_array( self::$content, array( 'all', Catches::POST_TYPE, Sessions::POST_TYPE, Gear::POST_TYPE ), true ) ) {
			return;
		}

		$journal = array(
			'data_version' => Settings::data_version(),
			'release'      => Plugin::release(),
			'settings'     => Settings::to_move(),
			'pages'        => array(
				'gear_page' => Starting_Content::gear_page(),
				'map_page'  => Starting_Content::map_page(),
			),
		);
		self::print_item(
			array(
				'title'     => 'creel journal',
				'post_name' => 'creel-journal',
				'post_type' => self::POST_TYPE,
				'status'    => 'private',
				'content'   => (string) wp_json_encode( $journal ),
			)
		);

		// Kept originals aren't in the Media Library, so they're added as files of their own, which
		// the importer fetches from this site, as it does the library's.
		if ( 'all' !== self::$content ) {
			return;
		}
		foreach ( array_keys( Web_Versions::kept_originals() ) as $video_id ) {
			$address = self::original_address( $video_id, time() + self::ORIGINAL_ADDRESS_LIFE );
			self::print_item(
				array(
					'title'          => 'creel original of ' . $video_id,
					'post_name'      => 'creel-original-of-' . $video_id,
					'post_type'      => 'attachment',
					'status'         => 'inherit',
					'date'           => (string) get_post_field( 'post_date', $video_id ),
					'attachment_url' => $address,
					'meta'           => array( self::ORIGINAL_OF_KEY => $video_id ),
				)
			);
		}
	}

	/**
	 * Sends a kept original to whoever has its address from an export file, until the address
	 * expires. Hooked to admin_post_creel_original and admin_post_nopriv_creel_original: the site
	 * importing the file fetches it signed out.
	 */
	public static function send_original(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The address's key, checked next, stands in for a nonce.
		$video_id = isset( $_GET['video'] ) ? absint( $_GET['video'] ) : 0;
		$expires  = isset( $_GET['expires'] ) ? absint( $_GET['expires'] ) : 0;
		$key      = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( $expires < time() || ! hash_equals( self::key( $video_id, $expires ), $key ) || '' === Web_Versions::kept_original( $video_id ) ) {
			wp_die( esc_html__( 'This address has expired, or it isn\'t one creel made.', 'creel' ), '', 403 );
		}

		Video_Screens::send_original( $video_id );
	}

	/**
	 * Warns on Tools › Export that the file holds what the public never sees. Hooked to
	 * admin_notices.
	 */
	public static function warn(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'export' !== $screen->id ) {
			return;
		}

		wp_admin_notice( esc_html__( 'creel\'s records in this file include exact positions and private notes. Keep it private.', 'creel' ), array( 'type' => 'warning' ) );
	}

	/**
	 * The address a kept original is sent at until a time.
	 *
	 * @param int $video_id The video's attachment ID.
	 * @param int $expires  When the address stops working, as a Unix time.
	 */
	private static function original_address( int $video_id, int $expires ): string {
		return add_query_arg(
			array(
				'action'  => self::ORIGINAL,
				'video'   => $video_id,
				'expires' => $expires,
				'key'     => self::key( $video_id, $expires ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * The key of a kept original's address: only this site can make it, and it's for one video
	 * until one time.
	 *
	 * @param int $video_id The video's attachment ID.
	 * @param int $expires  When the address stops working, as a Unix time.
	 */
	private static function key( int $video_id, int $expires ): string {
		return hash_hmac( 'sha256', $video_id . '|' . $expires, wp_salt( self::ORIGINAL ) );
	}

	/**
	 * Prints an item into the export file, as WordPress's export prints a post.
	 *
	 * @param array<string, mixed> $item The item: its title, post_name, post_type, status and
	 *                                   content, and its date, parent, attachment_url and meta
	 *                                   (key => value) where it has them.
	 */
	private static function print_item( array $item ): void {
		$date   = (string) ( $item['date'] ?? current_time( 'mysql' ) );
		$fields = array(
			'wp:post_id'        => '0',
			'wp:post_date'      => self::cdata( $date ),
			'wp:post_date_gmt'  => self::cdata( get_gmt_from_date( $date ) ),
			'wp:comment_status' => self::cdata( 'closed' ),
			'wp:ping_status'    => self::cdata( 'closed' ),
			'wp:post_name'      => self::cdata( (string) $item['post_name'] ),
			'wp:status'         => self::cdata( (string) $item['status'] ),
			'wp:post_parent'    => '0',
			'wp:menu_order'     => '0',
			'wp:post_type'      => self::cdata( (string) $item['post_type'] ),
			'wp:post_password'  => self::cdata( '' ),
			'wp:is_sticky'      => '0',
		);
		if ( isset( $item['attachment_url'] ) ) {
			$fields['wp:attachment_url'] = self::cdata( (string) $item['attachment_url'] );
		}

		echo "\t<item>\n";
		echo "\t\t<title>" . self::cdata( (string) $item['title'] ) . "</title>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML, in CDATA.
		echo "\t\t<dc:creator>" . self::cdata( '' ) . "</dc:creator>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML, in CDATA.
		echo "\t\t<guid isPermaLink=\"false\">" . esc_url( (string) ( $item['attachment_url'] ?? '' ) ) . "</guid>\n";
		echo "\t\t<description></description>\n";
		echo "\t\t<content:encoded>" . self::cdata( (string) ( $item['content'] ?? '' ) ) . "</content:encoded>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML, in CDATA.
		echo "\t\t<excerpt:encoded>" . self::cdata( '' ) . "</excerpt:encoded>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML, in CDATA.
		foreach ( $fields as $name => $value ) {
			echo "\t\t<{$name}>{$value}</{$name}>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML: creel's own names, and values in CDATA or numbers.
		}
		foreach ( (array) ( $item['meta'] ?? array() ) as $key => $value ) {
			echo "\t\t<wp:postmeta>\n\t\t\t<wp:meta_key>" . self::cdata( (string) $key ) . "</wp:meta_key>\n\t\t\t<wp:meta_value>" . self::cdata( (string) $value ) . "</wp:meta_value>\n\t\t</wp:postmeta>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML, in CDATA.
		}
		echo "\t</item>\n";
	}

	/**
	 * Some text as the export file holds it: in CDATA, as valid UTF-8.
	 *
	 * @param string $text The text.
	 */
	private static function cdata( string $text ): string {
		return '<![CDATA[' . str_replace( ']]>', ']]]]><![CDATA[>', wp_check_invalid_utf8( $text, true ) ) . ']]>';
	}
}
