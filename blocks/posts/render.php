<?php
/**
 * Renders the Posts block: the published posts that mention the catch or fishing session whose page
 * it's on, the newest first, by title (or "(no title)", as WordPress lists one) and date (see
 * Creel\Mentions). A catch's page also lists the posts that mention its session.
 *
 * In an editor's preview with no catch or session, such as the Site Editor's, it shows what goes
 * where instead. Anywhere else without posts to list it prints nothing.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 *
 * @var WP_Block $block The block being rendered.
 */

defined( 'ABSPATH' ) || exit;

$creel_posts = Creel\Public_View::posts_mentioning( (int) ( $block->context['postId'] ?? 0 ) );

if ( ! $creel_posts && Creel\Output_Context::is_editor_preview() ) {
	?>
	<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
		<h2><?php esc_html_e( 'Posts', 'creel' ); ?></h2>
		<p><?php esc_html_e( 'The published posts that mention the catch or session, the newest first, by title and date.', 'creel' ); ?></p>
	</div>
	<?php
	return;
}

if ( ! $creel_posts ) {
	return;
}
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<h2><?php esc_html_e( 'Posts', 'creel' ); ?></h2>
	<ul>
		<?php foreach ( $creel_posts as $creel_post ) : ?>
			<li><a href="<?php echo esc_url( (string) get_permalink( $creel_post->id ) ); ?>"><?php echo esc_html( '' !== trim( $creel_post->title ) ? $creel_post->title : __( '(no title)', 'creel' ) ); ?></a> · <time datetime="<?php echo esc_attr( $creel_post->local_date ); ?>"><?php echo esc_html( Creel\Local_Time::date_label( $creel_post->local_date ) ); ?></time></li>
		<?php endforeach; ?>
	</ul>
</div>
