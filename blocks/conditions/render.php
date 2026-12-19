<?php
/**
 * Renders the Conditions block, the weather panel: at the foot of a catch's page, the conditions
 * when the fish was caught (decided in #115).
 *
 * Under its heading, "Conditions at 7:42 am" or, for a catch with no time, "Conditions", a big tile
 * leads with the weather: the sky's icon, the air temperature in large type and the sky's name, and
 * under them one line with the wind ("Wind 4 mph NW", with an arrow showing where it blows) and the
 * pressure ("Pressure 30.05 inHg, falling"), in the journal's unit system. A line of small tiles
 * follows: the sun stage and the moon. Each tile is a card in the card style picked on the block
 * (see Look), a small one with its icon beside its label and value. A condition creel didn't find
 * leaves no gap: its tile or part goes, and the tiles left stretch to fill the line (style.css).
 * With neither sky nor air temperature, the big tile goes. "Weather data by Open-Meteo.com", linked,
 * sits under the panel when weather shows, as Open-Meteo's licence asks.
 *
 * It prints nothing for a catch with no conditions, or in a feed or a REST answer, which carry
 * none. In an editor's preview, such as the Site Editor's, it shows what goes where.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 *
 * @var array<string, mixed> $attributes The block's attributes.
 * @var WP_Block             $block      The block being rendered.
 */

defined( 'ABSPATH' ) || exit;

$creel_conditions = Creel\Public_View::conditions( (int) ( $block->context['postId'] ?? 0 ) );
$creel_units      = Creel\Settings::units();

