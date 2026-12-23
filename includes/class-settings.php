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
 * creel's site-wide settings, kept in one option: what the rest of creel reads, and what
 * Settings › creel (Settings_Screen) and a moved journal set.
 */
final class Settings {

	/**
	 * The option that holds every setting.
	 */
	public const OPTION = 'creel_settings';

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
	public const FADE_TO_LEVELS = array( Privacy_Rules::APPROXIMATE, Privacy_Rules::LOCATION_NAME );

	/**
	 * The longest exact period creel accepts, in days: about a hundred years.
	 */
	public const LONGEST_EXACT_PERIOD = 36500;

	/**
	 * The longest suggestion distance creel accepts, in kilometres.
	 */
	public const LONGEST_SUGGESTION_DISTANCE = 100;

	/**
	 * The biggest size limit creel accepts for clips, in MB: about an hour of 4K.
	 */
	public const BIGGEST_VIDEO_SIZE_LIMIT = 100000;

	/**
	 * What the option holds that a move to another site leaves behind (see to_move()).
	 */
	private const NOT_MOVED = array( 'delete_data', 'look_up_weather', 'look_up_gauges', 'api_data_gov_key' );

	/**
	 * The option that holds the settings a moved journal came with, while the angler hasn't chosen
	 * between them and creel's here, or that says once that creel here took them. Its settings are
	 * as creel_settings holds them, so an upgrade step that changes those changes these too.
	 */
	private const IMPORTED_OPTION = 'creel_imported_settings';

