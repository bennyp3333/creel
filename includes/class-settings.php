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
	}

	/**
	 * Prints Settings › creel.
	 */
	public static function render_page(): void {
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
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
	 * Keeps the settings creel knows, with values it accepts. A value it doesn't accept keeps the
	 * one saved before. Hooked by register_setting().
	 *
	 * @param mixed $input The settings as sent.
	 * @return array<string, mixed> The settings to save.
	 */
	public static function sanitize( mixed $input ): array {
		$saved    = get_option( self::OPTION, array() );
		$settings = is_array( $saved ) ? $saved : array();
		$input    = is_array( $input ) ? $input : array();

		if ( in_array( $input['units'] ?? null, array( Units::IMPERIAL, Units::METRIC ), true ) ) {
			$settings['units'] = $input['units'];
		}

		return $settings;
	}

	/**
	 * Follows a change to the settings: catches' made titles are made again in a new unit system.
	 * Hooked to update_option_creel_settings.
	 *
	 * @param mixed $before The settings before.
	 * @param mixed $after  The settings now.
	 */
	public static function after_change( mixed $before, mixed $after ): void {
		if ( self::units_in( $before ) !== self::units_in( $after ) ) {
			Catches::remake_titles();
		}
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
	 */
	public static function seed(): void {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		if ( ! isset( $saved['units'] ) ) {
			update_option( self::OPTION, array( 'units' => self::default_units() ) + $saved );
		}
	}

	/**
	 * The site's unit system: Units::IMPERIAL or Units::METRIC.
	 */
	public static function units(): string {
		return self::units_in( get_option( self::OPTION, array() ) );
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
	 * The unit system a fresh install starts with: imperial when the site's language is US English,
	 * metric otherwise.
	 */
	private static function default_units(): string {
		return 'en_US' === get_locale() ? Units::IMPERIAL : Units::METRIC;
	}
}
