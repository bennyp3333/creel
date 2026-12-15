<?php
/**
 * Base_Map class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * A base map: where its tiles are, the credit its provider requires and, for one that draws all
 * water in one colour, that colour. One of Base_Maps' presets, its outline of water, or the
 * angler's custom tile address.
 */
final class Base_Map {

	/**
	 * Holds a base map.
	 *
	 * @param string      $id          Its ID: one of Base_Maps' presets, Base_Maps::CUSTOM or
	 *                                 Base_Maps::OUTLINE.
	 * @param string      $name        Its name: a preset's proper name, the same in every
	 *                                 language, or Custom, which screens put in their own words.
	 * @param string      $url         Its tiles' address, with {z}, {x} and {y}, and {s} for one of
	 *                                 its servers, as Leaflet takes it.
	 * @param string      $attribution The credit its provider requires, as HTML (links only).
	 * @param int         $max_zoom    The closest zoom its provider draws. Closer, its tiles are
	 *                                 stretched.
	 * @param string      $servers     The letters {s} stands for, one a server, or '' for none.
	 * @param string|null $water       The one colour it draws water in, such as #aad3df, or null
	 *                                 when it has none, as aerial photos haven't.
	 * @param bool        $us_only     Whether it covers only the United States and its territories.
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $name,
		public readonly string $url,
		public readonly string $attribution,
		public readonly int $max_zoom,
		public readonly string $servers = '',
		public readonly ?string $water = null,
		public readonly bool $us_only = false,
	) {}

	/**
	 * The address of one of its tiles, from its first server.
	 *
	 * @param int $zoom   The tile's zoom.
	 * @param int $column Its column, from the west.
	 * @param int $row    Its row, from the north.
	 */
	public function tile( int $zoom, int $column, int $row ): string {
		return strtr(
			$this->url,
			array(
				'{s}' => substr( $this->servers, 0, 1 ),
				'{z}' => (string) $zoom,
				'{x}' => (string) $column,
				'{y}' => (string) $row,
			)
		);
	}

	/**
	 * The base map as the shared map code takes it (src/map/look.js).
	 *
	 * @return array<string, mixed>
	 */
	public function to_script(): array {
		return array(
			'id'          => $this->id,
			'name'        => $this->name,
			'url'         => $this->url,
			'attribution' => $this->attribution,
			'maxZoom'     => $this->max_zoom,
			'servers'     => $this->servers,
		);
	}
}
