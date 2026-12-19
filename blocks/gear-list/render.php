<?php
/**
 * Renders the Gear list block: all the gear the angler fishes with now, as the Gear page shows it,
 * like a tackle box.
 *
 * Combos come first, as cards, each with its parts. Then baits, then terminal tackle, each under
 * its heading in compartments: a card per type (see Gear_List::compartments()). When each kind is
 * one compartment, they sit side by side with no heading. "Also in the bag" closes it, in one card:
 * the rods, reels and lines not in an active combo, then other gear. Each item shows its photo,
 * name, note and shop links. One disclosure tops a list that holds an affiliate link. Retired gear
 * isn't shown, and nor is gear that isn't published.
 *
 * Combo cards and compartments are <details>, printed open: on a phone, the gear-folds script folds
 * them where the block's style says so, by the width of the block (style.css).
 *
 * In a feed or a REST answer, such as WordPress's pages route, it lists the gear without shop
 * links or the disclosure, and links to the page instead. With no gear it prints nothing, but in
 * an editor's preview it says what goes there.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 *
 * @var array    $attributes The block's settings.
 * @var WP_Block $block      The block being rendered.
 */

defined( 'ABSPATH' ) || exit;

$creel_list = Creel\Public_View::gear_list();

if ( $creel_list->is_empty() ) {
	if ( Creel\Output_Context::is_editor_preview() ) {
		?>
		<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
			<p><?php esc_html_e( 'The gear you fish with, from Gear in wp-admin, with its shop links, like a tackle box: combos first, then baits and terminal tackle in compartments by type, then Also in the bag: the rods, reels and lines not in a combo, and other gear. Retired gear isn\'t shown.', 'creel' ); ?></p>
		</div>
		<?php
	}
	return;
}

$creel_with_links  = Creel\Blocks::may_show_shop_links();
$creel_with_counts = ! empty( $attributes['showCatchCounts'] );
$creel_card        = static fn( string $classes ): string => Creel\Look::card_attributes( $attributes, $classes );

// Baits, then terminal tackle, as compartments: under a heading for each kind, or side by side
// under none when each kind is one compartment.
$creel_kinds    = array_filter(
	array(
		'bait'   => $creel_list->compartments( 'bait' ),
		'tackle' => $creel_list->compartments( 'tackle' ),
	)
);
$creel_sections = array();
if ( ! array_filter( $creel_kinds, static fn( array $compartments ): bool => count( $compartments ) > 1 ) ) {
	$creel_sections = $creel_kinds ? array( '' => array_merge( ...array_values( $creel_kinds ) ) ) : array();
} else {
	foreach ( $creel_kinds as $creel_kind => $creel_compartments ) {
		$creel_sections[ Creel\Gear_List::heading( $creel_kind ) ] = $creel_compartments;
	}
}

$creel_bag    = $creel_list->also_in_the_bag();
$creel_labels = array_intersect_key( Creel\Gear::kind_labels(), array_flip( array( 'rod', 'reel', 'line' ) ) );
$creel_page   = (int) ( $block->context['postId'] ?? 0 );

wp_enqueue_script( Creel\Assets::GEAR_FOLDS );
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<?php
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here, or by Look and Gear_Html.
	if ( $creel_with_links && $creel_list->has_affiliate_link() ) {
		echo Creel\Gear_Html::disclosure();
	}
	?>

	<?php if ( $creel_list->combos ) : ?>
		<section class="creel-gear-section creel-gear-combos">
			<h2 class="creel-gear-heading"><?php esc_html_e( 'Combos', 'creel' ); ?></h2>
			<div class="creel-gear-cards">
				<?php foreach ( $creel_list->combos as $creel_combo ) : ?>
					<?php echo Creel\Gear_Html::combo_card( $creel_combo, $creel_card( 'creel-gear-box creel-gear-combo' ), $creel_with_links, $creel_with_counts ); ?>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php foreach ( $creel_sections as $creel_heading => $creel_compartments ) : ?>
		<section class="creel-gear-section creel-gear-tackle-box">
			<?php if ( '' !== $creel_heading ) : ?>
				<h2 class="creel-gear-heading"><?php echo esc_html( $creel_heading ); ?></h2>
			<?php endif; ?>
			<div class="creel-gear-compartments">
				<?php foreach ( $creel_compartments as $creel_compartment ) : ?>
					<?php echo Creel\Gear_Html::compartment( $creel_compartment, $creel_card( 'creel-gear-box creel-gear-compartment' ), $creel_with_links, $creel_with_counts ); ?>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endforeach; ?>

	<?php if ( $creel_bag ) : ?>
		<section class="creel-gear-section creel-gear-bag">
			<h2 class="creel-gear-heading"><?php esc_html_e( 'Also in the bag', 'creel' ); ?></h2>
			<div <?php echo $creel_card( '' ); ?>>
				<ul class="creel-gear-items">
					<?php foreach ( $creel_bag as $creel_item ) : ?>
						<?php echo Creel\Gear_Html::item( $creel_item, $creel_with_links, $creel_labels[ $creel_item->kind ] ?? '' ); ?>
					<?php endforeach; ?>
				</ul>
			</div>
		</section>
	<?php endif; ?>

	<?php
	if ( ! $creel_with_links && $creel_list->has_shop_link() && $creel_page ) {
		echo Creel\Gear_Html::where_to_buy( (string) get_permalink( $creel_page ), __( 'Where to buy: see the page →', 'creel' ) );
	}
	// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	?>
</div>
