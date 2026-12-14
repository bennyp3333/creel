<?php
/**
 * Renders the Photos & videos block: the photos of the catch whose page it's on, in the angler's
 * order, each linked to its full size. Every stored copy was stripped of where it was taken.
 *
 * In an editor's preview with no catch, such as the Site Editor's, it shows what goes there instead.
 * Anywhere else without photos it prints nothing.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 *
 * @var WP_Block $block The block being rendered.
 */

defined( 'ABSPATH' ) || exit;

$creel_catch = Creel\Public_View::catch( (int) ( $block->context['postId'] ?? 0 ) );

if ( ! $creel_catch && Creel\Blocks::is_editor_preview() ) {
	?>
	<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
		<p><?php esc_html_e( 'The catch\'s photos, in the angler\'s order. The first is its cover.', 'creel' ); ?></p>
	</div>
	<?php
	return;
}

if ( ! $creel_catch || ! $creel_catch->media ) {
	return;
}

$creel_count = count( $creel_catch->media );
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<ul class="creel-media">
		<?php foreach ( $creel_catch->media as $creel_index => $creel_photo ) : ?>
			<?php
			// The angler's own description of the photo, or else what it's a photo of.
			$creel_alt = (string) get_post_meta( $creel_photo, '_wp_attachment_image_alt', true );
			if ( '' === $creel_alt ) {
				$creel_alt = 1 === $creel_count
					? $creel_catch->title
					/* translators: 1: a catch's title, such as Smallmouth Bass · 17.25 in. 2: which photo. 3: how many photos. */
					: sprintf( __( '%1$s, photo %2$d of %3$d', 'creel' ), $creel_catch->title, $creel_index + 1, $creel_count );
			}
			?>
			<li>
				<a href="<?php echo esc_url( (string) wp_get_attachment_url( $creel_photo ) ); ?>">
					<?php echo wp_get_attachment_image( $creel_photo, 'large', false, array( 'alt' => $creel_alt ) ); ?>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
</div>
