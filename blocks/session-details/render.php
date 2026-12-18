<?php
/**
 * Renders the Session details block: the date, the times and the location (unless it's Hidden) of
 * the fishing session whose page it's on.
 *
 * The date and times are shown as the clock read where the session was fished, wherever the
 * visitor or the site is.
 * In an editor's preview with no session, such as the Site Editor's, it shows what goes where
 * instead. Anywhere else without a session it prints nothing.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 *
 * @var WP_Block $block The block being rendered.
 */

defined( 'ABSPATH' ) || exit;

$creel_session = Creel\Public_View::session( (int) ( $block->context['postId'] ?? 0 ) );

if ( ! $creel_session && Creel\Output_Context::is_editor_preview() ) {
	?>
	<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
		<dl>
			<dt><?php esc_html_e( 'Date', 'creel' ); ?></dt>
			<dd><?php esc_html_e( 'The day of the session', 'creel' ); ?></dd>
			<dt><?php esc_html_e( 'Time', 'creel' ); ?></dt>
			<dd><?php esc_html_e( 'When it started and ended, if known', 'creel' ); ?></dd>
			<dt><?php esc_html_e( 'Location', 'creel' ); ?></dt>
			<dd><?php esc_html_e( 'Where it was fished, unless its location is Hidden', 'creel' ); ?></dd>
		</dl>
	</div>
	<?php
	return;
}

if ( ! $creel_session || '' === $creel_session->local_date ) {
	return;
}

$creel_times = Creel\Local_Time::span_label( $creel_session->start_time, $creel_session->end_time );
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<dl>
		<dt><?php esc_html_e( 'Date', 'creel' ); ?></dt>
		<dd><time datetime="<?php echo esc_attr( $creel_session->local_date ); ?>"><?php echo esc_html( Creel\Local_Time::date_label( $creel_session->local_date ) ); ?></time></dd>

		<?php if ( '' !== $creel_times ) : ?>
			<dt><?php esc_html_e( 'Time', 'creel' ); ?></dt>
			<dd><?php echo esc_html( $creel_times ); ?></dd>
		<?php endif; ?>

		<?php if ( $creel_session->location ) : ?>
			<dt><?php esc_html_e( 'Location', 'creel' ); ?></dt>
			<?php if ( Creel\Public_View::location( $creel_session->location->term_id ) ) : ?>
				<dd><a href="<?php echo esc_url( get_term_link( $creel_session->location ) ); ?>"><?php echo esc_html( $creel_session->location->name ); ?></a></dd>
			<?php else : ?>
				<?php // A draft's preview names a location that has no page yet. ?>
				<dd><?php echo esc_html( $creel_session->location->name ); ?></dd>
			<?php endif; ?>
		<?php endif; ?>
	</dl>
</div>
