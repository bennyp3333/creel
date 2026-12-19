<?php
/**
 * Renders the Photos & videos block: the photos and videos of the catch whose page it's on, in the
 * angler's order, as the cover and strip (Photos_Html). The cover shows big in a frame of its own
 * shape, and a strip of squares swaps the others in; the big photo opens the photo viewer
 * (src/photo-viewer.js). Each video plays where it sits. Every stored copy was stripped of where it
 * was taken.
 *
 * Videos show only on the catch's own page, once their web versions are ready (Public_View): a
 * list of catches shows their photos alone.
 *
 * In an editor's preview with no catch, such as the Site Editor's, it shows what goes there instead.
 * Anywhere else without photos or videos it prints nothing.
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
		<p><?php esc_html_e( 'The catch\'s photos and videos, in the angler\'s order. The first photo is its cover.', 'creel' ); ?></p>
	</div>
	<?php
	return;
}

if ( ! $creel_catch || ! $creel_catch->media ) {
	return;
}

if ( ! Creel\Output_Context::is_editor_preview() ) {
	wp_enqueue_script( Creel\Assets::PHOTO_VIEWER );
	wp_enqueue_style( Creel\Assets::PHOTO_VIEWER );
}
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<?php echo Creel\Photos_Html::cover_and_strip( $creel_catch ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Photos_Html escapes what it prints. ?>
</div>
