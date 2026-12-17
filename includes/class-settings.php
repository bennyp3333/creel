<?php
/**
 * Settings class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * creel's site-wide settings, kept in one option and set on Settings › creel.
 */
final class Settings {

	/**
	 * The option that holds every setting.
	 */
	public const OPTION = 'creel_settings';

	/**
	 * The settings screen's slug, and the Settings API page its sections belong to.
	 */
	private const PAGE = 'creel';

	/**
	 * The privacy settings of a fresh install: nothing is exact until the angler chooses it, and
	 * nothing fades unless the angler turns it on.
	 */
	private const PRIVACY_DEFAULTS = array(
		'default_level'          => Privacy_Rules::APPROXIMATE,
		'cell_size'              => '1km',
		'exact_period_days'      => 0,
		'fade_to'                => Privacy_Rules::APPROXIMATE,
		'suggestion_distance_km' => 2,
	);

	/**
	 * The levels a catch can fade to once its exact period is over.
	 */
	private const FADE_TO_LEVELS = array( Privacy_Rules::APPROXIMATE, Privacy_Rules::LOCATION_NAME );

	/**
	 * The longest exact period creel accepts, in days: about a hundred years.
	 */
	private const LONGEST_EXACT_PERIOD = 36500;

	/**
	 * The longest suggestion distance creel accepts, in kilometres.
	 */
	private const LONGEST_SUGGESTION_DISTANCE = 100;

	/**
	 * The biggest size limit creel accepts for clips, in MB: about an hour of 4K.
	 */
	private const BIGGEST_VIDEO_SIZE_LIMIT = 100000;

	/**
	 * What the option holds that a move to another site leaves behind (see to_move()).
	 */
	private const NOT_MOVED = array( 'data_version', 'data_version_release', 'delete_data' );

	/**
	 * The option that holds the settings a moved journal came with, while the angler hasn't chosen
	 * between them and creel's here, or that says once that creel here took them. Its settings are
	 * as creel_settings holds them, so an upgrade step that changes those changes these too.
	 */
	public const IMPORTED_OPTION = 'creel_imported_settings';

	/**
	 * The admin-post action that settles which settings creel uses after a move.
	 */
	public const CHOOSE = 'creel_imported_settings';

	/**
	 * Whether creel is writing settings it made itself (see write()).
	 *
	 * @var bool
	 */
	private static bool $writing = false;

	/**
	 * Adds Settings › creel to wp-admin's menu. Hooked to admin_menu.
	 */
	public static function add_page(): void {
		add_options_page( __( 'creel settings', 'creel' ), 'creel', 'manage_options', self::PAGE, array( self::class, 'render_page' ) );
	}

	/**
	 * Registers the setting and the screen's sections and fields with the Settings API. Hooked to admin_init.
	 */
	public static function register(): void {
		register_setting(
			self::PAGE,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'default'           => array(),
			)
		);

		add_settings_section( 'creel-general', __( 'General', 'creel' ), '__return_null', self::PAGE );
		add_settings_field( 'creel-units', __( 'Units', 'creel' ), array( self::class, 'render_units_field' ), self::PAGE, 'creel-general' );

		add_settings_section( 'creel-privacy', __( 'Privacy', 'creel' ), array( self::class, 'render_privacy_intro' ), self::PAGE );
		add_settings_field( 'creel-default-level', __( 'Default privacy level', 'creel' ), array( self::class, 'render_default_level_field' ), self::PAGE, 'creel-privacy' );
		add_settings_field( 'creel-cell-size', __( 'Cell size', 'creel' ), array( self::class, 'render_cell_size_field' ), self::PAGE, 'creel-privacy' );
		add_settings_field( 'creel-exact-period', __( 'Exact period', 'creel' ), array( self::class, 'render_exact_period_field' ), self::PAGE, 'creel-privacy', array( 'label_for' => 'creel-exact-period' ) );
		add_settings_field( 'creel-fade-to', __( 'Fade to', 'creel' ), array( self::class, 'render_fade_to_field' ), self::PAGE, 'creel-privacy' );
		add_settings_field( 'creel-suggestion-distance', __( 'Location suggestion distance', 'creel' ), array( self::class, 'render_suggestion_distance_field' ), self::PAGE, 'creel-privacy', array( 'label_for' => 'creel-suggestion-distance' ) );

		add_settings_section( 'creel-maps', __( 'Maps', 'creel' ), array( self::class, 'render_maps_intro' ), self::PAGE );
		add_settings_field( 'creel-map-preview', __( 'Preview', 'creel' ), array( self::class, 'render_map_preview_field' ), self::PAGE, 'creel-maps' );
		add_settings_field( 'creel-base-map', __( 'Base map', 'creel' ), array( self::class, 'render_base_map_field' ), self::PAGE, 'creel-maps' );
		add_settings_field( 'creel-map-colours', __( 'Colours', 'creel' ), array( self::class, 'render_map_colours_field' ), self::PAGE, 'creel-maps' );
		add_settings_field( 'creel-map-water', __( 'Water', 'creel' ), array( self::class, 'render_map_water_field' ), self::PAGE, 'creel-maps' );
		add_settings_field( 'creel-second-base-map', __( 'Visitors\' switch', 'creel' ), array( self::class, 'render_second_base_map_field' ), self::PAGE, 'creel-maps', array( 'label_for' => 'creel-second-base-map' ) );
		add_settings_field( 'creel-map-legend', __( 'Legend', 'creel' ), array( self::class, 'render_map_legend_field' ), self::PAGE, 'creel-maps' );

		add_settings_section( 'creel-gear', __( 'Gear', 'creel' ), array( self::class, 'render_gear_intro' ), self::PAGE );
		add_settings_field( 'creel-paid-link-label', __( 'Paid link label', 'creel' ), array( self::class, 'render_paid_link_label_field' ), self::PAGE, 'creel-gear', array( 'label_for' => 'creel-paid-link-label' ) );
		add_settings_field( 'creel-disclosure', __( 'Disclosure', 'creel' ), array( self::class, 'render_disclosure_field' ), self::PAGE, 'creel-gear', array( 'label_for' => 'creel-disclosure' ) );

		add_settings_section( 'creel-videos', __( 'Videos', 'creel' ), '__return_null', self::PAGE );
		add_settings_field( 'creel-video-quality', __( 'Quality', 'creel' ), array( self::class, 'render_video_quality_field' ), self::PAGE, 'creel-videos' );
		add_settings_field( 'creel-video-size-limit', __( 'Size limit', 'creel' ), array( self::class, 'render_video_size_limit_field' ), self::PAGE, 'creel-videos', array( 'label_for' => 'creel-video-size-limit' ) );
		add_settings_field( 'creel-video-originals', __( 'Originals', 'creel' ), array( self::class, 'render_video_originals_field' ), self::PAGE, 'creel-videos' );

