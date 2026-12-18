<?php
/**
 * Renders the Catch facts block: the species, size, whether it was released or kept, the date
 * and time, and the location (unless it's Hidden) of the catch whose page it's on.
 *
 * The date and time are shown as the clock read where the fish was caught, wherever the visitor or
 * the site is.
 * In an editor's preview with no catch, such as the Site Editor's, it shows what goes where instead.
 * Anywhere else without a catch it prints nothing.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 *
 * @var WP_Block $block The block being rendered.
 */

defined( 'ABSPATH' ) || exit;

$creel_catch = Creel\Public_View::catch( (int) ( $block->context['postId'] ?? 0 ) );

if ( ! $creel_catch && Creel\Output_Context::is_editor_preview() ) {
	?>
	<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
		<dl>
			<dt><?php esc_html_e( 'Species', 'creel' ); ?></dt>
			<dd><?php esc_html_e( 'The species of the catch', 'creel' ); ?></dd>
			<dt><?php esc_html_e( 'Length', 'creel' ); ?></dt>
			<dd><?php esc_html_e( 'Its length, if measured', 'creel' ); ?></dd>
			<dt><?php esc_html_e( 'Weight', 'creel' ); ?></dt>
			<dd><?php esc_html_e( 'Its weight, if weighed', 'creel' ); ?></dd>
			<dt><?php esc_html_e( 'Kept or released', 'creel' ); ?></dt>
			<dd><?php esc_html_e( 'Released or Kept, if recorded', 'creel' ); ?></dd>
			<dt><?php esc_html_e( 'Date', 'creel' ); ?></dt>
			<dd><?php esc_html_e( 'The day it was caught', 'creel' ); ?></dd>
			<dt><?php esc_html_e( 'Time', 'creel' ); ?></dt>
			<dd><?php esc_html_e( 'The time it was caught, if known', 'creel' ); ?></dd>
			<dt><?php esc_html_e( 'Location', 'creel' ); ?></dt>
			<dd><?php esc_html_e( 'Where it was caught, unless its privacy level is Hidden', 'creel' ); ?></dd>
		</dl>
	</div>
	<?php
	return;
}

if ( ! $creel_catch || ( ! $creel_catch->species && '' === $creel_catch->local_date ) ) {
	return;
}

// The stored date and time are already that clock's, so they're formatted without conversion.
$creel_as_stored = new DateTimeZone( 'UTC' );
$creel_units     = Creel\Settings::units();
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<dl>
		<?php if ( $creel_catch->species ) : ?>
			<dt><?php esc_html_e( 'Species', 'creel' ); ?></dt>
			<?php if ( Creel\Public_View::species( $creel_catch->species->term_id ) ) : ?>
				<dd><a href="<?php echo esc_url( get_term_link( $creel_catch->species ) ); ?>"><?php echo esc_html( $creel_catch->species->name ); ?></a></dd>
			<?php else : ?>
				<?php // A draft's preview names a species that has no page yet. ?>
				<dd><?php echo esc_html( $creel_catch->species->name ); ?></dd>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( null !== $creel_catch->length_cm ) : ?>
			<dt><?php esc_html_e( 'Length', 'creel' ); ?></dt>
			<dd><?php echo esc_html( Creel\Units::length( $creel_catch->length_cm, $creel_units ) ); ?></dd>
		<?php endif; ?>

		<?php if ( null !== $creel_catch->weight_kg ) : ?>
			<dt><?php esc_html_e( 'Weight', 'creel' ); ?></dt>
			<dd><?php echo esc_html( Creel\Units::weight( $creel_catch->weight_kg, $creel_units ) ); ?></dd>
		<?php endif; ?>

		<?php if ( '' !== $creel_catch->kept_or_released ) : ?>
			<dt><?php esc_html_e( 'Kept or released', 'creel' ); ?></dt>
			<dd><?php echo esc_html( Creel\Catches::kept_or_released_choices()[ $creel_catch->kept_or_released ] ?? '' ); ?></dd>
		<?php endif; ?>

		<?php if ( '' !== $creel_catch->local_date ) : ?>
			<dt><?php esc_html_e( 'Date', 'creel' ); ?></dt>
			<dd><time datetime="<?php echo esc_attr( $creel_catch->local_date ); ?>"><?php echo esc_html( wp_date( get_option( 'date_format' ), strtotime( $creel_catch->local_date . ' UTC' ), $creel_as_stored ) ); ?></time></dd>
		<?php endif; ?>

		<?php if ( '' !== $creel_catch->local_time ) : ?>
			<dt><?php esc_html_e( 'Time', 'creel' ); ?></dt>
			<dd><time datetime="<?php echo esc_attr( $creel_catch->local_time ); ?>"><?php echo esc_html( wp_date( get_option( 'time_format' ), strtotime( '1970-01-01 ' . $creel_catch->local_time . ' UTC' ), $creel_as_stored ) ); ?></time></dd>
		<?php endif; ?>

		<?php if ( $creel_catch->location ) : ?>
			<dt><?php esc_html_e( 'Location', 'creel' ); ?></dt>
			<?php if ( Creel\Public_View::location( $creel_catch->location->term_id ) ) : ?>
				<dd><a href="<?php echo esc_url( get_term_link( $creel_catch->location ) ); ?>"><?php echo esc_html( $creel_catch->location->name ); ?></a></dd>
			<?php else : ?>
				<?php // A draft's preview names a location that has no page yet. ?>
				<dd><?php echo esc_html( $creel_catch->location->name ); ?></dd>
			<?php endif; ?>
		<?php endif; ?>
	</dl>
</div>