	/**
	 * Whether creel is writing settings it made itself (see write()).
	 *
	 * @var bool
	 */
	private static bool $writing = false;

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
	 * The settings to save from some sent, such as by Settings › creel: the saved settings, with
	 * each sent one creel knows over them where it accepts the value. A value it doesn't accept
	 * keeps the one saved before. Settings creel is writing itself are clean already, and whole (see
	 * write()), so they're saved as they are.
	 *
	 * @param array<string, mixed> $sent The settings sent.
	 * @return array<string, mixed> The settings to save.
	 */
	public static function to_save( array $sent ): array {
		if ( self::$writing ) {
			return $sent;
		}

		return self::sanitize_over( self::saved(), $sent );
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
		// A switch for each filter the angler offers: the form sends 0 before each tick, so a switch
		// saved without it is left as it was.
		if ( is_array( $input['filters_offered'] ?? null ) ) {
			$switches = is_array( $settings['filters_offered'] ?? null ) ? $settings['filters_offered'] : array();
			foreach ( Catch_Filters::FILTERS as $filter ) {
				if ( array_key_exists( $filter, $input['filters_offered'] ) ) {
					$switches[ $filter ] = in_array( $input['filters_offered'][ $filter ], array( true, '1', 1 ), true );
				}
			}
			$settings['filters_offered'] = array_intersect_key( $switches, array_flip( Catch_Filters::FILTERS ) );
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
		if ( in_array( $input['icon_style'] ?? null, Icons::STYLES, true ) ) {
			$settings['icon_style'] = $input['icon_style'];
		}
		// A colour of the theme's palette, or '' for the theme's accent.
		$icon_colour = $input['icon_colour'] ?? null;
		if ( is_string( $icon_colour ) && ( '' === $icon_colour || array_key_exists( $icon_colour, Look::palette() ) ) ) {
			$settings['icon_colour'] = $icon_colour;
		}
		if ( in_array( $input['ribbon_colour'] ?? null, Look::RIBBON_COLOURS, true ) ) {
			$settings['ribbon_colour'] = $input['ribbon_colour'];
		}
		// Kept whichever ribbon colour is picked, so Custom comes back with it.
		$custom_ribbon = self::picker_colour( $input['custom_ribbon_colour'] ?? null );
		if ( null !== $custom_ribbon ) {
			$settings['custom_ribbon_colour'] = $custom_ribbon;
		}
		if ( in_array( $input['video_quality'] ?? null, Video_Quality::QUALITIES, true ) ) {
			$settings['video_quality'] = $input['video_quality'];
		}
		// The form sends 0 before the tick, so a setting saved without it is left as it was.
		if ( array_key_exists( 'keep_video_originals', $input ) ) {
			$settings['keep_video_originals'] = in_array( $input['keep_video_originals'], array( true, '1', 1 ), true );
		}
		if ( array_key_exists( 'look_up_weather', $input ) ) {
			$settings['look_up_weather'] = in_array( $input['look_up_weather'], array( true, '1', 1 ), true );
		}
		if ( array_key_exists( 'look_up_gauges', $input ) ) {
			$settings['look_up_gauges'] = in_array( $input['look_up_gauges'], array( true, '1', 1 ), true );
		}
		// An emptied key is forgotten: the USGS is then asked without one.
		if ( array_key_exists( 'api_data_gov_key', $input ) ) {
			$settings['api_data_gov_key'] = trim( sanitize_text_field( (string) $input['api_data_gov_key'] ) );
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
	 * and their cells at a new cell size, and sessions' made titles with a new default level. Once
	 * "Look up the weather" is ticked, every catch's weather is looked up, and once "Look up river
	 * gauges" is, or its key changes, every catch's water. Hooked to update_option_creel_settings.
	 *
	 * @param mixed $before The settings before.
	 * @param mixed $after  The settings now.
	 */
	public static function after_change( mixed $before, mixed $after ): void {
		// What creel writes itself, it follows itself.
		if ( self::$writing ) {
			return;
		}

		// Ticking "Look up the weather" looks up every catch's.
		if ( self::looks_up_weather_in( $after ) && ! self::looks_up_weather_in( $before ) ) {
			Conditions_Queue::queue_all( Conditions::WEATHER );
		}
		// Ticking "Look up river gauges" looks up every catch's water, and so does a new key, for
		// the lookups a missing or wrong one failed.
		if ( self::looks_up_gauges_in( $after ) && ( ! self::looks_up_gauges_in( $before ) || self::api_data_gov_key_in( $after ) !== self::api_data_gov_key_in( $before ) ) ) {
			Conditions_Queue::queue_all( Conditions::WATER );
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
			self::use_imported( $imported );
			update_option( self::IMPORTED_OPTION, array( 'taken' => true ), false );
		} elseif ( self::differences( self::saved(), $imported ) ) {
			update_option( self::IMPORTED_OPTION, array( 'settings' => $imported ), false );
		} else {
			delete_option( self::IMPORTED_OPTION );
		}

		self::remake( $made_by, self::units(), self::privacy() );
	}

	/**
	 * Whether creel here took the settings a moved journal came with, as it wasn't set up yet (see
	 * take_imported()), since this was last asked: it's said once.
	 */
	public static function took_imported_since_asked(): bool {
		$state = get_option( self::IMPORTED_OPTION );
		if ( ! is_array( $state ) || empty( $state['taken'] ) ) {
			return false;
		}

		delete_option( self::IMPORTED_OPTION );

		return true;
	}

	/**
	 * While the angler hasn't chosen between creel's settings here and those a moved journal came
	 * with, the settings that differ, named as the angler knows them; otherwise null.
	 *
	 * @return array<int, string>|null The names, in the screen's order, or null.
	 */
	public static function differences_from_imported(): ?array {
		$imported = self::imported();

		return null === $imported ? null : self::differences( self::saved(), $imported );
	}

	/**
	 * Settles which settings creel uses after a move, while the angler hasn't chosen: those the
	 * moved journal came with, or creel's here. The records follow the settings now in effect.
	 *
	 * @param bool $use_imported Whether to use the moved journal's settings, rather than keep these.
	 */
	public static function settle_imported( bool $use_imported ): void {
		$imported = self::imported();
		if ( null === $imported ) {
			return;
		}

		$made_by = array( array( self::units(), self::privacy() ) );
		if ( $use_imported ) {
			self::use_imported( $imported );
		}
		delete_option( self::IMPORTED_OPTION );
		self::remake( $made_by, self::units(), self::privacy() );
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
	 * @return bool Whether the site had no settings: a fresh install.
	 */
	public static function seed(): bool {
		// Passing false skips the default register_setting() gives in wp-admin, where it would hide a fresh install.
		$saved  = get_option( self::OPTION, false );
		$fresh  = false === $saved;
		$saved  = is_array( $saved ) ? $saved : array();
		$seeded = $saved + self::starting();
		if ( $seeded !== $saved ) {
			update_option( self::OPTION, $seeded );
		}

		return $fresh;
	}

	/**
	 * The settings an export carries to another site (see Journal_Export): all the angler set, but
	 * whether deleting creel deletes its data and whether it looks up the weather and river gauges,
	 * which are each site's own choice: a site sends nothing to Open-Meteo or the USGS until its
	 * angler ticks it there. Nor does the api.data.gov key leave the site.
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
	 * The filters visitors are offered on the Catches page, the Map page and any filtered Catch
	 * list or map (see Catch_Filters_Html), by their names in the address, in the filter bar's
	 * order (Catch_Filters::FILTERS). Each is offered till the angler switches it off: one missing
	 * from the settings is on, so a fresh install offers them all.
	 *
	 * @return string[]
	 */
	public static function filters_offered(): array {
		return self::filters_offered_in( self::saved() );
	}

	/**
	 * The filters some settings offer.
	 *
	 * @param array<string, mixed> $settings The settings, as the option holds them.
	 * @return string[]
	 */
	private static function filters_offered_in( array $settings ): array {
		$switches = is_array( $settings['filters_offered'] ?? null ) ? $settings['filters_offered'] : array();

		return array_values( array_filter( Catch_Filters::FILTERS, static fn( string $filter ): bool => false !== ( $switches[ $filter ] ?? true ) ) );
	}

	/**
	 * The site's map settings. A setting that isn't saved, or that creel doesn't accept, is a fresh
	 * install's.
	 */
	public static function maps(): Map_Settings {
		return Map_Settings::from( self::saved() );
	}

	/**
	 * How creel's blocks draw their icons: Icons::LINE, Icons::TWO_TONE (the default) or Icons::COLOUR.
	 */
	public static function icon_style(): string {
		return self::icon_style_in( self::saved() );
	}

	/**
	 * The icon style some settings give.
	 *
	 * @param array<string, mixed> $settings The settings, as the option holds them.
	 */
	private static function icon_style_in( array $settings ): string {
		$style = $settings['icon_style'] ?? null;

		return in_array( $style, Icons::STYLES, true ) ? $style : Icons::TWO_TONE;
	}

	/**
	 * The icon colour picked for Line and Two-tone: a colour of the theme's palette, by slug, or ''
	 * for the theme's accent. Look::icon_colour() gives it as CSS.
	 */
	public static function icon_colour(): string {
		return self::icon_colour_in( self::saved() );
	}

	/**
	 * The icon colour some settings give.
	 *
	 * @param array<string, mixed> $settings The settings, as the option holds them.
	 */
	private static function icon_colour_in( array $settings ): string {
		$colour = $settings['icon_colour'] ?? '';

		return is_string( $colour ) ? $colour : '';
	}

	/**
	 * The colour of the ribbon a personal best's trophy hangs from: Look::RIBBON_SAME_AS_ICONS (the
	 * default), Look::RIBBON_THEME_ACCENT or Look::RIBBON_CUSTOM, whose colour is custom_ribbon_colour().
	 */
	public static function ribbon_colour(): string {
		return self::ribbon_colour_in( self::saved() );
	}

	/**
	 * The ribbon colour some settings give.
	 *
	 * @param array<string, mixed> $settings The settings, as the option holds them.
	 */
	private static function ribbon_colour_in( array $settings ): string {
		$colour = $settings['ribbon_colour'] ?? null;

		return in_array( $colour, Look::RIBBON_COLOURS, true ) ? $colour : Look::RIBBON_SAME_AS_ICONS;
	}

	/**
	 * The colour picked for a Custom ribbon, as #rrggbb: Colour's blue until one's picked. It's
	 * kept while another ribbon colour is picked.
	 */
	public static function custom_ribbon_colour(): string {
		return self::custom_ribbon_colour_in( self::saved() );
	}

	/**
	 * The Custom ribbon colour some settings give.
	 *
	 * @param array<string, mixed> $settings The settings, as the option holds them.
	 */
	private static function custom_ribbon_colour_in( array $settings ): string {
		return self::picker_colour( $settings['custom_ribbon_colour'] ?? null ) ?? Icons::COLOUR_RIBBON;
	}

	/**
	 * A colour as a colour picker gives it and shows it: #rrggbb, in lower case.
	 *
	 * @param mixed $colour The colour, such as #C0392B.
	 * @return string|null The colour, or null for anything else.
	 */
	private static function picker_colour( mixed $colour ): ?string {
		return is_string( $colour ) && 1 === preg_match( '/^#[0-9a-f]{6}$/i', $colour ) ? strtolower( $colour ) : null;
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
	 * Whether creel looks up each catch's weather from Open-Meteo (see Conditions_Queue): off until
	 * the angler ticks it, as nothing is sent anywhere before.
	 */
	public static function looks_up_weather(): bool {
		return self::looks_up_weather_in( self::saved() );
	}

	/**
	 * Whether some settings look up the weather.
	 *
	 * @param mixed $settings The settings, as the option holds them.
	 */
	private static function looks_up_weather_in( mixed $settings ): bool {
		return is_array( $settings ) && true === ( $settings['look_up_weather'] ?? false );
	}

	/**
	 * Whether creel looks up the water conditions of catches at a location with a gauge, from the
	 * USGS (see Conditions_Queue), and lists the gauges near a location's catches on its screen
	 * (see Location_Routes): off until the angler ticks it, as nothing is sent anywhere before.
	 */
	public static function looks_up_gauges(): bool {
		return self::looks_up_gauges_in( self::saved() );
	}

	/**
	 * Whether some settings look up river gauges.
	 *
	 * @param mixed $settings The settings, as the option holds them.
	 */
	private static function looks_up_gauges_in( mixed $settings ): bool {
		return is_array( $settings ) && true === ( $settings['look_up_gauges'] ?? false );
	}

	/**
	 * The api.data.gov key the USGS is asked with (see Gauge_Source), or '' to ask without one.
	 */
	public static function api_data_gov_key(): string {
		return self::api_data_gov_key_in( self::saved() );
	}

	/**
	 * The api.data.gov key in some settings.
	 *
	 * @param mixed $settings The settings, as the option holds them.
	 */
	private static function api_data_gov_key_in( mixed $settings ): string {
		return is_array( $settings ) && is_string( $settings['api_data_gov_key'] ?? null ) ? $settings['api_data_gov_key'] : '';
	}

	/**
	 * The site's own privacy settings, as its form shows them, whatever a moved journal came with.
	 */
	public static function own_privacy(): Privacy_Settings {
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
	 * Makes the settings a moved journal came with creel's here, but for what a move leaves behind.
	 *
	 * @param array<string, mixed> $imported The moved journal's settings, as take_imported() keeps them.
	 */
	private static function use_imported( array $imported ): void {
		self::write( array_intersect_key( self::saved(), array_flip( self::NOT_MOVED ) ) + $imported );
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
			'filters_offered'        => self::filters_offered_in( $settings ),
			'icon_style'             => self::icon_style_in( $settings ),
			'icon_colour'            => self::icon_colour_in( $settings ),
			'ribbon_colour'          => Look::RIBBON_CUSTOM === self::ribbon_colour_in( $settings ) ? self::custom_ribbon_colour_in( $settings ) : self::ribbon_colour_in( $settings ),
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
			'filters_offered'        => __( 'Filters offered', 'creel' ),
			'icon_style'             => __( 'Icon style', 'creel' ),
			'icon_colour'            => __( 'Icon colour', 'creel' ),
			'ribbon_colour'          => __( 'Ribbon colour', 'creel' ),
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
	 * The settings creel starts with: those seed() gives a fresh install.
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
	 * The unit system a fresh install starts with: imperial when the site's language is US English,
	 * metric otherwise.
	 */
	private static function default_units(): string {
		return 'en_US' === get_locale() ? Units::IMPERIAL : Units::METRIC;
	}
}
