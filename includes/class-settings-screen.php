<?php
/**
 * Settings_Screen class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Settings › creel, where the angler sets creel's settings (see Settings), and the notice that asks
 * which settings to use after a moved journal brought its own.
 */
final class Settings_Screen {

	/**
	 * The settings screen's slug, and the Settings API page its sections belong to.
	 */
	public const PAGE = 'creel';

	/**
	 * The admin-post action that settles which settings creel uses after a move.
	 */
	public const CHOOSE = 'creel_imported_settings';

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
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'default'           => array(),
			)
		);

		add_settings_section( 'creel-general', __( 'General', 'creel' ), '__return_null', self::PAGE );
		add_settings_field( 'creel-units', __( 'Units', 'creel' ), array( self::class, 'render_units_field' ), self::PAGE, 'creel-general' );
		add_settings_field( 'creel-filters-offered', __( 'Filters offered', 'creel' ), array( self::class, 'render_filters_offered_field' ), self::PAGE, 'creel-general' );

		add_settings_section( 'creel-look', __( 'Look', 'creel' ), array( self::class, 'render_look_intro' ), self::PAGE );
		add_settings_field( 'creel-icon-style', __( 'Icon style', 'creel' ), array( self::class, 'render_icon_style_field' ), self::PAGE, 'creel-look' );
		add_settings_field( 'creel-icon-colour', __( 'Icon colour', 'creel' ), array( self::class, 'render_icon_colour_field' ), self::PAGE, 'creel-look' );
		add_settings_field( 'creel-ribbon-colour', __( 'Ribbon colour', 'creel' ), array( self::class, 'render_ribbon_colour_field' ), self::PAGE, 'creel-look' );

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

		add_settings_section( 'creel-conditions', __( 'Conditions', 'creel' ), '__return_null', self::PAGE );
		add_settings_field( 'creel-look-up-weather', __( 'Weather', 'creel' ), array( self::class, 'render_look_up_weather_field' ), self::PAGE, 'creel-conditions' );
		add_settings_field( 'creel-look-up-gauges', __( 'River gauges', 'creel' ), array( self::class, 'render_look_up_gauges_field' ), self::PAGE, 'creel-conditions' );
		add_settings_field( 'creel-api-data-gov-key', __( 'api.data.gov key', 'creel' ), array( self::class, 'render_api_data_gov_key_field' ), self::PAGE, 'creel-conditions', array( 'label_for' => 'creel-api-data-gov-key' ) );

		add_settings_section( 'creel-gear', __( 'Gear', 'creel' ), array( self::class, 'render_gear_intro' ), self::PAGE );
		add_settings_field( 'creel-paid-link-label', __( 'Paid link label', 'creel' ), array( self::class, 'render_paid_link_label_field' ), self::PAGE, 'creel-gear', array( 'label_for' => 'creel-paid-link-label' ) );
		add_settings_field( 'creel-disclosure', __( 'Disclosure', 'creel' ), array( self::class, 'render_disclosure_field' ), self::PAGE, 'creel-gear', array( 'label_for' => 'creel-disclosure' ) );

		// Without ffmpeg, clips play as uploaded: no web version's quality, and no originals kept
		// (render_page() adds those kept before, on a server with ffmpeg).
		$ffmpeg = Ffmpeg::available();
		add_settings_section( 'creel-videos', __( 'Videos', 'creel' ), $ffmpeg ? '__return_null' : array( self::class, 'render_videos_intro' ), self::PAGE );
		if ( $ffmpeg ) {
			add_settings_field( 'creel-video-quality', __( 'Quality', 'creel' ), array( self::class, 'render_video_quality_field' ), self::PAGE, 'creel-videos' );
		}
		add_settings_field( 'creel-video-size-limit', __( 'Size limit', 'creel' ), array( self::class, 'render_video_size_limit_field' ), self::PAGE, 'creel-videos', array( 'label_for' => 'creel-video-size-limit' ) );
		if ( $ffmpeg ) {
			add_settings_field( 'creel-video-originals', __( 'Originals', 'creel' ), array( self::class, 'render_video_originals_field' ), self::PAGE, 'creel-videos' );
		}

		add_settings_section( 'creel-data', __( 'Data', 'creel' ), '__return_null', self::PAGE );
		add_settings_field( 'creel-delete-data', __( 'Deleting creel', 'creel' ), array( self::class, 'render_delete_data_field' ), self::PAGE, 'creel-data' );
	}

	/**
	 * Prints Settings › creel.
	 */
	public static function render_page(): void {
		// Without ffmpeg, originals kept on a server with it, before the journal moved here, keep
		// Delete in a row of their own. Looked for here alone, as it reads every video's notes.
		if ( ! Ffmpeg::available() && Web_Versions::originals()['count'] ) {
			add_settings_field( 'creel-video-originals', __( 'Kept originals', 'creel' ), array( Video_Screens::class, 'render_originals' ), self::PAGE, 'creel-videos' );
		}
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
					<input type="radio" name="<?php echo esc_attr( Settings::OPTION ); ?>[units]" value="<?php echo esc_attr( $system ); ?>" <?php checked( Settings::units(), $system ); ?>>
					<?php echo esc_html( $label ); ?>
				</label><br>
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( 'Sizes are typed and shown in these units. Switching changes only how they\'re shown: creel keeps every size in metric.', 'creel' ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * Prints the Filters offered field: a box for each filter visitors may be offered, in the filter
	 * bar's order, each sent with a 0 before it, so an untick is saved.
	 */
	public static function render_filters_offered_field(): void {
		$offered = Settings::filters_offered();
		?>
		<fieldset aria-describedby="creel-filters-offered-help">
			<legend class="screen-reader-text"><?php esc_html_e( 'Filters offered', 'creel' ); ?></legend>
			<?php foreach ( Catch_Filters::FILTERS as $filter ) : ?>
				<?php $name = Settings::OPTION . '[filters_offered][' . $filter . ']'; ?>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="0">
				<label>
					<input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( in_array( $filter, $offered, true ) ); ?>>
					<?php echo esc_html( Catch_Filters_Html::filter_labels()[ $filter ] ); ?>
				</label><br>
			<?php endforeach; ?>
			<p class="description" id="creel-filters-offered-help"><?php esc_html_e( 'Visitors pick from these filters on the Catches page, the Map page and any filtered Catch list or map. A link from the Stats page still filters by one switched off.', 'creel' ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * Says what the Look section decides, the icons in the site's menus included, and where each
	 * block's card style is picked.
	 */
	public static function render_look_intro(): void {
		?>
		<p><?php esc_html_e( 'How creel\'s icons look across the site, on its blocks and in the site\'s menus. Each block\'s card style (Tint, Outline or Accent) is picked on the block, in the editor.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Prints the Icon style field: Line, Two-tone or Colour, each with a few icons drawn in it.
	 */
	public static function render_icon_style_field(): void {
		// The icons' drawing, in the theme's colours.
		wp_enqueue_style( Look::STYLE );
		wp_enqueue_global_styles_css_custom_properties();

		$colour  = Look::icon_colour();
		$choices = array(
			Icons::LINE     => __( 'Line', 'creel' ),
			Icons::TWO_TONE => __( 'Two-tone: lines over a faint tint', 'creel' ),
			Icons::COLOUR   => __( 'Colour: each icon in its own colours, the same on every site', 'creel' ),
		);
		?>
		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'Icon style', 'creel' ); ?></legend>
			<?php foreach ( $choices as $style => $label ) : ?>
				<label>
					<input type="radio" name="<?php echo esc_attr( Settings::OPTION ); ?>[icon_style]" value="<?php echo esc_attr( $style ); ?>" <?php checked( Settings::icon_style(), $style ); ?>>
					<span style="<?php echo esc_attr( 'font-size:1.25em;vertical-align:middle;' . Look::icon_properties( $style, $colour ) ); ?>">
						<?php echo Icons::svg( 'fish' ) . Icons::svg( 'ruler' ) . Icons::svg( 'calendar' ) . Icons::svg( 'pin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- creel's own drawings. ?>
					</span>
					<?php echo esc_html( $label ); ?>
				</label><br>
			<?php endforeach; ?>
		</fieldset>
		<?php
	}

	/**
	 * Prints the Icon colour field: the theme's accent, or another colour of its palette, each
	 * with a swatch.
	 */
	public static function render_icon_colour_field(): void {
		$palette = Look::palette();
		$accent  = Look::accent();
		$picked  = array_key_exists( Settings::icon_colour(), $palette ) ? Settings::icon_colour() : '';
		$choices = array(
			'' => null === $accent
				? array( __( 'The text colour, as the theme has no accent colour', 'creel' ), 'currentColor' )
				/* translators: %s: the name of a colour of the theme's, such as Accent. */
				: array( sprintf( __( 'The theme\'s accent: %s', 'creel' ), $palette[ $accent ]['name'] ), $palette[ $accent ]['colour'] ),
		);
		foreach ( $palette as $slug => $colour ) {
			$choices[ $slug ] = array( $colour['name'], $colour['colour'] );
		}
		?>
		<fieldset aria-describedby="creel-icon-colour-help">
			<legend class="screen-reader-text"><?php esc_html_e( 'Icon colour', 'creel' ); ?></legend>
			<?php foreach ( $choices as $slug => list( $label, $swatch ) ) : ?>
				<label>
					<input type="radio" name="<?php echo esc_attr( Settings::OPTION ); ?>[icon_colour]" value="<?php echo esc_attr( (string) $slug ); ?>" <?php checked( $picked, (string) $slug ); ?>>
					<span style="<?php echo esc_attr( 'display:inline-block;width:1.1em;height:1.1em;border-radius:50%;vertical-align:middle;box-shadow:inset 0 0 0 1px rgba(0,0,0,.25);background:' . $swatch ); ?>"></span>
					<?php echo esc_html( $label ); ?>
				</label><br>
			<?php endforeach; ?>
			<p class="description" id="creel-icon-colour-help"><?php esc_html_e( 'Line and Two-tone icons take this colour. On a block with a background colour picked, icons take the block\'s text colour instead.', 'creel' ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * Prints the Ribbon colour field: Same as icons, Theme accent or Custom, each with the
	 * personal best's trophy on its ribbon, drawn in the icon style saved as a page draws it, and
	 * Custom's colour picker beside it. Picking a colour there picks Custom (look-settings.js).
	 */
	public static function render_ribbon_colour_field(): void {
		// The samples' drawing, in the theme's colours.
		wp_enqueue_style( Look::STYLE );
		wp_enqueue_script( Assets::LOOK_SETTINGS );

		$style   = Settings::icon_style();
		$colour  = Look::icon_colour();
		$choices = array(
			Look::RIBBON_SAME_AS_ICONS => __( 'Same as icons', 'creel' ),
			Look::RIBBON_THEME_ACCENT  => __( 'Theme accent', 'creel' ),
			Look::RIBBON_CUSTOM        => __( 'Custom', 'creel' ),
		);
		?>
		<fieldset aria-describedby="creel-ribbon-colour-help">
			<legend class="screen-reader-text"><?php esc_html_e( 'Ribbon colour', 'creel' ); ?></legend>
			<?php foreach ( $choices as $choice => $label ) : ?>
				<label>
					<input type="radio" name="<?php echo esc_attr( Settings::OPTION ); ?>[ribbon_colour]" value="<?php echo esc_attr( $choice ); ?>" <?php checked( Settings::ribbon_colour(), $choice ); ?>>
					<span class="creel-ribbon-sample" style="<?php echo esc_attr( 'font-size:1.25em;vertical-align:middle;' . Look::icon_properties( $style, $colour, Look::ribbon_colour( $choice ) ) ); ?>">
						<?php echo Icons::ribbon( 'trophy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- creel's own drawing. ?>
					</span>
					<?php echo esc_html( $label ); ?>
				</label>
				<?php if ( Look::RIBBON_CUSTOM === $choice ) : ?>
					<input type="color" name="<?php echo esc_attr( Settings::OPTION ); ?>[custom_ribbon_colour]" value="<?php echo esc_attr( Settings::custom_ribbon_colour() ); ?>" aria-label="<?php esc_attr_e( 'Custom ribbon colour', 'creel' ); ?>" data-creel-custom-ribbon>
				<?php endif; ?>
				<br>
			<?php endforeach; ?>
			<p class="description" id="creel-ribbon-colour-help"><?php esc_html_e( 'The ribbon a personal best\'s trophy hangs from, on catch cards and Catch facts. Same as icons is blue with Colour icons, and the icon colour otherwise.', 'creel' ); ?></p>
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
		$cell         = Settings::cell_size_label( Settings::own_privacy()->cell_size );
		$descriptions = array(
			Privacy_Rules::EXACT         => __( 'the location name, and the exact position on the catch\'s own page', 'creel' ),
			/* translators: %s: a cell size, such as about 1 km. */
			Privacy_Rules::APPROXIMATE   => sprintf( __( 'the location name, and the cell (%s) the position falls in', 'creel' ), $cell ),
			Privacy_Rules::LOCATION_NAME => __( 'the location name, with no map', 'creel' ),
			Privacy_Rules::HIDDEN        => __( 'nothing about where', 'creel' ),
		);
		self::render_radios( 'default_level', __( 'Default privacy level', 'creel' ), Settings::own_privacy()->default_level, self::described( Settings::level_labels(), $descriptions ) );
		?>
		<p class="description"><?php esc_html_e( 'For catches whose location doesn\'t set its own level. A catch can only make itself more private.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Prints the Cell size field.
	 */
	public static function render_cell_size_field(): void {
		self::render_radios( 'cell_size', __( 'Cell size', 'creel' ), Settings::own_privacy()->cell_size, array_combine( Privacy_Rules::CELL_SIZES, array_map( array( Settings::class, 'cell_size_label' ), Privacy_Rules::CELL_SIZES ) ) );
		?>
		<p class="description"><?php esc_html_e( 'Approximate catches are shown as the fixed cell their position falls in, never at their exact position.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Prints the Exact period field: a number of days, or empty for none.
	 */
	public static function render_exact_period_field(): void {
		$days = Settings::own_privacy()->exact_period_days;
		?>
		<input type="number" id="creel-exact-period" name="<?php echo esc_attr( Settings::OPTION ); ?>[exact_period_days]" value="<?php echo esc_attr( $days ? (string) $days : '' ); ?>" min="1" max="<?php echo esc_attr( (string) Settings::LONGEST_EXACT_PERIOD ); ?>" step="1" class="small-text" aria-describedby="creel-exact-period-help">
		<?php esc_html_e( 'days', 'creel' ); ?>
		<p class="description" id="creel-exact-period-help"><?php esc_html_e( 'How many days after it was caught a catch may show its exact position. Once it\'s older than that, it shows no more than the fade-to level. Leave it empty to never fade.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Prints the Fade to field: Approximate or Location name only.
	 */
	public static function render_fade_to_field(): void {
		self::render_radios( 'fade_to', __( 'Fade to', 'creel' ), Settings::own_privacy()->fade_to, array_intersect_key( Settings::level_labels(), array_flip( Settings::FADE_TO_LEVELS ) ) );
	}

	/**
	 * Prints the Location suggestion distance field: a number of kilometres.
	 */
	public static function render_suggestion_distance_field(): void {
		?>
		<input type="number" id="creel-suggestion-distance" name="<?php echo esc_attr( Settings::OPTION ); ?>[suggestion_distance_km]" value="<?php echo esc_attr( (string) Settings::own_privacy()->suggestion_distance_km ); ?>" min="0.1" max="<?php echo esc_attr( (string) Settings::LONGEST_SUGGESTION_DISTANCE ); ?>" step="0.1" class="small-text" aria-describedby="creel-suggestion-distance-help">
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
			'shading'      => Map_Look::of( Settings::maps(), array() )->shading,
			'strength'     => Map_Look::of( Settings::maps(), array() )->strength,
			'map'          => Map_Data::every_catch() ?? Map_Data::none( '' ),
			'legend'       => array(
				'size' => Settings::cell_size_label( Settings::own_privacy()->cell_size ),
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
				<?php echo Map_Html::legend_box( '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Map_Html escapes it. ?>
			</div>
		</div>
		<p class="description"><?php esc_html_e( 'Your catches as an overview map shows them, with the choices below. Changes show here at once, and on your site once saved.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Prints the Base map field: a preset, or a custom tile address with its credit and highest zoom.
	 */
	public static function render_base_map_field(): void {
		$maps    = Settings::maps();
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
				<input type="url" id="creel-custom-tile-url" name="<?php echo esc_attr( Settings::OPTION ); ?>[custom_tile_url]" value="<?php echo esc_attr( $custom->url ?? '' ); ?>" class="large-text code" placeholder="https://tiles.example.com/{z}/{x}/{y}.png" aria-describedby="creel-custom-tile-url-help">
			</p>
			<p class="description" id="creel-custom-tile-url-help"><?php esc_html_e( 'Starting with https://, with {z}, {x} and {y} where the zoom, column and row go, and {s} for one of the provider\'s servers, if it has a, b and c.', 'creel' ); ?></p>
			<p>
				<label for="creel-custom-attribution"><?php esc_html_e( 'Credit', 'creel' ); ?></label><br>
				<input type="text" id="creel-custom-attribution" name="<?php echo esc_attr( Settings::OPTION ); ?>[custom_attribution]" value="<?php echo esc_attr( $custom->attribution ?? '' ); ?>" class="large-text" aria-describedby="creel-custom-attribution-help">
			</p>
			<p class="description" id="creel-custom-attribution-help"><?php esc_html_e( 'The credit the provider requires, shown in the map\'s corner. It may hold links.', 'creel' ); ?></p>
			<p>
				<label for="creel-custom-max-zoom"><?php esc_html_e( 'Highest zoom', 'creel' ); ?></label>
				<input type="number" id="creel-custom-max-zoom" name="<?php echo esc_attr( Settings::OPTION ); ?>[custom_max_zoom]" value="<?php echo esc_attr( (string) ( $custom->max_zoom ?? Base_Maps::CUSTOM_ZOOM ) ); ?>" min="1" max="<?php echo esc_attr( (string) Base_Maps::CLOSEST_ZOOM ); ?>" step="1" class="small-text">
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
			Settings::maps()->colours,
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
			Settings::maps()->water,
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
		$maps    = Settings::maps();
		$choices = array( '' => __( 'None', 'creel' ) ) + array_map( static fn( Base_Map $map ): string => $map->name, Base_Maps::presets() );
		if ( $maps->custom ) {
			$choices[ Base_Maps::CUSTOM ] = __( 'Custom tile address', 'creel' );
		}
		?>
		<select id="creel-second-base-map" name="<?php echo esc_attr( Settings::OPTION ); ?>[second_base_map]" aria-describedby="creel-second-base-map-help">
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
		$maps = Settings::maps();
		?>
		<input type="hidden" name="<?php echo esc_attr( Settings::OPTION ); ?>[map_legend]" value="0">
		<label>
			<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION ); ?>[map_legend]" value="1" <?php checked( $maps->legend ); ?>>
			<?php esc_html_e( 'Show the legend under overview maps', 'creel' ); ?>
		</label>
		<p>
			<label for="creel-map-legend-text"><?php esc_html_e( 'Wording', 'creel' ); ?></label><br>
			<input type="text" id="creel-map-legend-text" name="<?php echo esc_attr( Settings::OPTION ); ?>[map_legend_text]" value="<?php echo esc_attr( $maps->legend_text ); ?>" class="large-text" placeholder="<?php echo esc_attr( Map_Html::own_legend_sentence() ); ?>" aria-describedby="creel-map-legend-text-help">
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
		<input type="text" id="creel-paid-link-label" name="<?php echo esc_attr( Settings::OPTION ); ?>[paid_link_label]" value="<?php echo esc_attr( Settings::paid_link_label() ); ?>" class="regular-text" required aria-describedby="creel-paid-link-label-help">
		<p class="description" id="creel-paid-link-label-help"><?php esc_html_e( 'Shown after every affiliate link, in smaller text. It can\'t be turned off: emptying it keeps the label saved before.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Prints the Disclosure field.
	 */
	public static function render_disclosure_field(): void {
		?>
		<textarea id="creel-disclosure" name="<?php echo esc_attr( Settings::OPTION ); ?>[disclosure]" rows="3" class="large-text" required aria-describedby="creel-disclosure-help"><?php echo esc_textarea( Settings::disclosure() ); ?></textarea>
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
	 * Prints the line the Videos section opens with on a server without ffmpeg, where clips play
	 * as uploaded.
	 */
	public static function render_videos_intro(): void {
		?>
		<p><?php esc_html_e( 'This server has no ffmpeg, so clips play as uploaded: creel removes where each was filmed, but makes no smaller web version.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Prints the videos' Quality field: 1080p or 720p web versions.
	 */
	public static function render_video_quality_field(): void {
		self::render_radios(
			'video_quality',
			__( 'Quality', 'creel' ),
			Settings::video_quality()->name,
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
		<input type="hidden" name="<?php echo esc_attr( Settings::OPTION ); ?>[keep_video_originals]" value="0">
		<label>
			<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION ); ?>[keep_video_originals]" value="1" aria-describedby="creel-video-originals-help" <?php checked( Settings::keeps_video_originals() ); ?>>
			<?php esc_html_e( 'Keep uploaded video originals', 'creel' ); ?>
		</label>
		<p class="description" id="creel-video-originals-help"><?php esc_html_e( 'Keeps each clip as uploaded, without its metadata, besides its web version: never shown, and downloaded from the video\'s edit screen. It takes more space. Turning this on or off applies to clips uploaded from then on.', 'creel' ); ?></p>
		<?php
		Video_Screens::render_originals();
	}

	/**
	 * Prints the Conditions section's Weather field: whether creel looks up each catch's weather
	 * from Open-Meteo, with its terms beside it.
	 */
	public static function render_look_up_weather_field(): void {
		$help = sprintf(
			/* translators: %s: the address of Open-Meteo's terms. */
			__( 'Looks up each catch\'s sky, air temperature, wind and air pressure from Open-Meteo.com, in the background, soon after it\'s saved, and every catch already in your journal when ticked. Open-Meteo is sent only the catch\'s date and its position rounded to about 1 km. Its free service is for non-commercial use only: see <a href="%s">its terms</a>.', 'creel' ),
			esc_url( Weather_Source::TERMS )
		);
		?>
		<input type="hidden" name="<?php echo esc_attr( Settings::OPTION ); ?>[look_up_weather]" value="0">
		<label>
			<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION ); ?>[look_up_weather]" value="1" aria-describedby="creel-look-up-weather-help" <?php checked( Settings::looks_up_weather() ); ?>>
			<?php esc_html_e( 'Look up the weather', 'creel' ); ?>
		</label>
		<p class="description" id="creel-look-up-weather-help"><?php echo wp_kses( $help, array( 'a' => array( 'href' => true ) ) ); ?></p>
		<?php
	}

	/**
	 * Prints the Conditions section's River gauges field: whether creel looks up the water
	 * conditions of catches at a location with a gauge, from the USGS, with its policies beside it.
	 */
	public static function render_look_up_gauges_field(): void {
		$help = sprintf(
			/* translators: %s: the address of the USGS's policies and notices. */
			__( 'Lets each location pick a USGS gauge, from those near its catches, on its screen under Catches › Locations. Each catch at a location with a gauge then gets the river\'s flow, level and water temperature at the time it was caught, looked up in the background soon after it\'s saved, and every catch already in your journal when ticked. US gauges only. The USGS is sent only an area around a location\'s catches, the gauge picked and the catches\' times, never a position. Recent readings may be provisional. See <a href="%s">the USGS\'s policies</a>.', 'creel' ),
			esc_url( Gauge_Source::TERMS )
		);
		?>
		<input type="hidden" name="<?php echo esc_attr( Settings::OPTION ); ?>[look_up_gauges]" value="0">
		<label>
			<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION ); ?>[look_up_gauges]" value="1" aria-describedby="creel-look-up-gauges-help" <?php checked( Settings::looks_up_gauges() ); ?>>
			<?php esc_html_e( 'Look up river gauges', 'creel' ); ?>
		</label>
		<p class="description" id="creel-look-up-gauges-help"><?php echo wp_kses( $help, array( 'a' => array( 'href' => true ) ) ); ?></p>
		<?php
	}

	/**
	 * Prints the Conditions section's api.data.gov key field, which the USGS is asked with.
	 */
	public static function render_api_data_gov_key_field(): void {
		$help = sprintf(
			/* translators: %s: the address of the page that gives api.data.gov keys for the USGS. */
			__( 'Without a key, the USGS answers only a few lookups an hour, so looking up a whole journal takes days. <a href="%s">Get a free key</a>, which is sent to your email address, and paste it here. It stays on this site: a moved journal doesn\'t take it.', 'creel' ),
			esc_url( Gauge_Source::KEY_SIGNUP )
		);
		?>
		<input type="text" id="creel-api-data-gov-key" name="<?php echo esc_attr( Settings::OPTION ); ?>[api_data_gov_key]" value="<?php echo esc_attr( Settings::api_data_gov_key() ); ?>" class="regular-text code" autocomplete="off" spellcheck="false" aria-describedby="creel-api-data-gov-key-help">
		<p class="description" id="creel-api-data-gov-key-help"><?php echo wp_kses( $help, array( 'a' => array( 'href' => true ) ) ); ?></p>
		<?php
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
		<input type="hidden" name="<?php echo esc_attr( Settings::OPTION ); ?>[delete_data]" value="0">
		<label>
			<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION ); ?>[delete_data]" value="1" data-confirm="<?php echo esc_attr( $question ); ?>" aria-describedby="creel-delete-data-help" <?php checked( Settings::deletes_data() ); ?>>
			<?php esc_html_e( 'Delete all creel data when creel is deleted', 'creel' ); ?>
		</label>
		<p class="description" id="creel-delete-data-help"><?php esc_html_e( 'Off, deleting creel on the Plugins screen keeps your journal, for when creel is installed again; switching creel off always keeps it. On, deleting creel also deletes its catches, sessions, gear, species, locations and settings. Your photos and videos stay in the Media Library either way, and your posts and pages are never touched.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Prints the videos' Size limit field: a number of MB. Without ffmpeg, its description adds
	 * that visitors download clips at that size.
	 */
	public static function render_video_size_limit_field(): void {
		$help = __( 'The biggest clip creel\'s uploader takes, checked before a clip is sent. A longer clip can be trimmed on the phone first.', 'creel' );
		if ( ! Ffmpeg::available() ) {
			$help .= ' ' . __( 'Clips play as uploaded here, so a clip\'s size is what visitors download.', 'creel' );
		}
		?>
		<input type="number" id="creel-video-size-limit" name="<?php echo esc_attr( Settings::OPTION ); ?>[video_size_limit]" value="<?php echo esc_attr( (string) Settings::video_size_limit() ); ?>" min="1" max="<?php echo esc_attr( (string) Settings::BIGGEST_VIDEO_SIZE_LIMIT ); ?>" step="1" class="small-text" aria-describedby="creel-video-size-limit-help">
		<?php esc_html_e( 'MB', 'creel' ); ?>
		<p class="description" id="creel-video-size-limit-help"><?php echo esc_html( $help ); ?></p>
		<?php
	}

	/**
	 * Keeps the settings creel knows, with values it accepts. A value it doesn't accept keeps the
	 * one saved before. Hooked by register_setting().
	 *
	 * @param mixed $input The settings as sent.
	 * @return array<string, mixed> The settings to save.
	 */
	public static function sanitize( mixed $input ): array {
		return Settings::to_save( is_array( $input ) ? $input : array() );
	}

	/**
	 * Says what became of the settings a moved journal came with, to whoever can change creel's
	 * settings: once that creel here took them, or until the angler chooses, which differ from
	 * creel's here. Hooked to admin_notices.
	 */
	public static function render_imported_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( Settings::took_imported_since_asked() ) {
			wp_admin_notice( esc_html__( 'creel here wasn\'t set up yet, so it now uses the settings that came with the imported journal.', 'creel' ), array( 'type' => 'success' ) );
			return;
		}

		$differences = Settings::differences_from_imported();
		if ( null === $differences ) {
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
			esc_html( implode( wp_get_list_item_separator(), $differences ) )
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

		Settings::settle_imported( isset( $_GET['choice'] ) && 'use' === $_GET['choice'] );

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'options-general.php?page=' . self::PAGE ) );
		exit;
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
					<input type="radio" name="<?php echo esc_attr( Settings::OPTION . '[' . $setting . ']' ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( $current, $value ); ?>>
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
}
