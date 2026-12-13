<?php
/**
 * Renders the Map block: where catches were made, as far as their privacy levels allow.
 *
 * Its source says which catches. "catch" is the catch the block sits on, as in the catch layout. On
 * that catch's own page it shows an exact pin while the catch is Exact, and the cell its position
 * falls in while it's Approximate. Elsewhere, such as in a list of catches, it's only ever the cell.
 * Below Approximate, or with no position, it prints nothing. "all" (the default, so a saved block
 * never changes meaning) is the overview map of every catch, which prints nothing yet.
 *
 * The page holds the pin or the cell as data, and a script draws the map from it. Without
 * JavaScript, the caption still says where.
 * In an editor's preview with no catch, such as the Site Editor's, it shows what goes there instead.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 *
 * @var array    $attributes The block's settings.
 * @var WP_Block $block      The block being rendered.
 */

defined( 'ABSPATH' ) || exit;

if ( 'catch' !== ( $attributes['source'] ?? 'all' ) ) {
	return;
}

$creel_catch = Creel\Public_View::catch( (int) ( $block->context['postId'] ?? 0 ) );

if ( ! $creel_catch && Creel\Blocks::is_editor_preview() ) {
	?>
	<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
		<p><?php esc_html_e( 'A map of where the catch was made: an exact pin while its privacy level is Exact, the cell it falls in while it\'s Approximate, and nothing below that.', 'creel' ); ?></p>
	</div>
	<?php
	return;
}

if ( ! $creel_catch ) {
	return;
}

if ( $creel_catch->position ) {
	$creel_map_data = array(
		'pin' => array(
			'latitude'  => $creel_catch->position->latitude,
			'longitude' => $creel_catch->position->longitude,
		),
	);
	$creel_caption  = sprintf(
		/* translators: 1: a latitude, such as 43.0389. 2: a longitude, such as -87.9065. */
		__( 'Caught at %1$s, %2$s', 'creel' ),
		Creel\Position::degrees( $creel_catch->position->latitude ),
		Creel\Position::degrees( $creel_catch->position->longitude )
	);
} elseif ( $creel_catch->cell ) {
	$creel_map_data = array( 'cell' => $creel_catch->cell->bounds() );
	$creel_caption  = sprintf(
		/* translators: %s: a cell size, such as about 1 km. */
		__( 'Caught somewhere in this square, %s across. Catches are never shown at their exact spot.', 'creel' ),
		Creel\Settings::cell_size_label( $creel_catch->cell->size )
	);
} else {
	return;
}

wp_enqueue_script( Creel\Assets::CATCH_MAP );
wp_enqueue_style( Creel\Assets::CATCH_MAP );
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<div class="creel-map" data-creel-map="<?php echo esc_attr( wp_json_encode( $creel_map_data ) ); ?>" role="img" aria-label="<?php echo esc_attr( $creel_caption ); ?>"></div>
	<p class="creel-map-caption"><?php echo esc_html( $creel_caption ); ?></p>
</div>
