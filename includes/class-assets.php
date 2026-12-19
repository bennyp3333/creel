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
	 * The pin map in a catch's Where box, on its edit screen.
	 */
	public const CATCH_POSITION = 'creel-catch-position';

	/**
	 * The Photos & videos box on a catch's edit screen: creel's uploader, and the photos to order
	 * and remove.
	 */
	public const CATCH_PHOTOS = 'creel-catch-photos';

	/**
	 * The location field in a catch's Where box, which lists locations under it as they're typed,
	 * and those nearest the pin as it moves.
	 */
	public const LOCATION_PICKER = 'creel-location-picker';

	/**
	 * The species picker in a catch's Details box: recent species as chips over a search of the
	 * angler's species and the species list.
	 */
	public const SPECIES_PICKER = 'creel-species-picker';

	/**
	 * Catches › Species: adding a species with the species picker, and a species' photo from the
	 * Media Library.
	 */
	public const SPECIES_SCREEN = 'creel-species-screen';

	/**
	 * A gear item's edit screen: the fields of the kind picked, adding and removing shop links, and
	 * the Affiliate link tick set as an address is typed.
	 */
	public const GEAR_EDIT = 'creel-gear-edit';

	/**
	 * The Gear box on a catch's edit screen: a combo's parts filled in as it's picked, with the bait
	 * and tackle of its latest catch in the session, and adding and removing terminal tackle.
	 */
	public const GEAR_PICKER = 'creel-gear-picker';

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
	 * creel's editor for a catch, on Add New and Edit: photo import's Fill in screen under a bar,
	 * a React app too, with photo import's style under its own.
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
	 * The built files, by handle.
	 */
	private const BUILT = array(
		self::CATCH_MAP       => 'catch-map',
		self::CATCH_POSITION  => 'catch-position',
		self::CATCH_PHOTOS    => 'catch-photos',
		self::LOCATION_PICKER => 'location-picker',
		self::SPECIES_PICKER  => 'species-picker',
		self::SPECIES_SCREEN  => 'species-screen',
		self::GEAR_EDIT       => 'gear-edit',
		self::GEAR_PICKER     => 'gear-picker',
		self::UPGRADE_NOTICE  => 'upgrade-notice',
		self::PHOTO_IMPORT    => 'photo-import',
		self::RECORD_EDITOR   => 'record-editor',
		self::CATCH_LIST      => 'catch-list',
		self::SESSION_LIST    => 'session-list',
		self::GEAR_CARD       => 'gear-card',
		self::CATCH_FILTERS   => 'catch-filters',
		self::MAP_BLOCK       => 'map-block',
		self::MAP_SETTINGS    => 'map-settings',
		self::PRIVATE_MAP     => 'private-map',
		self::STORY_MEDIA     => 'story-media',
		self::LIKE            => 'like',
		self::GEAR_FOLDS      => 'gear-folds',
		self::PHOTO_VIEWER    => 'photo-viewer',
		self::DATA_SETTINGS   => 'data-settings',
	);

	/**
	 * WordPress scripts a built script uses without importing them, by handle.
	 */
	private const ALSO_NEEDS = array(
		self::UPGRADE_NOTICE => array( 'heartbeat' ),
		self::CATCH_PHOTOS   => array( 'heartbeat' ),
		self::PHOTO_IMPORT   => array( 'heartbeat' ),
		self::RECORD_EDITOR  => array( 'heartbeat' ),
		self::CATCH_LIST     => array( 'wp-blocks', 'wp-block-editor', 'wp-server-side-render' ),
		self::SESSION_LIST   => array( 'wp-blocks', 'wp-block-editor', 'wp-server-side-render' ),
		self::GEAR_CARD      => array( 'wp-blocks', 'wp-block-editor', 'wp-server-side-render' ),
		self::MAP_BLOCK      => array( 'wp-blocks', 'wp-block-editor', 'wp-server-side-render' ),
		self::STORY_MEDIA    => array( 'media-models', 'wp-plupload' ),
	);

	/**
	 * The editors' block scripts, which register their blocks before an editor reads the blocks
	 * in what it opens, so they aren't deferred.
	 */
	private const BLOCK_EDITOR = array( self::CATCH_LIST, self::MAP_BLOCK, self::SESSION_LIST, self::GEAR_CARD );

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