// After "Conditions", when they're for, as HTML; the big tile's sky icon, air temperature, sky's
// name, wind, the direction the wind's arrow points (where it blows, in degrees) and pressure, ''
// or null for each missing; and each small tile's icon, label and value.
$creel_when    = '';
$creel_weather = null;
$creel_tiles   = array();
if ( ( ! $creel_conditions || $creel_conditions->is_empty() ) && Creel\Output_Context::is_editor_preview() ) {
	$creel_when    = esc_html__( 'at the time of the catch, if known', 'creel' );
	$creel_weather = array(
		'icon'        => 'partly-cloudy',
		'temperature' => __( 'Air temperature', 'creel' ),
		'sky'         => __( 'The sky', 'creel' ),
		'wind'        => __( 'Wind and where it\'s from', 'creel' ),
		'blows_to'    => 180,
		'pressure'    => __( 'Pressure and its trend', 'creel' ),
	);
	$creel_tiles   = array(
		array( 'dawn', __( 'Sun stage', 'creel' ), __( 'Dawn, day, dusk or night', 'creel' ) ),
		array( 'first-quarter', __( 'Moon', 'creel' ), __( 'Its phase', 'creel' ) ),
	);
} elseif ( ! $creel_conditions || $creel_conditions->is_empty() || Creel\Output_Context::is_feed_or_rest() ) {
	return;
} else {
	if ( '' !== $creel_conditions->local_time ) {
		$creel_when = sprintf(
			/* translators: %s: The time conditions are for, such as 7:42 am, as the site writes times. */
			esc_html__( 'at %s', 'creel' ),
			'<time datetime="' . esc_attr( $creel_conditions->local_time ) . '">' . esc_html( Creel\Local_Time::time_label( $creel_conditions->local_time ) ) . '</time>'
		);
	}
	if ( '' !== $creel_conditions->sky || null !== $creel_conditions->air_temperature ) {
		$creel_sky      = '' === $creel_conditions->sky ? '' : Creel\Weather::sky_shown( $creel_conditions->sky, $creel_conditions->sun_stage );
		$creel_point    = null === $creel_conditions->wind_direction ? '' : Creel\Weather::compass_point( $creel_conditions->wind_direction );
		$creel_wind     = array_filter(
			array(
				null === $creel_conditions->wind_speed ? '' : Creel\Units::wind_speed( $creel_conditions->wind_speed, $creel_units ),
				'' === $creel_point ? '' : Creel\Conditions::compass_points()[ $creel_point ],
			)
		);
		$creel_trend    = '' === $creel_conditions->pressure_trend ? '' : Creel\Conditions::pressure_trends()[ $creel_conditions->pressure_trend ];
		$creel_pressure = null === $creel_conditions->pressure ? '' : Creel\Units::pressure( $creel_conditions->pressure, $creel_units );

		$creel_weather = array(
			'icon'        => $creel_sky,
			'temperature' => null === $creel_conditions->air_temperature ? '' : Creel\Units::temperature( $creel_conditions->air_temperature, $creel_units ),
			'sky'         => '' === $creel_sky ? '' : Creel\Conditions::skies()[ $creel_sky ],
			/* translators: %s: the wind's speed and the compass point it comes from, such as 4 mph NW. */
			'wind'        => $creel_wind ? sprintf( __( 'Wind %s', 'creel' ), implode( ' ', $creel_wind ) ) : '',
			'blows_to'    => '' === $creel_point ? null : ( Creel\Weather::degrees_of( $creel_point ) + 180 ) % 360,
			'pressure'    => match ( true ) {
				'' === $creel_pressure => '',
				/* translators: 1: an air pressure, such as 30.05 inHg. 2: its trend: rising, falling or steady. */
				'' !== $creel_trend => sprintf( __( 'Pressure %1$s, %2$s', 'creel' ), $creel_pressure, $creel_trend ),
				/* translators: %s: an air pressure, such as 30.05 inHg. */
				default => sprintf( __( 'Pressure %s', 'creel' ), $creel_pressure ),
			},
		);
	}
	if ( '' !== $creel_conditions->sun_stage ) {
		$creel_tiles[] = array( $creel_conditions->sun_stage, __( 'Sun stage', 'creel' ), Creel\Conditions::sun_stages()[ $creel_conditions->sun_stage ] );
	}
	if ( '' !== $creel_conditions->moon_phase ) {
		$creel_tiles[] = array( $creel_conditions->moon_phase, __( 'Moon', 'creel' ), Creel\Conditions::moon_phases()[ $creel_conditions->moon_phase ] );
	}
}
$creel_heading = esc_html__( 'Conditions', 'creel' ) . ( '' !== $creel_when ? ' <span class="creel-conditions-when">' . $creel_when . '</span>' : '' );
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<h2><?php echo $creel_heading; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?></h2>
	<?php if ( $creel_weather ) : ?>
		<div <?php echo Creel\Look::card_attributes( $attributes, 'creel-conditions-weather' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Look escapes them. ?>>
			<?php echo Creel\Icons::svg( $creel_weather['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Creel's own drawing, or '' for none. ?>
			<div class="creel-conditions-weather-text">
				<?php if ( '' !== $creel_weather['temperature'] ) : ?>
					<p class="creel-conditions-temperature"><?php echo esc_html( $creel_weather['temperature'] ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $creel_weather['sky'] ) : ?>
					<p class="creel-conditions-sky"><?php echo esc_html( $creel_weather['sky'] ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $creel_weather['wind'] || '' !== $creel_weather['pressure'] ) : ?>
					<p class="creel-conditions-wind-and-pressure">
						<?php if ( '' !== $creel_weather['wind'] ) : ?>
							<span>
								<?php if ( null !== $creel_weather['blows_to'] ) : ?>
									<svg class="creel-conditions-arrow" viewBox="0 0 24 24" width="24" height="24" fill="currentColor" style="transform: rotate(<?php echo esc_attr( (string) $creel_weather['blows_to'] ); ?>deg)" aria-hidden="true"><path d="M12 2.5l6.5 16-6.5-3.8-6.5 3.8z"/></svg>
								<?php endif; ?>
								<?php echo esc_html( $creel_weather['wind'] ); ?>
							</span>
						<?php endif; ?>
						<?php if ( '' !== $creel_weather['pressure'] ) : ?>
							<span><?php echo esc_html( $creel_weather['pressure'] ); ?></span>
						<?php endif; ?>
					</p>
				<?php endif; ?>
			</div>
		</div>
	<?php endif; ?>
	<?php if ( $creel_tiles ) : ?>
		<dl class="creel-conditions-line">
			<?php foreach ( $creel_tiles as list( $creel_icon, $creel_label, $creel_value ) ) : ?>
				<div <?php echo Creel\Look::card_attributes( $attributes, 'creel-conditions-tile' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Look escapes them. ?>>
					<dt><?php echo Creel\Icons::svg( $creel_icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Creel's own drawing. ?><span><?php echo esc_html( $creel_label ); ?></span></dt>
					<dd><?php echo esc_html( $creel_value ); ?></dd>
				</div>
			<?php endforeach; ?>
		</dl>
	<?php endif; ?>
	<?php if ( $creel_weather ) : ?>
		<p class="creel-conditions-credits"><a href="<?php echo esc_url( Creel\Weather_Source::CREDIT ); ?>"><?php esc_html_e( 'Weather data by Open-Meteo.com', 'creel' ); ?></a></p>
	<?php endif; ?>
</div>
