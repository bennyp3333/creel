<?php
/**
 * Renders the Conditions block, the weather panel: at the foot of a catch's page, the conditions
 * when the fish was caught (decided in #115).
 *
 * Under its heading, "Conditions at 7:42 am" or, for a catch with no time, "Conditions", comes a
 * line of small tiles: the sun stage and the moon. Each tile is a card in the card style picked on
 * the block (see Look), its icon beside its label and value. A condition creel didn't find has no
 * tile, and the tiles left stretch to fill the line (style.css).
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

// After "Conditions", when they're for, as HTML; and each tile's icon, label and value.
$creel_when  = '';
$creel_tiles = array();
if ( ( ! $creel_conditions || $creel_conditions->is_empty() ) && Creel\Output_Context::is_editor_preview() ) {
	$creel_when  = esc_html__( 'at the time of the catch, if known', 'creel' );
	$creel_tiles = array(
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
	<dl class="creel-conditions-line">
		<?php foreach ( $creel_tiles as list( $creel_icon, $creel_label, $creel_value ) ) : ?>
			<div <?php echo Creel\Look::card_attributes( $attributes, 'creel-conditions-tile' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Look escapes them. ?>>
				<dt><?php echo Creel\Icons::svg( $creel_icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Creel's own drawing. ?><span><?php echo esc_html( $creel_label ); ?></span></dt>
				<dd><?php echo esc_html( $creel_value ); ?></dd>
			</div>
		<?php endforeach; ?>
	</dl>
</div>
