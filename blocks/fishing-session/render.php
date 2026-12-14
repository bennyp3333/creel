<?php
/**
 * Renders the Fishing session block: on a catch's page, a link to the catch's fishing session and
 * the session's other catches.
 *
 * Only a published session is linked, and only catches the public may see that don't hide where
 * they were made are listed, so a Hidden catch and its session are kept apart. A session's own
 * page lists its catches with the Catch list block instead.
 * In an editor's preview with no catch, such as the Site Editor's, it shows what goes there
 * instead. Anywhere else with no session to show it prints nothing.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 *
 * @var WP_Block $block The block being rendered.
 */

defined( 'ABSPATH' ) || exit;

$creel_catch_id = (int) ( $block->context['postId'] ?? 0 );
$creel_catch    = Creel\Catches::POST_TYPE === get_post_type( $creel_catch_id ) ? Creel\Public_View::catch( $creel_catch_id ) : null;

if ( ! $creel_catch && Creel\Blocks::is_editor_preview() ) {
	?>
	<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
		<h2><?php esc_html_e( 'Fishing session', 'creel' ); ?></h2>
		<p><?php esc_html_e( 'A link to the catch\'s fishing session, and the session\'s other catches.', 'creel' ); ?></p>
	</div>
	<?php
	return;
}

$creel_session = $creel_catch && $creel_catch->session ? Creel\Public_View::session( $creel_catch->session ) : null;
if ( ! $creel_session ) {
	return;
}

$creel_others = array();
foreach ( $creel_session->catches as $creel_other_id ) {
	$creel_other = $creel_other_id !== $creel_catch_id ? Creel\Public_View::catch( $creel_other_id ) : null;
	if ( $creel_other ) {
		$creel_others[] = $creel_other;
	}
}
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<h2><?php esc_html_e( 'Fishing session', 'creel' ); ?></h2>
	<p><a href="<?php echo esc_url( (string) get_permalink( $creel_session->id ) ); ?>"><?php echo esc_html( $creel_session->title ); ?></a></p>
	<?php if ( $creel_others ) : ?>
		<h3><?php esc_html_e( 'Other catches in this session', 'creel' ); ?></h3>
		<ul>
			<?php foreach ( $creel_others as $creel_other ) : ?>
				<li><a href="<?php echo esc_url( (string) get_permalink( $creel_other->id ) ); ?>"><?php echo esc_html( $creel_other->title ); ?></a></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
