<?php
/**
 * Assets class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * creel's scripts and styles, built by @wordpress/scripts from src/ into build/. Each is registered
 * under one handle for its script and its style, and loaded only where it's needed.
 */
final class Assets {

	/**
	 * The Map block's maps on the site: a catch's pin or cell on its own page, and overview maps
	 * of cells elsewhere.
	 */
	public const CATCH_MAP = 'creel-catch-map';

	/**
	 * The Map block's sidebar in the block editor and the Site Editor (blocks/map).
	 */
	public const MAP_BLOCK = 'creel-map-block';

	/**
	 * Catches › Species: adding a species with the catch editor's species field, and a species'
	 * photo from the Media Library.
	 */
	public const SPECIES_SCREEN = 'creel-species-screen';

	/**
	 * The wp-admin notice that counts up while creel upgrades the journal's data, through Heartbeat.
	 */
	public const UPGRADE_NOTICE = 'creel-upgrade-notice';

	/**
	 * Photo import (Catches › Import photos): a React app with WordPress's components. Fill in
	 * hears of videos' web versions through Heartbeat.
	 */
	public const PHOTO_IMPORT = 'creel-photo-import';

	/**
	 * creel's editors for a catch, a fishing session and a gear item, on Add New and Edit, each
	 * under a bar: a React app too, with photo import's style under its own.
	 */
	public const RECORD_EDITOR = 'creel-record-editor';

	/**
	 * The Catch list block's sidebar in the block editor and the Site Editor (blocks/catch-list).
	 */
	public const CATCH_LIST = 'creel-catch-list';

	/**
	 * The Session list block's sidebar in the block editor and the Site Editor (blocks/session-list).
	 */
	public const SESSION_LIST = 'creel-session-list';

	/**
	 * The Gear card block's sidebar in the block editor (blocks/gear-card).
	 */
	public const GEAR_CARD = 'creel-gear-card';

	/**
	 * The Stats block's sidebar in the block editor and the Site Editor (blocks/stats).
	 */
	public const STATS_BLOCK = 'creel-stats-block';

	/**
	 * The Catches page's filters, on the site: they fetch each new address and swap the list in,
	 * as a Session list's Load more does on the Sessions page.
	 */
	public const CATCH_FILTERS = 'creel-catch-filters';

	/**
	 * The live preview in Settings › creel › Maps.
	 */
	public const MAP_SETTINGS = 'creel-map-settings';

	/**
	 * Catches › Private map: every catch at its exact position, its pins merged into numbered bubbles.
	 */
	public const PRIVATE_MAP = 'creel-private-map';

	/**
	 * The Add Media window on a session's edit screen, which keeps the session's files first.
	 */
	public const STORY_MEDIA = 'creel-story-media';

	/**
	 * The Like section's button, on the site: it loads the counts after the page, and likes and
	 * unlikes.
	 */
	public const LIKE = 'creel-like';

	/**
	 * The Gear page's folds, on the site: on a phone, its combo cards and compartments start folded.
	 */
	public const GEAR_FOLDS = 'creel-gear-folds';

	/**
	 * The Stats block's script, on the site: its year drop-down shows the year picked at once.
	 */
	public const STATS = 'creel-stats';

	/**
	 * The Photos & videos block's script, on the site: its strip swaps a photo or video into the
	 * big frame, and the big photo opens the photo viewer, as every photo in a session's story does
	 * (Story_Html). Its style is the viewer's look.
	 */
	public const PHOTO_VIEWER = 'creel-photo-viewer';

	/**
	 * Settings › creel's Data section: ticking "Delete all creel data when creel is deleted" asks
	 * to confirm it.
	 */
	public const DATA_SETTINGS = 'creel-data-settings';

	/**
	 * Settings › creel's Ribbon colour: picking a colour in Custom's colour picker picks Custom.
	 */
	public const LOOK_SETTINGS = 'creel-look-settings';

	/**
	 * A location's edit screen: its Gauge field lists the USGS gauges near its catches.
	 */
	public const LOCATION_SCREEN = 'creel-location-screen';

	/**
	 * Fact cards' script, Catch facts' and Session details' (Fact_Tiles), on the site: it fits each
	 * value to its tile, shrinking a long one, then cutting it.
	 */
	public const FACT_TILES = 'creel-fact-tiles';

	/**
	 * Menu icons in the block editors and the Site Editor, wherever menus are edited: the Icon
	 * panel on each of a menu's items (Site_Menu_Icons).
	 */
	public const MENU_ICONS = 'creel-menu-icons';

	/**
	 * Page layouts' two columns on the site (Page_Columns): the style that sets them side by side,
	 * or folds them into one column in today's order, and the script that keeps the shorter in view.
	 */
	public const PAGE_COLUMNS = 'creel-page-columns';

