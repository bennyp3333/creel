<?php
/**
 * Renders the Session details block: the date, the times, the location (unless it's Hidden) and
 * how many catches the public sees of the fishing session whose page it's on.
 *
 * It's one card like Catch facts, in the card style picked on the block (see Look), with no header:
 * the facts as tiles in two bands (see Fact_Tiles), Date and Time, then Location and Catches. It
 * stays one description list, each icon inside its term.
 *
 * The date and times are shown as the clock read where the session was fished, wherever the
 * visitor or the site is. Catches counts the session's catches as its Session list card does.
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

// The card's two bands of facts, when, then where and how many: each an icon, a label and a value, as HTML.
$creel_first_band  = array();
$creel_second_band = array();

if ( ! $creel_session && Creel\Output_Context::is_editor_preview() ) {
	$creel_first_band  = array(
		array( 'calendar', __( 'Date', 'creel' ), esc_html__( 'The day of the session', 'creel' ) ),
		array( 'clock', __( 'Time', 'creel' ), esc_html__( 'When it started and ended, if known', 'creel' ) ),
	);
	$creel_second_band = array(
		array( 'pin', __( 'Location', 'creel' ), esc_html__( 'Where it was fished, unless its location is Hidden', 'creel' ) ),
		array( 'fish', __( 'Catches', 'creel' ), esc_html__( 'How many of its catches visitors see', 'creel' ) ),
	);
} elseif ( $creel_session && '' !== $creel_session->local_date ) {
	$creel_first_band[] = array( 'calendar', __( 'Date', 'creel' ), '<time datetime="' . esc_attr( $creel_session->local_date ) . '">' . esc_html( Creel\Local_Time::date_label( $creel_session->local_date ) ) . '</time>' );
	$creel_times        = Creel\Local_Time::span_label( $creel_session->start_time, $creel_session->end_time );
	if ( '' !== $creel_times ) {
		$creel_first_band[] = array( 'clock', __( 'Time', 'creel' ), esc_html( $creel_times ) );
	}
	if ( $creel_session->location ) {
		$creel_second_band[] = array( 'pin', __( 'Location', 'creel' ), Creel\Fact_Tiles::location( $creel_session->location ) );
	}
	$creel_catches       = count( $creel_session->catches );
	$creel_second_band[] = array( 'fish', __( 'Catches', 'creel' ), $creel_catches ? esc_html( number_format_i18n( $creel_catches ) ) : esc_html_x( 'None', 'catches', 'creel' ) );
} else {
	return;
}
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'creel-card' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<dl class="creel-fact-tiles">
		<?php echo Creel\Fact_Tiles::html( $creel_first_band, $creel_second_band ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Values escaped above; Fact_Tiles escapes the labels. ?>
	</dl>
</div>
