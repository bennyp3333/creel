<?php
/**
 * Renders the Photos & videos block: the photos and videos of the catch whose page it's on, in the
 * angler's order. Each photo is linked to its full size. Each video shows its poster with the
 * browser's controls, and plays in place with its sound: nothing plays by itself, and nothing of it
 * downloads until play is pressed. Every stored copy was stripped of where it was taken.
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

$creel_count = count( $creel_catch->media );
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<ul class="creel-media">
		<?php foreach ( $creel_catch->media as $creel_index => $creel_file ) : ?>
			<?php $creel_is_video = wp_attachment_is( 'video', $creel_file ); ?>
			<?php
			// The angler's own description of the photo, or else what it's a photo or video of.
			$creel_alt = $creel_is_video ? '' : (string) get_post_meta( $creel_file, '_wp_attachment_image_alt', true );
			if ( '' === $creel_alt ) {
				$creel_alt = match ( true ) {
					1 === $creel_count => $creel_catch->title,
					/* translators: 1: a catch's title, such as Smallmouth Bass · 17.25 in. 2: which video. 3: how many photos and videos. */
					$creel_is_video    => sprintf( __( '%1$s, video %2$d of %3$d', 'creel' ), $creel_catch->title, $creel_index + 1, $creel_count ),
					/* translators: 1: a catch's title, such as Smallmouth Bass · 17.25 in. 2: which photo. 3: how many photos. */
					default            => sprintf( __( '%1$s, photo %2$d of %3$d', 'creel' ), $creel_catch->title, $creel_index + 1, $creel_count ),
				};
			}
			?>
			<li>
				<?php if ( $creel_is_video ) : ?>
					<?php $creel_poster = $creel_catch->posters[ $creel_file ] ?? 0; ?>
					<video src="<?php echo esc_url( (string) wp_get_attachment_url( $creel_file ) ); ?>"<?php echo $creel_poster ? ' poster="' . esc_url( (string) wp_get_attachment_image_url( $creel_poster, 'large' ) ) . '"' : ''; ?> preload="none" controls playsinline aria-label="<?php echo esc_attr( $creel_alt ); ?>"></video>
				<?php else : ?>
					<a href="<?php echo esc_url( (string) wp_get_attachment_url( $creel_file ) ); ?>">
						<?php echo wp_get_attachment_image( $creel_file, 'large', false, array( 'alt' => $creel_alt ) ); ?>
					</a>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</div>
