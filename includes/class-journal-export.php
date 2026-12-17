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
		echo "\t\t<guid isPermaLink=\"false\"></guid>\n";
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
