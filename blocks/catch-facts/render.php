<?php
/**
 * Renders the Catch facts block: the species, size (an estimate, greyed with "~", for a figure the
 * angler didn't take), whether it was released or kept, the date and time, and the location
 * (unless it's Hidden) of the catch whose page it's on.
 *
 * It's one card, in the card style picked on the block (see Look): the species heads it with the
 * fish icon, then come the facts as tiles in two bands (see Fact_Tiles). With a size, measured or
 * estimated, the fish comes first (Length, Weight, Kept or released), then when and where (Date,
 * Time, Location); without one, Date and Time, then Location and Kept or released. It stays one
 * description list, each icon inside its term. A species' personal best says so beside its
 * species, under the trophy on a ribbon hanging from the card's top edge.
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

// The card's header, the species, and its two bands of facts: each an icon, a label and a value, as HTML.
$creel_species     = '';
$creel_first_band  = array();
$creel_second_band = array();
// Whether it's its species' personal best, which only a published catch can be.
$creel_best = $creel_catch && Creel\Public_View::stats()->is_personal_best( $creel_catch->id );

if ( ! $creel_catch && Creel\Output_Context::is_editor_preview() ) {
	$creel_species     = esc_html__( 'The species of the catch', 'creel' );
	$creel_first_band  = array(
		array( 'ruler', __( 'Length', 'creel' ), esc_html__( 'Its length, if measured', 'creel' ) ),
		array( 'weight', __( 'Weight', 'creel' ), esc_html__( 'Its weight, if weighed', 'creel' ) ),
		array( 'released', __( 'Kept or released', 'creel' ), esc_html__( 'Released or Kept, if recorded', 'creel' ) ),
	);
	$creel_second_band = array(
		array( 'calendar', __( 'Date', 'creel' ), esc_html__( 'The day it was caught', 'creel' ) ),
		array( 'clock', __( 'Time', 'creel' ), esc_html__( 'The time it was caught, if known', 'creel' ) ),
		array( 'pin', __( 'Location', 'creel' ), esc_html__( 'Where it was caught, unless its privacy level is Hidden', 'creel' ) ),
	);
} elseif ( ! $creel_catch || ( ! $creel_catch->species && '' === $creel_catch->local_date ) ) {
	return;
} else {
	// The stored date and time are already that clock's, so they're formatted without conversion.
	$creel_as_stored = new DateTimeZone( 'UTC' );
	$creel_units     = Creel\Settings::units();

	if ( $creel_catch->species ) {
		// A draft's preview names a species that has no page yet.
		$creel_species = Creel\Public_View::species( $creel_catch->species->term_id )
			? '<a href="' . esc_url( get_term_link( $creel_catch->species ) ) . '">' . esc_html( $creel_catch->species->name ) . '</a>'
			: esc_html( $creel_catch->species->name );
		if ( $creel_best ) {
			$creel_species .= ' <span class="creel-catch-facts-best">' . esc_html__( 'Personal best', 'creel' ) . '</span>';
		}
	}
	// A figure the angler didn't take shows its estimate, if there is one.
	$creel_size   = array();
	$creel_length = Creel\Units::length_html( $creel_catch->length_cm, $creel_catch->estimated_length_cm, $creel_units );
	if ( '' !== $creel_length ) {
		$creel_size[] = array( 'ruler', __( 'Length', 'creel' ), $creel_length );
	}
	$creel_weight = Creel\Units::weight_html( $creel_catch->weight_kg, $creel_catch->estimated_weight_kg, $creel_units );
	if ( '' !== $creel_weight ) {
		$creel_size[] = array( 'weight', __( 'Weight', 'creel' ), $creel_weight );
	}
	$creel_kept_or_released = array();
	if ( '' !== $creel_catch->kept_or_released ) {
		$creel_kept_or_released[] = array( 'kept' === $creel_catch->kept_or_released ? 'kept' : 'released', __( 'Kept or released', 'creel' ), esc_html( Creel\Catches::kept_or_released_choices()[ $creel_catch->kept_or_released ] ?? '' ) );
	}
	$creel_when = array();
	if ( '' !== $creel_catch->local_date ) {
		$creel_when[] = array( 'calendar', __( 'Date', 'creel' ), '<time datetime="' . esc_attr( $creel_catch->local_date ) . '">' . esc_html( wp_date( get_option( 'date_format' ), strtotime( $creel_catch->local_date . ' UTC' ), $creel_as_stored ) ) . '</time>' );
	}
	if ( '' !== $creel_catch->local_time ) {
		$creel_when[] = array( 'clock', __( 'Time', 'creel' ), '<time datetime="' . esc_attr( $creel_catch->local_time ) . '">' . esc_html( wp_date( get_option( 'time_format' ), strtotime( '1970-01-01 ' . $creel_catch->local_time . ' UTC' ), $creel_as_stored ) ) . '</time>' );
	}
	$creel_where = array();
	if ( $creel_catch->location ) {
		// A draft's preview names a location that has no page yet.
		$creel_where[] = array(
			'pin',
			__( 'Location', 'creel' ),
			Creel\Public_View::location( $creel_catch->location->term_id )
				? '<a href="' . esc_url( get_term_link( $creel_catch->location ) ) . '">' . esc_html( $creel_catch->location->name ) . '</a>'
				: esc_html( $creel_catch->location->name ),
		);
	}

	// With a size, the fish, then when and where; without one, when, then where and Kept or released.
	if ( $creel_size ) {
		$creel_first_band  = array_merge( $creel_size, $creel_kept_or_released );
		$creel_second_band = array_merge( $creel_when, $creel_where );
	} else {
		$creel_first_band  = $creel_when;
		$creel_second_band = array_merge( $creel_where, $creel_kept_or_released );
	}
}
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'creel-card' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<dl class="creel-fact-tiles">
		<?php if ( '' !== $creel_species ) : ?>
			<div class="creel-card-head">
				<dt><?php echo Creel\Icons::svg( 'fish', __( 'Species', 'creel' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Icons::svg() escapes the label. ?></dt>
				<dd><?php echo $creel_species; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?></dd>
			</div>
		<?php endif; ?>
		<?php echo Creel\Fact_Tiles::html( $creel_first_band, $creel_second_band ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Values escaped above; Fact_Tiles escapes the labels. ?>
	</dl>
	<?php
	if ( $creel_best ) {
		// Hidden from screen readers: the words beside the species say it.
		echo Creel\Icons::ribbon( 'trophy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Creel's own drawing.
	}
	?>
</div>
