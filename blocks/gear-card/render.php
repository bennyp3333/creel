<?php
/**
 * Renders the Gear card block: gear items the angler picked for a post, in the order picked.
 *
 * Each item shows as the Gear page shows it: its photo, name, note and shop links. One disclosure
 * sits at the bottom when the card holds an affiliate link. Gear the angler has retired since
 * still shows, but gear that isn't published doesn't.
 *
 * In a feed or a REST answer, such as WordPress's posts route, it shows the gear without shop links
 * or the disclosure, and sends readers to the post for them. With no gear it prints nothing, but in
 * an editor's preview it says what goes there, and shows gear that isn't published, saying so.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 *
 * @var array    $attributes The block's settings.
 * @var WP_Block $block      The block being rendered.
 */

defined( 'ABSPATH' ) || exit;

$creel_card = Creel\Public_View::gear_card( (array) ( $attributes['items'] ?? array() ) );

if ( $creel_card->is_empty() ) {
	if ( Creel\Output_Context::is_editor_preview() ) {
		?>
		<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
			<p><?php esc_html_e( 'The gear you choose shows here, with its photos, notes and shop links. Search for them in this block\'s settings. Retired gear can\'t be chosen.', 'creel' ); ?></p>
		</div>
		<?php
	}
	return;
}

$creel_with_links = Creel\Blocks::may_show_shop_links();
// The address of the post the card is in, where readers of a feed find the shop links.
$creel_address = (string) get_permalink( (int) ( $block->context['postId'] ?? 0 ) );
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<ul class="creel-gear-items">
		<?php foreach ( $creel_card->chosen as $creel_item ) : ?>
			<?php echo Creel\Gear_Html::item( $creel_item, $creel_with_links ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Gear_Html escapes it. ?>
		<?php endforeach; ?>
	</ul>

	<?php if ( $creel_with_links && $creel_card->has_affiliate_link() ) : ?>
		<?php echo Creel\Gear_Html::disclosure(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Gear_Html escapes it. ?>
	<?php elseif ( ! $creel_with_links && $creel_card->has_shop_link() && '' !== $creel_address ) : ?>
		<?php echo Creel\Gear_Html::where_to_buy( $creel_address, __( 'Where to buy: see the post →', 'creel' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Gear_Html escapes it. ?>
	<?php endif; ?>
</div>
