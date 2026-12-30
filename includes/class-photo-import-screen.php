<?php
/**
 * Photo_Import_Screen class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Catches › Import photos: photo import, which makes catches from the photos and videos the angler
 * picks. Its screen is a React app (src/photo-import.js), which Finish catches shares (see
 * Finish_Catches_Screen); this prints where it goes and what the site takes, which the app reads.
 */
final class Photo_Import_Screen {

	/**
	 * The screen's page, as in edit.php?post_type=creel_catch&page=creel-import.
	 */
	public const PAGE = 'creel-import';

	/**
	 * The kinds of gear Fill in offers for a catch: its combo, the rods, reels and lines its parts
	 * are changed to for the catch, its bait and terminal tackle. A combo brings its own parts with
	 * it.
	 */
	private const GEAR_KINDS = array( 'combo', 'rod', 'reel', 'line', 'bait', 'tackle' );

	/**
	 * Adds Import photos to the Catches menu, for creel's catch editors. Hooked to admin_menu.
	 */
	public static function add_page(): void {
		add_submenu_page(
			self::parent(),
			__( 'Import photos', 'creel' ),
			__( 'Import photos', 'creel' ),
			Permissions::EDIT_CATCHES,
			self::PAGE,
			array( self::class, 'render' )
		);
	}

	/**
	 * Loads photo import's script and style on its screen. Hooked to admin_enqueue_scripts.
	 *
	 * @param string $hook_suffix The screen's hook.
	 */
	public static function enqueue_scripts( string $hook_suffix ): void {
		if ( get_plugin_page_hookname( self::PAGE, self::parent() ) === $hook_suffix ) {
			self::enqueue_app();
		}
	}

	/**
	 * Loads the app's script and style, for its screens, with creel's icons in the site's icon
	 * style and colour, such as the Personal best tick's trophy.
	 */
	public static function enqueue_app(): void {
		wp_enqueue_script( Assets::PHOTO_IMPORT );
		wp_enqueue_style( Assets::PHOTO_IMPORT );
		Look::enqueue_in_admin();
	}

	/**
	 * Prints the screen: where photo import goes, with what the site takes.
	 */
	public static function render(): void {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Import photos', 'creel' ); ?></h1>
			<?php self::print_app( 'import' ); ?>
		</div>
		<?php
	}

	/**
	 * Prints where the app goes, with which of its screens to show and what the site takes.
	 *
	 * @param string $screen import for photo import, or finish for Finish catches.
	 */
	public static function print_app( string $screen ): void {
		?>
		<div class="creel-photo-import" data-screen="<?php echo esc_attr( $screen ); ?>" data-settings="<?php echo esc_attr( (string) wp_json_encode( self::settings() ) ); ?>">
			<p class="hide-if-js"><?php esc_html_e( 'Photo import needs JavaScript.', 'creel' ); ?></p>
		</div>
		<?php
	}

	/**
	 * What photo import needs to know of the site.
	 *
	 * @return array<string, mixed> uploadsUrl (creel's uploads route), types (the kinds of file it
	 *                              takes), heic (whether it converts HEIC photos), videoLimit (the
	 *                              biggest clip, in bytes), postersInBrowser (whether a video's
	 *                              poster is a frame drawn in the browser, as without ffmpeg),
	 *                              timeZone (the site's), editUrl (wp-admin's post.php), finishUrl
	 *                              (Finish catches, which the last catch's Next opens), unpublished
	 *                              (the statuses Finish catches lists) and the reasons it gives for
	 *                              files it refuses; and what Fill in offers: the angler's gear (each
	 *                              with its label, a combo with its own parts too) and locations
	 *                              (each with whether it's Hidden, as is a new one by
	 *                              newLocationsHidden, which a title suggested from it leaves
	 *                              out), the unit system, the species
	 *                              list's address, the privacy levels a catch can have, kept or
	 *                              released, the personal best's trophy (as SVG), whether the
	 *                              user sees exact positions, and the names the Conditions box
	 *                              gives conditions' values, with where Settings › creel is.
	 */
	public static function settings(): array {
		$labels = Settings::level_labels();

		return array(
			'uploadsUrl'         => rest_url( Upload_Routes::REST_NAMESPACE . '/uploads' ),
			'types'              => Uploads::types(),
			'heic'               => Heic_Converter::available(),
			'videoLimit'         => Settings::video_size_limit() * 1000000,
			'postersInBrowser'   => Videos::posters_in_browser(),
			'timeZone'           => wp_timezone_string(),
			'editUrl'            => admin_url( 'post.php' ),
			'finishUrl'          => Finish_Catches_Screen::url(),
			'unpublished'        => Catches::UNPUBLISHED,
			'refusals'           => array(
				'noHeic'  => Media_Pipeline::heic_refusal(),
				'refused' => Uploads::types_taken(),
			),
			'gear'               => array_map(
				static fn( string $kind ): array => array_map(
					static fn( Gear_Fields $item ): array => array(
						'id'    => $item->id,
						'name'  => $item->name,
						'label' => $item->label(),
					) + ( 'combo' === $kind ? array( 'parts' => $item->parts() ) : array() ),
					Gear::of_kind( $kind )
				),
				array_combine( self::GEAR_KINDS, self::GEAR_KINDS )
			),
			'locations'          => self::locations(),
			'newLocationsHidden' => self::new_locations_hidden(),
			'units'              => Settings::units(),
			'speciesList'        => Species_List::url(),
			'seesPositions'      => current_user_can( Permissions::SEE_EXACT_POSITIONS ),
			'privacyLevels'      => array(
				array(
					'value' => '',
					/* translators: %s: a privacy level, such as Approximate. */
					'label' => sprintf( __( 'The site\'s default: %s', 'creel' ), $labels[ Settings::privacy()->default_level ] ),
				),
				...array_map(
					static fn( string $level ): array => array(
						'value' => $level,
						'label' => $labels[ $level ],
					),
					Catches::OWN_PRIVACY_LEVELS
				),
			),
			'keptOrReleased'     => Catches::kept_or_released_choices(),
			'trophy'             => Icons::svg( 'trophy' ),
			'mapLook'            => Map_Look::pin_map( Settings::maps() )->to_script(),
			'conditionNames'     => array(
				'skies'       => Conditions::skies(),
				'sunStages'   => Conditions::sun_stages(),
				'moonPhases'  => Conditions::moon_phases(),
				'trends'      => Conditions::pressure_trends(),
				'points'      => Conditions::compass_points(),
				'settingsUrl' => admin_url( 'options-general.php?page=' . Settings_Screen::PAGE ),
			),
		);
	}

	/**
	 * The locations the location fields offer, each with whether it's Hidden, which titles made from
	 * them leave out.
	 *
	 * @return array<int, array{id: int, name: string, hidden: bool}>
	 */
	public static function locations(): array {
		return array_map(
			static fn( \WP_Term $location ): array => array(
				'id'     => $location->term_id,
				'name'   => Locations::plain_name( $location ),
				'hidden' => Privacy_Rules::HIDDEN === Locations::level_in_effect( $location->term_id ),
			),
			Locations::all()
		);
	}

	/**
	 * Whether a location not made yet would be Hidden, by the site's default level.
	 */
	public static function new_locations_hidden(): bool {
		return Privacy_Rules::HIDDEN === Settings::privacy()->default_level;
	}

	/**
	 * The Catches menu.
	 */
	private static function parent(): string {
		return 'edit.php?post_type=' . Catches::POST_TYPE;
	}
}
