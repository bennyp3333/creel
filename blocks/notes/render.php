<?php
/**
 * Renders the Notes block: the public notes of the catch whose page it's on.
 *
 * Notes are plain text: a blank line starts a paragraph and a web address becomes a link.
 * In an editor's preview with no catch, such as the Site Editor's, it shows what goes there instead.
 * Anywhere else without notes it prints nothing.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 *
 * @var WP_Block $block The block being rendered.
 */

defined( 'ABSPATH' ) || exit;

$creel_catch = Creel\Public_View::catch( (int) ( $block->context['postId'] ?? 0 ) );

if ( ! $creel_catch && Creel\Blocks::is_editor_preview() ) {
	$creel_notes = __( 'The catch\'s notes, as the angler wrote them.', 'creel' );
} elseif ( $creel_catch && '' !== trim( $creel_catch->notes ) ) {
	$creel_notes = $creel_catch->notes;
} else {
	return;
}
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<?php echo Creel\Plain_Text::to_html( $creel_notes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- to_html() escapes the text before adding paragraphs and links. ?>
</div>
