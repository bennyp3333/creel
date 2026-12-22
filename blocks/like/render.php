<?php
/**
 * Renders the Like section: one rounded button holding the heart and the count of likes of the
 * published catch, fishing session or post whose page it's on (see Creel\Likes), decided in #178.
 * The button is a chip (blocks/look.css) in the block's card style; its word, Like, is for screen
 * readers only. The page holds no count: its script (src/like.js) loads the counts after the page,
 * so a page cache never freezes them, and shows the button once it has them, marked liked if this
 * browser liked it. A visitor likes with no sign-in, once per browser, and a second tap unlikes.
 * Past their IP address's allowance (Creel\Like_Allowance), the button stays as it was, and the
 * script says the page's words to try again in a minute beside it, whether creel refused or
 * something before the site, such as the install script's nginx rule.
 *
 * In an editor's preview, such as the Site Editor's, it shows the button. In a feed or a REST
 * answer, where no script runs, and for anything that doesn't take likes, such as a page or a
 * draft, it prints nothing.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 *
 * @var WP_Block $block The block being rendered.
 */

defined( 'ABSPATH' ) || exit;

$creel_record_id = (int) ( $block->context['postId'] ?? 0 );
$creel_preview   = Creel\Output_Context::is_editor_preview();

if ( ! $creel_preview && ( Creel\Output_Context::is_feed_or_rest() || null === Creel\Public_View::likes( $creel_record_id ) ) ) {
	return;
}

if ( ! $creel_preview ) {
	wp_enqueue_script( Creel\Assets::LIKE );
}
$creel_wrapper = get_block_wrapper_attributes(
	$creel_preview ? array() : array(
		'data-record-id'      => (string) $creel_record_id,
		'data-likes-route'    => Creel\Like_Routes::address(),
		'data-too-many-likes' => __( 'Too many likes from here. Try again in a minute.', 'creel' ),
	)
);
?>
<div <?php echo $creel_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?><?php echo $creel_preview ? '' : ' hidden'; ?>>
	<button type="button" class="creel-chip creel-like-button" aria-pressed="false"<?php disabled( $creel_preview ); ?>><?php echo Creel\Icons::svg( 'heart' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Creel's own drawing. ?><span class="creel-like-label screen-reader-text"><?php esc_html_e( 'Like', 'creel' ); ?></span> <span class="creel-like-count"><?php echo $creel_preview ? '0' : ''; ?></span></button>
	<span class="creel-like-refusal" role="status"></span>
</div>