		add_settings_section( 'creel-data', __( 'Data', 'creel' ), '__return_null', self::PAGE );
		add_settings_field( 'creel-delete-data', __( 'Deleting creel', 'creel' ), array( self::class, 'render_delete_data_field' ), self::PAGE, 'creel-data' );
	}

	/**
	 * Prints Settings › creel.
	 */
	public static function render_page(): void {
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<?php Video_Screens::render_settings_notice(); ?>
			<form action="options.php" method="post">
				<?php
				settings_fields( self::PAGE );
				do_settings_sections( self::PAGE );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Prints the Units field: Imperial or Metric.
	 */
	public static function render_units_field(): void {
		$systems = array(
			Units::IMPERIAL => __( 'Imperial: inches, and pounds and ounces', 'creel' ),
			Units::METRIC   => __( 'Metric: centimetres and kilograms', 'creel' ),
		);
		?>
		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'Units', 'creel' ); ?></legend>
			<?php foreach ( $systems as $system => $label ) : ?>
				<label>
					<input type="radio" name="<?php echo esc_attr( self::OPTION ); ?>[units]" value="<?php echo esc_attr( $system ); ?>" <?php checked( self::units(), $system ); ?>>
					<?php echo esc_html( $label ); ?>
				</label><br>
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( 'Sizes are typed and shown in these units. Switching changes only how they\'re shown: creel keeps every size in metric.', 'creel' ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * Says what the Privacy section decides.
	 */
	public static function render_privacy_intro(): void {
		?>
		<p><?php esc_html_e( 'How much visitors see of where your catches were made. Each catch shows the most private of its own level, its location\'s level (or else the default below) and, once its exact period is over, the fade-to level.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Prints the Default privacy level field.
	 */
	public static function render_default_level_field(): void {
		$cell         = self::cell_size_label( self::own_privacy()->cell_size );
		$descriptions = array(
			Privacy_Rules::EXACT         => __( 'the location name, and the exact position on the catch\'s own page', 'creel' ),
			/* translators: %s: a cell size, such as about 1 km. */
			Privacy_Rules::APPROXIMATE   => sprintf( __( 'the location name, and the cell (%s) the position falls in', 'creel' ), $cell ),
			Privacy_Rules::LOCATION_NAME => __( 'the location name, with no map', 'creel' ),
			Privacy_Rules::HIDDEN        => __( 'nothing about where', 'creel' ),
		);
		self::render_radios( 'default_level', __( 'Default privacy level', 'creel' ), self::own_privacy()->default_level, self::described( self::level_labels(), $descriptions ) );
		?>
		<p class="description"><?php esc_html_e( 'For catches whose location doesn\'t set its own level. A catch can only make itself more private.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Prints the Cell size field.
	 */
	public static function render_cell_size_field(): void {
		self::render_radios( 'cell_size', __( 'Cell size', 'creel' ), self::own_privacy()->cell_size, array_combine( Privacy_Rules::CELL_SIZES, array_map( array( self::class, 'cell_size_label' ), Privacy_Rules::CELL_SIZES ) ) );
		?>
		<p class="description"><?php esc_html_e( 'Approximate catches are shown as the fixed cell their position falls in, never at their exact position.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Prints the Exact period field: a number of days, or empty for none.
	 */
	public static function render_exact_period_field(): void {
		$days = self::own_privacy()->exact_period_days;
		?>
		<input type="number" id="creel-exact-period" name="<?php echo esc_attr( self::OPTION ); ?>[exact_period_days]" value="<?php echo esc_attr( $days ? (string) $days : '' ); ?>" min="1" max="<?php echo esc_attr( (string) self::LONGEST_EXACT_PERIOD ); ?>" step="1" class="small-text" aria-describedby="creel-exact-period-help">
		<?php esc_html_e( 'days', 'creel' ); ?>
		<p class="description" id="creel-exact-period-help"><?php esc_html_e( 'How many days after it was caught a catch may show its exact position. Once it\'s older than that, it shows no more than the fade-to level. Leave it empty to never fade.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Prints the Fade to field: Approximate or Location name only.
	 */
	public static function render_fade_to_field(): void {
		self::render_radios( 'fade_to', __( 'Fade to', 'creel' ), self::own_privacy()->fade_to, array_intersect_key( self::level_labels(), array_flip( self::FADE_TO_LEVELS ) ) );
	}

	/**
	 * Prints the Location suggestion distance field: a number of kilometres.
	 */
	public static function render_suggestion_distance_field(): void {
		?>
		<input type="number" id="creel-suggestion-distance" name="<?php echo esc_attr( self::OPTION ); ?>[suggestion_distance_km]" value="<?php echo esc_attr( (string) self::own_privacy()->suggestion_distance_km ); ?>" min="0.1" max="<?php echo esc_attr( (string) self::LONGEST_SUGGESTION_DISTANCE ); ?>" step="0.1" class="small-text" aria-describedby="creel-suggestion-distance-help">
		<?php esc_html_e( 'km', 'creel' ); ?>
		<p class="description" id="creel-suggestion-distance-help"><?php esc_html_e( 'A catch with a position and no location gets the location of the nearest catch, drafts included, if that catch is within this distance. Farther away, its location is left for you to name.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Says what the Maps section decides.
	 */
	public static function render_maps_intro(): void {
		?>
		<p><?php esc_html_e( 'How creel\'s maps look across your site. Each Map block can pick its own base map, colours and water.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Prints the Maps section's live preview: an overview map of the journal's catches, drawn by the
	 * shared map code (src/map-settings.js) as the fields below say, before they're saved.
	 */
	public static function render_map_preview_field(): void {
		$colours       = array();
		$water_filters = array();
		foreach ( Base_Map_Filters::COLOURS as $choice ) {
			$colours[ $choice ] = Base_Map_Filters::colours_css( $choice );
			foreach ( Base_Maps::presets() as $id => $map ) {
				if ( $map->water ) {
					$water_filters[ $id ][ $choice ] = array( Base_Map_Filters::water_id( $map->water, $choice ) => Base_Map_Filters::water_svg( $map->water, $choice ) );
				}
			}
		}
		$preview = array(
			'baseMaps'     => array_map( static fn( Base_Map $map ): array => $map->to_script(), Base_Maps::presets() ),
			'outline'      => Base_Maps::outline()->to_script(),
			'colours'      => $colours,
			'waterFilters' => $water_filters,
			'shading'      => Map_Look::of( self::maps(), array() )->shading,
			'strength'     => Map_Look::of( self::maps(), array() )->strength,
			'map'          => Map_Data::every_catch() ?? Map_Data::none( '' ),
			'legend'       => array(
				'size' => self::cell_size_label( self::own_privacy()->cell_size ),
				'own'  => Map_Html::own_legend_sentence(),
			),
		);

		wp_enqueue_script( Assets::MAP_SETTINGS );
		wp_enqueue_style( Assets::MAP_SETTINGS );
		// The Map block's own legend.
		wp_enqueue_style( generate_block_asset_handle( 'creel/map', 'style' ) );
		?>
		<div class="creel-map-preview" data-creel-preview="<?php echo esc_attr( (string) wp_json_encode( $preview ) ); ?>" role="region" aria-label="<?php esc_attr_e( 'Preview of your maps', 'creel' ); ?>">
			<div class="creel-map-frame">
				<div class="creel-map"></div>
				<p class="creel-map-legend"></p>
			</div>
		</div>
		<p class="description"><?php esc_html_e( 'Your catches as an overview map shows them, with the choices below. Changes show here at once, and on your site once saved.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Prints the Base map field: a preset, or a custom tile address with its credit and highest zoom.
	 */
	public static function render_base_map_field(): void {
		$maps    = self::maps();
		$custom  = $maps->custom;
		$notes   = array(
			Base_Maps::OPENSTREETMAP => __( 'The standard street map, run by volunteers on a best-effort basis.', 'creel' ),
			Base_Maps::OPENTOPOMAP   => __( 'Contour lines and terrain, from one small volunteer server.', 'creel' ),
			Base_Maps::USGS_TOPO     => __( 'The US government\'s topo map: contours, water and public land. United States only.', 'creel' ),
			Base_Maps::USGS_IMAGERY  => __( 'Aerial photos. United States only.', 'creel' ),
		);
		$choices = array();
		foreach ( Base_Maps::presets() as $id => $map ) {
			/* translators: 1: a base map's name, such as OpenStreetMap. 2: what it is. */
			$choices[ $id ] = sprintf( __( '%1$s: %2$s', 'creel' ), $map->name, $notes[ $id ] );
		}
		$choices[ Base_Maps::CUSTOM ] = __( 'Custom tile address: any provider\'s, with the credit it asks for', 'creel' );
		self::render_radios( 'base_map', __( 'Base map', 'creel' ), $maps->base_map, $choices );
		?>
		<fieldset class="creel-custom-base-map">
			<legend class="screen-reader-text"><?php esc_html_e( 'Custom tile address', 'creel' ); ?></legend>
			<p>
				<label for="creel-custom-tile-url"><?php esc_html_e( 'Tile address', 'creel' ); ?></label><br>
				<input type="url" id="creel-custom-tile-url" name="<?php echo esc_attr( self::OPTION ); ?>[custom_tile_url]" value="<?php echo esc_attr( $custom->url ?? '' ); ?>" class="large-text code" placeholder="https://tiles.example.com/{z}/{x}/{y}.png" aria-describedby="creel-custom-tile-url-help">
			</p>
			<p class="description" id="creel-custom-tile-url-help"><?php esc_html_e( 'Starting with https://, with {z}, {x} and {y} where the zoom, column and row go, and {s} for one of the provider\'s servers, if it has a, b and c.', 'creel' ); ?></p>
			<p>
				<label for="creel-custom-attribution"><?php esc_html_e( 'Credit', 'creel' ); ?></label><br>
				<input type="text" id="creel-custom-attribution" name="<?php echo esc_attr( self::OPTION ); ?>[custom_attribution]" value="<?php echo esc_attr( $custom->attribution ?? '' ); ?>" class="large-text" aria-describedby="creel-custom-attribution-help">
			</p>
			<p class="description" id="creel-custom-attribution-help"><?php esc_html_e( 'The credit the provider requires, shown in the map\'s corner. It may hold links.', 'creel' ); ?></p>
			<p>
				<label for="creel-custom-max-zoom"><?php esc_html_e( 'Highest zoom', 'creel' ); ?></label>
				<input type="number" id="creel-custom-max-zoom" name="<?php echo esc_attr( self::OPTION ); ?>[custom_max_zoom]" value="<?php echo esc_attr( (string) ( $custom->max_zoom ?? Base_Maps::CUSTOM_ZOOM ) ); ?>" min="1" max="<?php echo esc_attr( (string) Base_Maps::CLOSEST_ZOOM ); ?>" step="1" class="small-text">
			</p>
		</fieldset>
		<?php
	}

	/**
	 * Prints the map Colours field: Full colour, Muted or Grey.
	 */
	public static function render_map_colours_field(): void {
		self::render_radios(
			'map_colours',
			__( 'Colours', 'creel' ),
			self::maps()->colours,
			array(
				Base_Map_Filters::FULL_COLOUR => __( 'Full colour', 'creel' ),
				Base_Map_Filters::MUTED       => __( 'Muted: faded, so the shading stands out', 'creel' ),
				Base_Map_Filters::GREY        => __( 'Grey', 'creel' ),
			)
		);
	}

	/**
	 * Prints the map Water field: As drawn, Bolder blue or Outlined.
	 */
	public static function render_map_water_field(): void {
		self::render_radios(
			'map_water',
			__( 'Water', 'creel' ),
			self::maps()->water,
			array(
				Map_Look::AS_DRAWN => __( 'As drawn', 'creel' ),
				Map_Look::BOLDER   => __( 'Bolder blue: on OpenStreetMap, OpenTopoMap and USGS Topo', 'creel' ),
				Map_Look::OUTLINED => __( 'Outlined: USGS\'s rivers and lakes over any base map, in the United States only', 'creel' ),
			)
		);
	}

	/**
	 * Prints the Visitors' switch field: no switch, or a second base map visitors can switch to.
	 */
	public static function render_second_base_map_field(): void {
		$maps    = self::maps();
		$choices = array( '' => __( 'None', 'creel' ) ) + array_map( static fn( Base_Map $map ): string => $map->name, Base_Maps::presets() );
		if ( $maps->custom ) {
			$choices[ Base_Maps::CUSTOM ] = __( 'Custom tile address', 'creel' );
		}
		?>
		<select id="creel-second-base-map" name="<?php echo esc_attr( self::OPTION ); ?>[second_base_map]" aria-describedby="creel-second-base-map-help">
			<?php foreach ( $choices as $value => $label ) : ?>
				<option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( $maps->second_base_map, (string) $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<p class="description" id="creel-second-base-map-help"><?php esc_html_e( 'A second base map visitors can switch to, from a button in each map\'s corner.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Prints the Legend field: whether overview maps show it, and its wording.
	 */
	public static function render_map_legend_field(): void {
		$maps = self::maps();
		?>
		<input type="hidden" name="<?php echo esc_attr( self::OPTION ); ?>[map_legend]" value="0">
		<label>
			<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[map_legend]" value="1" <?php checked( $maps->legend ); ?>>
			<?php esc_html_e( 'Show the legend under overview maps', 'creel' ); ?>
		</label>
		<p>
			<label for="creel-map-legend-text"><?php esc_html_e( 'Wording', 'creel' ); ?></label><br>
			<input type="text" id="creel-map-legend-text" name="<?php echo esc_attr( self::OPTION ); ?>[map_legend_text]" value="<?php echo esc_attr( $maps->legend_text ); ?>" class="large-text" placeholder="<?php echo esc_attr( Map_Html::own_legend_sentence() ); ?>" aria-describedby="creel-map-legend-text-help">
		</p>
		<p class="description" id="creel-map-legend-text-help"><?php esc_html_e( 'Shown after "Fewer … More". {size} stands for the cell size, such as about 1 km. Leave it empty for creel\'s own wording.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Says what the Gear section decides.
	 */
	public static function render_gear_intro(): void {
		?>
		<p><?php esc_html_e( 'How the Gear page and creel\'s other lists of gear tell readers that a shop link earns you money. Tick "Affiliate link" on each such link in Gear.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Prints the Paid link label field.
	 */
	public static function render_paid_link_label_field(): void {
		?>
		<input type="text" id="creel-paid-link-label" name="<?php echo esc_attr( self::OPTION ); ?>[paid_link_label]" value="<?php echo esc_attr( self::paid_link_label() ); ?>" class="regular-text" required aria-describedby="creel-paid-link-label-help">
		<p class="description" id="creel-paid-link-label-help"><?php esc_html_e( 'Shown after every affiliate link, in smaller text. It can\'t be turned off: emptying it keeps the label saved before.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Prints the Disclosure field.
	 */
	public static function render_disclosure_field(): void {
		?>
		<textarea id="creel-disclosure" name="<?php echo esc_attr( self::OPTION ); ?>[disclosure]" rows="3" class="large-text" required aria-describedby="creel-disclosure-help"><?php echo esc_textarea( self::disclosure() ); ?></textarea>
		<p class="description" id="creel-disclosure-help">
			<?php esc_html_e( 'Shown once with each list of gear that has an affiliate link: at the top of the Gear list. Emptying it keeps the disclosure saved before.', 'creel' ); ?>
			<?php
			/* translators: %s: the sentence Amazon's Associates Program asks for, in its wording for the site's country. */
			echo esc_html( sprintf( __( 'Amazon Associates add Amazon\'s own sentence: "%s"', 'creel' ), __( 'As an Amazon Associate I earn from qualifying purchases.', 'creel' ) ) );
			?>
		</p>
		<?php
	}

	/**
	 * Prints the videos' Quality field: 1080p or 720p web versions.
	 */
	public static function render_video_quality_field(): void {
		self::render_radios(
			'video_quality',
			__( 'Quality', 'creel' ),
			self::video_quality()->name,
			array(
				Video_Quality::FULL_HD => __( '1080p, at about 6 Mbit/s', 'creel' ),
				Video_Quality::HD      => __( '720p, at about 3 Mbit/s: smaller files, for slower connections', 'creel' ),
			)
		);
		?>
		<p class="description"><?php esc_html_e( 'creel makes a web version of each clip in the background, which plays in every browser and takes the upload\'s place. A clip already within it is kept as it is. A new quality applies to clips uploaded from then on.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Prints the videos' Originals field: whether creel keeps each clip as uploaded besides its web
	 * version.
	 */
	public static function render_video_originals_field(): void {
		?>
		<input type="hidden" name="<?php echo esc_attr( self::OPTION ); ?>[keep_video_originals]" value="0">
		<label>
			<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[keep_video_originals]" value="1" aria-describedby="creel-video-originals-help" <?php checked( self::keeps_video_originals() ); ?>>
			<?php esc_html_e( 'Keep uploaded video originals', 'creel' ); ?>
		</label>
		<p class="description" id="creel-video-originals-help"><?php esc_html_e( 'Keeps each clip as uploaded, without its metadata, besides its web version: never shown, and downloaded from the video\'s edit screen. It takes more space. Turning this on or off applies to clips uploaded from then on.', 'creel' ); ?></p>
		<?php
		Video_Screens::render_originals();
	}

	/**
	 * Prints the Data section's tick: whether deleting creel deletes its data too. Ticking it asks
	 * to confirm, with how much it deletes (data-settings.js).
	 */
	public static function render_delete_data_field(): void {
		$counts   = Journal_Deletion::counts();
		$question = sprintf(
			/* translators: 1: a number of catches, such as 312 catches. 2: a number of fishing sessions, such as 85 sessions. 3: a number of gear items, such as 41 gear items. */
			__( 'When creel is deleted, this also deletes %1$s, %2$s, %3$s and creel\'s settings. This can\'t be undone.', 'creel' ),
			/* translators: %s: a number of catches. */
			sprintf( _n( '%s catch', '%s catches', $counts['catches'], 'creel' ), number_format_i18n( $counts['catches'] ) ),
			/* translators: %s: a number of fishing sessions. */
			sprintf( _n( '%s session', '%s sessions', $counts['sessions'], 'creel' ), number_format_i18n( $counts['sessions'] ) ),
			/* translators: %s: a number of gear items. */
			sprintf( _n( '%s gear item', '%s gear items', $counts['gear'], 'creel' ), number_format_i18n( $counts['gear'] ) )
		);
		wp_enqueue_script( Assets::DATA_SETTINGS );
		?>
		<input type="hidden" name="<?php echo esc_attr( self::OPTION ); ?>[delete_data]" value="0">
		<label>
			<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[delete_data]" value="1" data-confirm="<?php echo esc_attr( $question ); ?>" aria-describedby="creel-delete-data-help" <?php checked( self::deletes_data() ); ?>>
			<?php esc_html_e( 'Delete all creel data when creel is deleted', 'creel' ); ?>
		</label>
		<p class="description" id="creel-delete-data-help"><?php esc_html_e( 'Off, deleting creel on the Plugins screen keeps your journal, for when creel is installed again; switching creel off always keeps it. On, deleting creel also deletes its catches, sessions, gear, species, locations and settings. Your photos and videos stay in the Media Library either way, and your posts and pages are never touched.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Prints the videos' Size limit field: a number of MB.
	 */
	public static function render_video_size_limit_field(): void {
		?>
		<input type="number" id="creel-video-size-limit" name="<?php echo esc_attr( self::OPTION ); ?>[video_size_limit]" value="<?php echo esc_attr( (string) self::video_size_limit() ); ?>" min="1" max="<?php echo esc_attr( (string) self::BIGGEST_VIDEO_SIZE_LIMIT ); ?>" step="1" class="small-text" aria-describedby="creel-video-size-limit-help">
		<?php esc_html_e( 'MB', 'creel' ); ?>
		<p class="description" id="creel-video-size-limit-help"><?php esc_html_e( 'The biggest clip creel\'s uploader takes, checked before a clip is sent. A longer clip can be trimmed on the phone first.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * The privacy levels as the angler reads them.
	 *
	 * @return array<string, string> Labels by level, least private first.
	 */
	public static function level_labels(): array {
		return array(
			Privacy_Rules::EXACT         => __( 'Exact', 'creel' ),
			Privacy_Rules::APPROXIMATE   => __( 'Approximate', 'creel' ),
			Privacy_Rules::LOCATION_NAME => __( 'Location name only', 'creel' ),
			Privacy_Rules::HIDDEN        => __( 'Hidden', 'creel' ),
		);
	}

	/**
	 * A cell size as readers see it, such as "about 1 km".
	 *
	 * @param string $size One of Privacy_Rules::CELL_SIZES.
	 */
	public static function cell_size_label( string $size ): string {
		return match ( $size ) {
			'250m'  => __( 'about 250 m', 'creel' ),
			'5km'   => __( 'about 5 km', 'creel' ),
			default => __( 'about 1 km', 'creel' ),
		};
	}

	/**
	 * Keeps the settings creel knows, with values it accepts. A value it doesn't accept keeps the
	 * one saved before. Hooked by register_setting().
	 *
	 * @param mixed $input The settings as sent.
	 * @return array<string, mixed> The settings to save.
	 */
	public static function sanitize( mixed $input ): array {
		// Settings creel writes itself are clean already, and whole (see write()).
		if ( self::$writing && is_array( $input ) ) {
			return $input;
		}

		return self::sanitize_over( self::saved(), is_array( $input ) ? $input : array() );
	}

	/**
	 * Keeps the settings creel knows from some sent, with values it accepts, over some settings.
	 *
	 * @param array<string, mixed> $settings The settings they're sent over.
	 * @param array<string, mixed> $input    The settings sent.
	 * @return array<string, mixed> The settings to save.
	 */
	private static function sanitize_over( array $settings, array $input ): array {

		if ( in_array( $input['units'] ?? null, array( Units::IMPERIAL, Units::METRIC ), true ) ) {
			$settings['units'] = $input['units'];
		}
		if ( in_array( $input['default_level'] ?? null, Privacy_Rules::LEVELS, true ) ) {
			$settings['default_level'] = $input['default_level'];
		}
		if ( in_array( $input['cell_size'] ?? null, Privacy_Rules::CELL_SIZES, true ) ) {
			$settings['cell_size'] = $input['cell_size'];
		}
		if ( in_array( $input['fade_to'] ?? null, self::FADE_TO_LEVELS, true ) ) {
			$settings['fade_to'] = $input['fade_to'];
		}
		$distance = str_replace( ',', '.', trim( (string) ( $input['suggestion_distance_km'] ?? '' ) ) );
		if ( is_numeric( $distance ) && (float) $distance > 0 && (float) $distance <= self::LONGEST_SUGGESTION_DISTANCE ) {
			$settings['suggestion_distance_km'] = (float) $distance;
		}
		// The label and the disclosure are never empty: an empty one keeps the one saved before.
		$label = sanitize_text_field( (string) ( $input['paid_link_label'] ?? '' ) );
		if ( '' !== $label ) {
			$settings['paid_link_label'] = $label;
		}
		$disclosure = trim( sanitize_textarea_field( (string) ( $input['disclosure'] ?? '' ) ) );
		if ( '' !== $disclosure ) {
			$settings['disclosure'] = $disclosure;
		}
		if ( in_array( $input['video_quality'] ?? null, Video_Quality::QUALITIES, true ) ) {
			$settings['video_quality'] = $input['video_quality'];
		}
		// The form sends 0 before the tick, so a setting saved without it is left as it was.
		if ( array_key_exists( 'keep_video_originals', $input ) ) {
			$settings['keep_video_originals'] = in_array( $input['keep_video_originals'], array( true, '1', 1 ), true );
		}
		if ( array_key_exists( 'delete_data', $input ) ) {
			$settings['delete_data'] = in_array( $input['delete_data'], array( true, '1', 1 ), true );
		}
		$size_limit = trim( (string) ( $input['video_size_limit'] ?? '' ) );
		if ( ctype_digit( $size_limit ) && (int) $size_limit >= 1 && (int) $size_limit <= self::BIGGEST_VIDEO_SIZE_LIMIT ) {
			$settings['video_size_limit'] = (int) $size_limit;
		}
		$settings = self::sanitize_maps( $input, $settings );
		if ( array_key_exists( 'exact_period_days', $input ) ) {
			$days = trim( (string) $input['exact_period_days'] );
			if ( '' === $days ) {
				$settings['exact_period_days'] = 0;
			} elseif ( ctype_digit( $days ) && (int) $days <= self::LONGEST_EXACT_PERIOD ) {
				$settings['exact_period_days'] = (int) $days;
			}
		}

		// The data version has no field on the screen, so the screen's form keeps the saved one.
		// creel sets it itself (set_data_version() and seed()), in requests where this runs too.
		if ( is_numeric( $input['data_version'] ?? null ) && (int) $input['data_version'] >= 1 ) {
			$settings['data_version']         = (int) $input['data_version'];
			$settings['data_version_release'] = is_string( $input['data_version_release'] ?? null ) ? $input['data_version_release'] : '';
		}

		return $settings;
	}

	/**
	 * Keeps the map settings creel knows from some sent, with values it accepts, over the settings
	 * to save. A custom tile address is kept only with https, its place holders and a credit, and an
	 * empty one is forgotten; the base map and the visitors' switch can pick it once it's kept.
	 *
	 * @param array<string, mixed> $input    The settings as sent.
	 * @param array<string, mixed> $settings The settings to save.
	 * @return array<string, mixed> The settings to save, with the map settings.
	 */
	private static function sanitize_maps( array $input, array $settings ): array {
		if ( array_key_exists( 'custom_tile_url', $input ) ) {
			$url    = trim( (string) $input['custom_tile_url'] );
			$credit = trim( wp_kses( (string) ( $input['custom_attribution'] ?? '' ), array( 'a' => array( 'href' => true ) ) ) );
			$zoom   = trim( (string) ( $input['custom_max_zoom'] ?? '' ) );
			if ( '' === $url ) {
				unset( $settings['custom_tile_url'], $settings['custom_attribution'], $settings['custom_max_zoom'] );
			} elseif ( Base_Maps::is_tile_address( $url ) && '' !== $credit ) {
				$settings['custom_tile_url']    = $url;
				$settings['custom_attribution'] = $credit;
				$settings['custom_max_zoom']    = Base_Maps::custom( $url, $credit, ctype_digit( $zoom ) ? (int) $zoom : Base_Maps::CUSTOM_ZOOM )->max_zoom;
			} else {
				self::complain( 'creel-custom-tile-url', __( 'A custom tile address needs to start with https://, hold {z}, {x} and {y}, and come with its provider\'s credit. The one saved before is kept.', 'creel' ) );
			}
		}

		$saved = Map_Settings::from( $settings );
		foreach ( array( 'base_map', 'second_base_map' ) as $key ) {
			$id = $input[ $key ] ?? null;
			if ( ! is_string( $id ) ) {
				continue;
			}
			if ( ( 'second_base_map' === $key && '' === $id ) || $saved->map( $id ) ) {
				$settings[ $key ] = $id;
			} elseif ( Base_Maps::CUSTOM === $id ) {
				self::complain( 'creel-' . $key, __( 'There\'s no custom tile address to use yet, so that map is unchanged.', 'creel' ) );
			}
		}
		if ( in_array( $input['map_colours'] ?? null, Base_Map_Filters::COLOURS, true ) ) {
			$settings['map_colours'] = $input['map_colours'];
		}
		if ( in_array( $input['map_water'] ?? null, Map_Look::WATERS, true ) ) {
			$settings['map_water'] = $input['map_water'];
		}
		// Bolder blue needs the base map's water colour.
		if ( Map_Look::BOLDER === ( $settings['map_water'] ?? null ) && null === Map_Settings::from( $settings )->base()->water ) {
			$settings['map_water'] = Map_Look::AS_DRAWN;
		}
		// The form sends 0 before the tick, so a setting saved without it is left as it was.
		if ( array_key_exists( 'map_legend', $input ) ) {
			$settings['map_legend'] = in_array( $input['map_legend'], array( true, '1', 1 ), true );
		}
		if ( array_key_exists( 'map_legend_text', $input ) ) {
			$settings['map_legend_text'] = sanitize_text_field( (string) $input['map_legend_text'] );
		}

		return $settings;
	}

	/**
	 * Follows a change to the settings: catches' made titles are made again in a new unit system,
	 * and their cells at a new cell size, and sessions' made titles with a new default level.
	 * Hooked to update_option_creel_settings.
	 *
	 * @param mixed $before The settings before.
	 * @param mixed $after  The settings now.
	 */
	public static function after_change( mixed $before, mixed $after ): void {
		// What creel writes itself, it follows itself.
		if ( self::$writing ) {
			return;
		}

		self::remake(
			array( array( self::units_in( $before ), self::with_imported( self::privacy_in( is_array( $before ) ? $before : array() ) ) ) ),
			self::units_in( $after ),
			self::with_imported( self::privacy_in( is_array( $after ) ? $after : array() ) )
		);
	}

	/**
	 * Takes the settings a moved journal came with (see Journal_Import). Where creel here isn't set
	 * up yet, with no journal of its own and its settings as it started them, they become its
	 * settings, and a notice says so once. Otherwise, if any differs, a notice asks the angler which
	 * to use, and until then each privacy setting is whichever is more private, so no catch here is
	 * shown more than it was. The moved records, made by the settings they came with, follow those
	 * in effect.
	 *
	 * @param mixed $settings     The settings, as the export file holds them.
	 * @param bool  $journal_here Whether the site had catches, sessions or gear of its own.
	 */
	public static function take_imported( mixed $settings, bool $journal_here ): void {
		$imported = self::sanitize_over( array(), array_diff_key( is_array( $settings ) ? $settings : array(), array_flip( self::NOT_MOVED ) ) );
		$made_by  = array(
			array( self::units(), self::privacy() ),
			array( self::units_in( $imported ), self::privacy_in( $imported ) ),
		);

		if ( ! $journal_here && ! self::differences( self::saved(), self::starting() ) ) {
			self::write( array_intersect_key( self::saved(), array_flip( self::NOT_MOVED ) ) + $imported );
			update_option( self::IMPORTED_OPTION, array( 'taken' => true ), false );
		} elseif ( self::differences( self::saved(), $imported ) ) {
			update_option( self::IMPORTED_OPTION, array( 'settings' => $imported ), false );
		} else {
			delete_option( self::IMPORTED_OPTION );
		}

		self::remake( $made_by, self::units(), self::privacy() );
	}

	/**
	 * Says what became of the settings a moved journal came with, to whoever can change creel's
	 * settings: once that creel here took them, or until the angler chooses, which differ from
	 * creel's here. Hooked to admin_notices.
	 */
	public static function render_imported_notice(): void {
		$state = get_option( self::IMPORTED_OPTION );
		if ( ! is_array( $state ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( ! empty( $state['taken'] ) ) {
			delete_option( self::IMPORTED_OPTION );
			wp_admin_notice( esc_html__( 'creel here wasn\'t set up yet, so it now uses the settings that came with the imported journal.', 'creel' ), array( 'type' => 'success' ) );
			return;
		}

		$imported = self::imported();
		if ( null === $imported ) {
			return;
		}
		$choice  = static fn( string $choice, string $label, string $look ): string => sprintf(
			'<a href="%s" class="button %s">%s</a>',
			esc_url(
				wp_nonce_url(
					add_query_arg(
						array(
							'action' => self::CHOOSE,
							'choice' => $choice,
						),
						admin_url( 'admin-post.php' )
					),
					self::CHOOSE
				)
			),
			esc_attr( $look ),
			esc_html( $label )
		);
		$message = sprintf(
			/* translators: %s: the settings that differ, such as Units, Cell size. */
			esc_html__( 'The imported journal\'s settings differ from creel\'s here: %s. Until you choose, each privacy setting uses whichever is more private.', 'creel' ),
			esc_html( implode( wp_get_list_item_separator(), self::differences( self::saved(), $imported ) ) )
		);
		wp_admin_notice(
			'<p>' . $message . '</p><p>' . $choice( 'use', __( 'Use imported settings', 'creel' ), 'button-primary' ) . ' ' . $choice( 'keep', __( 'Keep these', 'creel' ), 'button-secondary' ) . '</p>',
			array(
				'type'           => 'warning',
				'paragraph_wrap' => false,
			)
		);
	}

	/**
	 * Settles which settings creel uses after a move: the imported journal's, or creel's here, then
	 * goes back. Hooked to admin_post_creel_imported_settings.
	 */
	public static function choose_imported(): void {
		check_admin_referer( self::CHOOSE );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You can\'t change creel\'s settings.', 'creel' ), 403 );
		}

		$imported = self::imported();
		if ( null !== $imported ) {
			$made_by = array( array( self::units(), self::privacy() ) );
			if ( isset( $_GET['choice'] ) && 'use' === $_GET['choice'] ) {
				self::write( array_intersect_key( self::saved(), array_flip( self::NOT_MOVED ) ) + $imported );
			}
			delete_option( self::IMPORTED_OPTION );
			self::remake( $made_by, self::units(), self::privacy() );
		}

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'options-general.php?page=' . self::PAGE ) );
		exit;
	}

	/**
	 * Follows the first save of the settings, which WordPress adds rather than changes. Until then
	 * the journal went by the default units. Hooked to add_option_creel_settings.
	 *
	 * @param string $option   The option's name.
	 * @param mixed  $settings The settings saved.
	 */
	public static function after_first_save( string $option, mixed $settings ): void {
		self::after_change( array(), $settings );
	}

	/**
	 * Gives a fresh install its starting settings, keeping any already saved. Called on activation.
	 *
	 * A fresh journal starts at the newest data version, since it has nothing in an older shape.
	 * Settings saved before creel kept a data version are at version 1.
	 *
	 * @param int $data_version The data version this creel's code expects.
	 */
	public static function seed( int $data_version ): void {
		// Passing false skips the default register_setting() gives in wp-admin, where it would hide a fresh install.
		$saved  = get_option( self::OPTION, false );
		$fresh  = false === $saved;
		$saved  = is_array( $saved ) ? $saved : array();
		$seeded = $saved + self::starting();
		if ( $fresh ) {
			$seeded += self::data_version_set( $data_version );
		}
		if ( $seeded !== $saved ) {
			update_option( self::OPTION, $seeded );
		}
	}

	/**
	 * The journal's data version: the shape creel's stored data is in. It's a whole number, separate
	 * from creel's release number, and goes up by one with each upgrade step (see Upgrades).
	 */
	public static function data_version(): int {
		$version = self::saved()['data_version'] ?? 1;

		// A whole number, though a copy of the settings may hold it as text.
		return is_numeric( $version ) ? max( 1, (int) $version ) : 1;
	}

	/**
	 * The release of creel that last set the data version, such as 0.6.0, or '' if none has.
	 */
	public static function data_version_release(): string {
		$release = self::saved()['data_version_release'] ?? '';

		return is_string( $release ) ? $release : '';
	}

	/**
	 * Records that the journal's data is now at a data version, set by this release of creel.
	 *
	 * @param int $version The data version.
	 */
	public static function set_data_version( int $version ): void {
		update_option( self::OPTION, self::data_version_set( $version ) + self::saved() );
	}

	/**
	 * The settings an export carries to another site (see Journal_Export): all the angler set, but
	 * the data version, which the export carries on its own, and whether deleting creel deletes its
	 * data, which is each site's own choice.
	 *
	 * @return array<string, mixed>
	 */
	public static function to_move(): array {
		return array_diff_key( self::saved(), array_flip( self::NOT_MOVED ) );
	}

	/**
	 * The privacy settings in effect: the site's, where a setting that isn't saved, or that creel
	 * doesn't accept, is a fresh install's. While the angler hasn't chosen between them and a moved
	 * journal's, each is whichever of the two is more private.
	 */
	public static function privacy(): Privacy_Settings {
		return self::with_imported( self::privacy_in( self::saved() ) );
	}

	/**
	 * The site's map settings. A setting that isn't saved, or that creel doesn't accept, is a fresh
	 * install's.
	 */
	public static function maps(): Map_Settings {
		return Map_Settings::from( self::saved() );
	}

	/**
	 * The label after every affiliate link, such as "(paid link)": never empty.
	 */
	public static function paid_link_label(): string {
		return self::paid_link_label_in( self::saved() );
	}

	/**
	 * The paid link label some settings give.
	 *
	 * @param array<string, mixed> $settings The settings, as the option holds them.
	 */
	private static function paid_link_label_in( array $settings ): string {
		$label = $settings['paid_link_label'] ?? '';

		return is_string( $label ) && '' !== trim( $label ) ? $label : __( '(paid link)', 'creel' );
	}

	/**
	 * The disclosure shown once with each list of gear that has an affiliate link: never empty.
	 */
	public static function disclosure(): string {
		return self::disclosure_in( self::saved() );
	}

	/**
	 * The disclosure some settings give.
	 *
	 * @param array<string, mixed> $settings The settings, as the option holds them.
	 */
	private static function disclosure_in( array $settings ): string {
		$disclosure = $settings['disclosure'] ?? '';

		return is_string( $disclosure ) && '' !== trim( $disclosure ) ? $disclosure : __( 'I earn a commission on purchases made through paid links here.', 'creel' );
	}

	/**
	 * The biggest clip creel's uploader takes, in MB (of a million bytes, as phones count them).
	 */
	public static function video_size_limit(): int {
		return self::video_size_limit_in( self::saved() );
	}

	/**
	 * The size limit some settings give clips, in MB.
	 *
	 * @param array<string, mixed> $settings The settings, as the option holds them.
	 */
	private static function video_size_limit_in( array $settings ): int {
		$limit = $settings['video_size_limit'] ?? null;

		return is_int( $limit ) && $limit >= 1 ? $limit : Videos::DEFAULT_SIZE_LIMIT;
	}

	/**
	 * The limits of videos' web versions: 1080p unless the angler chose 720p.
	 */
	public static function video_quality(): Video_Quality {
		return self::video_quality_in( self::saved() );
	}

	/**
	 * The limits some settings give videos' web versions.
	 *
	 * @param array<string, mixed> $settings The settings, as the option holds them.
	 */
	private static function video_quality_in( array $settings ): Video_Quality {
		return new Video_Quality( (string) ( $settings['video_quality'] ?? Video_Quality::FULL_HD ) );
	}

	/**
	 * Whether creel keeps each clip uploaded from now on as uploaded, besides its web version.
	 */
	public static function keeps_video_originals(): bool {
		return true === ( self::saved()['keep_video_originals'] ?? false );
	}

	/**
	 * The site's own privacy settings, as its form shows them, whatever a moved journal came with.
	 */
	private static function own_privacy(): Privacy_Settings {
		return self::privacy_in( self::saved() );
	}

	/**
	 * Some privacy settings, or the more private of each and those a moved journal came with while
	 * the angler hasn't chosen between them.
	 *
	 * @param Privacy_Settings $privacy The privacy settings.
	 */
	private static function with_imported( Privacy_Settings $privacy ): Privacy_Settings {
		$imported = self::imported();

		return null === $imported ? $privacy : $privacy->or_more_private( self::privacy_in( $imported ) );
	}

	/**
	 * The settings a moved journal came with, while the angler hasn't chosen between them and
	 * creel's here, or null.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function imported(): ?array {
		$state = get_option( self::IMPORTED_OPTION );

		return is_array( $state ) && is_array( $state['settings'] ?? null ) ? $state['settings'] : null;
	}

	/**
	 * Writes settings creel made itself, clean and whole, past the form's sanitizing, and without
	 * after_change(): its caller follows the change.
	 *
	 * @param array<string, mixed> $settings The settings.
	 */
	private static function write( array $settings ): void {
		self::$writing = true;
		try {
			update_option( self::OPTION, $settings );
		} finally {
			self::$writing = false;
		}
	}

	/**
	 * Makes again what settings in effect before made differently from those in effect now:
	 * catches' made titles in another unit system and their cells at another size, and sessions'
	 * made titles with another default level.
	 *
	 * @param array<int, array{string, Privacy_Settings}> $made_by The unit systems and privacy
	 *                                                             settings records were made by.
	 * @param string                                      $units   The unit system in effect now.
	 * @param Privacy_Settings                            $privacy The privacy settings in effect now.
	 */
	private static function remake( array $made_by, string $units, Privacy_Settings $privacy ): void {
		$any = static fn( callable $differs ): bool => array() !== array_filter( $made_by, $differs );
		if ( $any( static fn( array $by ): bool => $by[0] !== $units ) ) {
			Catches::remake_titles();
		}
		if ( $any( static fn( array $by ): bool => $by[1]->cell_size !== $privacy->cell_size ) ) {
			Catches::remake_cells();
		}
		// A session's made title never names a Hidden location, and the default may make one Hidden.
		if ( $any( static fn( array $by ): bool => $by[1]->default_level !== $privacy->default_level ) ) {
			Sessions::remake_titles();
		}
	}

	/**
	 * What differs between two sets of settings in what they do, named as the angler knows them.
	 *
	 * @param array<string, mixed> $settings The settings, as the option holds them.
	 * @param array<string, mixed> $others   The other settings.
	 * @return array<int, string> The names of the settings that differ, in the screen's order.
	 */
	private static function differences( array $settings, array $others ): array {
		$these  = self::in_effect( $settings );
		$others = self::in_effect( $others );

		return array_values( array_intersect_key( self::names(), array_diff_key( $these, array_intersect_assoc( array_map( 'serialize', $these ), array_map( 'serialize', $others ) ) ) ) );
	}

	/**
	 * What some settings do, setting by setting, with what creel does for any they lack.
	 *
	 * @param array<string, mixed> $settings The settings, as the option holds them.
	 * @return array<string, mixed>
	 */
	private static function in_effect( array $settings ): array {
		$privacy = self::privacy_in( $settings );
		$maps    = Map_Settings::from( $settings );

		return array(
			'units'                  => self::units_in( $settings ),
			'default_level'          => $privacy->default_level,
			'cell_size'              => $privacy->cell_size,
			'exact_period_days'      => $privacy->exact_period_days,
			'fade_to'                => $privacy->fade_to,
			'suggestion_distance_km' => $privacy->suggestion_distance_km,
			'base_map'               => array( $maps->base_map, $maps->custom ? get_object_vars( $maps->custom ) : null ),
			'map_colours'            => $maps->colours,
			'map_water'              => $maps->water,
			'second_base_map'        => $maps->second_base_map,
			'map_legend'             => array( $maps->legend, $maps->legend_text ),
			'paid_link_label'        => self::paid_link_label_in( $settings ),
			'disclosure'             => self::disclosure_in( $settings ),
			'video_quality'          => self::video_quality_in( $settings )->name,
			'video_size_limit'       => self::video_size_limit_in( $settings ),
			'keep_video_originals'   => true === ( $settings['keep_video_originals'] ?? false ),
		);
	}

	/**
	 * The settings in_effect() tells apart, named as the angler knows them, in the screen's order.
	 *
	 * @return array<string, string>
	 */
	private static function names(): array {
		return array(
			'units'                  => __( 'Units', 'creel' ),
			'default_level'          => __( 'Default privacy level', 'creel' ),
			'cell_size'              => __( 'Cell size', 'creel' ),
			'exact_period_days'      => __( 'Exact period', 'creel' ),
			'fade_to'                => __( 'Fade to', 'creel' ),
			'suggestion_distance_km' => __( 'Location suggestion distance', 'creel' ),
			'base_map'               => __( 'Base map', 'creel' ),
			'map_colours'            => __( 'Map colours', 'creel' ),
			'map_water'              => __( 'Map water', 'creel' ),
			'second_base_map'        => __( 'Visitors\' map switch', 'creel' ),
			'map_legend'             => __( 'Map legend', 'creel' ),
			'paid_link_label'        => __( 'Paid link label', 'creel' ),
			'disclosure'             => __( 'Disclosure', 'creel' ),
			'video_quality'          => __( 'Video quality', 'creel' ),
			'video_size_limit'       => __( 'Video size limit', 'creel' ),
			'keep_video_originals'   => __( 'Video originals', 'creel' ),
		);
	}

	/**
	 * The settings creel starts with: those seed() gives a fresh install, but its data version.
	 *
	 * @return array<string, mixed>
	 */
	private static function starting(): array {
		return array( 'units' => self::default_units() ) + self::PRIVACY_DEFAULTS;
	}

	/**
	 * Says what was wrong with a setting sent, on the screen that sent it. Settings sent another
	 * way, such as with a moved journal, have no screen to say it on.
	 *
	 * @param string $code    The error's code.
	 * @param string $message What was wrong.
	 */
	private static function complain( string $code, string $message ): void {
		if ( function_exists( 'add_settings_error' ) ) {
			add_settings_error( self::OPTION, $code, $message );
		}
	}

	/**
	 * Whether deleting creel deletes its data too: off unless the angler ticked it.
	 */
	public static function deletes_data(): bool {
		return true === ( self::saved()['delete_data'] ?? false );
	}

	/**
	 * The site's unit system: Units::IMPERIAL or Units::METRIC.
	 */
	public static function units(): string {
		return self::units_in( get_option( self::OPTION, array() ) );
	}

	/**
	 * The privacy settings some settings hold, with a fresh install's for any they lack.
	 *
	 * @param array<string, mixed> $settings The settings, as the option holds them.
	 */
	private static function privacy_in( array $settings ): Privacy_Settings {
		$days     = $settings['exact_period_days'] ?? 0;
		$distance = $settings['suggestion_distance_km'] ?? null;

		return new Privacy_Settings(
			default_level: in_array( $settings['default_level'] ?? null, Privacy_Rules::LEVELS, true ) ? $settings['default_level'] : self::PRIVACY_DEFAULTS['default_level'],
			cell_size: in_array( $settings['cell_size'] ?? null, Privacy_Rules::CELL_SIZES, true ) ? $settings['cell_size'] : self::PRIVACY_DEFAULTS['cell_size'],
			exact_period_days: is_int( $days ) && $days > 0 ? $days : 0,
			fade_to: in_array( $settings['fade_to'] ?? null, self::FADE_TO_LEVELS, true ) ? $settings['fade_to'] : self::PRIVACY_DEFAULTS['fade_to'],
			suggestion_distance_km: ( is_int( $distance ) || is_float( $distance ) ) && $distance > 0 ? (float) $distance : (float) self::PRIVACY_DEFAULTS['suggestion_distance_km'],
		);
	}

	/**
	 * Prints a setting as a group of radio buttons.
	 *
	 * @param string                $setting The setting's key in the option.
	 * @param string                $legend  What the group is called, for screen readers.
	 * @param string                $current The value saved.
	 * @param array<string, string> $choices Labels by value.
	 */
	private static function render_radios( string $setting, string $legend, string $current, array $choices ): void {
		?>
		<fieldset>
			<legend class="screen-reader-text"><?php echo esc_html( $legend ); ?></legend>
			<?php foreach ( $choices as $value => $label ) : ?>
				<label>
					<input type="radio" name="<?php echo esc_attr( self::OPTION . '[' . $setting . ']' ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( $current, $value ); ?>>
					<?php echo esc_html( $label ); ?>
				</label><br>
			<?php endforeach; ?>
		</fieldset>
		<?php
	}

	/**
	 * Labels with what each means after them, such as "Hidden: nothing about where".
	 *
	 * @param array<string, string> $labels       Labels by value.
	 * @param array<string, string> $descriptions What each means, by value.
	 * @return array<string, string>
	 */
	private static function described( array $labels, array $descriptions ): array {
		foreach ( $labels as $value => $label ) {
			/* translators: 1: a choice, such as Hidden. 2: what it means, such as nothing about where. */
			$labels[ $value ] = sprintf( __( '%1$s: %2$s', 'creel' ), $label, $descriptions[ $value ] );
		}

		return $labels;
	}

	/**
	 * The unit system some settings give the journal: the one they hold, or the default.
	 *
	 * @param mixed $settings The settings, as the option holds them.
	 */
	private static function units_in( mixed $settings ): string {
		$units = is_array( $settings ) ? ( $settings['units'] ?? '' ) : '';

		return in_array( $units, array( Units::IMPERIAL, Units::METRIC ), true ) ? $units : self::default_units();
	}

	/**
	 * The settings as saved, or none if there are none.
	 *
	 * @return array<string, mixed>
	 */
	private static function saved(): array {
		$saved = get_option( self::OPTION, array() );

		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * The settings that record a data version, set by this release of creel.
	 *
	 * @param int $version The data version.
	 * @return array<string, mixed>
	 */
	private static function data_version_set( int $version ): array {
		return array(
			'data_version'         => $version,
			'data_version_release' => Plugin::release(),
		);
	}

	/**
	 * The unit system a fresh install starts with: imperial when the site's language is US English,
	 * metric otherwise.
	 */
	private static function default_units(): string {
		return 'en_US' === get_locale() ? Units::IMPERIAL : Units::METRIC;
	}
}
