<?php
/**
 * Species_List class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The species list: the world's fish that ship with creel as suggestions (data/species-list.json,
 * built by bin/species-list/). The species picker searches it in the browser; the server reads it
 * only to fill in a species added from one of its fish.
 *
 * The file has a header line, then one fish per line, each an array of its list ID, scientific
 * name, fame score and names by language, the shown one first (see bin/species-list/file.mjs).
 */
final class Species_List {

	/**
	 * The file's layout that this reader knows. A list built in another can't be read.
	 */
	private const FORMAT = 1;

	/**
	 * Takes a species list file.
	 *
	 * @param string $file The file's path.
	 */
	public function __construct( private readonly string $file ) {}

	/**
	 * The file's text, once read.
	 *
	 * @var string|null
	 */
	private ?string $text = null;

	/**
	 * The species list creel ships with.
	 */
	public static function shipped(): self {
		/**
		 * Filters the species list file creel reads, by its path. Tests read made-up lists.
		 *
		 * @param string $file The file's path.
		 */
		return new self( (string) apply_filters( 'creel_species_list_file', CREEL_DIR . '/data/species-list.json' ) );
	}

	/**
	 * The address the browser downloads the shipped list from, with creel's release, so it's kept
	 * until creel's next version.
	 */
	public static function url(): string {
		return add_query_arg( 'ver', Plugin::release(), plugins_url( 'data/species-list.json', CREEL_FILE ) );
	}

	/**
	 * A fish on the list, by its list ID.
	 *
	 * @param string $id The fish's list ID, such as itis:550562.
	 * @return array{id: string, scientific_name: string, name: string}|null The fish, with its shown
	 *                                                                       English name (its scientific
	 *                                                                       name if it has none), or null
	 *                                                                       if it isn't on the list.
	 */
	public function fish( string $id ): ?array {
		$this->text ??= is_readable( $this->file ) ? (string) file_get_contents( $this->file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- creel's own file, read as text.
		$text         = $this->text;
		$head         = json_decode( (string) strstr( $text, "\n", true ) . ']}', true );
		if ( self::FORMAT !== ( $head['format'] ?? null ) ) {
			return null;
		}

		// Each fish starts a line, beginning with its ID.
		$start = strpos( $text, "\n[" . wp_json_encode( $id ) . ',' );
		if ( false === $start ) {
			return null;
		}
		$end  = strpos( $text, "\n", $start + 1 );
		$line = rtrim( substr( $text, $start + 1, false === $end ? null : $end - $start - 1 ), ',' );
		$fish = json_decode( $line, true );
		if ( ! is_array( $fish ) || ( $fish[0] ?? null ) !== $id || ! is_string( $fish[1] ?? null ) ) {
			return null;
		}

		return array(
			'id'              => $id,
			'scientific_name' => $fish[1],
			'name'            => (string) ( $fish[3]['en'][0] ?? $fish[1] ),
		);
	}
}