	/**
	 * The built files, by handle.
	 */
	private const BUILT = array(
		self::CATCH_MAP       => 'catch-map',
		self::SPECIES_SCREEN  => 'species-screen',
		self::UPGRADE_NOTICE  => 'upgrade-notice',
		self::PHOTO_IMPORT    => 'photo-import',
		self::RECORD_EDITOR   => 'record-editor',
		self::CATCH_LIST      => 'catch-list',
		self::SESSION_LIST    => 'session-list',
		self::GEAR_CARD       => 'gear-card',
		self::STATS_BLOCK     => 'stats-block',
		self::CATCH_FILTERS   => 'catch-filters',
		self::MAP_BLOCK       => 'map-block',
		self::MAP_SETTINGS    => 'map-settings',
		self::PRIVATE_MAP     => 'private-map',
		self::STORY_MEDIA     => 'story-media',
		self::LIKE            => 'like',
		self::GEAR_FOLDS      => 'gear-folds',
		self::STATS           => 'stats',
		self::PHOTO_VIEWER    => 'photo-viewer',
		self::DATA_SETTINGS   => 'data-settings',
		self::LOOK_SETTINGS   => 'look-settings',
		self::LOCATION_SCREEN => 'location-screen',
		self::FACT_TILES      => 'fact-tiles',
		self::MENU_ICONS      => 'menu-icons',
		self::PAGE_COLUMNS    => 'page-columns',
	);

	/**
	 * WordPress scripts a built script uses without importing them, by handle.
	 */
	private const ALSO_NEEDS = array(
		self::UPGRADE_NOTICE => array( 'heartbeat' ),
		self::PHOTO_IMPORT   => array( 'heartbeat' ),
		self::RECORD_EDITOR  => array( 'heartbeat' ),
		self::CATCH_LIST     => array( 'wp-blocks', 'wp-block-editor', 'wp-server-side-render' ),
		self::SESSION_LIST   => array( 'wp-blocks', 'wp-block-editor', 'wp-server-side-render' ),
		self::GEAR_CARD      => array( 'wp-blocks', 'wp-block-editor', 'wp-server-side-render' ),
		self::STATS_BLOCK    => array( 'wp-blocks', 'wp-block-editor', 'wp-server-side-render' ),
		self::MAP_BLOCK      => array( 'wp-blocks', 'wp-block-editor', 'wp-server-side-render' ),
		self::MENU_ICONS     => array( 'wp-hooks', 'wp-compose', 'wp-block-editor', 'wp-data' ),
		self::STORY_MEDIA    => array( 'media-models', 'wp-plupload' ),
	);

	/**
	 * The editors' block scripts, which register their blocks, or add settings to WordPress's, before
	 * an editor reads the blocks in what it opens, so they aren't deferred.
	 */
	private const BLOCK_EDITOR = array( self::CATCH_LIST, self::MAP_BLOCK, self::SESSION_LIST, self::GEAR_CARD, self::STATS_BLOCK, self::MENU_ICONS );

	/**
	 * WordPress styles a built style goes over, by handle.
	 */
	private const STYLE_NEEDS = array(
		self::PHOTO_IMPORT  => array( 'wp-components' ),
		self::RECORD_EDITOR => array( self::PHOTO_IMPORT ),
	);

	/**
	 * Registers creel's scripts and styles. Hooked to init.
	 *
	 * Without build/ (a git clone that isn't built, which wp-admin warns about) they're registered
	 * all the same, so the pages that load them still work; only the maps and the uploader are missing.
	 */
	public static function register(): void {
		$build = plugin_dir_path( __DIR__ ) . 'build/';
		foreach ( self::BUILT as $handle => $file ) {
			$asset = is_readable( $build . $file . '.asset.php' ) ? require $build . $file . '.asset.php' : array();
			$asset = ( is_array( $asset ) ? $asset : array() ) + array(
				'dependencies' => array(),
				'version'      => false,
			);

			wp_register_script(
				$handle,
				plugins_url( 'build/' . $file . '.js', __DIR__ ),
				array( ...$asset['dependencies'], ...( self::ALSO_NEEDS[ $handle ] ?? array() ) ),
				$asset['version'],
				in_array( $handle, self::BLOCK_EDITOR, true )
					? array( 'in_footer' => true )
					: array(
						'in_footer' => true,
						'strategy'  => 'defer',
					)
			);
			// Only for scripts with words to translate: it makes a script load WordPress's wp-i18n,
			// which the site's own scripts, such as the Catches page's, do without.
			if ( in_array( 'wp-i18n', $asset['dependencies'], true ) ) {
				wp_set_script_translations( $handle, 'creel' );
			}
			wp_register_style( $handle, plugins_url( 'build/' . $file . '.css', __DIR__ ), self::STYLE_NEEDS[ $handle ] ?? array(), $asset['version'] );
		}
	}
}
