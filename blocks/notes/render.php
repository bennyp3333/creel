<?php
/**
 * Renders the Notes block: the public notes of the catch whose page it's on, or the story of the
 * fishing session.
 *
 * A catch's notes are plain text: a blank line starts a paragraph and a web address becomes a
 * link. A session's story is the angler's classic editor text, filtered as any post's content is,
 * its galleries drawn as a catch's photos are, a big photo and strip, and every photo opening the
 * photo viewer (Story_Html).
 * In an editor's preview with no catch or session, such as the Site Editor's, it shows what goes
 * there instead. Anywhere else without notes it prints nothing.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 *
 * @var WP_Block $block The block being rendered.
 */

defined( 'ABSPATH' ) || exit;

$creel_post_id = (int) ( $block->context['postId'] ?? 0 );
$creel_catch   = Creel\Public_View::catch( $creel_post_id );
$creel_session = $creel_catch ? null : Creel\Public_View::session( $creel_post_id );

if ( $creel_session ) {
	$creel_story = Creel\Story_Html::draw( $creel_session );
	if ( '' === $creel_story ) {
		return;
	}
	?>
	<div <?php echo get_block_wrapper_attributes( array( 'class' => 'creel-story' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
		<?php echo $creel_story; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered as any post's content is. ?>
	</div>
	<?php
	return;
}

if ( ! $creel_catch && Creel\Output_Context::is_editor_preview() ) {
	$creel_notes = __( 'The catch\'s notes, or the fishing session\'s story, as the angler wrote them.', 'creel' );
} elseif ( $creel_catch && '' !== trim( $creel_catch->notes ) ) {
	$creel_notes = $creel_catch->notes;
} else {
	return;
}
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<?php echo Creel\Plain_Text::to_html( $creel_notes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- to_html() escapes the text before adding paragraphs and links. ?>
</div>
