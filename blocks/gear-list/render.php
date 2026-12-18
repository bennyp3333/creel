<?php
/**
 * Renders the Gear list block: all the gear the angler fishes with now, as the Gear page shows it.
 *
 * Combos come first, each with its parts, then baits and terminal tackle grouped by type, then the
 * rods, reels and lines not in a current combo, then other gear. Each item shows its photo, name,
 * note and shop links. One disclosure tops a list that holds an affiliate link. Retired gear isn't
 * shown, and nor is gear that isn't published.
 *
 * In a feed or a REST answer, such as WordPress's pages route, it lists the gear without shop
 * links or the disclosure, and links to the page instead. With no gear it prints nothing, but in
 * an editor's preview it says what goes there.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 *
 * @var WP_Block $block The block being rendered.
 */

defined( 'ABSPATH' ) || exit;

$creel_list = Creel\Public_View::gear_list();

if ( $creel_list->is_empty() ) {
	if ( Creel\Output_Context::is_editor_preview() ) {
		?>
		<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
			<p><?php esc_html_e( 'The gear you fish with, from Gear in wp-admin, with its shop links: Combos first, then baits and terminal tackle by type, then rods, reels and lines not in a combo, then other gear. Retired gear isn\'t shown.', 'creel' ); ?></p>
		</div>
		<?php
	}
	return;
}

$creel_with_links = Creel\Blocks::may_show_shop_links();

// Each group: its kind, its heading, its items by type ('' for none) and the heading of items
// without a type when others have one.
$creel_groups = array(
	array( 'combos', __( 'Combos', 'creel' ), array( '' => $creel_list->combos ), '' ),
	array( 'baits', __( 'Baits', 'creel' ), $creel_list->baits, __( 'Other baits', 'creel' ) ),
	array( 'tackle', __( 'Terminal tackle', 'creel' ), $creel_list->tackle, __( 'Other tackle', 'creel' ) ),
	array( 'rods', __( 'Rods', 'creel' ), array( '' => $creel_list->rods ), '' ),
	array( 'reels', __( 'Reels', 'creel' ), array( '' => $creel_list->reels ), '' ),
	array( 'lines', __( 'Lines', 'creel' ), array( '' => $creel_list->lines ), '' ),
	array( 'other', __( 'Other gear', 'creel' ), array( '' => $creel_list->other ), '' ),
);
$creel_page   = (int) ( $block->context['postId'] ?? 0 );
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<?php if ( $creel_with_links && $creel_list->has_affiliate_link() ) : ?>
		<?php echo Creel\Gear_Html::disclosure(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Gear_Html escapes it. ?>
	<?php endif; ?>

	<?php foreach ( $creel_groups as list( $creel_group, $creel_heading, $creel_by_type, $creel_untyped ) ) : ?>
		<?php
		$creel_by_type = array_filter( $creel_by_type );
		if ( ! $creel_by_type ) {
			continue;
		}
		$creel_typed = array_keys( $creel_by_type ) !== array( '' );
		?>
		<section class="creel-gear-group creel-gear-group-<?php echo esc_attr( $creel_group ); ?>">
			<h2><?php echo esc_html( $creel_heading ); ?></h2>
			<?php foreach ( $creel_by_type as $creel_type => $creel_items ) : ?>
				<?php if ( $creel_typed ) : ?>
					<h3><?php echo esc_html( '' === (string) $creel_type ? $creel_untyped : (string) $creel_type ); ?></h3>
				<?php endif; ?>
				<ul class="creel-gear-items">
					<?php foreach ( $creel_items as $creel_item ) : ?>
						<?php echo Creel\Gear_Html::item( $creel_item, $creel_with_links ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Gear_Html escapes it. ?>
					<?php endforeach; ?>
				</ul>
			<?php endforeach; ?>
		</section>
	<?php endforeach; ?>

	<?php if ( ! $creel_with_links && $creel_list->has_shop_link() && $creel_page ) : ?>
		<?php echo Creel\Gear_Html::where_to_buy( (string) get_permalink( $creel_page ), __( 'Where to buy: see the page →', 'creel' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Gear_Html escapes it. ?>
	<?php endif; ?>
</div>
