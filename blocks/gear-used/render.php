<?php
/**
 * Renders the Gear used block: on a catch's page, the gear the catch was made on.
 *
 * The combo comes first, with the rod, reel, main line and leader the catch had under it, or those
 * parts on their own with no combo. Then the bait and terminal tackle. Each item shows its photo,
 * name, note and shop links, and the disclosure sits at the bottom when one is an affiliate link.
 * Gear the angler has since retired still shows, but gear that isn't published doesn't.
 *
 * In a feed or a REST answer, such as WordPress's pages route showing a list of catches, it lists
 * the gear without shop links or the disclosure, and links to the catch instead. With no gear it
 * prints nothing, but in an editor's preview, such as the Site Editor's, it says what goes there.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 *
 * @var WP_Block $block The block being rendered.
 */

defined( 'ABSPATH' ) || exit;

$creel_catch_id = (int) ( $block->context['postId'] ?? 0 );
$creel_used     = Creel\Catches::POST_TYPE === get_post_type( $creel_catch_id ) ? Creel\Public_View::gear_used( $creel_catch_id ) : null;

if ( ( ! $creel_used || $creel_used->is_empty() ) && Creel\Output_Context::is_editor_preview() ) {
	?>
	<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
		<h2><?php esc_html_e( 'Gear used', 'creel' ); ?></h2>
		<p><?php esc_html_e( 'The gear the catch was made on, from its Gear box, with its shop links: the combo with its rod, reel and lines, then the bait and terminal tackle.', 'creel' ); ?></p>
	</div>
	<?php
	return;
}
if ( ! $creel_used || $creel_used->is_empty() ) {
	return;
}

$creel_with_links = Creel\Blocks::may_show_shop_links();
$creel_labels     = Creel\Gear::part_labels();
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<h2><?php esc_html_e( 'Gear used', 'creel' ); ?></h2>
	<ul class="creel-gear-items">
		<?php
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Gear_Html escapes it.
		if ( $creel_used->combo ) {
			echo Creel\Gear_Html::item( $creel_used->combo, $creel_with_links, __( 'Combo', 'creel' ) );
		}
		foreach ( $creel_used->parts as $creel_part => $creel_item ) {
			echo Creel\Gear_Html::item( $creel_item, $creel_with_links, $creel_labels[ $creel_part ] );
		}
		if ( $creel_used->bait ) {
			echo Creel\Gear_Html::item( $creel_used->bait, $creel_with_links, __( 'Bait', 'creel' ) );
		}
		foreach ( $creel_used->tackle as $creel_item ) {
			echo Creel\Gear_Html::item( $creel_item, $creel_with_links, __( 'Terminal tackle', 'creel' ) );
		}
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		?>
	</ul>

	<?php if ( $creel_with_links && $creel_used->has_affiliate_link() ) : ?>
		<?php echo Creel\Gear_Html::disclosure(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Gear_Html escapes it. ?>
	<?php elseif ( ! $creel_with_links && $creel_used->has_shop_link() ) : ?>
		<?php echo Creel\Gear_Html::where_to_buy( (string) get_permalink( $creel_catch_id ), __( 'Where to buy: see the catch →', 'creel' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Gear_Html escapes it. ?>
	<?php endif; ?>
</div>
